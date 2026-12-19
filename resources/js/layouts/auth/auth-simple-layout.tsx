import { SchoolIdentity } from '@/components/school-identity';
import { SchoolIllustration } from '@/components/school-illustration';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
    illustration = false,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col justify-center bg-background px-4 py-6">
            <div className="mx-auto flex w-full max-w-[440px] flex-col gap-5">
                <SchoolIdentity />

                {illustration && (
                    <SchoolIllustration className="mx-auto h-36 w-full max-w-60" />
                )}

                <main className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 shadow-card sm:p-5">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-headline-lg">{title}</h1>
                        {description && (
                            <p className="text-sm font-medium text-muted-foreground">
                                {description}
                            </p>
                        )}
                    </div>
                    {children}
                </main>
            </div>
        </div>
    );
}
