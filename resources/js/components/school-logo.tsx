/** Logo SMA Negeri 6 Luwu Utara (latar transparan). srcSet dan sizes sama dengan splash di app.blade.php, jadi gambarnya cukup diunduh sekali. */
export function SchoolLogo({ className }: { className?: string }) {
    return (
        <img
            src="/images/logo-sekolah.png?v=2"
            srcSet="/images/logo-sekolah-160.webp 160w, /images/logo-sekolah-280.webp 280w, /images/logo-sekolah.png?v=2 512w"
            sizes="10rem"
            alt="Logo SMA Negeri 6 Luwu Utara"
            width={512}
            height={536}
            className={`object-contain ${className ?? ''}`}
        />
    );
}
