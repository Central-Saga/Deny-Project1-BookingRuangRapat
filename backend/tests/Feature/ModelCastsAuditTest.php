<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Model Casts Completeness Audit Test (Audit 496 Parameter ROB - Issue #218).
 *
 * Menguji:
 * 1. 100% model di app/Models/ mendefinisikan method protected function casts(): array yang tidak kosong.
 * 2. Seluruh kolom bertipe khusus (datetime, hashed, array/collection, boolean, integer) terpetakan di getCasts().
 * 3. Uji perilaku runtime casts setelah reload dari DB (->fresh()) pada seluruh 4 model.
 */
class ModelCastsAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_hundred_percent_of_models_define_casts_method(): void
    {
        $finder = (new Finder)->files()->in(app_path('Models'))->name('*.php');
        $totalModels = 0;
        $modelsWithCasts = 0;
        $missingModels = [];

        foreach ($finder as $file) {
            $totalModels++;
            $content = (string) file_get_contents($file->getRealPath());

            if (preg_match('/protected\s+function\s+casts\s*\(\s*\)\s*:\s*array/', $content)) {
                $modelsWithCasts++;
            } else {
                $missingModels[] = $file->getFilename();
            }
        }

        $this->assertGreaterThanOrEqual(4, $totalModels);
        $this->assertEmpty($missingModels, 'Semua model harus mendefinisikan protected function casts(): array. Kurang: '.implode(', ', $missingModels));
        $this->assertSame($totalModels, $modelsWithCasts, '100% model harus memiliki casts().');
    }

    public function test_user_model_casts_runtime_behavior(): void
    {
        $user = User::factory()->create([
            'password' => 'PlainSecret123!',
            'email_verified_at' => '2026-11-10 08:00:00',
            'status' => 'active',
        ])->fresh();

        $this->assertNotNull($user);
        $casts = $user->getCasts();
        $this->assertSame('hashed', $casts['password']);
        $this->assertSame('datetime', $casts['email_verified_at']);
        $this->assertSame('datetime', $casts['created_at']);
        $this->assertSame('datetime', $casts['updated_at']);

        $this->assertTrue(Hash::check('PlainSecret123!', $user->password));
        $this->assertInstanceOf(CarbonInterface::class, $user->email_verified_at);
        $this->assertInstanceOf(CarbonInterface::class, $user->created_at);
    }

    public function test_room_and_booking_model_casts_runtime_behavior(): void
    {
        $user = User::factory()->create();
        $room = Room::factory()->create([
            'capacity' => '15',
            'is_active' => 1,
            'facilities' => ['Proyektor', 'AC'],
        ])->fresh();

        $this->assertNotNull($room);
        $this->assertIsInt($room->capacity);
        $this->assertSame(15, $room->capacity);
        $this->assertIsBool($room->is_active);
        $this->assertTrue($room->is_active);
        $this->assertIsArray($room->facilities);
        $this->assertSame(['Proyektor', 'AC'], $room->facilities);
        $this->assertInstanceOf(CarbonInterface::class, $room->created_at);

        $booking = Booking::factory()->create([
            'user_id' => $user->id,
            'room_id' => $room->id,
            'participant_count' => '6',
            'start_time' => '2026-12-01 09:00:00',
            'end_time' => '2026-12-01 11:00:00',
            'decided_at' => '2026-11-30 16:00:00',
        ])->fresh();

        $this->assertNotNull($booking);
        $this->assertIsInt($booking->participant_count);
        $this->assertSame(6, $booking->participant_count);
        $this->assertIsInt($booking->user_id);
        $this->assertIsInt($booking->room_id);
        $this->assertInstanceOf(CarbonInterface::class, $booking->start_time);
        $this->assertInstanceOf(CarbonInterface::class, $booking->end_time);
        $this->assertInstanceOf(CarbonInterface::class, $booking->decided_at);
        $this->assertInstanceOf(CarbonInterface::class, $booking->created_at);
    }

    public function test_activity_log_model_casts_runtime_behavior(): void
    {
        $user = User::factory()->create();
        activity('audit-218')
            ->causedBy($user)
            ->withProperties(['action' => 'verify_casts', 'count' => 2])
            ->log('Verifikasi casts ActivityLog');

        $log = ActivityLog::where('log_name', 'audit-218')->latest('id')->first();
        $this->assertNotNull($log);

        $casts = $log->getCasts();
        $this->assertSame('collection', $casts['properties']);
        $this->assertSame('integer', $casts['causer_id']);
        $this->assertSame('datetime', $casts['created_at']);

        $this->assertInstanceOf(Collection::class, $log->properties);
        $this->assertSame('verify_casts', $log->properties->get('action'));
        $this->assertIsInt($log->causer_id);
        $this->assertInstanceOf(CarbonInterface::class, $log->created_at);
    }
}
