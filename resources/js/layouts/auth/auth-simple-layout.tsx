import { SchoolIdentity } from '@/components/school-identity';
import { SchoolScene } from '@/components/school-illustration';
import type { AuthLayoutProps } from '@/types';

/** Ponsel: identitas, ilustrasi, lalu kartu. Laptop (lg ke atas): ilustrasi di kiri, kartu di kanan. */
export default function AuthSimpleLayout({
    children,
    title,
    description,
    illustration = true,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col justify-center bg-background px-4 py-6 md:px-8">
            <div className="mx-auto grid w-full max-w-[440px] gap-5 lg:max-w-5xl lg:grid-cols-2 lg:items-center lg:gap-12">
                <div className="flex flex-col gap-5 lg:gap-8">
                    <div className="lg:[&>div]:justify-start">
                        <SchoolIdentity />
                    </div>
                    {illustration && (
                        <SchoolScene className="mx-auto h-auto w-full max-w-80 lg:max-w-none" />
                    )}
                </div>

                <main className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 shadow-card sm:p-5 lg:p-8">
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
