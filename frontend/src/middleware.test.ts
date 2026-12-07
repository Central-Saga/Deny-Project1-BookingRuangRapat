import { afterEach, describe, expect, it, vi } from 'vitest';
import { NextRequest } from 'next/server';
import { middleware } from './middleware';

function jsonResponse(body: unknown, status = 200): Response {
    return new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    });
}

describe('Server-side Auth Guard Middleware (Audit 496 Parameter f3.6 - Issue #161)', () => {
    afterEach(() => {
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
    });

    it('redirects unauthenticated request to /dashboard to /login (307, never 200)', async () => {
        const req = new NextRequest('http://localhost:3000/dashboard');
        const res = await middleware(req);

        expect(res.status).toBe(307);
        expect(res.headers.get('location')).toBe('http://localhost:3000/login');
    });

    it('redirects unauthenticated request to /admin to /login (307, never 200)', async () => {
        const req = new NextRequest('http://localhost:3000/admin');
        const res = await middleware(req);

        expect(res.status).toBe(307);
        expect(res.headers.get('location')).toBe('http://localhost:3000/login');
    });

    it('redirects unauthenticated sub-routes (/dashboard/* and /admin/*) to /login', async () => {
        const dashSub = await middleware(new NextRequest('http://localhost:3000/dashboard/bookings'));
        expect(dashSub.status).toBe(307);
        expect(dashSub.headers.get('location')).toBe('http://localhost:3000/login');

        const adminSub = await middleware(new NextRequest('http://localhost:3000/admin/users'));
        expect(adminSub.status).toBe(307);
        expect(adminSub.headers.get('location')).toBe('http://localhost:3000/login');
    });

    it('rejects /dashboard and /admin with forged or expired meetspace_auth_token cookie (backend 401 -> 307 /login)', async () => {
        const fetchMock = vi.fn().mockResolvedValue(
            jsonResponse({ status: false, message: 'Autentikasi diperlukan.' }, 401)
        );
        vi.stubGlobal('fetch', fetchMock);

        const dashReq = new NextRequest('http://localhost:3000/dashboard', {
            headers: { cookie: 'meetspace_auth_token=expired-or-forged-token' },
        });
        const dashRes = await middleware(dashReq);
        expect(dashRes.status).toBe(307);
        expect(dashRes.headers.get('location')).toBe('http://localhost:3000/login');
        expect(dashRes.headers.get('set-cookie')).toContain('meetspace_auth_token=;');

        const adminReq = new NextRequest('http://localhost:3000/admin', {
            headers: { cookie: 'meetspace_auth_token=expired-or-forged-token' },
        });
        const adminRes = await middleware(adminReq);
        expect(adminRes.status).toBe(307);
        expect(adminRes.headers.get('location')).toBe('http://localhost:3000/login');
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('allows /dashboard when backend /api/auth/me confirms valid karyawan session (200)', async () => {
        const fetchMock = vi.fn().mockResolvedValueOnce(
            jsonResponse({ id: 2, name: 'Budi Karyawan', email: 'budi@perusahaan.com', role: 'karyawan' }, 200)
        );
        vi.stubGlobal('fetch', fetchMock);

        const req = new NextRequest('http://localhost:3000/dashboard', {
            headers: { cookie: 'meetspace_auth_token=valid-karyawan-token' },
        });
        const res = await middleware(req);

        expect(res.status).toBe(200);
        expect(fetchMock).toHaveBeenCalledWith(
            expect.stringMatching(/\/api\/auth\/me$/),
            expect.objectContaining({
                method: 'GET',
                headers: expect.objectContaining({
                    Accept: 'application/json',
                    Cookie: 'meetspace_auth_token=valid-karyawan-token',
                    Authorization: 'Bearer valid-karyawan-token',
                }),
            })
        );
    });

    it('denies /admin with 403 Forbidden for authenticated non-admin role (karyawan)', async () => {
        const fetchMock = vi.fn().mockResolvedValueOnce(
            jsonResponse({ id: 2, name: 'Budi Karyawan', email: 'budi@perusahaan.com', role: 'karyawan' }, 200)
        );
        vi.stubGlobal('fetch', fetchMock);

        const req = new NextRequest('http://localhost:3000/admin', {
            headers: { cookie: 'meetspace_auth_token=valid-karyawan-token' },
        });
        const res = await middleware(req);

        expect(res.status).toBe(403);
    });

    it('allows /admin when backend /api/auth/me confirms valid admin role (200)', async () => {
        const fetchMock = vi.fn().mockResolvedValueOnce(
            jsonResponse({ id: 1, name: 'Siti Admin', email: 'admin@perusahaan.com', role: 'admin' }, 200)
        );
        vi.stubGlobal('fetch', fetchMock);

        const req = new NextRequest('http://localhost:3000/admin', {
            headers: { cookie: 'meetspace_auth_token=valid-admin-token' },
        });
        const res = await middleware(req);

        expect(res.status).toBe(200);
    });

    it('allows public routes / and /login without token and without redirect loop', async () => {
        const resRoot = await middleware(new NextRequest('http://localhost:3000/'));
        expect(resRoot.status).toBe(200);

        const resLogin = await middleware(new NextRequest('http://localhost:3000/login'));
        expect(resLogin.status).toBe(200);
    });

    it('attaches HSTS and XCTO security headers to all responses', async () => {
        const resPublic = await middleware(new NextRequest('http://localhost:3000/'));
        expect(resPublic.headers.get('Strict-Transport-Security')).toBe('max-age=31536000; includeSubDomains');
        expect(resPublic.headers.get('X-Content-Type-Options')).toBe('nosniff');
        expect(resPublic.headers.get('X-Frame-Options')).toBe('SAMEORIGIN');

        const resProtected = await middleware(new NextRequest('http://localhost:3000/dashboard'));
        expect(resProtected.headers.get('Strict-Transport-Security')).toBe('max-age=31536000; includeSubDomains');
        expect(resProtected.headers.get('X-Content-Type-Options')).toBe('nosniff');
    });
});
