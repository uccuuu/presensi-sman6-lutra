import type { ComponentProps } from 'react';
import { iconCodepoints } from '@/components/icon-codepoints';
import type { IconName } from '@/components/icon-codepoints';
import { cn } from '@/lib/utils';

/**
 * Ikon Material Symbols Rounded (DESIGN.md bagian 4). Selalu dekoratif:
 * nama aksesibel diberikan oleh tombol atau teks di sebelahnya.
 */
export function Icon({
    name,
    className,
    ...props
}: { name: IconName } & ComponentProps<'span'>) {
    return (
        <span aria-hidden="true" className={cn('icon', className)} {...props}>
            {String.fromCodePoint(iconCodepoints[name])}
        </span>
    );
}

export type { IconName };
