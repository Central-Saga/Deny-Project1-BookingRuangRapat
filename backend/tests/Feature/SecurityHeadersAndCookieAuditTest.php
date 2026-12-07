<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SecurityHeadersAndCookieAuditTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Audit 496 Parameter SEC (Issue #160):
     * Token di httpOnly cookie & Cookie flags.
     * Login harus menyetel cookie token dengan flag httpOnly dan SameSite=Lax.
     */
    public function test_login_sets_httponly_and_samesite_cookies(): void
    {
        $user = User::factory()->create([
            'email' => 'karyawan.sec@example.com',
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
            'role' => 'karyawan',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'karyawan.sec@example.com',
            'password' => 'Secret123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        // Verifikasi cookie meetspace_auth_token, auth_token, dan token
        $response->assertPlainCookie('meetspace_auth_token');
        $response->assertPlainCookie('auth_token');
        $response->assertPlainCookie('token');

        $cookie = $response->getCookie('meetspace_auth_token', false);
        $this->assertNotNull($cookie, 'Cookie meetspace_auth_token harus disetel');
        $this->assertTrue($cookie->isHttpOnly(), 'Cookie meetspace_auth_token harus memiliki flag httpOnly');
        $this->assertTrue($cookie->isSecure(), 'Cookie meetspace_auth_token harus memiliki flag Secure');
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()), 'Cookie SameSite harus Lax');
        $this->assertSame('/', $cookie->getPath(), 'Cookie Path harus /');

        // Verifikasi Set-Cookie header mentah mengandung HttpOnly, Secure, SameSite=Lax, Path=/
        $setCookieHeaders = $response->headers->getCookies();
        $this->assertNotEmpty($setCookieHeaders);
        $rawCookieString = (string) $cookie;
        $this->assertStringContainsStringIgnoringCase('httponly', $rawCookieString);
        $this->assertStringContainsStringIgnoringCase('secure', $rawCookieString);
        $this->assertStringContainsStringIgnoringCase('samesite=lax', $rawCookieString);

        // Uji juga rute /api/auth/login dan /api/v1/login
        $responseAuth = $this->postJson('/api/auth/login', [
            'email' => 'karyawan.sec@example.com',
            'password' => 'Secret123!',
        ]);
        $responseAuth->assertOk()
            ->assertPlainCookie('meetspace_auth_token');
        $authCookie = $responseAuth->getCookie('meetspace_auth_token', false);
        $this->assertNotNull($authCookie);
        $this->assertTrue($authCookie->isHttpOnly());
        $this->assertTrue($authCookie->isSecure());

        $responseV1 = $this->postJson('/api/v1/login', [
            'email' => 'karyawan.sec@example.com',
            'password' => 'Secret123!',
        ]);

        $responseV1->assertOk()
            ->assertPlainCookie('meetspace_auth_token')
            ->assertPlainCookie('auth_token')
            ->assertPlainCookie('token');
    }

    /**
     * Audit 496 Parameter SEC (Issue #160):
     * HSTS + cookie flags: Header HSTS dan XCTO (X-Content-Type-Options: nosniff) harus ada.
     */
    public function test_security_headers_hsts_and_xcto_are_present_on_all_responses(): void
    {
        // 1. Respon web root (/)
        $webResponse = $this->get('/');
        $webResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $webResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $webResponse->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $webResponse->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $webResponse->assertHeader('Permissions-Policy');
        $webResponse->assertHeader('Content-Security-Policy');

        // 2. Respon API publik / unauthenticated error
        $apiResponse = $this->getJson('/api/v1/rooms');
        $apiResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $apiResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $apiResponse->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $apiResponse->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $apiResponse->assertHeader('Permissions-Policy');
        $apiResponse->assertHeader('Content-Security-Policy');

        // 3. Respon API login
        $loginResponse = $this->postJson('/api/login', [
            'email' => 'invalid@example.com',
            'password' => 'wrong',
        ]);
        $loginResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $loginResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $loginResponse->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $loginResponse->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $loginResponse->assertHeader('Permissions-Policy');
        $loginResponse->assertHeader('Content-Security-Policy');
    }

    /**
     * Audit 496 Parameter SEC (Issue #176):
     * Header keamanan dasar: HSTS/nosniff/frame/referrer/permissions,
     * CSP terpasang tanpa unsafe-inline, dan X-Powered-By dihilangkan.
     */
    public function test_basic_security_headers_hsts_nosniff_frame_referrer_permissions_csp_without_unsafe_inline(): void
    {
        $endpoints = ['/', '/api/v1/rooms', '/api/v1/login'];

        foreach ($endpoints as $endpoint) {
            $response = $endpoint === '/api/v1/login'
                ? $this->postJson($endpoint, ['email' => 'test@example.com', 'password' => 'secret'])
                : $this->get($endpoint);

            // 1. HSTS
            $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

            // 2. nosniff (X-Content-Type-Options)
            $response->assertHeader('X-Content-Type-Options', 'nosniff');

            // 3. frame protection (X-Frame-Options)
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');

            // 4. referrer (Referrer-Policy)
            $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

            // 5. permissions (Permissions-Policy)
            $permissions = $response->headers->get('Permissions-Policy');
            $this->assertNotNull($permissions, "Endpoint {$endpoint} harus memiliki Permissions-Policy");
            $this->assertStringContainsString('camera=()', $permissions);
            $this->assertStringContainsString('microphone=()', $permissions);
            $this->assertStringContainsString('geolocation=()', $permissions);

            // 6. CSP terpasang tanpa unsafe-inline
            $csp = $response->headers->get('Content-Security-Policy');
            $this->assertNotNull($csp, "Endpoint {$endpoint} harus memiliki Content-Security-Policy");
            $this->assertStringNotContainsString('unsafe-inline', $csp, "CSP pada {$endpoint} tidak boleh mengandung unsafe-inline.");
            $this->assertStringContainsString("default-src 'self'", $csp);

            // 7. X-Powered-By dihapus
            $this->assertFalse(
                $response->headers->has('X-Powered-By'),
                "Endpoint {$endpoint} tidak boleh mengekspos header X-Powered-By."
            );
        }
    }

    /**
     * Audit 496 Parameter SEC (Issue #176):
     * Simulasi `curl -I` (HEAD request) serta respons error (404) tetap menyertakan
     * seluruh header keamanan dasar tanpa `unsafe-inline` dan tanpa `X-Powered-By`,
     * serta Dockerfile menonaktifkan `expose_php`.
     */
    public function test_head_requests_and_error_responses_include_all_security_headers_without_x_powered_by(): void
    {
        $responses = [
            'HEAD /' => $this->call('HEAD', '/'),
            'HEAD /api/v1/rooms' => $this->call('HEAD', '/api/v1/rooms'),
            'GET /api/v1/tidak-ditemukan' => $this->getJson('/api/v1/tidak-ditemukan'),
        ];

        foreach ($responses as $label => $response) {
            $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
            $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $response->assertHeader('Permissions-Policy');

            $csp = (string) $response->headers->get('Content-Security-Policy');
            $this->assertNotEmpty($csp, "{$label} harus memiliki Content-Security-Policy.");
            $this->assertStringNotContainsString('unsafe-inline', $csp, "{$label} CSP tidak boleh mengandung unsafe-inline.");
            $this->assertStringContainsString("frame-ancestors 'self'", $csp);
            $this->assertFalse($response->headers->has('X-Powered-By'), "{$label} tidak boleh mengekspos X-Powered-By.");
        }

        $dockerfile = file_get_contents(base_path('Dockerfile'));
        $this->assertIsString($dockerfile);
        $this->assertStringContainsString('expose_php = Off', $dockerfile);
    }

    /**
     * Audit 496 Parameter SEC (Issue #160):
     * CookieBearerTokenMiddleware memungkinkan request otentikasi menggunakan httpOnly cookie.
     */
    public function test_cookie_bearer_token_authenticates_protected_endpoints(): void
    {
        $user = User::factory()->create([
            'email' => 'cookie.user@example.com',
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
            'role' => 'karyawan',
        ]);

        $token = $user->createToken('cookie-auth-token')->plainTextToken;

        // 1. Uji dengan withCredentials + withUnencryptedCookies
        $response = $this->withCredentials()
            ->withUnencryptedCookies(['meetspace_auth_token' => $token])
            ->getJson('/api/v1/me');

        $response->assertOk()
            ->assertJsonPath('email', 'cookie.user@example.com');

        // 2. Uji dengan raw Cookie header (seperti dikirim curl / HTTP client)
        $responseHeader = $this->withHeaders(['Cookie' => "meetspace_auth_token={$token}"])
            ->getJson('/api/v1/me');

        $responseHeader->assertOk()
            ->assertJsonPath('email', 'cookie.user@example.com');

        // 3. Uji dengan cookie auth_token alternatif
        $responseAlt = $this->withCredentials()
            ->withUnencryptedCookies(['auth_token' => $token])
            ->getJson('/api/v1/me');

        $responseAlt->assertOk()
            ->assertJsonPath('email', 'cookie.user@example.com');
    }

    /**
     * Audit 496 Parameter SEC (Issue #160):
     * Logout menghapus / mematikan cookie otentikasi.
     */
    public function test_logout_clears_cookies(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'password' => Hash::make('Secret123!'),
        ]);

        $token = $user->createToken('logout-token')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/v1/logout');

        $response->assertOk();
        $response->assertCookieExpired('meetspace_auth_token');
        $response->assertCookieExpired('auth_token');
        $response->assertCookieExpired('token');

        $expiredCookie = $response->getCookie('meetspace_auth_token', false);
        $this->assertNotNull($expiredCookie);
        $this->assertTrue($expiredCookie->isHttpOnly());
        $this->assertTrue($expiredCookie->isSecure());
        $this->assertSame('lax', strtolower((string) $expiredCookie->getSameSite()));
    }

    /**
     * Audit 496 Parameter SEC (b10.8 / Issue #160):
     * POST /api/auth/logout mencabut token di server dan menghapus cookie;
     * request berikutnya ke /api/auth/me (via Bearer maupun Cookie) selalu mengembalikan 401.
     */
    public function test_auth_logout_revokes_token_and_subsequent_auth_me_returns_401(): void
    {
        $user = User::factory()->create([
            'email' => 'logout.audit@example.com',
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
            'role' => 'karyawan',
        ]);

        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => 'logout.audit@example.com',
            'password' => 'Secret123!',
        ])->assertOk();

        $token = $loginResponse->json('token');
        $this->assertNotEmpty($token);

        // Sebelum logout, /api/auth/me berhasil diakses via Bearer maupun Cookie
        $this->withToken($token)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('email', 'logout.audit@example.com');

        $this->flushHeaders();
        auth()->forgetGuards();

        $this->withHeaders(['Cookie' => "meetspace_auth_token={$token}"])
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('email', 'logout.audit@example.com');

        // Logout via POST /api/auth/logout menggunakan Cookie
        $logoutResponse = $this->withHeaders(['Cookie' => "meetspace_auth_token={$token}"])
            ->postJson('/api/auth/logout');

        $logoutResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertCookieExpired('meetspace_auth_token')
            ->assertCookieExpired('auth_token')
            ->assertCookieExpired('token');

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Request ulang dengan token lama via Bearer HARUS 401
        $this->flushHeaders();
        auth()->forgetGuards();
        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();

        // Request ulang dengan token lama via Cookie HARUS 401
        $this->flushHeaders();
        auth()->forgetGuards();
        $this->withHeaders(['Cookie' => "meetspace_auth_token={$token}"])
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    /**
     * Audit 496 Parameter SEC (b10.9 / Issue #160):
     * POST /api/auth/change-password menerima payload standar (current_password + new_password,
     * old_password + new_password, camelCase) mengembalikan 200, mencabut SEMUA token lama,
     * dan penggunaan ulang token lama ke /api/auth/me mengembalikan 401 (bukan 404).
     */
    public function test_auth_change_password_accepts_standard_payloads_and_revokes_all_tokens(): void
    {
        $user = User::factory()->create([
            'email' => 'chpass.audit@example.com',
            'password' => Hash::make('OldSecret123!'),
            'status' => 'active',
            'role' => 'karyawan',
        ]);

        // Buat 2 sesi aktif berbeda
        $token1 = $user->createToken('session-1')->plainTextToken;
        $token2 = $user->createToken('session-2')->plainTextToken;
        $this->assertDatabaseCount('personal_access_tokens', 2);

        // Uji format payload { current_password, new_password } tanpa confirmation
        $changeResponse = $this->withToken($token1)->postJson('/api/auth/change-password', [
            'current_password' => 'OldSecret123!',
            'new_password' => 'NewSecret123!',
        ]);

        $changeResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertCookieExpired('meetspace_auth_token');

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Kedua token lama harus langsung ditolak dengan 401 pada /api/auth/me (bukan 404)
        $this->flushHeaders();
        auth()->forgetGuards();
        $this->withToken($token1)->getJson('/api/auth/me')->assertUnauthorized();

        $this->flushHeaders();
        auth()->forgetGuards();
        $this->withToken($token2)->getJson('/api/auth/me')->assertUnauthorized();

        // Uji juga format payload { old_password, new_password } pada sesi baru
        $token3 = $user->fresh()->createToken('session-3')->plainTextToken;
        $this->flushHeaders();
        auth()->forgetGuards();
        $this->withToken($token3)->postJson('/api/auth/change-password', [
            'old_password' => 'NewSecret123!',
            'new_password' => 'FinalSecret123!',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->flushHeaders();
        auth()->forgetGuards();
        $this->withToken($token3)->getJson('/api/auth/me')->assertUnauthorized();
    }

    /**
     * Audit 496 Parameter SEC (b11.13 / Issue #160):
     * CORS mengizinkan credentials dengan origin eksplisit (bukan wildcard *).
     */
    public function test_cors_allows_credentials_with_explicit_origin(): void
    {
        $this->assertTrue((bool) config('cors.supports_credentials'));

        $response = $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'Content-Type, Authorization',
        ])->options('/api/auth/login');

        $response->assertStatus(204);
        $response->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
        $response->assertHeader('Access-Control-Allow-Credentials', 'true');
    }
}
