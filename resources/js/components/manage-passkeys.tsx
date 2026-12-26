import { router } from '@inertiajs/react';
import { destroy } from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';
import PasskeyItem from '@/components/passkey-item';
import PasskeyRegistration from '@/components/passkey-register';
import { Panel } from '@/components/user/ui';
import type { Passkey } from '@/types/auth';

export type Props = {
    canManagePasskeys?: boolean;
    passkeys?: Passkey[];
};

/** Passkey: masuk tanpa kata sandi memakai sidik jari atau kunci layar perangkat. */
export default function ManagePasskeys(props: Props) {
    const passkeys = props.passkeys ?? [];

    if (!(props.canManagePasskeys ?? false)) {
        return null;
    }

    return (
        <Panel title="Passkey">
            <div className="flex flex-col gap-3">
                <p className="text-sm text-muted-foreground">
                    Masuk tanpa kata sandi memakai sidik jari atau kunci layar
                    perangkat ini.
                </p>
                {passkeys.length > 0 ? (
                    <div>
                        {passkeys.map((passkey) => (
                            <PasskeyItem
                                key={passkey.id}
                                passkey={passkey}
                                onDelete={(id, onError) =>
                                    router.delete(destroy.url(id), {
                                        preserveScroll: true,
                                        onError,
                                    })
                                }
                            />
                        ))}
                    </div>
                ) : (
                    <p className="text-sm font-medium">Belum ada passkey.</p>
                )}
                <PasskeyRegistration onSuccess={() => router.reload()} />
            </div>
        </Panel>
    );
}
