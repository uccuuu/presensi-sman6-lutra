import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

// Ukuran teks DESIGN.md (app.css) harus dikenali sebagai ukuran font, bukan warna,
// agar tidak terhapus saat digabung dengan kelas warna seperti text-primary-foreground.
const twMerge = extendTailwindMerge({
    extend: {
        classGroups: {
            'font-size': [
                {
                    text: [
                        'display',
                        'headline-lg',
                        'headline-md',
                        'headline-sm',
                        'label-lg',
                        'label-md',
                        'label-sm',
                    ],
                },
            ],
        },
    },
});

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}
