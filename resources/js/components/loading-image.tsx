import { useState } from 'react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

/** Gambar dari server dengan kerangka abu muda selama berkasnya diunduh. */
export function LoadingImage({ className, ...props }: ComponentProps<'img'>) {
    const [done, setDone] = useState(false);
    const finish = () => setDone(true);

    return (
        <img
            {...props}
            loading="lazy"
            decoding="async"
            onLoad={finish}
            onError={finish}
            className={cn(
                !done && 'min-h-40 min-w-40 animate-pulse bg-border',
                className,
            )}
        />
    );
}
