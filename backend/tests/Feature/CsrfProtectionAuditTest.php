<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * CSRF Protection Audit Test (Audit 496 Parameter SEC - Issue #220).
 *
 * Menguji proteksi CSRF nyata (dengan sanitasi enforce_csrf_in_tests = true):
 * 1. GET /sanctum/csrf-cookie mengembalikan 204 dengan cookie XSRF-TOKEN & session cookie.
 * 2. POST login tanpa CSRF mengembalikan 419 (bukan 401/200).
 * 3. Mutasi API (POST/PUT/DELETE) berbasis cookie tanpa atau dengan CSRF salah mengembalikan 419.
 * 4. Alur valid lengkap: GET /sanctum/csrf-cookie -> POST login + X-XSRF-TOKEN -> POST booking + X-XSRF-TOKEN.
 * 5. Konfigurasi CORS, Sanctum, dan statefulApi mendukung SPA dengan credentials & X-XSRF-TOKEN.
 */
class CsrfProtectionAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('sanctum.enforce_csrf_in_tests', true);
    }

    public function test_sanctum_csrf_cookie_endpoint_returns_204_with_xsrf_and_session_cookies(): void
    {
        $response = $this->get('/sanctum/csrf-cookie');

        $response->assertStatus(204);
        $response->assertCookie('XSRF-TOKEN');

        $xsrfCookie = $response->getCookie('XSRF-TOKEN', false);
        $this->assertNotNull($xsrfCookie);
        $this->assertFalse($xsrfCookie->isHttpOnly(), 'Cookie XSRF-TOKEN harus dapat dibaca JS SPA (non-httpOnly).');
        $this->assertNotEmpty((string) $xsrfCookie->getValue());
    }

    public function test_post_login_without_csrf_token_returns_419_instead_of_401(): void
    {
        User::factory()->create([
            'email' => 'csrf.login@example.com',
            'password' => Hash::make('Secret123!'),
            'role' => 'karyawan',
            'status' => 'active',
        ]);

        // POST /api/login tanpa header CSRF harus ditolak dengan 419 (bukan 401/200)
        $response = $this->postJson('/api/login', [
            'email' => 'csrf.login@example.com',
            'password' => 'WrongPassword!',
        ]);

        $response->assertStatus(419)
            ->assertJsonPath('status', false)
            ->assertJsonPath('message', 'CSRF token mismatch.');

        // Varian /api/v1/auth/login tanpa CSRF juga 419
        $responseV1 = $this->postJson('/api/v1/auth/login', [
            'email' => 'csrf.login@example.com',
            'password' => 'Secret123!',
        ]);

        $responseV1->assertStatus(419)
            ->assertJsonPath('status', false);
    }

    public function test_cookie_authenticated_mutations_without_or_invalid_csrf_return_419(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $token = $admin->createToken('csrf-cookie-test')->plainTextToken;
        $room = Room::factory()->create(['capacity' => 10, 'is_active' => true]);
        $booking = Booking::factory()->create([
            'user_id' => $admin->id,
            'room_id' => $room->id,
            'status' => 'pending',
        ]);

        // 1. POST /api/v1/bookings membawa cookie auth tanpa X-XSRF-TOKEN -> 419
        $postNoCsrf = $this->withHeaders([
            'Cookie' => "meetspace_auth_token={$token}",
        ])->postJson('/api/v1/bookings', [
            'room_id' => $room->id,
            'title' => 'Rapat Tanpa CSRF',
            'participant_count' => 3,
        ]);
        $postNoCsrf->assertStatus(419)
            ->assertJsonPath('status', false);

        // 2. PUT /api/v1/rooms/{id} membawa cookie auth dengan X-XSRF-TOKEN salah -> 419
        $putWrongCsrf = $this->withHeaders([
            'Cookie' => "meetspace_auth_token={$token}; XSRF-TOKEN=valid-token-abc",
            'X-XSRF-TOKEN' => 'wrong-token-xyz',
        ])->putJson("/api/v1/rooms/{$room->id}", [
            'name' => 'Ruang Diubah Tanpa CSRF',
        ]);
        $putWrongCsrf->assertStatus(419)
            ->assertJsonPath('status', false);

        // 3. DELETE /api/v1/bookings/{id} membawa cookie auth tanpa CSRF -> 419
        $deleteNoCsrf = $this->withHeaders([
            'Cookie' => "meetspace_auth_token={$token}",
        ])->deleteJson("/api/v1/bookings/{$booking->id}");
        $deleteNoCsrf->assertStatus(419)
            ->assertJsonPath('status', false);

        // 4. POST /api/auth/logout membawa cookie auth tanpa CSRF -> 419
        $logoutNoCsrf = $this->withHeaders([
            'Cookie' => "meetspace_auth_token={$token}",
        ])->postJson('/api/auth/logout');
        $logoutNoCsrf->assertStatus(419)
            ->assertJsonPath('status', false);
    }

    public function test_full_csrf_flow_from_csrf_cookie_to_login_and_authenticated_mutation_succeeds(): void
    {
        $karyawan = User::factory()->create([
            'email' => 'csrf.valid@example.com',
            'password' => Hash::make('Secret123!'),
            'role' => 'karyawan',
            'status' => 'active',
        ]);
        $room = Room::factory()->create(['capacity' => 10, 'is_active' => true]);

        // Langkah 1: Ambil CSRF cookie
        $csrfResponse = $this->get('/sanctum/csrf-cookie');
        $csrfResponse->assertStatus(204);
        $xsrfToken = (string) $csrfResponse->getCookie('XSRF-TOKEN', false)?->getValue();
        $this->assertNotEmpty($xsrfToken);

        // Langkah 2: Login dengan X-XSRF-TOKEN valid -> 200 & mendapat cookie meetspace_auth_token
        $loginResponse = $this->withHeaders([
            'X-XSRF-TOKEN' => $xsrfToken,
            'Cookie' => "XSRF-TOKEN={$xsrfToken}",
        ])->postJson('/api/login', [
            'email' => 'csrf.valid@example.com',
            'password' => 'Secret123!',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertPlainCookie('meetspace_auth_token');

        $authCookie = (string) $loginResponse->getCookie('meetspace_auth_token', false)?->getValue();
        $this->assertNotEmpty($authCookie);

        // Langkah 3: Mutasi POST /api/v1/bookings dengan cookie auth + X-XSRF-TOKEN valid -> 201
        $nextWorkday = Carbon::now('Asia/Makassar')->addDay();
        while ($nextWorkday->isWeekend()) {
            $nextWorkday->addDay();
        }

        $bookingResponse = $this->withHeaders([
            'X-XSRF-TOKEN' => $xsrfToken,
            'Cookie' => "meetspace_auth_token={$authCookie}; XSRF-TOKEN={$xsrfToken}",
        ])->postJson('/api/v1/bookings', [
            'room_id' => $room->id,
            'title' => 'Rapat Valid Dengan CSRF',
            'participant_count' => 4,
            'start_time' => $nextWorkday->copy()->setTime(10, 0)->toIso8601String(),
            'end_time' => $nextWorkday->copy()->setTime(11, 0)->toIso8601String(),
        ]);

        $bookingResponse->assertStatus(201)
            ->assertJsonPath('data.title', 'Rapat Valid Dengan CSRF');

        $createdBooking = Booking::findOrFail((int) $bookingResponse->json('data.id'));
        $this->assertSame($karyawan->id, $createdBooking->user_id);
    }

    public function test_cors_sanctum_and_bootstrap_are_configured_for_stateful_spa_csrf(): void
    {
        $this->assertTrue((bool) config('cors.supports_credentials'));
        $this->assertContains('sanctum/csrf-cookie', (array) config('cors.paths'));
        $this->assertContains('api/*', (array) config('cors.paths'));

        $statefulDomains = (array) config('sanctum.stateful');
        $this->assertContains('localhost:3000', $statefulDomains);
        $this->assertContains('127.0.0.1:3000', $statefulDomains);

        $bootstrapContent = (string) file_get_contents(base_path('bootstrap/app.php'));
        $this->assertStringContainsString('statefulApi()', $bootstrapContent);
        $this->assertStringContainsString('VerifyCookieCsrfMiddleware', $bootstrapContent);
    }
}
