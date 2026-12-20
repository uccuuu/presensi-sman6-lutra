import { initials } from '@/lib/initials';

/** Foto profil bulat, atau inisial nama bila pengguna belum memasang foto. Nama selalu tertulis di sebelahnya, jadi gambarnya dekoratif. */
export function UserAvatar({
    name,
    src,
    className,
}: {
    name: string;
    src?: string | null;
    className: string;
}) {
    return src ? (
        <img
            src={src}
            alt=""
            width={120}
            height={160}
            loading="lazy"
            className={`shrink-0 rounded-full bg-accent object-cover ${className}`}
        />
    ) : (
        <span
            aria-hidden="true"
            className={`inline-flex shrink-0 items-center justify-center rounded-full bg-accent text-primary ${className}`}
        >
            {initials(name)}
        </span>
    );
}
