import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';
import type { ReactNode } from 'react';
import { verifyServerSession } from '@/api/serverAuth';

export const dynamic = 'force-dynamic';

/**
 * Audit 496 Frontend Parameter 3.6 (Issue #161): Guard auth di server.
 * Memastikan rute terproteksi /admin melakukan redirect server-side ke /login
 * jika diakses tanpa sesi admin valid.
 */
export default async function AdminLayout({
    children,
}: {
    children: ReactNode;
}) {
    const cookieStore = await cookies();
    const token =
        cookieStore.get('meetspace_auth_token')?.value?.trim() ||
        cookieStore.get('auth_token')?.value?.trim() ||
        '';

    if (!token) {
        redirect('/login');
    }

    const user = await verifyServerSession(token);
    if (!user) {
        redirect('/login');
    }

    if (user.role !== 'admin') {
        redirect('/dashboard');
    }

    return <>{children}</>;
}
