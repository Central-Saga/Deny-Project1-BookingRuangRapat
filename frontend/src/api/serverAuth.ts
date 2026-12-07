/**
 * Server-side Session Verification Module (Audit 496 Parameter f3.6 - Issue #161).
 * Memvalidasi cookie autentikasi Laravel Sanctum (`meetspace_auth_token`) secara langsung
 * ke endpoint backend `GET /api/auth/me` di sisi server Next.js.
 */

import type { User } from '@/types';

export type ServerSessionUser = Pick<User, 'id' | 'name' | 'email' | 'role'>;

export function getServerApiBaseUrl(): string {
    const raw =
        process.env.INTERNAL_API_URL ||
        process.env.NEXT_PUBLIC_API_URL ||
        'http://127.0.0.1:8000/api';
    return raw.replace(/\/$/, '');
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return Boolean(value && typeof value === 'object' && !Array.isArray(value));
}

function extractUser(payload: unknown): ServerSessionUser | null {
    if (!isRecord(payload)) {
        return null;
    }

    const candidate = isRecord(payload.data) ? payload.data : payload;

    if (
        (candidate.role !== 'admin' && candidate.role !== 'karyawan') ||
        typeof candidate.email !== 'string'
    ) {
        return null;
    }

    return {
        id: Number(candidate.id ?? 0),
        name: String(candidate.name ?? ''),
        email: candidate.email,
        role: candidate.role,
    };
}

export async function verifyServerSession(token: string): Promise<ServerSessionUser | null> {
    const cleanToken = token.trim();
    if (!cleanToken) {
        return null;
    }

    const apiBase = getServerApiBaseUrl();

    try {
        const response = await fetch(`${apiBase}/auth/me`, {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                Cookie: `meetspace_auth_token=${encodeURIComponent(cleanToken)}`,
                Authorization: `Bearer ${cleanToken}`,
            },
            cache: 'no-store',
        });

        if (!response.ok) {
            return null;
        }

        const payload: unknown = await response.json();
        return extractUser(payload);
    } catch {
        // Hanya izinkan fallback mock eksplisit pada Playwright E2E non-production tanpa backend aktif.
        if (process.env.E2E_MOCK_AUTH === '1' && process.env.NODE_ENV !== 'production') {
            if (cleanToken === 'admin-token') {
                return {
                    id: 1,
                    name: 'Siti Admin',
                    email: 'admin@perusahaan.com',
                    role: 'admin',
                };
            }
            if (cleanToken === 'karyawan-token') {
                return {
                    id: 2,
                    name: 'Budi Karyawan',
                    email: 'budi@perusahaan.com',
                    role: 'karyawan',
                };
            }
        }

        // Fail-closed di production dan mode standar.
        return null;
    }
}
