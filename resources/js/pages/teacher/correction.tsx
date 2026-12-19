import { Form } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Segmented, Select, Textarea } from '@/components/user/form';
import UserLayout from '@/layouts/user-layout';
import { homeroom } from '@/routes';
import { daily, prayer } from '@/routes/corrections';

type Student = {
    user_id: number;
    student_id: number;
    name: string;
    gender: 'L' | 'P';
};
type Kind = 'harian' | 'dhuha' | 'dzuhur' | 'jumat' | 'ashar';

const KINDS: [Kind, string][] = [
    ['harian', 'Status harian'],
    ['dhuha', 'Sholat Dhuha'],
    ['dzuhur', 'Sholat Dzuhur'],
    ['jumat', 'Sholat Jumat'],
    ['ashar', 'Sholat Ashar'],
];

/** Koreksi status harian atau presensi sholat siswa perwalian, alasan wajib (PU-20). */
export default function Correction({
    students,
    today,
    prefill,
}: {
    students: Student[];
    today: string;
    prefill: {
        user_id: number | null;
        date: string | null;
        kind: string | null;
    };
}) {
    const [userId, setUserId] = useState<number | ''>(prefill.user_id ?? '');
    const [kind, setKind] = useState<Kind>(
        KINDS.some(([k]) => k === prefill.kind)
            ? (prefill.kind as Kind)
            : 'harian',
    );
    const student = students.find((s) => s.user_id === userId);
    const options: [string, string][] =
        kind === 'harian'
            ? [
                  ['hadir', 'Hadir'],
                  ['terlambat', 'Terlambat'],
                  ['izin', 'Izin'],
                  ['sakit', 'Sakit'],
                  ['alpa', 'Alpa'],
              ]
            : [
                  ['hadir', 'Hadir'],
                  ...(student?.gender === 'P'
                      ? ([['berhalangan', 'Berhalangan']] as [string, string][])
                      : []),
                  ['tidak_sholat', 'Tidak sholat'],
              ];
    const [status, setStatus] = useState('hadir');
    const action = kind === 'harian' ? daily.form() : prayer.form();

    return (
        <UserLayout
            title="Koreksi presensi"
            back={homeroom.url()}
            width="narrow"
        >
            <Form
                {...action}
                key={kind}
                resetOnSuccess={['reason']}
                className="flex flex-col gap-4 rounded-lg border border-border bg-card p-4 shadow-card"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="student">Siswa</Label>
                            <Select
                                id="student"
                                value={userId}
                                onChange={(e) =>
                                    setUserId(Number(e.target.value) || '')
                                }
                                required
                            >
                                <option value="" disabled>
                                    Pilih siswa
                                </option>
                                {students.map((s) => (
                                    <option key={s.user_id} value={s.user_id}>
                                        {s.name}
                                    </option>
                                ))}
                            </Select>
                            {kind === 'harian' ? (
                                <input
                                    type="hidden"
                                    name="user_id"
                                    value={student?.user_id ?? ''}
                                />
                            ) : (
                                <input
                                    type="hidden"
                                    name="student_id"
                                    value={student?.student_id ?? ''}
                                />
                            )}
                            <InputError
                                message={errors.user_id ?? errors.student_id}
                            />
                        </div>

                        <div className="grid grid-cols-1 gap-3 min-[400px]:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="date">Tanggal</Label>
                                <Input
                                    id="date"
                                    name="date"
                                    type="date"
                                    max={today}
                                    defaultValue={prefill.date ?? today}
                                    required
                                />
                                <InputError message={errors.date} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="kind">Jenis presensi</Label>
                                <Select
                                    id="kind"
                                    value={kind}
                                    onChange={(e) => {
                                        setKind(e.target.value as Kind);
                                        setStatus('hadir');
                                    }}
                                >
                                    {KINDS.map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ))}
                                </Select>
                                {kind !== 'harian' && (
                                    <input
                                        type="hidden"
                                        name="type"
                                        value={kind}
                                    />
                                )}
                            </div>
                        </div>

                        <fieldset>
                            <legend className="mb-2 text-label-md">
                                Ubah status menjadi
                            </legend>
                            <Segmented
                                name="status"
                                value={status}
                                options={options}
                                onChange={setStatus}
                            />
                            <InputError
                                message={errors.status}
                                className="mt-2"
                            />
                        </fieldset>

                        {status === 'terlambat' && (
                            <div className="grid gap-2">
                                <Label htmlFor="late_minutes">
                                    Terlambat (menit)
                                </Label>
                                <Input
                                    id="late_minutes"
                                    name="late_minutes"
                                    type="number"
                                    min={1}
                                    max={600}
                                    required
                                />
                                <InputError message={errors.late_minutes} />
                            </div>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor="reason">
                                Alasan koreksi (wajib)
                            </Label>
                            <Textarea
                                id="reason"
                                name="reason"
                                rows={3}
                                maxLength={500}
                                required
                                placeholder="Contoh: ponsel siswa bermasalah saat berada di gerbang sekolah"
                            />
                            <InputError message={errors.reason} />
                        </div>

                        <Button
                            disabled={processing || !student}
                            className="w-full"
                        >
                            {processing && <Spinner />}
                            Simpan koreksi
                        </Button>
                    </>
                )}
            </Form>
        </UserLayout>
    );
}
