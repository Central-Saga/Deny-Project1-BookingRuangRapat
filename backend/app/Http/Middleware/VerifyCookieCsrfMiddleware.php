<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\HttpFoundation\Response;

/**
 * Audit 496 Parameter SEC (Issue #220):
 * Melindungi permintaan mutasi (POST/PUT/PATCH/DELETE) pada jalur cookie-auth & login SPA
 * dengan validasi token CSRF (mengembalikan HTTP 419 bila token tidak ada/tidak cocok).
 */
class VerifyCookieCsrfMiddleware
{
    private const COOKIE_LOGIN_PATHS = [
        'api/login',
        'api/auth/login',
        'api/v1/login',
        'api/v1/auth/login',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        if (app()->runningUnitTests() && ! config('sanctum.enforce_csrf_in_tests', false)) {
            return $next($request);
        }

        if (! $this->requiresCsrfVerification($request)) {
            return $next($request);
        }

        $providedToken = $this->extractProvidedToken($request);
        $expectedToken = $this->extractExpectedToken($request);

        if (
            $providedToken === null
            || $providedToken === ''
            || $expectedToken === null
            || $expectedToken === ''
            || ! hash_equals($expectedToken, $providedToken)
        ) {
            abort(419, 'CSRF token mismatch.');
        }

        return $next($request);
    }

    private function requiresCsrfVerification(Request $request): bool
    {
        $hasAuthOrSessionCookie = $this->hasCookieByNames($request, [
            'meetspace_auth_token',
            'auth_token',
            'token',
            'XSRF-TOKEN',
            (string) config('session.cookie', 'laravel_session'),
        ]);

        if ($hasAuthOrSessionCookie) {
            return true;
        }

        $normalizedPath = trim($request->path(), '/');
        if (in_array($normalizedPath, self::COOKIE_LOGIN_PATHS, true) && ! $request->bearerToken()) {
            return true;
        }

        return EnsureFrontendRequestsAreStateful::fromFrontend($request);
    }

    /**
     * @param  list<string>  $names
     */
    private function hasCookieByNames(Request $request, array $names): bool
    {
        foreach ($names as $name) {
            if ($name === '') {
                continue;
            }
            $value = $request->cookie($name);
            if ($value !== null && trim((string) $value) !== '') {
                return true;
            }
        }

        $rawCookieHeader = (string) $request->header('cookie', '');
        if ($rawCookieHeader !== '') {
            foreach ($names as $name) {
                if ($name !== '' && preg_match('/(?:^|;\s*)'.preg_quote($name, '/').'=([^;]+)/', $rawCookieHeader, $m)) {
                    if (trim($m[1]) !== '') {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private function extractProvidedToken(Request $request): ?string
    {
        $headerToken = $request->header('X-CSRF-TOKEN');
        if (is_string($headerToken) && trim($headerToken) !== '') {
            return trim($headerToken);
        }

        $xsrfHeader = $request->header('X-XSRF-TOKEN');
        if (is_string($xsrfHeader) && trim($xsrfHeader) !== '') {
            return $this->decodePossiblyEncryptedToken(urldecode(trim($xsrfHeader)), 'XSRF-TOKEN');
        }

        $bodyToken = $request->input('_token');
        if (is_string($bodyToken) && trim($bodyToken) !== '') {
            return trim($bodyToken);
        }

        return null;
    }

    private function extractExpectedToken(Request $request): ?string
    {
        if ($request->hasSession()) {
            $sessionToken = $request->session()->token();
            if (is_string($sessionToken) && $sessionToken !== '') {
                return $sessionToken;
            }
        }

        $xsrfCookie = $request->cookie('XSRF-TOKEN');
        if (! is_string($xsrfCookie) || trim($xsrfCookie) === '') {
            $rawCookieHeader = (string) $request->header('cookie', '');
            if (preg_match('/(?:^|;\s*)XSRF-TOKEN=([^;]+)/', $rawCookieHeader, $matches)) {
                $xsrfCookie = urldecode($matches[1]);
            }
        }

        if (is_string($xsrfCookie) && trim($xsrfCookie) !== '') {
            return $this->decodePossiblyEncryptedToken(trim($xsrfCookie), 'XSRF-TOKEN');
        }

        return null;
    }

    private function decodePossiblyEncryptedToken(string $token, string $cookieName): string
    {
        try {
            $decrypted = app('encrypter')->decrypt($token, false);
            if (is_string($decrypted) && $decrypted !== '') {
                return CookieValuePrefix::remove($decrypted);
            }
        } catch (\Throwable) {
            // Token sudah dalam bentuk plain text
        }

        return $token;
    }
}
