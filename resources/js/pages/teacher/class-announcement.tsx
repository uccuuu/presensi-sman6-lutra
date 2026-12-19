import { Form } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/user/form';
import UserLayout from '@/layouts/user-layout';
import { homeroom } from '@/routes';
import { store } from '@/routes/announcements';

/** Pengumuman wali kelas ke seluruh siswa perwaliannya (PU-21, FR-ANN-02). */
export default function ClassAnnouncement({
    class: schoolClass,
}: {
    class: { id: number; name: string };
}) {
    return (
        <UserLayout
            title="Pengumuman kelas"
            back={homeroom.url()}
            width="narrow"
        >
            <Form
                {...store.form()}
                resetOnSuccess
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
                        <div className="grid gap-2">
                            <Label htmlFor="title">Judul pengumuman</Label>
                            <Input
                                id="title"
                                name="title"
                                maxLength={150}
                                required
                                placeholder="Contoh: Jadwal pengumpulan buku penghubung"
                            />
                            <InputError message={errors.title} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="body">Isi pengumuman</Label>
                            <Textarea
                                id="body"
                                name="body"
                                rows={6}
                                maxLength={5000}
                                required
                                placeholder="Tuliskan informasi yang perlu diketahui siswa kelas perwalian Anda"
                            />
                            <InputError message={errors.body} />
                        </div>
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
        </UserLayout>
    );
}
