import { NextResponse } from 'next/server';
import type { NextRequest } from 'next/server';
import { verifyServerSession } from '@/api/serverAuth';

/**
 * Audit 496 Frontend Parameter 3.6 (Issue #161): Guard auth di server.
 * Memastikan rute terproteksi (/dashboard, /admin, /ruangan, /riwayat, /jadwal)
 * memvalidasi cookie `meetspace_auth_token` ke backend `GET /api/auth/me` di sisi server
 * sebelum merender halaman, serta menegakkan otorisasi role `admin` untuk `/admin`.
 */
const PROTECTED_PREFIXES = ['/dashboard', '/admin', '/ruangan', '/riwayat', '/jadwal'];

function attachSecurityHeaders(response: NextResponse): NextResponse {
    response.headers.set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    response.headers.set('X-Content-Type-Options', 'nosniff');
    response.headers.set('X-Frame-Options', 'SAMEORIGIN');
    response.headers.set('Referrer-Policy', 'strict-origin-when-cross-origin');
    response.headers.set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    return response;
}

function redirectToLogin(request: NextRequest, clearInvalidCookie = false): NextResponse {
    const loginUrl = new URL('/login', request.url);
    const redirectResponse = NextResponse.redirect(loginUrl);

    if (clearInvalidCookie) {
        redirectResponse.cookies.set('meetspace_auth_token', '', { maxAge: 0, path: '/' });
        redirectResponse.cookies.set('auth_token', '', { maxAge: 0, path: '/' });
        redirectResponse.cookies.set('token', '', { maxAge: 0, path: '/' });
    }

    return attachSecurityHeaders(redirectResponse);
}

export async function middleware(request: NextRequest) {
    const { pathname } = request.nextUrl;

    const isProtected = PROTECTED_PREFIXES.some(
        (prefix) => pathname === prefix || pathname.startsWith(`${prefix}/`)
    );

    if (isProtected) {
        const token =
            request.cookies.get('meetspace_auth_token')?.value?.trim() ||
            request.cookies.get('auth_token')?.value?.trim() ||
            '';

        if (!token) {
            return redirectToLogin(request, false);
        }

        const user = await verifyServerSession(token);
        if (!user) {
            return redirectToLogin(request, true);
        }

        const isAdminRoute = pathname === '/admin' || pathname.startsWith('/admin/');
        if (isAdminRoute && user.role !== 'admin') {
            const forbiddenResponse = new NextResponse(
                JSON.stringify({
                    status: false,
                    success: false,
                    message: 'Akses ditolak. Halaman ini khusus administrator.',
                }),
                {
                    status: 403,
                    headers: { 'Content-Type': 'application/json' },
                }
            );
            return attachSecurityHeaders(forbiddenResponse);
        }
    }

    return attachSecurityHeaders(NextResponse.next());
}

export const config = {
    matcher: [
        '/dashboard',
        '/dashboard/:path*',
        '/admin',
        '/admin/:path*',
        '/ruangan',
        '/ruangan/:path*',
        '/riwayat',
        '/riwayat/:path*',
        '/jadwal',
        '/jadwal/:path*',
    ],
};
