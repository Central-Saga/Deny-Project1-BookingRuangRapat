import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';
import DashboardPage from '@/components/DashboardPage';
import { verifyServerSession } from '@/api/serverAuth';

export const dynamic = 'force-dynamic';

/**
 * Audit 496 Parameter 3.6 / Issue #161:
 * Server-side Auth Guard memastikan /dashboard tidak mengembalikan HTTP 200 tanpa sesi valid.
 */
export default async function Page() {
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

    return <DashboardPage />;
}
