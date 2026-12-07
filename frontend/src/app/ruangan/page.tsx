import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';
import DashboardPage from '@/components/DashboardPage';
import { verifyServerSession } from '@/api/serverAuth';

export const dynamic = 'force-dynamic';

export default async function Page() {
    const cookieStore = await cookies();
    const token =
        cookieStore.get('meetspace_auth_token')?.value?.trim() ||
        cookieStore.get('auth_token')?.value?.trim() ||
        '';

    if (!token || !(await verifyServerSession(token))) {
        redirect('/login');
    }

    return <DashboardPage />;
}
