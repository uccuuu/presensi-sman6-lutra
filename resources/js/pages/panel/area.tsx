import { Link, router } from '@inertiajs/react';
import 'leaflet/dist/leaflet.css';
import { useState } from 'react';
import { CircleMarker, MapContainer, Polygon, TileLayer } from 'react-leaflet';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { Chip, EmptyState, Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { center, distanceToEdge } from '@/lib/geo';
import { draw, expansion as saveExpansion } from '@/routes/panel/area';
import type { Area } from '@/types/app';

type Fix = { lat: number; lng: number; accuracy: number };

/**
 * Garis perluasan untuk peta: titik sudut digeser menjauh dari pusat sejauh perluasan.
 * Hanya gambaran; batas sebenarnya dihitung server dengan jarak ke tepi polygon.
 */
function expanded(area: Area, meters: number): [number, number][] {
    const [cLat, cLng] = center(area);
    const perLat = (Math.PI * 6371008.8) / 180;
    const perLng = perLat * Math.cos((cLat * Math.PI) / 180);

    return area.geojson.coordinates[0].map(([lng, lat]) => {
        const dx = (lng - cLng) * perLng;
        const dy = (lat - cLat) * perLat;
        const length = Math.hypot(dx, dy) || 1;

        return [
            lat + ((dy / length) * meters) / perLat,
            lng + ((dx / length) * meters) / perLng,
        ];
    });
}

/** Area absensi sederhana (PA-06, FR-AREA-03, FR-AREA-04, FR-AREA-06). */
export default function AreaPage({
    area,
    maxExpansion,
    step,
}: {
    area: Area | null;
    maxExpansion: number;
    step: number;
}) {
    const [expansion, setExpansion] = useState(area?.expansion_m ?? 0);
    const [fix, setFix] = useState<Fix | null>(null);
    const [locating, setLocating] = useState(false);
    const [locateError, setLocateError] = useState<string | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [password, setPassword] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    if (!area) {
        return (
            <UserLayout title="Area absensi" panel>
                <EmptyState
                    title="Area belum digambar"
                    description="Gambar batas lingkungan sekolah di peta satelit dulu; peta langsung terbuka di lokasi sekolah."
                >
                    <Button asChild>
                        <Link href={draw.url()}>
                            <Icon name="edit" />
                            Gambar area
                        </Link>
                    </Button>
                </EmptyState>
            </UserLayout>
        );
    }

    const changed = expansion !== area.expansion_m;
    const distance = fix
        ? distanceToEdge({ ...area, expansion_m: expansion }, fix.lat, fix.lng)
        : null;
    const inside = distance !== null && distance <= expansion;

    const locate = () => {
        setLocating(true);
        setLocateError(null);
        navigator.geolocation.getCurrentPosition(
            (position) => {
                setFix({
                    lat: position.coords.latitude,
                    lng: position.coords.longitude,
                    accuracy: position.coords.accuracy,
                });
                setLocating(false);
            },
            (error) => {
                setLocateError(
                    error.code === error.PERMISSION_DENIED
                        ? 'Izin lokasi ditolak. Aktifkan lokasi untuk situs ini di pengaturan browser.'
                        : 'Lokasi belum didapat. Coba lagi di tempat terbuka.',
                );
                setLocating(false);
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
        );
    };

    const save = () =>
        router.put(
            saveExpansion.url(),
            { password, expansion_m: expansion },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onError: setErrors,
                onSuccess: () => {
                    setConfirming(false);
                    setPassword('');
                    setErrors({});
                },
            },
        );

    return (
        <UserLayout title="Area absensi" panel>
            <div className="grid items-start gap-4 min-[1100px]:grid-cols-[3fr_2fr]">
                <div className="isolate h-[45svh] min-h-64 overflow-hidden rounded-lg border border-border shadow-card min-[1100px]:h-[32rem]">
                    <MapContainer
                        center={center(area)}
                        zoom={18}
                        className="size-full"
                    >
                        <TileLayer
                            url="https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}"
                            attribution="Citra &copy; Esri"
                            maxZoom={19}
                        />
                        {expansion > 0 && (
                            <Polygon
                                positions={expanded(area, expansion)}
                                pathOptions={{
                                    color: '#FFFFFF',
                                    weight: 2,
                                    dashArray: '6 6',
                                    fillOpacity: 0.1,
                                }}
                            />
                        )}
                        <Polygon
                            positions={area.geojson.coordinates[0].map(
                                ([lng, lat]) => [lat, lng],
                            )}
                            pathOptions={{
                                color: '#1558D4',
                                weight: 3,
                                fillOpacity: 0.2,
                            }}
                        />
                        {fix && (
                            <CircleMarker
                                center={[fix.lat, fix.lng]}
                                radius={8}
                                pathOptions={{
                                    color: '#FFFFFF',
                                    weight: 3,
                                    fillColor: '#F6E00C',
                                    fillOpacity: 1,
                                }}
                            />
                        )}
                    </MapContainer>
                </div>

                <Panel>
                    <h2 className="text-headline-sm">
                        Area absen saat ini: pagar sekolah{' '}
                        {expansion > 0
                            ? `+ ${expansion} meter`
                            : 'tanpa perluasan'}
                    </h2>
                    <p className="mt-1 text-sm font-medium text-muted-foreground">
                        Batas maksimal perluasan {maxExpansion} meter. Garis
                        putus-putus di peta adalah gambaran perluasan.
                    </p>

                    <div className="mt-4 grid grid-cols-2 gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={expansion <= 0}
                            onClick={() => setExpansion(expansion - step)}
                        >
                            Perkecil {step} m
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={expansion >= maxExpansion}
                            onClick={() => setExpansion(expansion + step)}
                        >
                            Perluas {step} m
                        </Button>
                    </div>

                    <Button
                        type="button"
                        variant="outline"
                        className="mt-3 w-full"
                        disabled={locating}
                        onClick={locate}
                    >
                        {locating ? <Spinner /> : <Icon name="my_location" />}
                        Cek lokasi saya
                    </Button>
                    <Button asChild variant="outline" className="mt-3 w-full">
                        <Link href={draw.url()}>
                            <Icon name="edit" />
                            Gambar ulang area
                        </Link>
                    </Button>
                    {fix && distance !== null && (
                        <div className="mt-3 flex flex-wrap items-center gap-2">
                            <Chip
                                tone={inside ? 'hadir' : 'pelanggaran'}
                                icon={inside ? 'location_on' : 'location_off'}
                                label={
                                    inside ? 'Di dalam area' : 'Di luar area'
                                }
                            />
                            <span className="text-sm font-medium text-muted-foreground">
                                {inside
                                    ? `${Math.round(expansion - distance)} m dari batas`
                                    : `${Math.round(distance - expansion)} m di luar batas`}
                                {' · '}akurasi ±{Math.round(fix.accuracy)} m
                            </span>
                        </div>
                    )}
                    <InputError
                        message={locateError ?? undefined}
                        className="mt-2"
                    />

                    {changed && (
                        <Button
                            type="button"
                            variant="ghost"
                            className="mt-3 w-full"
                            onClick={() => setExpansion(area.expansion_m)}
                        >
                            <Icon name="refresh" />
                            Kembalikan ke {area.expansion_m} m (tersimpan)
                        </Button>
                    )}

                    <Button
                        type="button"
                        className="mt-4 w-full"
                        disabled={!changed}
                        onClick={() => setConfirming(true)}
                    >
                        Simpan perubahan
                    </Button>
                </Panel>
            </div>

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent>
                    <DialogTitle>Konfirmasi kata sandi</DialogTitle>
                    <DialogDescription>
                        Perluasan area menjadi {expansion} meter. Perubahan
                        tercatat di riwayat aktivitas dan dikirim ke Super
                        Admin.
                    </DialogDescription>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            save();
                        }}
                        className="flex flex-col gap-4"
                    >
                        <Field
                            id="password"
                            label="Kata sandi Anda"
                            error={errors.password ?? errors.expansion_m}
                        >
                            <PasswordInput
                                id="password"
                                value={password}
                                onChange={(event) =>
                                    setPassword(event.target.value)
                                }
                                autoComplete="current-password"
                                required
                            />
                        </Field>
                        <Button disabled={saving || !password}>
                            {saving && <Spinner />}
                            Simpan area
                        </Button>
                    </form>
                </DialogContent>
            </Dialog>
        </UserLayout>
    );
}
