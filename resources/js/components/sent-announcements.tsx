import { Form, router } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import { id } from 'date-fns/locale';
import { useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import { ImagePicker } from '@/components/image-picker';
import {
    ConfirmDialog,
    DeleteButton,
    EditButton,
    FormActions,
} from '@/components/panel/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/user/form';
import { Sender } from '@/components/user/ui';
import { destroy, update } from '@/routes/announcements';

export type Sent = {
    id: number;
    title: string;
    body: string;
    image: string | null;
    target: string;
    date: string | null;
    /** Terisi untuk admin dan kepala sekolah, yang melihat kiriman semua orang. */
    sender: { name: string; role: string } | null;
    editable: boolean;
};

/** Pengumuman terakhir kiriman pengguna; yang keliru bisa diubah atau dihapus, dan penerima melihat perubahannya. */
export function SentAnnouncements({ sent }: { sent: Sent[] }) {
    const [editing, setEditing] = useState<Sent | null>(null);
    const [removing, setRemoving] = useState<Sent | null>(null);

    return (
        <section className="@container flex flex-col gap-3">
            <h2 className="text-headline-sm">Pengumuman terkirim</h2>
            {sent.length === 0 ? (
                <p className="text-sm font-medium text-muted-foreground">
                    Belum ada pengumuman terkirim.
                </p>
            ) : (
                <ul className="grid gap-3 @xl:grid-cols-2 @4xl:grid-cols-3">
                    {sent.map((item) => (
                        <li
                            key={item.id}
                            className="flex flex-col justify-between gap-2 rounded-lg border border-border bg-card p-4 shadow-card"
                        >
                            <p className="flex items-start gap-2 text-label-lg">
                                {item.image && (
                                    <Icon
                                        name="photo_camera"
                                        className="text-xl text-primary"
                                        aria-label="Dengan gambar"
                                    />
                                )}
                                <span className="min-w-0 break-words">
                                    {item.title}
                                </span>
                            </p>
                            {item.sender && (
                                <p className="text-sm font-medium text-muted-foreground">
                                    <Sender sender={item.sender} />
                                </p>
                            )}
                            <div className="-mr-2 -mb-2 flex min-h-12 items-center gap-2">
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
                                {item.editable && (
                                    <span className="ml-auto flex">
                                        <EditButton
                                            label={`Ubah pengumuman ${item.title}`}
                                            onClick={() => setEditing(item)}
                                        />
                                        <DeleteButton
                                            label={`Hapus pengumuman ${item.title}`}
                                            onClick={() => setRemoving(item)}
                                        />
                                    </span>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent>
                    <DialogTitle>Ubah pengumuman</DialogTitle>
                    <DialogDescription>
                        Penerima melihat isi yang baru tanpa notifikasi ulang.
                        Bila salah penerima, hapus lalu kirim lagi.
                    </DialogDescription>
                    {editing && (
                        <EditForm
                            item={editing}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
            <ConfirmDialog
                open={removing !== null}
                title="Hapus pengumuman?"
                description={`"${removing?.title ?? ''}" dihapus dari halaman Pengumuman dan Notifikasi semua penerima.`}
                confirm="Hapus"
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() =>
                    removing &&
                    router.delete(destroy.url(removing.id), {
                        preserveScroll: true,
                        onFinish: () => setRemoving(null),
                    })
                }
            />
        </section>
    );
}

function EditForm({ item, onDone }: { item: Sent; onDone: () => void }) {
    const [image, setImage] = useState<File | null>(null);
    const [current, setCurrent] = useState(item.image);

    return (
        <Form
            {...update.form(item.id)}
            options={{ preserveScroll: true }}
            transform={(data) => ({
                ...data,
                image,
                remove_image: current === null,
            })}
            onSuccess={onDone}
            className="flex flex-col gap-4 text-left"
        >
            {({ processing, errors }) => (
                <>
                    <Field id="edit_title" label="Judul" error={errors.title}>
                        <Input
                            id="edit_title"
                            name="title"
                            maxLength={150}
                            required
                            defaultValue={item.title}
                        />
                    </Field>
                    <Field
                        id="edit_body"
                        label="Isi pengumuman"
                        error={errors.body}
                    >
                        <Textarea
                            id="edit_body"
                            name="body"
                            rows={6}
                            maxLength={5000}
                            required
                            defaultValue={item.body}
                        />
                    </Field>
                    <ImagePicker
                        value={image}
                        current={current}
                        onChange={(file) => {
                            setImage(file);
                            setCurrent(null);
                        }}
                        error={errors.image}
                    />
                    <FormActions processing={processing} onCancel={onDone} />
                </>
            )}
        </Form>
    );
}
