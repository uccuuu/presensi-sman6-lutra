import { SchoolLogo } from '@/components/school-logo';

/**
 * Identitas sekolah di atas halaman masuk.
 */
export function SchoolIdentity() {
    return (
        <div className="flex items-center justify-center gap-3">
            <SchoolLogo className="h-14 w-auto shrink-0" />
            <div>
                <p className="text-headline-sm">SIMANEM</p>
                <p className="text-sm font-medium text-muted-foreground">
                    Sistem Informasi Smanem
                    <br />
                    SMA Negeri 6 Luwu Utara
                </p>
            </div>
        </div>
    );
}
