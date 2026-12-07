import { expect, test } from '@playwright/test';

test.describe('Form Server Error 422 Per-Field & Submission Status E2E (Issue #171)', () => {
    test('1. Form login menampilkan pesan error 422 per-field di bawah input email & password', async ({ page }) => {
        await page.route('**/api/login', async (route) => {
            return route.fulfill({
                status: 422,
                contentType: 'application/json',
                body: JSON.stringify({
                    success: false,
                    status: false,
                    message: 'Validasi gagal.',
                    data: null,
                    errors: [
                        { field: 'email', message: 'Format email tidak valid.' },
                        { field: 'password', message: 'Password wajib diisi minimal 8 karakter.' },
                    ],
                }),
            });
        });

        await page.goto('/login');
        await page.getByLabel('Email').fill('bukan-email');
        await page.getByLabel('Password').fill('123');
        await page.getByRole('button', { name: 'Masuk' }).click();

        const emailError = page.getByTestId('error-email');
        const passwordError = page.getByTestId('error-password');

        await expect(emailError).toBeVisible();
        await expect(emailError).toHaveText('Format email tidak valid.');
        await expect(passwordError).toBeVisible();
        await expect(passwordError).toHaveText('Password wajib diisi minimal 8 karakter.');
        await expect(page.getByLabel('Email')).toHaveAttribute('aria-invalid', 'true');
        await expect(page.getByLabel('Password')).toHaveAttribute('aria-invalid', 'true');
    });

    test('2. Form booking menampilkan pesan error 422 per-field langsung di bawah input terkait', async ({ page }) => {
        await page.clock.setFixedTime(new Date('2026-11-02T08:30:00+07:00'));

        await page.addInitScript(() => {
            document.cookie = 'meetspace_auth_token=karyawan-token; path=/; SameSite=Lax';
            document.cookie = 'auth_token=karyawan-token; path=/; SameSite=Lax';
        });

        await page.route('**/api/**', async (route) => {
            const url = new URL(route.request().url());
            const path = url.pathname;
            const method = route.request().method();

            if (path.endsWith('/api/me') && method === 'GET') {
                return route.fulfill({
                    status: 200,
                    contentType: 'application/json',
                    body: JSON.stringify({
                        id: 2,
                        name: 'Budi Karyawan',
                        email: 'budi@perusahaan.com',
                        role: 'karyawan',
                        status: 'active',
                    }),
                });
            }

            if (path.endsWith('/api/v1/rooms') && method === 'GET') {
                return route.fulfill({
                    status: 200,
                    contentType: 'application/json',
                    body: JSON.stringify({
                        success: true,
                        data: [
                            { id: 1, name: 'Ruang Nusantara', capacity: 8, location: 'Lt 2', is_active: true },
                        ],
                        meta: { current_page: 1, last_page: 1, per_page: 100, total: 1 },
                    }),
                });
            }

            if (path.endsWith('/api/v1/bookings') && method === 'POST') {
                return route.fulfill({
                    status: 422,
                    contentType: 'application/json',
                    body: JSON.stringify({
                        success: false,
                        status: false,
                        message: 'Validasi gagal.',
                        data: null,
                        errors: [
                            { field: 'participant_count', message: 'Jumlah peserta melebihi kapasitas ruangan.' },
                        ],
                    }),
                });
            }

            return route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({
                    success: true,
                    data: [],
                    meta: { current_page: 1, last_page: 1, per_page: 100, total: 0 },
                }),
            });
        });

        await page.goto('/dashboard');
        await page.getByRole('button', { name: 'Booking Cepat' }).click();

        const modal = page.getByRole('dialog');
        await expect(modal).toBeVisible();
        await modal.getByLabel('Pilih ruangan').selectOption('1');
        await modal.getByLabel('Nama agenda').fill('Rapat Kapasitas Berlebih');
        await modal.getByLabel('Jumlah peserta').fill('20');
        await modal.getByLabel('Tanggal').fill('2026-11-02');
        await modal.getByLabel('Mulai').fill('09:00');
        await modal.getByLabel('Selesai').fill('10:00');
        await modal.getByRole('button', { name: 'Ajukan booking' }).click();

        const participantError = modal.getByTestId('modal-participants-error');
        await expect(participantError).toBeVisible();
        await expect(participantError).toHaveText('Jumlah peserta melebihi kapasitas ruangan.');
        await expect(modal.getByLabel('Jumlah peserta')).toHaveAttribute('aria-invalid', 'true');
    });
});
