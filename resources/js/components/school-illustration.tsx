/** Gedung sekolah dengan siswa dan siswi berseragam putih abu-abu (DESIGN.md bagian 5). Dekoratif. */
export function SchoolIllustration({ className }: { className?: string }) {
    return (
        <svg viewBox="0 0 260 156" className={className} aria-hidden="true">
            <rect
                x="36"
                y="34"
                width="188"
                height="114"
                rx="4"
                fill="#E8F0FC"
            />
            <polygon points="26,36 130,8 234,36" fill="#0A1D6C" />
            <rect x="114" y="84" width="32" height="64" rx="2" fill="#1558D4" />
            <rect x="52" y="54" width="22" height="22" rx="2" fill="#FFFFFF" />
            <rect x="82" y="54" width="22" height="22" rx="2" fill="#FFFFFF" />
            <rect x="156" y="54" width="22" height="22" rx="2" fill="#FFFFFF" />
            <rect x="186" y="54" width="22" height="22" rx="2" fill="#FFFFFF" />
            <rect x="122" y="20" width="16" height="10" rx="2" fill="#F6E00C" />

            <circle cx="88" cy="86" r="11" fill="#D9A78B" />
            <path d="M77 82 C77 73 99 73 99 82 Z" fill="#0A1D6C" />
            <rect
                x="75"
                y="99"
                width="26"
                height="25"
                rx="4"
                fill="#FFFFFF"
                stroke="#E3EAF7"
                strokeWidth="1.5"
            />
            <rect x="78" y="124" width="9" height="24" rx="2" fill="#64748B" />
            <rect x="89" y="124" width="9" height="24" rx="2" fill="#64748B" />

            <circle cx="172" cy="86" r="11" fill="#E2B49A" />
            <path
                d="M159 85 C159 70 185 70 185 85 L187 106 L157 106 Z"
                fill="#FFFFFF"
                stroke="#E3EAF7"
                strokeWidth="1.5"
            />
            <circle cx="172" cy="87" r="8" fill="#E2B49A" />
            <rect
                x="159"
                y="104"
                width="26"
                height="21"
                rx="4"
                fill="#FFFFFF"
                stroke="#E3EAF7"
                strokeWidth="1.5"
            />
            <polygon points="161,125 183,125 187,148 157,148" fill="#64748B" />
        </svg>
    );
}
