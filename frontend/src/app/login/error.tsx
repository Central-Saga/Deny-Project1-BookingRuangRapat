'use client';

import { useEffect } from 'react';
import { ErrorFallback } from '@/shared/ui';

/**
 * Audit 496 - Parameter ROB (Issue #172):
 * Route Error Boundary untuk rute Login (/login).
 */
export default function LoginError({
    error,
    reset,
}: {
    error: Error & { digest?: string };
    reset: () => void;
}) {
    useEffect(() => {
        console.error('Login error boundary caught an error:', error);
    }, [error]);

    return (
        <ErrorFallback
            title="Kendala pada Halaman Masuk"
            description="Terjadi kendala saat memuat halaman autentikasi. Silakan coba muat ulang atau kembali ke beranda."
            error={error}
            reset={reset}
            homeHref="/login"
            homeLabel="Muat Ulang Halaman Masuk"
        />
    );
}
