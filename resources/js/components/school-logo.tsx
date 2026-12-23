/** Logo SMA Negeri 6 Luwu Utara (latar transparan, 512 x 536 px). */
export function SchoolLogo({ className }: { className?: string }) {
    return (
        <img
            src="/images/logo-sekolah.png?v=2"
            alt="Logo SMA Negeri 6 Luwu Utara"
            width={512}
            height={536}
            className={`object-contain ${className ?? ''}`}
        />
    );
}
