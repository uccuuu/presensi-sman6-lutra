import { Form, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { SignatureSettings } from '@/components/panel/signature-settings';
import { QrSettings } from '@/components/panel/qr-settings';
import { DeleteButton } from '@/components/panel/ui';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/user/form';
import { Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import {
    card as cardRoute,
    prayerWindows,
    schoolDays,
} from '@/routes/panel/settings';
import type { PrayerType, SignatureBlock } from '@/types/app';

type Day = {
    day: number;
    is_active: boolean;
    check_in_at: string;
    check_out_at: string;
};
type CardProps = {
    vision: string;
    missions: string[];
    principal: string;
    principal_nip: string;
    card_date: string;
};
type Window = {
    type: PrayerType;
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
const PRAYER_NAMES: Record<PrayerType, string> = {
    dzuhur: 'Dzuhur',
    jumat: 'Jumat',
    ashar: 'Ashar',
};

/** Pengaturan hari, jam sekolah, toleransi terlambat, waktu sholat, dan isi kartu pelajar (PA-12, FR-DATA-04). */
export default function Settings(props: {
    days: Day[];
    windows: Window[];
    lateTolerance: number | null;
    card: CardProps;
    signatureBlock: SignatureBlock;
    qrCode: string | null;
}) {
    const [days, setDays] = useState(props.days);
    const [tolerance, setTolerance] = useState(
        props.lateTolerance === null ? '' : String(props.lateTolerance),
    );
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
            {
                days: payload,
                late_tolerance_minutes: tolerance === '' ? null : tolerance,
            },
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
                <div className="mt-4 grid gap-2 border-t border-border pt-4 min-[600px]:grid-cols-[1fr_14rem] min-[600px]:items-center">
                    <div>
                        <label
                            htmlFor="late_tolerance_minutes"
                            className="text-label-lg"
                        >
                            Toleransi terlambat
                        </label>
                        <p
                            id="tolerance-note"
                            className="text-sm font-medium text-muted-foreground"
                        >
                            {tolerance === ''
                                ? 'Kosong: absen masuk dibuka sampai jam pulang.'
                                : `Absen masuk ditutup ${tolerance} menit setelah jam masuk. Yang datang dalam rentang ini tercatat terlambat.`}
                        </p>
                    </div>
                    <div className="relative">
                        <Input
                            id="late_tolerance_minutes"
                            type="number"
                            inputMode="numeric"
                            min={0}
                            max={240}
                            placeholder="Tidak dibatasi"
                            value={tolerance}
                            aria-describedby="tolerance-note"
                            aria-invalid={
                                shown.late_tolerance_minutes ? true : undefined
                            }
                            onChange={(event) =>
                                setTolerance(event.target.value)
                            }
                            className="h-12 pr-16"
                        />
                        <span className="pointer-events-none absolute inset-y-0 right-4 flex items-center text-sm font-medium text-muted-foreground">
                            menit
                        </span>
                    </div>
                    <InputError
                        message={shown.late_tolerance_minutes}
                        className="min-[600px]:col-span-2"
                    />
                </div>
            </Panel>

            <Panel title="Waktu sholat">
                <p className="-mt-1 mb-3 text-sm font-medium text-muted-foreground">
                    Siswa hanya bisa absen sholat di antara jam mulai dan
                    selesai. Sholat Jumat menggantikan Dzuhur pada hari Jumat.
                </p>
                <div className="grid gap-3 min-[600px]:grid-cols-2 min-[1000px]:grid-cols-3">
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
                Simpan jam sekolah dan sholat
            </Button>

            <QrSettings
                code={props.qrCode}
                school={usePage().props.school.name}
            />
            <CardSettings card={props.card} />
            <SignatureSettings block={props.signatureBlock} />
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

/** Isi kartu pelajar siswa: tanda tangan kepala sekolah di depan, visi dan misi di belakang. */
function CardSettings({ card }: { card: CardProps }) {
    const [missions, setMissions] = useState(card.missions);

    return (
        <Panel title="Kartu pelajar">
            <p className="-mt-1 mb-4 text-sm font-medium text-muted-foreground">
                Tampil di kartu pelajar pada Beranda siswa. Bagian yang kosong
                tercetak sebagai titik-titik.
            </p>
            <Form
                {...cardRoute.form()}
                options={{ preserveScroll: true }}
                transform={(data) => ({ ...data, missions })}
                className="flex flex-col gap-4"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-4 min-[840px]:grid-cols-3">
                            <Field
                                id="principal"
                                label="Nama kepala sekolah"
                                error={errors.principal}
                            >
                                <Input
                                    id="principal"
                                    name="principal"
                                    defaultValue={card.principal}
                                    maxLength={150}
                                    placeholder="Contoh: Drs. Muhammad Arif, M.Pd."
                                />
                            </Field>
                            <Field
                                id="principal_nip"
                                label="NIP kepala sekolah"
                                error={errors.principal_nip}
                            >
                                <Input
                                    id="principal_nip"
                                    name="principal_nip"
                                    defaultValue={card.principal_nip}
                                    inputMode="numeric"
                                    maxLength={30}
                                    placeholder="Contoh: 196805121994031007"
                                />
                            </Field>
                            <Field
                                id="card_date"
                                label="Tanggal terbit kartu"
                                error={errors.card_date}
                            >
                                <Input
                                    id="card_date"
                                    name="card_date"
                                    type="date"
                                    defaultValue={card.card_date}
                                />
                            </Field>
                        </div>
                        <Field id="vision" label="Visi" error={errors.vision}>
                            <Textarea
                                id="vision"
                                name="vision"
                                rows={3}
                                maxLength={500}
                                defaultValue={card.vision}
                                placeholder="Tulis visi sekolah persis seperti dokumen resmi"
                            />
                        </Field>
                        <fieldset className="flex flex-col gap-2">
                            <legend className="mb-2 text-sm leading-none font-medium">
                                Misi
                            </legend>
                            {missions.map((mission, i) => (
                                <div key={i} className="flex items-start gap-2">
                                    <span className="mt-3 w-6 shrink-0 text-label-md text-muted-foreground tabular-nums">
                                        {i + 1}.
                                    </span>
                                    <div className="flex-1">
                                        <Textarea
                                            aria-label={`Misi ${i + 1}`}
                                            rows={2}
                                            maxLength={300}
                                            value={mission}
                                            aria-invalid={
                                                errors[`missions.${i}`]
                                                    ? true
                                                    : undefined
                                            }
                                            onChange={(event) =>
                                                setMissions((list) =>
                                                    list.map((item, j) =>
                                                        i === j
                                                            ? event.target.value
                                                            : item,
                                                    ),
                                                )
                                            }
                                        />
                                        <InputError
                                            message={errors[`missions.${i}`]}
                                        />
                                    </div>
                                    {missions.length > 1 && (
                                        <DeleteButton
                                            label={`Hapus misi ${i + 1}`}
                                            onClick={() =>
                                                setMissions((list) =>
                                                    list.filter(
                                                        (_, j) => j !== i,
                                                    ),
                                                )
                                            }
                                        />
                                    )}
                                </div>
                            ))}
                            <InputError message={errors.missions} />
                            {missions.length < 10 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="self-start max-[599px]:w-full"
                                    onClick={() =>
                                        setMissions((list) => [...list, ''])
                                    }
                                >
                                    <Icon name="add" />
                                    Tambah misi
                                </Button>
                            )}
                        </fieldset>
                        <Button
                            disabled={processing}
                            className="self-end max-[599px]:w-full"
                        >
                            {processing ? <Spinner /> : <Icon name="check" />}
                            Simpan isi kartu
                        </Button>
                    </>
                )}
            </Form>
        </Panel>
    );
}
