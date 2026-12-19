import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

/** Gaya isian yang sama dengan Input (DESIGN.md bagian 9) untuk textarea dan select bawaan. */
const FIELD =
    'w-full rounded-md border border-input bg-background px-4 text-base outline-none placeholder:text-muted-foreground focus-visible:border-primary focus-visible:bg-card focus-visible:ring-1 focus-visible:ring-primary aria-invalid:border-destructive';

export function Textarea({ className, ...props }: ComponentProps<'textarea'>) {
    return <textarea className={cn(FIELD, 'py-3', className)} {...props} />;
}

export function Select({ className, ...props }: ComponentProps<'select'>) {
    return (
        <select
            className={cn(FIELD, 'h-13 cursor-pointer pr-10', className)}
            {...props}
        />
    );
}

/** Pilihan berbentuk tombol (radio) untuk 2–6 opsi singkat. */
export function Segmented<T extends string>({
    name,
    value,
    options,
    onChange,
    columns = 3,
}: {
    name: string;
    value: T;
    options: [T, string][];
    onChange: (value: T) => void;
    columns?: 2 | 3 | 4;
}) {
    const grid = {
        2: 'grid-cols-2',
        3: 'grid-cols-2 min-[360px]:grid-cols-3',
        4: 'grid-cols-2 sm:grid-cols-4',
    }[columns];

    return (
        <div className={cn('grid gap-2', grid)}>
            {options.map(([optionValue, label]) => (
                <label
                    key={optionValue}
                    className={cn(
                        'flex min-h-12 cursor-pointer items-center justify-center rounded-md border px-2 text-center text-label-md focus-within:ring-2 focus-within:ring-ring',
                        value === optionValue
                            ? 'border-2 border-primary bg-accent text-primary'
                            : 'border-input bg-background',
                    )}
                >
                    <input
                        type="radio"
                        name={name}
                        value={optionValue}
                        checked={value === optionValue}
                        onChange={() => onChange(optionValue)}
                        className="sr-only"
                    />
                    {label}
                </label>
            ))}
        </div>
    );
}
