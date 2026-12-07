/**
 * Runtime Response Parsers berbasis Zod untuk kontrak OpenAPI (Audit 496 MNT - Issue #168).
 * Menjamin 0 pemaksaan tipe pada respons API dan menolak payload rusak secara terprediksi.
 */

import { z } from 'zod';
import type { AuthResponse, Booking, Room, User } from '@/types';

const userSchema = z.object({
    id: z.number(),
    name: z.string(),
    email: z.string(),
    role: z.enum(['admin', 'karyawan']),
    status: z.enum(['active', 'inactive']).optional(),
    created_at: z.string().nullable().optional(),
});

const roomSchema = z.object({
    id: z.number(),
    name: z.string(),
    capacity: z.number(),
    location: z.string().nullable().optional(),
    facilities: z.array(z.string()).nullable().optional(),
    description: z.string().nullable().optional(),
    is_active: z.boolean(),
    created_at: z.string().nullable().optional(),
});

const bookingSchema = z.object({
    id: z.number(),
    room_id: z.number(),
    user_id: z.number().optional(),
    title: z.string(),
    participant_count: z.number(),
    start_time: z.string(),
    end_time: z.string(),
    status: z.enum(['pending', 'approved', 'rejected', 'cancelled']),
    notes: z.string().nullable().optional(),
    cancellation_reason: z.string().nullable().optional(),
    approval_notes: z.string().nullable().optional(),
    approved_by: z.number().nullable().optional(),
    approver: userSchema.nullable().optional(),
    decided_at: z.string().nullable().optional(),
    created_at: z.string().nullable().optional(),
    user: userSchema.optional(),
    room: roomSchema.optional(),
});

const authResponseSchema = z.object({
    success: z.boolean().optional(),
    status: z.boolean().optional(),
    message: z.string().optional(),
    token: z.string().min(1),
    user: userSchema,
});

function toUser(parsed: z.infer<typeof userSchema>): User {
    return {
        id: parsed.id,
        name: parsed.name,
        email: parsed.email,
        role: parsed.role,
        status: parsed.status ?? 'active',
        created_at: parsed.created_at ?? undefined,
    };
}

function toRoom(parsed: z.infer<typeof roomSchema>): Room {
    return {
        id: parsed.id,
        name: parsed.name,
        capacity: parsed.capacity,
        location: parsed.location ?? undefined,
        facilities: parsed.facilities ?? undefined,
        description: parsed.description ?? undefined,
        is_active: parsed.is_active,
        created_at: parsed.created_at ?? undefined,
    };
}

function toBooking(parsed: z.infer<typeof bookingSchema>): Booking {
    return {
        id: parsed.id,
        room_id: parsed.room_id,
        user_id: parsed.user_id ?? parsed.user?.id ?? 0,
        title: parsed.title,
        participant_count: parsed.participant_count,
        start_time: parsed.start_time,
        end_time: parsed.end_time,
        status: parsed.status,
        notes: parsed.notes,
        cancellation_reason: parsed.cancellation_reason,
        approval_notes: parsed.approval_notes,
        approved_by: parsed.approved_by,
        approver: parsed.approver ? toUser(parsed.approver) : parsed.approver,
        decided_at: parsed.decided_at,
        created_at: parsed.created_at ?? undefined,
        user: parsed.user ? toUser(parsed.user) : undefined,
        room: parsed.room ? toRoom(parsed.room) : undefined,
    };
}

export function parseUser(raw: unknown): User {
    const result = userSchema.safeParse(raw);
    if (!result.success) {
        throw new Error('Respons API User tidak sesuai skema OpenAPI.');
    }
    return toUser(result.data);
}

export function parseUserList(raw: unknown): User[] {
    if (!Array.isArray(raw)) {
        throw new Error('Respons daftar User tidak sesuai skema OpenAPI.');
    }
    return raw.map((item) => parseUser(item));
}

export function parseRoom(raw: unknown): Room {
    const result = roomSchema.safeParse(raw);
    if (!result.success) {
        throw new Error('Respons API Room tidak sesuai skema OpenAPI.');
    }
    return toRoom(result.data);
}

export function parseRoomList(raw: unknown): Room[] {
    if (!Array.isArray(raw)) {
        throw new Error('Respons daftar Room tidak sesuai skema OpenAPI.');
    }
    return raw.map((item) => parseRoom(item));
}

export function parseBooking(raw: unknown): Booking {
    const result = bookingSchema.safeParse(raw);
    if (!result.success) {
        throw new Error('Respons API Booking tidak sesuai skema OpenAPI.');
    }
    return toBooking(result.data);
}

export function parseBookingList(raw: unknown): Booking[] {
    if (!Array.isArray(raw)) {
        throw new Error('Respons daftar Booking tidak sesuai skema OpenAPI.');
    }
    return raw.map((item) => parseBooking(item));
}

export function parseAuthResponse(raw: unknown): AuthResponse {
    const result = authResponseSchema.safeParse(raw);
    if (!result.success) {
        throw new Error('Respons API Login tidak sesuai skema OpenAPI.');
    }
    return {
        ...result.data,
        user: toUser(result.data.user),
    };
}
