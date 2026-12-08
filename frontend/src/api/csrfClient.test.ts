import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { http, HttpResponse } from 'msw';
import { server } from '../mocks/server';
import {
    apiClient,
    clearToken,
    clearXsrfToken,
    getXsrfToken,
    saveToken,
} from './client';

describe('Frontend CSRF Cookie & X-XSRF-TOKEN Client Behavior (Issue #220)', () => {
    beforeEach(() => {
        clearToken();
        clearXsrfToken();
    });

    afterEach(() => {
        clearXsrfToken();
    });

    it('memanggil GET /sanctum/csrf-cookie otomatis pada mutasi POST/PUT/DELETE dan mengirim X-XSRF-TOKEN', async () => {
        let csrfCalls = 0;
        const capturedHeaders: Array<{ method: string; xsrf: string | null; requestedWith: string | null }> = [];

        server.use(
            http.get('http://localhost:8000/sanctum/csrf-cookie', () => {
                csrfCalls += 1;
                return new HttpResponse(null, {
                    status: 204,
                    headers: {
                        'X-XSRF-TOKEN': encodeURIComponent('fresh-csrf-token/abc+123'),
                    },
                });
            }),
            http.post('http://localhost:8000/api/v1/rooms', ({ request }) => {
                capturedHeaders.push({
                    method: request.method,
                    xsrf: request.headers.get('X-XSRF-TOKEN'),
                    requestedWith: request.headers.get('X-Requested-With'),
                });
                return HttpResponse.json({ data: { id: 10, name: 'Ruang CSRF' } }, { status: 201 });
            }),
            http.put('http://localhost:8000/api/v1/rooms/10', ({ request }) => {
                capturedHeaders.push({
                    method: request.method,
                    xsrf: request.headers.get('X-XSRF-TOKEN'),
                    requestedWith: request.headers.get('X-Requested-With'),
                });
                return HttpResponse.json({ data: { id: 10, name: 'Ruang CSRF Updated' } }, { status: 200 });
            }),
            http.delete('http://localhost:8000/api/v1/rooms/10', ({ request }) => {
                capturedHeaders.push({
                    method: request.method,
                    xsrf: request.headers.get('X-XSRF-TOKEN'),
                    requestedWith: request.headers.get('X-Requested-With'),
                });
                return new HttpResponse(null, { status: 204 });
            })
        );

        saveToken('mock-jwt-admin-token-12345');

        await apiClient('/v1/rooms', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name: 'Ruang CSRF' }),
        });

        await apiClient('/v1/rooms/10', {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name: 'Ruang CSRF Updated' }),
        });

        await apiClient('/v1/rooms/10', { method: 'DELETE' });

        // Hanya 1x fetch /sanctum/csrf-cookie karena token sudah di-cache untuk mutasi berikutnya
        expect(csrfCalls).toBe(1);
        expect(getXsrfToken()).toBe('fresh-csrf-token/abc+123');
        expect(capturedHeaders).toHaveLength(3);
        for (const item of capturedHeaders) {
            expect(item.xsrf).toBe('fresh-csrf-token/abc+123');
            expect(item.requestedWith).toBe('XMLHttpRequest');
        }
    });

    it('melakukan retry otomatis 1x saat menerima respons 419 setelah refresh /sanctum/csrf-cookie', async () => {
        let csrfCalls = 0;
        let postAttempts = 0;

        server.use(
            http.get('http://localhost:8000/sanctum/csrf-cookie', () => {
                csrfCalls += 1;
                const tokenValue = csrfCalls === 1 ? 'stale-token-1' : 'rotated-token-2';
                return new HttpResponse(null, {
                    status: 204,
                    headers: { 'X-XSRF-TOKEN': tokenValue },
                });
            }),
            http.post('http://localhost:8000/api/v1/bookings', ({ request }) => {
                postAttempts += 1;
                const xsrf = request.headers.get('X-XSRF-TOKEN');
                if (xsrf !== 'rotated-token-2') {
                    return HttpResponse.json(
                        { status: false, message: 'CSRF token mismatch.', errors: [] },
                        { status: 419 }
                    );
                }
                return HttpResponse.json({ data: { id: 99, title: 'Retry Berhasil' } }, { status: 201 });
            })
        );

        saveToken('mock-jwt-admin-token-12345');

        const result = await apiClient<{ data: { id: number; title: string } }>('/v1/bookings', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ title: 'Retry Berhasil' }),
        });

        expect(csrfCalls).toBe(2);
        expect(postAttempts).toBe(2);
        expect(result.data.title).toBe('Retry Berhasil');
        expect(getXsrfToken()).toBe('rotated-token-2');
    });

    it('tidak memanggil GET /sanctum/csrf-cookie pada request GET', async () => {
        let csrfCalls = 0;

        server.use(
            http.get('http://localhost:8000/sanctum/csrf-cookie', () => {
                csrfCalls += 1;
                return new HttpResponse(null, { status: 204 });
            }),
            http.get('http://localhost:8000/api/v1/rooms', () => {
                return HttpResponse.json({ success: true, data: [] });
            })
        );

        saveToken('mock-jwt-admin-token-12345');
        await apiClient('/v1/rooms', { method: 'GET' });

        expect(csrfCalls).toBe(0);
    });
});
