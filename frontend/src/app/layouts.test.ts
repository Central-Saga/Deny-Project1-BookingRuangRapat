import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import DashboardLayout from './dashboard/layout';
import AdminLayout from './admin/layout';
import DashboardPageServer from './dashboard/page';
import AdminPageServer from './admin/page';

vi.mock('@/components/DashboardPage', () => ({
    default: () => 'MockDashboardPageComponent',
}));

vi.mock('next/headers', () => ({
    cookies: vi.fn(),
}));

vi.mock('next/navigation', () => ({
    redirect: vi.fn((url: string) => {
        throw new Error(`REDIRECT:${url}`);
    }),
}));

import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';

function jsonResponse(body: unknown, status = 200): Response {
    return new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    });
}

describe('Server-side Guard Layouts & Pages (Audit 496 Parameter f3.6 - Issue #161)', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    afterEach(() => {
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
    });

    it('redirects to /login when accessing /dashboard layout without auth token', async () => {
        vi.mocked(cookies).mockResolvedValue({
            get: vi.fn().mockReturnValue(undefined),
        } as unknown as Awaited<ReturnType<typeof cookies>>);

        await expect(DashboardLayout({ children: 'content' })).rejects.toThrow('REDIRECT:/login');
        expect(redirect).toHaveBeenCalledWith('/login');
    });

    it('allows accessing /dashboard layout when backend validates meetspace_auth_token cookie', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValueOnce(
                jsonResponse({ id: 2, name: 'Budi', email: 'budi@example.com', role: 'karyawan' }, 200)
            )
        );
        vi.mocked(cookies).mockResolvedValue({
            get: vi.fn((name: string) => (name === 'meetspace_auth_token' ? { value: 'token-123' } : undefined)),
        } as unknown as Awaited<ReturnType<typeof cookies>>);

        const result = await DashboardLayout({ children: 'dashboard-content' });
        expect(result).toBeDefined();
        expect(redirect).not.toHaveBeenCalled();
    });

    it('redirects to /login when accessing /admin layout without auth token', async () => {
        vi.mocked(cookies).mockResolvedValue({
            get: vi.fn().mockReturnValue(undefined),
        } as unknown as Awaited<ReturnType<typeof cookies>>);

        await expect(AdminLayout({ children: 'content' })).rejects.toThrow('REDIRECT:/login');
        expect(redirect).toHaveBeenCalledWith('/login');
    });

    it('redirects non-admin role to /dashboard when accessing /admin layout', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValueOnce(
                jsonResponse({ id: 2, name: 'Budi', email: 'budi@example.com', role: 'karyawan' }, 200)
            )
        );
        vi.mocked(cookies).mockResolvedValue({
            get: vi.fn((name: string) => (name === 'meetspace_auth_token' ? { value: 'karyawan-token' } : undefined)),
        } as unknown as Awaited<ReturnType<typeof cookies>>);

        await expect(AdminLayout({ children: 'admin-content' })).rejects.toThrow('REDIRECT:/dashboard');
        expect(redirect).toHaveBeenCalledWith('/dashboard');
    });

    it('allows accessing /admin layout when backend validates admin role', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValueOnce(
                jsonResponse({ id: 1, name: 'Siti Admin', email: 'admin@example.com', role: 'admin' }, 200)
            )
        );
        vi.mocked(cookies).mockResolvedValue({
            get: vi.fn((name: string) => (name === 'meetspace_auth_token' ? { value: 'admin-token' } : undefined)),
        } as unknown as Awaited<ReturnType<typeof cookies>>);

        const result = await AdminLayout({ children: 'admin-content' });
        expect(result).toBeDefined();
        expect(redirect).not.toHaveBeenCalled();
    });

    it('redirects to /login when accessing /dashboard page.tsx without auth token', async () => {
        vi.mocked(cookies).mockResolvedValue({
            get: vi.fn().mockReturnValue(undefined),
        } as unknown as Awaited<ReturnType<typeof cookies>>);

        await expect(DashboardPageServer()).rejects.toThrow('REDIRECT:/login');
        expect(redirect).toHaveBeenCalledWith('/login');
    });

    it('redirects to /login when accessing /admin page.tsx without auth token', async () => {
        vi.mocked(cookies).mockResolvedValue({
            get: vi.fn().mockReturnValue(undefined),
        } as unknown as Awaited<ReturnType<typeof cookies>>);

        await expect(AdminPageServer()).rejects.toThrow('REDIRECT:/login');
        expect(redirect).toHaveBeenCalledWith('/login');
    });
});
