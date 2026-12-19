import { Icon } from '@/components/icon';

/**
 * Identitas sekolah di atas halaman masuk.
 * shortcut: ikon sekolah sebagai pengganti logo, ganti dengan <img> setelah sekolah menyerahkan logo (PRD Q-1).
 */
export function SchoolIdentity() {
    return (
        <div className="flex items-center justify-center gap-3">
            <div className="flex size-12 shrink-0 items-center justify-center rounded-md border border-border bg-card text-primary shadow-card">
                <Icon name="school" />
            </div>
            <div>
                <p className="text-headline-sm">SMA Negeri 6 Luwu Utara</p>
                <p className="text-sm font-medium text-muted-foreground">
                    Presensi Sekolah
                </p>
            </div>
        </div>
    );
}
