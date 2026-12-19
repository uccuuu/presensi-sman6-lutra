/** Logo SMA Negeri 6 Luwu Utara (latar transparan, 109 x 114 px). */
export function SchoolLogo({ className }: { className?: string }) {
    return (
        <img
            src="/images/logo-sekolah.png"
            alt="Logo SMA Negeri 6 Luwu Utara"
            width={109}
            height={114}
            className={`object-contain ${className ?? ''}`}
        />
    );
}
