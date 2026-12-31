import { lazy, Suspense } from 'react';
import type { ComponentProps } from 'react';
import { Spinner } from '@/components/ui/spinner';

const Screen = lazy(() => import('@/components/user/on-site-capture-screen'));

/** Peta dan kamera baru diunduh saat tombol absen ditekan, supaya halamannya cepat tampil. */
export function OnSiteCapture(props: ComponentProps<typeof Screen>) {
    return (
        <Suspense fallback={<Spinner className="mx-auto my-16 size-8" />}>
            <Screen {...props} />
        </Suspense>
    );
}
