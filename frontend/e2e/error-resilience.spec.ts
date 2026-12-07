import { expect, test } from '@playwright/test';

test.describe('Error Resilience, 404/500 Fallback, and Deep Link Refresh E2E (Issue #172)', () => {
    test('1. Deep link /dashboard dan /admin tanpa sesi tidak 404/blank dan aman saat refresh', async ({ page }) => {
        // Kunjungi deep link /dashboard tanpa sesi
        const dashRes = await page.goto('/dashboard');
        expect(dashRes?.status()).not.toBe(404);
        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByRole('heading', { name: 'Selamat datang kembali' })).toBeVisible();

        // Refresh halaman setelah redirect
        const dashReloadRes = await page.reload();
        expect(dashReloadRes?.status()).not.toBe(404);
        await expect(page.getByRole('heading', { name: 'Selamat datang kembali' })).toBeVisible();

        // Kunjungi deep link /admin tanpa sesi
        const adminRes = await page.goto('/admin');
        expect(adminRes?.status()).not.toBe(404);
        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByRole('heading', { name: 'Selamat datang kembali' })).toBeVisible();
    });

    test('2. Rute tidak ditemukan menampilkan halaman 404 ramah pengguna (bukan blank)', async ({ page }) => {
        const res = await page.goto('/halaman-tidak-ditemukan-audit-172');
        expect(res?.status()).toBe(404);

        await expect(page.getByRole('heading', { name: 'Halaman Tidak Ditemukan' })).toBeVisible();
        await expect(page.getByText('404', { exact: true })).toBeVisible();
        await expect(page.getByRole('link', { name: /Kembali ke Beranda/i })).toBeVisible();
    });

    test('3. Deep link /dashboard dengan sesi aktif tahan refresh dan tahan respons API 500 (bukan white screen)', async ({
        page,
        context,
    }) => {
        await context.addCookies([
            {
                name: 'meetspace_auth_token',
                value: 'karyawan-token',
                url: 'http://127.0.0.1:3000',
            },
        ]);

        // Simulasikan API rooms dan bookings mengembalikan 500 Internal Server Error
        await page.route('**/api/auth/me', async (route) => {
            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({
                    success: true,
                    user: {
                        id: 2,
                        name: 'Budi Karyawan',
                        email: 'karyawan@meetspace.test',
                        role: 'employee',
                        department: 'Engineering',
                        phone: '081234567890',
                        status: 'active',
                    },
                }),
            });
        });

        await page.route('**/api/v1/rooms**', async (route) => {
            await route.fulfill({
                status: 500,
                contentType: 'application/json',
                body: JSON.stringify({
                    success: false,
                    message: 'Internal Server Error: Gagal memuat daftar ruangan.',
                }),
            });
        });

        await page.route('**/api/v1/bookings**', async (route) => {
            await route.fulfill({
                status: 500,
                contentType: 'application/json',
                body: JSON.stringify({
                    success: false,
                    message: 'Internal Server Error: Gagal memuat data booking.',
                }),
            });
        });

        const res = await page.goto('/dashboard');
        expect(res?.status()).toBe(200);
        await expect(page.getByRole('main')).toBeVisible();
        await expect(page.getByRole('heading', { name: /Server tidak dapat dihubungi/i })).toBeVisible();
        await expect(page.getByRole('button', { name: /Coba lagi/i })).toBeVisible();

        // Reload deep link /dashboard tetap bukan 404 dan tetap menampilkan fallback ramah pengguna (bukan white screen)
        const reloadRes = await page.reload();
        expect(reloadRes?.status()).toBe(200);
        await expect(page.getByRole('main')).toBeVisible();
        await expect(page.getByRole('button', { name: /Coba lagi/i })).toBeVisible();
    });
});
