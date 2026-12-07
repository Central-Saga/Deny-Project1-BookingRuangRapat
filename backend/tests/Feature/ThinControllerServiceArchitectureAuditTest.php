<?php

namespace Tests\Feature;

use App\Infrastructure\Cache\Contracts\ApplicationCacheInterface;
use App\Infrastructure\Cache\LaravelApplicationCache;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Services\AuthService;
use App\Services\BookingService;
use App\Services\Contracts\BookingServiceInterface;
use App\Services\QueueMonitoringService;
use App\Services\RoomService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Audit 496 Tahap 15 (Parameter ARC b6.9 - Issue #163):
 * [Audit 496][P1][ARC] Logika bisnis ditumpuk di controller sampai sulit dirawat
 *
 * Target:
 * 1. Seluruh controller di app/Http/Controllers/ tipis (<= 150 baris) dan 0 query langsung pada target controller.
 * 2. Ekstraksi logika bisnis ke Service layer (AuthService, BookingService, QueueMonitoringService, RoomService).
 * 3. b6.9: 0 penggunaan langsung Cache::, cache(), Http::, atau facade Cache/Http di app/Services/ dan app/Http/Controllers/.
 * 4. Caching & invalidasi booking_availability tetap berjalan melalui Infrastructure Cache Adapter (ApplicationCacheInterface).
 */
class ThinControllerServiceArchitectureAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_controllers_are_thin_and_under_150_lines(): void
    {
        $controllersDir = app_path('Http/Controllers');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($controllersDir));
        $checked = 0;

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $checked++;
            $lineCount = count(file($file->getPathname()) ?: []);
            $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());

            $this->assertLessThanOrEqual(
                150,
                $lineCount,
                "Controller {$relative} harus <= 150 baris (ditemukan {$lineCount} baris)."
            );
        }

        $this->assertGreaterThanOrEqual(3, $checked);
    }

    public function test_target_controllers_have_zero_direct_queries(): void
    {
        $controllers = [
            'AuthController.php' => app_path('Http/Controllers/AuthController.php'),
            'QueueMonitoringController.php' => app_path('Http/Controllers/Api/QueueMonitoringController.php'),
            'BookingController.php' => app_path('Http/Controllers/Api/BookingController.php'),
            'RoomController.php' => app_path('Http/Controllers/Api/RoomController.php'),
        ];

        $this->assertNotEmpty($controllers);
        $this->assertCount(4, $controllers);

        $queryPatterns = [
            '/\bDB::/',
            '/->where\(/',
            '/::where\(/',
            '/::find\(/',
            '/::create\(/',
            '/::query\(/',
            '/::select\(/',
            '/->join\(/',
        ];

        foreach ($controllers as $name => $path) {
            $content = (string) file_get_contents($path);
            foreach ($queryPatterns as $pattern) {
                $this->assertDoesNotMatchRegularExpression(
                    $pattern,
                    $content,
                    "Controller {$name} tidak boleh memanggil query langsung ({$pattern})."
                );
            }
        }
    }

    public function test_zero_direct_cache_or_http_facade_in_services_and_controllers(): void
    {
        $directories = [
            app_path('Services'),
            app_path('Http/Controllers'),
        ];

        $forbiddenPatterns = [
            '/\bCache::/',
            '/Illuminate\\\\Support\\\\Facades\\\\Cache/',
            '/(?<![A-Za-z0-9_>])cache\s*\(/',
            '/\bHttp::/',
            '/Illuminate\\\\Support\\\\Facades\\\\Http/',
            '/GuzzleHttp/',
        ];

        $violations = [];
        $filesChecked = 0;

        foreach ($directories as $dir) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $filesChecked++;
                $content = (string) file_get_contents($file->getPathname());
                $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());

                foreach ($forbiddenPatterns as $pattern) {
                    if (preg_match($pattern, $content)) {
                        $violations[] = "{$relative} matched {$pattern}";
                    }
                }
            }
        }

        $this->assertGreaterThan(0, $filesChecked);
        $this->assertSame([], $violations, 'Tidak boleh ada Cache::/cache()/Http:: langsung di app/Services/ atau app/Http/Controllers/: '.json_encode($violations));
    }

    public function test_service_layer_classes_delegate_caching_to_infrastructure_adapter(): void
    {
        $this->assertTrue(class_exists(AuthService::class), 'AuthService harus terdefinisi.');
        $this->assertTrue(class_exists(BookingService::class), 'BookingService harus terdefinisi.');
        $this->assertTrue(class_exists(QueueMonitoringService::class), 'QueueMonitoringService harus terdefinisi.');
        $this->assertTrue(class_exists(RoomService::class), 'RoomService harus terdefinisi.');

        $cacheAdapter = app(ApplicationCacheInterface::class);
        $this->assertInstanceOf(LaravelApplicationCache::class, $cacheAdapter);

        $services = [
            app_path('Services/AuthService.php'),
            app_path('Services/BookingService.php'),
            app_path('Services/QueueMonitoringService.php'),
            app_path('Services/RoomService.php'),
        ];

        foreach ($services as $servicePath) {
            $this->assertFileExists($servicePath);
            $content = (string) file_get_contents($servicePath);
            $this->assertStringContainsString('ApplicationCacheInterface', $content);
        }
    }

    public function test_booking_availability_caching_and_invalidation_work_via_infrastructure_adapter(): void
    {
        $employee = User::factory()->create(['role' => 'karyawan', 'status' => 'active']);
        $room = Room::factory()->create(['capacity' => 20, 'is_active' => true]);

        /** @var BookingServiceInterface $bookingService */
        $bookingService = app(BookingServiceInterface::class);

        // 1. Panggilan pertama mengisi cache
        $firstResult = $bookingService->getAvailability(25);
        $this->assertSame(0, $firstResult->total());

        // 2. Panggilan kedua harus cache hit (0 query DB)
        DB::enableQueryLog();
        DB::flushQueryLog();
        $cachedResult = $bookingService->getAvailability(25);
        $queriesOnHit = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(0, $cachedResult->total());
        $this->assertSame(0, $queriesOnHit, 'Panggilan kedua getAvailability harus mengenai cache hit (0 query DB).');

        // 3. Mutasi createBooking menginvalidasi cache booking_availability
        $nextWeekday = now()->next('Monday')->setTime(9, 0, 0);
        $bookingService->createBooking($employee, [
            'room_id' => $room->id,
            'start_time' => $nextWeekday->format('Y-m-d H:i:s'),
            'end_time' => $nextWeekday->copy()->addHours(2)->format('Y-m-d H:i:s'),
            'title' => 'Cache Invalidation Verification',
            'participant_count' => 5,
            'notes' => null,
        ]);

        $afterCreate = $bookingService->getAvailability(25);
        $this->assertSame(1, $afterCreate->total(), 'Cache booking_availability harus terinvalidasi setelah mutasi booking.');
    }

    public function test_service_layer_integrates_correctly_with_booking_lifecycle(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create(['role' => 'karyawan']);
        $room = Room::factory()->create(['capacity' => 20]);

        $nextWeekday = now()->next('Monday')->setTime(9, 0, 0);

        // Test create booking through API / Service
        $response = $this->actingAs($employee)->postJson('/api/v1/bookings', [
            'room_id' => $room->id,
            'start_time' => $nextWeekday->format('Y-m-d H:i:s'),
            'end_time' => $nextWeekday->copy()->addHours(2)->format('Y-m-d H:i:s'),
            'title' => 'Sprint Architecture Review',
            'agenda' => 'Sprint Architecture Review',
            'participant_count' => 10,
            'jumlah_peserta' => 10,
        ]);

        $response->assertStatus(201);
        $bookingId = $response->json('data.id');
        $this->assertNotNull($bookingId);

        // Test approve booking through admin
        $approveResponse = $this->actingAs($admin)->postJson("/api/v1/bookings/{$bookingId}/approve");
        $approveResponse->assertStatus(200);

        $booking = Booking::find($bookingId);
        $this->assertEquals('approved', $booking->status);
    }
}
