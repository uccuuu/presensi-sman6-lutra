import type { HTMLAttributes } from 'react';
import { Icon } from '@/components/icon';
import { cn } from '@/lib/utils';

export default function InputError({
    message,
    className = '',
    ...props
}: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    return message ? (
        <p
            {...props}
            className={cn(
                'flex items-start gap-1 text-sm font-medium text-destructive',
                className,
            )}
        >
            <Icon name="error" className="text-xl" />
            {message}
        </p>
    ) : null;
}
