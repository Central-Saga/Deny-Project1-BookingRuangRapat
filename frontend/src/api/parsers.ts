/**
 * Runtime Response Parsers zero-dependency untuk kontrak OpenAPI (Audit 496 MNT & OPT - Issue #168, #169).
 * Menjamin 0 pemaksaan tipe pada respons API, menolak payload rusak secara terprediksi,
 * dan menjaga initial JS bundle tetap ringan (tanpa menarik library validator ke bundle awal).
 */

import type { AuthResponse, Booking, Room, User } from '@/types';

function isRecord(value: unknown): value is Record<string, unknown> {
    return Boolean(value && typeof value === 'object' && !Array.isArray(value));
}

function isUserRole(value: unknown): value is User['role'] {
    return value === 'admin' || value === 'karyawan';
}

function isUserStatus(value: unknown): value is User['status'] {
    return value === 'active' || value === 'inactive';
}

function isBookingStatus(value: unknown): value is Booking['status'] {
    return value === 'pending' || value === 'approved' || value === 'rejected' || value === 'cancelled';
}

function isOptionalNullableString(value: unknown): value is string | null | undefined {
    return value === undefined || value === null || typeof value === 'string';
}

function isOptionalNullableNumber(value: unknown): value is number | null | undefined {
    return value === undefined || value === null || typeof value === 'number';
}

function isOptionalStringArray(value: unknown): value is string[] | null | undefined {
    if (value === undefined || value === null) return true;
    return Array.isArray(value) && value.every((item) => typeof item === 'string');
}

export function parseUser(raw: unknown): User {
    if (!isRecord(raw)) {
        throw new Error('Respons API User tidak sesuai skema OpenAPI.');
    }

    const { id, name, email, role, status, created_at } = raw;

    if (
        typeof id !== 'number' ||
        typeof name !== 'string' ||
        typeof email !== 'string' ||
        !isUserRole(role) ||
        (status !== undefined && !isUserStatus(status)) ||
        !isOptionalNullableString(created_at)
    ) {
        throw new Error('Respons API User tidak sesuai skema OpenAPI.');
    }

    return {
        id,
        name,
        email,
        role,
        status: status ?? 'active',
        created_at: created_at ?? undefined,
    };
}

export function parseUserList(raw: unknown): User[] {
    if (!Array.isArray(raw)) {
        throw new Error('Respons daftar User tidak sesuai skema OpenAPI.');
    }
    return raw.map((item) => parseUser(item));
}

export function parseRoom(raw: unknown): Room {
    if (!isRecord(raw)) {
        throw new Error('Respons API Room tidak sesuai skema OpenAPI.');
    }

    const { id, name, capacity, location, facilities, description, is_active, created_at } = raw;

    if (
        typeof id !== 'number' ||
        typeof name !== 'string' ||
        typeof capacity !== 'number' ||
        typeof is_active !== 'boolean' ||
        !isOptionalNullableString(location) ||
        !isOptionalStringArray(facilities) ||
        !isOptionalNullableString(description) ||
        !isOptionalNullableString(created_at)
    ) {
        throw new Error('Respons API Room tidak sesuai skema OpenAPI.');
    }

    return {
        id,
        name,
        capacity,
        location: location ?? undefined,
        facilities: facilities ?? undefined,
        description: description ?? undefined,
        is_active,
        created_at: created_at ?? undefined,
    };
}

export function parseRoomList(raw: unknown): Room[] {
    if (!Array.isArray(raw)) {
        throw new Error('Respons daftar Room tidak sesuai skema OpenAPI.');
    }
    return raw.map((item) => parseRoom(item));
}

export function parseBooking(raw: unknown): Booking {
    if (!isRecord(raw)) {
        throw new Error('Respons API Booking tidak sesuai skema OpenAPI.');
    }

    const {
        id,
        room_id,
        user_id,
        title,
        participant_count,
        start_time,
        end_time,
        status,
        notes,
        cancellation_reason,
        approval_notes,
        approved_by,
        approver,
        decided_at,
        created_at,
        user,
        room,
    } = raw;

    if (
        typeof id !== 'number' ||
        typeof room_id !== 'number' ||
        (user_id !== undefined && typeof user_id !== 'number') ||
        typeof title !== 'string' ||
        typeof participant_count !== 'number' ||
        typeof start_time !== 'string' ||
        typeof end_time !== 'string' ||
        !isBookingStatus(status) ||
        !isOptionalNullableString(notes) ||
        !isOptionalNullableString(cancellation_reason) ||
        !isOptionalNullableString(approval_notes) ||
        !isOptionalNullableNumber(approved_by) ||
        !isOptionalNullableString(decided_at) ||
        !isOptionalNullableString(created_at)
    ) {
        throw new Error('Respons API Booking tidak sesuai skema OpenAPI.');
    }

    const parsedUser = user !== undefined ? parseUser(user) : undefined;
    const parsedApprover = approver === null ? null : approver !== undefined ? parseUser(approver) : undefined;
    const parsedRoom = room !== undefined ? parseRoom(room) : undefined;

    return {
        id,
        room_id,
        user_id: user_id ?? parsedUser?.id ?? 0,
        title,
        participant_count,
        start_time,
        end_time,
        status,
        notes,
        cancellation_reason,
        approval_notes,
        approved_by,
        approver: parsedApprover,
        decided_at,
        created_at: created_at ?? undefined,
        user: parsedUser,
        room: parsedRoom,
    };
}

export function parseBookingList(raw: unknown): Booking[] {
    if (!Array.isArray(raw)) {
        throw new Error('Respons daftar Booking tidak sesuai skema OpenAPI.');
    }
    return raw.map((item) => parseBooking(item));
}

export function parseAuthResponse(raw: unknown): AuthResponse {
    if (!isRecord(raw)) {
        throw new Error('Respons API Login tidak sesuai skema OpenAPI.');
    }

    const { token, user, success, status, message } = raw;

    if (
        typeof token !== 'string' ||
        token.length === 0 ||
        (success !== undefined && typeof success !== 'boolean') ||
        (status !== undefined && typeof status !== 'boolean') ||
        (message !== undefined && typeof message !== 'string')
    ) {
        throw new Error('Respons API Login tidak sesuai skema OpenAPI.');
    }

    return {
        success,
        status,
        message,
        token,
        user: parseUser(user),
    };
}
