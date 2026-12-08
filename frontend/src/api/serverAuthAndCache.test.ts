import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { http, HttpResponse } from 'msw';
import { server } from '../mocks/server';
import { getServerApiBaseUrl, verifyServerSession } from './serverAuth';
import {
    clearApiCache,
    finalizeInFlightRequest,
    getApiCache,
    getOrCreateAbortSignal,
    invalidateApiCache,
    setApiCache,
} from './cache';

describe('Critical Modules Coverage: serverAuth (MSW) & API Cache (Issue #185)', () => {
    const originalInternalUrl = process.env.INTERNAL_API_URL;
    const originalE2eMock = process.env.E2E_MOCK_AUTH;

    beforeEach(() => {
        clearApiCache();
        process.env.INTERNAL_API_URL = 'http://localhost:8000/api';
        delete process.env.E2E_MOCK_AUTH;
    });

    afterEach(() => {
        if (originalInternalUrl === undefined) {
            delete process.env.INTERNAL_API_URL;
        } else {
            process.env.INTERNAL_API_URL = originalInternalUrl;
        }
        if (originalE2eMock === undefined) {
            delete process.env.E2E_MOCK_AUTH;
        } else {
            process.env.E2E_MOCK_AUTH = originalE2eMock;
        }
    });

    describe('verifyServerSession with MSW', () => {
        it('mengembalikan null untuk token kosong atau whitespace', async () => {
            expect(await verifyServerSession('')).toBeNull();
            expect(await verifyServerSession('   ')).toBeNull();
            expect(getServerApiBaseUrl()).toBe('http://localhost:8000/api');
        });

        it('memverifikasi sesi valid dari MSW GET /api/auth/me (envelope data & flat object)', async () => {
            server.use(
                http.get('http://localhost:8000/api/auth/me', () =>
                    HttpResponse.json({
                        data: {
                            id: 7,
                            name: 'Siti Admin',
                            email: 'admin@perusahaan.com',
                            role: 'admin',
                        },
                    })
                )
            );

            const adminUser = await verifyServerSession('valid-admin-token');
            expect(adminUser).toEqual({
                id: 7,
                name: 'Siti Admin',
                email: 'admin@perusahaan.com',
                role: 'admin',
            });

            server.use(
                http.get('http://localhost:8000/api/auth/me', () =>
                    HttpResponse.json({
                        id: 8,
                        name: 'Budi Karyawan',
                        email: 'budi@perusahaan.com',
                        role: 'karyawan',
                    })
                )
            );

            const employeeUser = await verifyServerSession('valid-employee-token');
            expect(employeeUser).toEqual({
                id: 8,
                name: 'Budi Karyawan',
                email: 'budi@perusahaan.com',
                role: 'karyawan',
            });
        });

        it('mengembalikan null untuk respons 401 atau payload tidak valid', async () => {
            server.use(
                http.get('http://localhost:8000/api/auth/me', () =>
                    HttpResponse.json({ message: 'Unauthenticated' }, { status: 401 })
                )
            );
            expect(await verifyServerSession('expired-token')).toBeNull();

            server.use(
                http.get('http://localhost:8000/api/auth/me', () =>
                    HttpResponse.json(['not-an-object'])
                )
            );
            expect(await verifyServerSession('array-payload')).toBeNull();

            server.use(
                http.get('http://localhost:8000/api/auth/me', () =>
                    HttpResponse.json({ id: 9, name: 'Unknown', email: 'u@example.com', role: 'guest' })
                )
            );
            expect(await verifyServerSession('invalid-role')).toBeNull();
        });

        it('fail-closed saat network error dan hanya izinkan mock fallback saat E2E_MOCK_AUTH=1', async () => {
            server.use(
                http.get('http://localhost:8000/api/auth/me', () => HttpResponse.error())
            );

            // Fail-closed saat mode standar
            expect(await verifyServerSession('admin-token')).toBeNull();

            // Aktifkan E2E_MOCK_AUTH=1 di non-production
            process.env.E2E_MOCK_AUTH = '1';
            const mockAdmin = await verifyServerSession('admin-token');
            expect(mockAdmin?.role).toBe('admin');

            const mockEmployee = await verifyServerSession('karyawan-token');
            expect(mockEmployee?.role).toBe('karyawan');

            expect(await verifyServerSession('unknown-token')).toBeNull();
        });
    });

    describe('API Cache & AbortSignal lifecycle', () => {
        it('menyimpan, membaca, menghapus entry kedaluwarsa, dan menginvalidasi cache per tag maupun global', () => {
            setApiCache('rooms:list', ['A', 'B'], 60000, 'rooms');
            setApiCache('bookings:list', ['B1'], 60000, 'bookings');

            expect(getApiCache<string[]>('rooms:list')).toEqual(['A', 'B']);

            // Entry kedaluwarsa otomatis dihapus dan mengembalikan null
            setApiCache('expired:key', 'old-data', -10, 'rooms');
            expect(getApiCache<string>('expired:key')).toBeNull();

            // Invalidasi per tag hanya menghapus tag terkait
            invalidateApiCache('rooms');
            expect(getApiCache<string[]>('rooms:list')).toBeNull();
            expect(getApiCache<string[]>('bookings:list')).toEqual(['B1']);

            // Invalidasi tanpa tag membersihkan seluruh cache
            invalidateApiCache();
            expect(getApiCache<string[]>('bookings:list')).toBeNull();
        });

        it('meneruskan external AbortSignal (pre-aborted dan delayed abort) serta memfinalisasi request', () => {
            const preAborted = new AbortController();
            preAborted.abort();
            const signal1 = getOrCreateAbortSignal('req-1', preAborted.signal);
            expect(signal1.aborted).toBe(true);
            finalizeInFlightRequest('req-1', signal1);

            const delayed = new AbortController();
            const signal2 = getOrCreateAbortSignal('req-2', delayed.signal);
            expect(signal2.aborted).toBe(false);
            delayed.abort();
            expect(signal2.aborted).toBe(true);
            finalizeInFlightRequest('req-2', signal2);
        });
    });
});
