<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Mass Assignment & Validated Input Audit Test (Audit 496 Parameter SEC - Issue #217).
 *
 * Menguji:
 * 1. 0 kemunculan ->all() pada alur request di app/DTOs, app/Http/Controllers, dan app/Services.
 * 2. 0 deklarasi $guarded = [] di seluruh app/Models.
 * 3. Kolom sensitif role/status/user_id tidak dapat diubah secara ilegal lewat kiriman form create/update.
 */
class MassAssignmentAndValidatedInputAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_zero_request_all_calls_in_dtos_controllers_services_and_zero_unguarded_models(): void
    {
        $requestAllViolations = [];
        $targetDirs = [
            app_path('DTOs'),
            app_path('Http/Controllers'),
            app_path('Services'),
        ];

        foreach ($targetDirs as $dir) {
            $finder = (new Finder)->files()->in($dir)->name('*.php');
            foreach ($finder as $file) {
                $content = (string) file_get_contents($file->getRealPath());
                if (preg_match('/\$(?:request|req)->all\s*\(|request\s*\(\s*\)->all\s*\(/', $content)) {
                    $requestAllViolations[] = $file->getRelativePathname();
                }
            }
        }

        $unguardedModels = [];
        $modelFinder = (new Finder)->files()->in(app_path('Models'))->name('*.php');
        foreach ($modelFinder as $file) {
            $content = (string) file_get_contents($file->getRealPath());
            if (preg_match('/\$guarded\s*=\s*\[\s*\]/', $content)) {
                $unguardedModels[] = $file->getFilename();
            }
        }

        $this->assertEmpty(
            $requestAllViolations,
            'Tidak boleh ada ->all() pada DTO/Controller/Service. Ditemukan di: '.implode(', ', $requestAllViolations)
        );
        $this->assertEmpty(
            $unguardedModels,
            'Tidak boleh ada $guarded = [] pada Model. Ditemukan di: '.implode(', ', $unguardedModels)
        );
        $this->assertCount(0, $requestAllViolations);
        $this->assertCount(0, $unguardedModels);
    }

    public function test_user_role_cannot_be_elevated_via_mass_assignment(): void
    {
        $user = User::create([
            'name' => 'Regular Employee',
            'email' => 'employee.217@example.com',
            'password' => 'Secret123!',
            'role' => 'admin',
            'is_admin' => true,
        ]);

        $fresh = $user->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame('karyawan', $fresh->role);
        $this->assertNotSame('admin', $fresh->role);

        $fresh->update(['role' => 'admin']);
        $this->assertSame('karyawan', $fresh->fresh()->role);
    }

    public function test_booking_create_and_update_ignore_injected_user_id_and_status(): void
    {
        $karyawan = User::factory()->create(['role' => 'karyawan', 'status' => 'active']);
        $otherUser = User::factory()->create(['role' => 'karyawan', 'status' => 'active']);
        $room = Room::factory()->create(['capacity' => 10, 'is_active' => true]);

        $nextWorkday = Carbon::now('Asia/Makassar')->addDay();
        while ($nextWorkday->isWeekend()) {
            $nextWorkday->addDay();
        }

        $startTime = $nextWorkday->copy()->setTime(10, 0)->toIso8601String();
        $endTime = $nextWorkday->copy()->setTime(11, 0)->toIso8601String();

        // Create booking dengan injeksi user_id milik orang lain & status approved
        $createRes = $this->actingAs($karyawan)->postJson('/api/v1/bookings', [
            'room_id' => $room->id,
            'title' => 'Rapat Audit 217',
            'participant_count' => 4,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'user_id' => $otherUser->id,
            'status' => 'approved',
            'approved_by' => $otherUser->id,
        ]);

        $createRes->assertStatus(201);
        $bookingId = (int) $createRes->json('data.id');
        $booking = Booking::findOrFail($bookingId);

        $this->assertSame($karyawan->id, $booking->user_id);
        $this->assertSame('pending', $booking->status);
        $this->assertNull($booking->approved_by);

        // Update booking dengan injeksi user_id & status approved
        $updateRes = $this->actingAs($karyawan)->putJson("/api/v1/bookings/{$booking->id}", [
            'room_id' => $room->id,
            'title' => 'Rapat Audit 217 Revisi',
            'participant_count' => 5,
            'start_time' => $nextWorkday->copy()->setTime(13, 0)->toIso8601String(),
            'end_time' => $nextWorkday->copy()->setTime(14, 0)->toIso8601String(),
            'user_id' => $otherUser->id,
            'status' => 'approved',
            'approved_by' => $otherUser->id,
        ]);

        $updateRes->assertOk();
        $booking->refresh();

        $this->assertSame($karyawan->id, $booking->user_id);
        $this->assertSame('pending', $booking->status);
        $this->assertNull($booking->approved_by);
    }

    public function test_room_create_and_update_ignore_protected_or_unknown_columns(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $createRes = $this->actingAs($admin)->postJson('/api/v1/rooms', [
            'id' => 999999,
            'name' => 'Ruang Audit 217',
            'capacity' => 8,
            'location' => 'Lantai 3',
            'role' => 'admin',
            'deleted_at' => now()->toIso8601String(),
        ]);

        $createRes->assertStatus(201);
        $room = Room::findOrFail((int) $createRes->json('data.id'));
        $this->assertNotSame(999999, $room->id);
        $this->assertNull($room->deleted_at);

        $originalId = $room->id;
        $updateRes = $this->actingAs($admin)->putJson("/api/v1/rooms/{$room->id}", [
            'id' => 888888,
            'name' => 'Ruang Audit 217 Updated',
            'capacity' => 12,
            'deleted_at' => now()->toIso8601String(),
        ]);

        $updateRes->assertOk();
        $room->refresh();
        $this->assertSame($originalId, $room->id);
        $this->assertSame('Ruang Audit 217 Updated', $room->name);
        $this->assertNull($room->deleted_at);
    }
}
