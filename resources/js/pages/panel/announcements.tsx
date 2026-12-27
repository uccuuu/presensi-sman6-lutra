import { Form } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import { ImagePicker } from '@/components/image-picker';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Segmented, Select, Textarea } from '@/components/user/form';
import { EmptyState, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { store } from '@/routes/announcements';

type Target = { id: number; name: string; count: number };
type TargetType = 'semua' | 'jenjang' | 'kelas' | 'kegiatan';
type Sent = {
    id: number;
    title: string;
    image: string | null;
    target: string;
    date: string | null;
};

const TYPE_LABELS: Record<TargetType, string> = {
    semua: 'Semua',
    jenjang: 'Jenjang',
    kelas: 'Kelas',
    kegiatan: 'Kelas kegiatan',
};

/** Buat pengumuman (PA-02, FR-ANN-01). */
export default function Announcements({
    schoolWide,
    everyone,
    grades,
    classes,
    activities,
    sent,
}: {
    schoolWide: boolean;
    everyone: number;
    grades: Target[];
    classes: Target[];
    activities: Target[];
    sent: Sent[];
}) {
    const types: TargetType[] = schoolWide
        ? ['semua', 'jenjang', 'kelas', 'kegiatan']
        : ['kegiatan'];
    const [type, setType] = useState<TargetType>(types[0]);
    const lists: Record<TargetType, Target[]> = {
        semua: [],
        jenjang: grades,
        kelas: classes,
        kegiatan: activities,
    };
    const options = lists[type];
    const [targetId, setTargetId] = useState<number | null>(null);
    const chosen = options.find((item) => item.id === targetId) ?? options[0];
    const [title, setTitle] = useState('');
    const [body, setBody] = useState('');
    const [image, setImage] = useState<File | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const count = type === 'semua' ? everyone : (chosen?.count ?? 0);
    const reset = () => {
        setTitle('');
        setBody('');
        setImage(null);
    };

    if (!schoolWide && activities.length === 0) {
        return (
            <UserLayout title="Buat pengumuman" panel>
                <EmptyState
                    title="Belum ada kelas kegiatan"
                    description="Pengumuman bisa dikirim setelah admin menetapkan Anda sebagai pembina sebuah kelas kegiatan."
                />
            </UserLayout>
        );
    }

    return (
        <UserLayout title="Buat pengumuman" panel>
            <div className="flex flex-col gap-6">
                {!schoolWide && (
                    <p className="flex items-start gap-2 text-sm font-medium text-muted-foreground">
                        <Icon name="groups" className="text-xl text-primary" />
                        Sebagai pembina, Anda hanya dapat mengirim ke anggota
                        kelas kegiatan Anda.
                    </p>
                )}

                <div className="grid items-start gap-6 min-[1100px]:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <Panel>
                        <Form
                            {...store.form()}
                            onSuccess={reset}
                            transform={(data) => ({ ...data, image })}
                            className="flex flex-col gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    {types.length > 1 && (
                                        <fieldset className="grid gap-2">
                                            <legend className="mb-2 text-label-md">
                                                Ditujukan untuk
                                            </legend>
                                            <Segmented
                                                name="target_type"
                                                value={type}
                                                columns={4}
                                                options={types.map((item) => [
                                                    item,
                                                    TYPE_LABELS[item],
                                                ])}
                                                onChange={(value) => {
                                                    setType(value);
                                                    setTargetId(null);
                                                }}
                                            />
                                        </fieldset>
                                    )}
                                    {types.length === 1 && (
                                        <input
                                            type="hidden"
                                            name="target_type"
                                            value={type}
                                        />
                                    )}

                                    {type !== 'semua' && (
                                        <Field
                                            id="target_id"
                                            label={TYPE_LABELS[type]}
                                            error={errors.target_id}
                                        >
                                            {options.length > 0 ? (
                                                <Select
                                                    id="target_id"
                                                    name="target_id"
                                                    value={chosen?.id ?? ''}
                                                    onChange={(event) =>
                                                        setTargetId(
                                                            Number(
                                                                event.target
                                                                    .value,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    {options.map((item) => (
                                                        <option
                                                            key={item.id}
                                                            value={item.id}
                                                        >
                                                            {item.name}
                                                        </option>
                                                    ))}
                                                </Select>
                                            ) : (
                                                <p className="text-sm font-medium text-muted-foreground">
                                                    Belum ada{' '}
                                                    {TYPE_LABELS[
                                                        type
                                                    ].toLowerCase()}{' '}
                                                    pada tahun ajaran aktif.
                                                </p>
                                            )}
                                        </Field>
                                    )}

                                    <div className="grid gap-2">
                                        <div className="flex justify-between gap-2">
                                            <Label htmlFor="title">Judul</Label>
                                            <span className="text-sm font-medium text-muted-foreground">
                                                {title.length}/150
                                            </span>
                                        </div>
                                        <Input
                                            id="title"
                                            name="title"
                                            maxLength={150}
                                            required
                                            value={title}
                                            onChange={(event) =>
                                                setTitle(event.target.value)
                                            }
                                            placeholder="Tulis judul pengumuman"
                                        />
                                        <InputError message={errors.title} />
                                    </div>

                                    <div className="grid gap-2">
                                        <div className="flex justify-between gap-2">
                                            <Label htmlFor="body">
                                                Isi pengumuman
                                            </Label>
                                            <span className="text-sm font-medium text-muted-foreground">
                                                {body.length}/5000
                                            </span>
                                        </div>
                                        <Textarea
                                            id="body"
                                            name="body"
                                            rows={7}
                                            maxLength={5000}
                                            required
                                            value={body}
                                            onChange={(event) =>
                                                setBody(event.target.value)
                                            }
                                            placeholder="Tulis isi pengumuman secara jelas untuk penerimanya"
                                        />
                                        <InputError message={errors.body} />
                                    </div>

                                    <ImagePicker
                                        value={image}
                                        onChange={(file) => {
                                            if (preview) {
                                                URL.revokeObjectURL(preview);
                                            }
                                            setImage(file);
                                            setPreview(
                                                file
                                                    ? URL.createObjectURL(file)
                                                    : null,
                                            );
                                        }}
                                        error={errors.image}
                                    />

                                    <p className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                                        <Icon
                                            name="groups"
                                            className="text-xl text-primary"
                                        />
                                        Akan dikirim ke {count} orang lewat
                                        notifikasi
                                    </p>

                                    <div className="flex flex-col gap-2 min-[600px]:flex-row">
                                        <Button
                                            disabled={
                                                processing ||
                                                (type !== 'semua' && !chosen)
                                            }
                                        >
                                            {processing ? (
                                                <Spinner />
                                            ) : (
                                                <Icon name="campaign" />
                                            )}
                                            Kirim pengumuman
                                        </Button>
                                        <Button
                                            type="reset"
                                            variant="outline"
                                            onClick={reset}
                                        >
                                            Batal
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </Panel>

                    <Panel title="Pratinjau">
                        <p className="-mt-2 mb-3 text-sm font-medium text-muted-foreground">
                            Tampilan di Beranda HP penerima
                        </p>
                        <div className="flex items-start gap-3 rounded-lg border border-yellow bg-yellow-container p-4">
                            <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-yellow text-navy">
                                <Icon name="campaign" />
                            </span>
                            <div className="min-w-0">
                                <p className="text-label-lg break-words">
                                    {title || 'Judul pengumuman'}
                                </p>
                                <p className="line-clamp-2 text-sm font-medium break-words text-muted-foreground">
                                    {body ||
                                        'Isi pengumuman akan muncul di sini dalam dua baris.'}
                                </p>
                                {image && preview && (
                                    <img
                                        src={preview}
                                        alt=""
                                        className="mt-2 max-h-40 w-auto max-w-full rounded-md object-contain"
                                    />
                                )}
                            </div>
                        </div>
                    </Panel>
                </div>

                <section className="flex flex-col gap-3">
                    <h2 className="text-headline-sm">Pengumuman terkirim</h2>
                    {sent.length === 0 ? (
                        <p className="text-sm font-medium text-muted-foreground">
                            Belum ada pengumuman yang Anda kirim.
                        </p>
                    ) : (
                        <ul className="grid gap-3 min-[840px]:grid-cols-2 min-[1100px]:grid-cols-3">
                            {sent.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
                                >
                                    <p className="flex items-start gap-2 text-label-lg break-words">
                                        {item.image && (
                                            <Icon
                                                name="photo_camera"
                                                className="text-xl text-primary"
                                                aria-label="Dengan gambar"
                                            />
                                        )}
                                        {item.title}
                                    </p>
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="truncate rounded-sm bg-accent px-2 py-1 text-label-sm text-primary">
                                            {item.target}
                                        </span>
                                        {item.date && (
                                            <span className="shrink-0 text-sm font-medium text-muted-foreground">
                                                {format(
                                                    parseISO(item.date),
                                                    'd MMM yyyy',
                                                    { locale: id },
                                                )}
                                            </span>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </UserLayout>
    );
}
