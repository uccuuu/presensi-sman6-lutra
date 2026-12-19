import { Form } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Segmented, Textarea } from '@/components/user/form';
import { daily } from '@/routes/corrections';

type Status = 'hadir' | 'terlambat' | 'izin' | 'sakit' | 'alpa';

const OPTIONS: [Status, string][] = [
    ['hadir', 'Hadir'],
    ['terlambat', 'Terlambat'],
    ['izin', 'Izin'],
    ['sakit', 'Sakit'],
    ['alpa', 'Alpa'],
];

/** Ubah status harian satu siswa dengan alasan wajib (PU-12, FR-ATT-10). Server memeriksa hak koreksi. */
export function DailyCorrectionDialog({
    student,
    date,
    onClose,
}: {
    student: { user_id: number; name: string; status: string | null } | null;
    date: string;
    onClose: () => void;
}) {
    const [status, setStatus] = useState<Status>('hadir');

    return (
        <Dialog
            open={student !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogTitle>Ubah status {student?.name}</DialogTitle>
                <DialogDescription>
                    Perubahan tercatat atas nama Anda beserta alasannya.
                </DialogDescription>
                {student && (
                    <Form
                        {...daily.form()}
                        onSuccess={onClose}
                        className="flex flex-col gap-4 text-left"
                    >
                        {({ processing, errors }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="user_id"
                                    value={student.user_id}
                                />
                                <input type="hidden" name="date" value={date} />
                                <fieldset>
                                    <legend className="mb-2 text-label-md">
                                        Ubah status menjadi
                                    </legend>
                                    <Segmented
                                        name="status"
                                        value={status}
                                        options={OPTIONS}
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
                                        <InputError
                                            message={errors.late_minutes}
                                        />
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
                                        placeholder="Contoh: siswa hadir, ponsel bermasalah"
                                    />
                                    <InputError message={errors.reason} />
                                </div>
                                <Button
                                    disabled={processing}
                                    className="w-full"
                                >
                                    {processing && <Spinner />}
                                    Simpan koreksi
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}
