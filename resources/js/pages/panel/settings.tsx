import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { prayerWindows, schoolDays } from '@/routes/panel/settings';

type Day = {
    day: number;
    is_active: boolean;
    check_in_at: string;
    check_out_at: string;
};
type Window = {
    type: 'dhuha' | 'dzuhur' | 'jumat' | 'ashar';
    starts_at: string;
    ends_at: string;
};

const DAY_NAMES = [
    '',
    'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
    'Minggu',
];
const PRAYER_NAMES: Record<Window['type'], string> = {
    dhuha: 'Dhuha',
    dzuhur: 'Dzuhur',
    jumat: 'Jumat',
    ashar: 'Ashar',
};

/** Pengaturan hari, jam sekolah, dan waktu sholat (PA-12, FR-DATA-04). */
export default function Settings(props: { days: Day[]; windows: Window[] }) {
    const [days, setDays] = useState(props.days);
    const [windows, setWindows] = useState(props.windows);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    // Periksa di perangkat dulu agar galat tampil tanpa menunggu server.
    const local: Record<string, string> = {};
    days.forEach((day, i) => {
        if (day.is_active && day.check_out_at <= day.check_in_at) {
            local[`days.${i}.check_out_at`] =
                'Jam pulang harus setelah jam masuk';
        }
    });
    windows.forEach((window, i) => {
        if (window.ends_at <= window.starts_at) {
            local[`windows.${i}.ends_at`] =
                'Jam selesai harus setelah jam mulai';
        }
    });
    const shown = { ...errors, ...local };

    const save = () => {
        if (Object.keys(local).length) {
            return;
        }

        setSaving(true);
        // Hari libur tetap dikirim dengan jam yang valid agar lolos pemeriksaan server.
        const payload = days.map((day) =>
            day.check_out_at > day.check_in_at
                ? day
                : { ...day, check_out_at: '23:59' },
        );
        router.put(
            schoolDays.url(),
            { days: payload },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (bag) => {
                    setErrors(bag);
                    setSaving(false);
                },
                onSuccess: () =>
                    router.put(
                        prayerWindows.url(),
                        { windows },
                        {
                            preserveScroll: true,
                            preserveState: true,
                            onError: setErrors,
                            onSuccess: () => setErrors({}),
                            onFinish: () => setSaving(false),
                        },
                    ),
            },
        );
    };

    const setDay = (i: number, changes: Partial<Day>) =>
        setDays((list) =>
            list.map((day, j) => (i === j ? { ...day, ...changes } : day)),
        );
    const setWindow = (i: number, changes: Partial<Window>) =>
        setWindows((list) =>
            list.map((window, j) =>
                i === j ? { ...window, ...changes } : window,
            ),
        );

    return (
        <UserLayout title="Pengaturan" panel>
            <Panel title="Hari dan jam sekolah">
                <ul className="divide-y divide-border">
                    {days.map((day, i) => (
                        <li
                            key={day.day}
                            className="grid grid-cols-2 items-center gap-3 py-3 first:pt-0 last:pb-0 min-[600px]:grid-cols-[6rem_7rem_1fr_1fr]"
                        >
                            <span className="text-label-lg">
                                {DAY_NAMES[day.day]}
                            </span>
                            <label className="flex min-h-12 cursor-pointer items-center gap-2 justify-self-end text-sm font-medium min-[600px]:justify-self-start">
                                <input
                                    type="checkbox"
                                    checked={day.is_active}
                                    onChange={(event) =>
                                        setDay(i, {
                                            is_active: event.target.checked,
                                        })
                                    }
                                    className="size-5 cursor-pointer accent-primary"
                                />
                                {day.is_active ? 'Hari aktif' : 'Libur'}
                            </label>
                            <TimeField
                                label="Masuk"
                                value={day.check_in_at}
                                disabled={!day.is_active}
                                onChange={(check_in_at) =>
                                    setDay(i, { check_in_at })
                                }
                            />
                            <TimeField
                                label="Pulang"
                                value={day.check_out_at}
                                disabled={!day.is_active}
                                error={shown[`days.${i}.check_out_at`]}
                                onChange={(check_out_at) =>
                                    setDay(i, { check_out_at })
                                }
                            />
                        </li>
                    ))}
                </ul>
            </Panel>

            <Panel title="Waktu sholat">
                <p className="-mt-1 mb-3 text-sm font-medium text-muted-foreground">
                    Siswa hanya bisa absen sholat di antara jam mulai dan
                    selesai. Sholat Jumat menggantikan Dzuhur pada hari Jumat.
                </p>
                <div className="grid gap-3 min-[600px]:grid-cols-2">
                    {windows.map((window, i) => (
                        <fieldset
                            key={window.type}
                            className={cn(
                                'rounded-md border bg-background p-3',
                                shown[`windows.${i}.ends_at`]
                                    ? 'border-destructive'
                                    : 'border-border',
                            )}
                        >
                            <legend className="float-left mb-2 text-label-lg">
                                {PRAYER_NAMES[window.type]}
                            </legend>
                            <div className="clear-both grid grid-cols-2 gap-3">
                                <TimeField
                                    label="Mulai"
                                    value={window.starts_at}
                                    onChange={(starts_at) =>
                                        setWindow(i, { starts_at })
                                    }
                                />
                                <TimeField
                                    label="Selesai"
                                    value={window.ends_at}
                                    onChange={(ends_at) =>
                                        setWindow(i, { ends_at })
                                    }
                                />
                            </div>
                            <InputError
                                message={shown[`windows.${i}.ends_at`]}
                                className="mt-2"
                            />
                        </fieldset>
                    ))}
                </div>
            </Panel>

            <Button
                type="button"
                onClick={save}
                disabled={saving || Object.keys(local).length > 0}
                className="self-end"
            >
                {saving ? <Spinner /> : <Icon name="check" />}
                Simpan pengaturan
            </Button>
        </UserLayout>
    );
}

function TimeField({
    label,
    value,
    disabled,
    error,
    onChange,
}: {
    label: string;
    value: string;
    disabled?: boolean;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <label className="grid gap-1">
            <span className="text-label-sm text-muted-foreground">{label}</span>
            <Input
                type="time"
                value={value}
                disabled={disabled}
                aria-invalid={error ? true : undefined}
                onChange={(event) => onChange(event.target.value)}
                className="h-12"
            />
            <InputError message={error} />
        </label>
    );
}
