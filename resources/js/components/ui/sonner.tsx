import { useFlashToast } from '@/hooks/use-flash-toast';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

function Toaster({ ...props }: ToasterProps) {
    useFlashToast();

    return (
        <Sonner
            theme="light"
            className="toaster group"
            position="bottom-right"
            // Di atas navigasi bawah ponsel, supaya tombol Absen tidak tertutup.
            mobileOffset={{
                bottom: 'calc(5rem + env(safe-area-inset-bottom))',
            }}
            toastOptions={{
                classNames: {
                    success: '[&_[data-icon]]:text-on-status-hadir',
                    error: '[&_[data-icon]]:text-destructive',
                },
            }}
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
