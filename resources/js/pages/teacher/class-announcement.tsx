import { Form } from '@inertiajs/react';
import { useState } from 'react';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import { ImagePicker } from '@/components/image-picker';
import InputError from '@/components/input-error';
import { SentAnnouncements } from '@/components/sent-announcements';
import type { Sent } from '@/components/sent-announcements';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/user/form';
import UserLayout from '@/layouts/user-layout';
import { homeroom } from '@/routes';
import { store } from '@/routes/announcements';

/** Pengumuman wali kelas ke seluruh siswa perwaliannya (PU-21, FR-ANN-02). */
export default function ClassAnnouncement({
    class: schoolClass,
    sent,
}: {
    class: { id: number; name: string };
    sent: Sent[];
}) {
    const [image, setImage] = useState<File | null>(null);

    return (
        <UserLayout
            title="Pengumuman kelas"
            back={homeroom.url()}
            width="narrow"
        >
            <Form
                {...store.form()}
                resetOnSuccess
                transform={(data) => ({ ...data, image })}
                onSuccess={() => setImage(null)}
                className="flex flex-col gap-4 rounded-lg border border-border bg-card p-4 shadow-card"
            >
                {({ processing, errors }) => (
                    <>
                        <input type="hidden" name="target_type" value="kelas" />
                        <input
                            type="hidden"
                            name="target_id"
                            value={schoolClass.id}
                        />
                        <div className="flex items-center gap-3 rounded-md bg-accent p-3">
                            <Icon name="school" className="text-primary" />
                            <div>
                                <p className="text-label-sm text-muted-foreground">
                                    Penerima
                                </p>
                                <p className="text-label-lg">
                                    Seluruh siswa Kelas {schoolClass.name}
                                </p>
                            </div>
                        </div>
                        <InputError message={errors.target_id} />
                        <Field
                            id="title"
                            label="Judul pengumuman"
                            error={errors.title}
                        >
                            <Input
                                id="title"
                                name="title"
                                maxLength={150}
                                required
                                placeholder="Contoh: Jadwal pengumpulan buku penghubung"
                            />
                        </Field>
                        <Field
                            id="body"
                            label="Isi pengumuman"
                            error={errors.body}
                        >
                            <Textarea
                                id="body"
                                name="body"
                                rows={6}
                                maxLength={5000}
                                required
                                placeholder="Tuliskan informasi yang perlu diketahui siswa kelas perwalian Anda"
                            />
                        </Field>
                        <ImagePicker
                            value={image}
                            onChange={setImage}
                            error={errors.image}
                        />
                        <Button disabled={processing} className="w-full">
                            {processing ? (
                                <Spinner />
                            ) : (
                                <Icon name="campaign" />
                            )}
                            Kirim pengumuman
                        </Button>
                    </>
                )}
            </Form>
            <SentAnnouncements sent={sent} />
        </UserLayout>
    );
}
