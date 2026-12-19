import type { ComponentProps, Ref } from 'react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export default function PasswordInput({
    className,
    ref,
    ...props
}: Omit<ComponentProps<'input'>, 'type'> & { ref?: Ref<HTMLInputElement> }) {
    const [showPassword, setShowPassword] = useState(false);

    return (
        <div className="relative">
            <Input
                type={showPassword ? 'text' : 'password'}
                className={cn('pr-14', className)}
                ref={ref}
                {...props}
            />
            <button
                type="button"
                onClick={() => setShowPassword((prev) => !prev)}
                className="absolute inset-y-0 right-0.5 my-auto inline-flex size-12 cursor-pointer items-center justify-center rounded-md text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                aria-label={
                    showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'
                }
                aria-pressed={showPassword}
            >
                <Icon name={showPassword ? 'visibility_off' : 'visibility'} />
            </button>
        </div>
    );
}
