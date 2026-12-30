import { router, usePage } from '@inertiajs/react';
import L from 'leaflet';
import type { LeafletMouseEvent, Map as LeafletMap } from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useState } from 'react';
import {
    MapContainer,
    Marker,
    Polygon,
    Polyline,
    TileLayer,
    useMapEvents,
    ZoomControl,
} from 'react-leaflet';
import { Field } from '@/components/field';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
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
import { Panel } from '@/components/user/ui';
import UserLayout from '@/layouts/user-layout';
import { cn } from '@/lib/utils';
import { base as saveBase, index as areaIndex } from '@/routes/panel/area';
import type { Area } from '@/types/app';

type Point = [number, number]; // [lat, lng]

// Belum ada area: peta langsung di sekolah (Jl. Poros Beton Km 2, Amassangan, Malangke Barat; koordinat Dapodik).
const SCHOOL: Point = [-2.8104, 120.3553];

const vertex = L.divIcon({
    className: '',
    html: '<span style="display:block;width:16px;height:16px;border-radius:9999px;background:#fff;border:3px solid #1558D4;box-shadow:0 1px 3px rgba(0,0,0,.4)"></span>',
    iconSize: [16, 16],
    iconAnchor: [8, 8],
});

/** Luas perkiraan (m²) dengan rumus shoelace pada proyeksi datar lokal. */
function squareMeters(points: Point[]): number {
    if (points.length < 3) {
        return 0;
    }
    const lat0 = points.reduce((sum, [lat]) => sum + lat, 0) / points.length;
    const perLat = (Math.PI * 6371008.8) / 180;
    const perLng = perLat * Math.cos((lat0 * Math.PI) / 180);
    const xy = points.map(([lat, lng]) => [lng * perLng, lat * perLat]);
    let sum = 0;
    xy.forEach(([x1, y1], i) => {
        const [x2, y2] = xy[(i + 1) % xy.length];
        sum += x1 * y2 - x2 * y1;
    });

    return Math.abs(sum) / 2;
}

const fromArea = (area: Area | null): Point[] =>
    area
        ? area.geojson.coordinates[0]
              .slice(0, -1) // titik terakhir = titik pertama (polygon tertutup)
              .map(([lng, lat]) => [lat, lng])
        : [];

function ClickToAdd({
    enabled,
    onAdd,
}: {
    enabled: boolean;
    onAdd: (point: Point) => void;
}) {
    useMapEvents({
        click: (event: LeafletMouseEvent) =>
            enabled && onAdd([event.latlng.lat, event.latlng.lng]),
    });

    return null;
}

/** Penggambaran area absensi oleh Super Admin atau Kepala Sekolah (PA-17, FR-AREA-01, FR-AREA-02). */
export default function AreaDraw({ area }: { area: Area | null }) {
    // Kepala sekolah datang dari halaman Area absensi (perluasan); Super Admin langsung ke halaman ini.
    const isPrincipal = usePage().props.auth.roles.includes('kepala_sekolah');
    const saved = fromArea(area);
    const [points, setPoints] = useState<Point[]>(saved);
    const [drawing, setDrawing] = useState(area === null);
    const [accuracy, setAccuracy] = useState(area?.accuracy_limit_m ?? 30);
    const [map, setMap] = useState<LeafletMap | null>(null);
    const [locating, setLocating] = useState(false);
    const [locateError, setLocateError] = useState<string | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [password, setPassword] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const changed =
        JSON.stringify(points) !== JSON.stringify(saved) ||
        accuracy !== (area?.accuracy_limit_m ?? 30);
    const validAccuracy =
        Number.isInteger(accuracy) && accuracy >= 5 && accuracy <= 200;
    const canSave = points.length >= 3 && validAccuracy && changed;

    const locate = () => {
        setLocating(true);
        setLocateError(null);
        navigator.geolocation.getCurrentPosition(
            (position) => {
                map?.flyTo(
                    [position.coords.latitude, position.coords.longitude],
                    18,
                );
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

    const reset = () => {
        setPoints(saved);
        setAccuracy(area?.accuracy_limit_m ?? 30);
        setDrawing(area === null);
    };

    const save = () =>
        router.put(
            saveBase.url(),
            {
                password,
                accuracy_limit_m: accuracy,
                geojson: {
                    type: 'Polygon',
                    coordinates: [
                        [...points, points[0]].map(([lat, lng]) => [lng, lat]),
                    ],
                },
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onError: setErrors,
                onSuccess: () => {
                    setConfirming(false);
                    setPassword('');
                    setErrors({});
                    setDrawing(false);
                },
            },
        );

    const tools: [IconName, string, () => void, boolean, boolean][] = [
        [
            'draw',
            drawing ? 'Selesai menaruh titik' : 'Taruh titik sudut',
            () => setDrawing(!drawing),
            false,
            drawing,
        ],
        [
            'undo',
            'Hapus titik terakhir',
            () => setPoints(points.slice(0, -1)),
            points.length === 0,
            false,
        ],
        ['my_location', 'Lokasi saya', locate, locating, false],
    ];

    return (
        <UserLayout
            title="Area absensi"
            panel
            back={isPrincipal ? areaIndex.url() : undefined}
        >
            <p className="-mt-2 text-sm font-medium text-muted-foreground">
                Tentukan batas wilayah presensi SMA Negeri 6 Luwu Utara pada
                peta satelit.
            </p>

            <div className="grid items-start gap-4 min-[1100px]:grid-cols-[3fr_2fr]">
                <div className="flex flex-col gap-2">
                    <div className="relative isolate h-[50svh] min-h-72 overflow-hidden rounded-lg border border-border shadow-card min-[1100px]:h-[34rem]">
                        <MapContainer
                            ref={setMap}
                            {...(saved.length
                                ? {
                                      bounds: L.latLngBounds(saved).pad(0.4),
                                      maxZoom: 19,
                                  }
                                : { center: SCHOOL, zoom: 18, maxZoom: 19 })}
                            zoomControl={false}
                            className={cn(
                                'size-full',
                                drawing && 'cursor-crosshair',
                            )}
                        >
                            <TileLayer
                                url="https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}"
                                attribution="Esri World Imagery"
                                maxZoom={19}
                            />
                            <ZoomControl position="bottomright" />
                            <ClickToAdd
                                enabled={drawing}
                                onAdd={(point) => setPoints([...points, point])}
                            />
                            {points.length >= 3 ? (
                                <Polygon
                                    positions={points}
                                    pathOptions={{
                                        color: '#1558D4',
                                        weight: 3,
                                        fillOpacity: 0.2,
                                    }}
                                />
                            ) : (
                                points.length === 2 && (
                                    <Polyline
                                        positions={points}
                                        pathOptions={{
                                            color: '#1558D4',
                                            weight: 3,
                                        }}
                                    />
                                )
                            )}
                            {points.map((point, i) => (
                                <Marker
                                    key={i}
                                    position={point}
                                    icon={vertex}
                                    draggable
                                    eventHandlers={{
                                        dragend: (event) => {
                                            const { lat, lng } = (
                                                event.target as L.Marker
                                            ).getLatLng();
                                            setPoints(
                                                points.map((item, j) =>
                                                    j === i ? [lat, lng] : item,
                                                ),
                                            );
                                        },
                                    }}
                                />
                            ))}
                        </MapContainer>

                        <div className="absolute top-3 left-3 z-[1000] flex flex-col overflow-hidden rounded-md border border-border bg-card shadow-card">
                            {tools.map(
                                ([icon, label, onClick, disabled, active]) => (
                                    <button
                                        key={icon}
                                        type="button"
                                        aria-label={label}
                                        title={label}
                                        aria-pressed={
                                            icon === 'draw' ? active : undefined
                                        }
                                        disabled={disabled}
                                        onClick={onClick}
                                        className={cn(
                                            'inline-flex size-12 cursor-pointer items-center justify-center border-b border-border text-primary last:border-b-0 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset disabled:cursor-not-allowed disabled:opacity-40',
                                            active &&
                                                'bg-primary text-primary-foreground hover:bg-primary',
                                        )}
                                    >
                                        {icon === 'my_location' && locating ? (
                                            <Spinner />
                                        ) : (
                                            <Icon name={icon} />
                                        )}
                                    </button>
                                ),
                            )}
                        </div>

                        {drawing && (
                            <p className="absolute right-3 bottom-7 left-3 z-[1000] mr-12 flex items-center gap-2 rounded-md bg-card px-3 py-2 text-sm font-medium shadow-card">
                                <Icon
                                    name="draw"
                                    className="text-xl text-primary"
                                />
                                Klik di peta untuk menaruh titik sudut area.
                                Minimal 3 titik.
                            </p>
                        )}
                    </div>
                    <InputError message={locateError ?? undefined} />
                </div>

                <div className="flex flex-col gap-4">
                    <Panel title="Pengaturan area">
                        <div className="grid grid-cols-2 gap-3">
                            <div className="rounded-md bg-accent p-3">
                                <p className="text-sm font-medium text-muted-foreground">
                                    Jumlah titik
                                </p>
                                <p className="text-label-lg tabular-nums">
                                    {points.length} titik
                                </p>
                            </div>
                            <div className="rounded-md bg-accent p-3">
                                <p className="text-sm font-medium text-muted-foreground">
                                    Luas perkiraan
                                </p>
                                <p className="text-label-lg tabular-nums">
                                    {points.length >= 3
                                        ? `± ${Math.round(squareMeters(points) / 100) * 100} m²`.replace(
                                              /\B(?=(\d{3})+(?!\d))/g,
                                              '.',
                                          )
                                        : '-'}
                                </p>
                            </div>
                        </div>

                        <div className="mt-4 grid gap-2">
                            <Label htmlFor="accuracy">Batas akurasi GPS</Label>
                            <div className="relative">
                                <Input
                                    id="accuracy"
                                    type="number"
                                    inputMode="numeric"
                                    min={5}
                                    max={200}
                                    value={
                                        Number.isNaN(accuracy) ? '' : accuracy
                                    }
                                    onChange={(event) =>
                                        setAccuracy(event.target.valueAsNumber)
                                    }
                                    aria-invalid={!validAccuracy}
                                    className="pr-20"
                                />
                                <span className="pointer-events-none absolute inset-y-0 right-4 flex items-center text-sm font-medium text-muted-foreground">
                                    meter
                                </span>
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">
                                Presensi ditolak bila akurasi GPS lebih buruk
                                dari nilai ini (5 sampai 200 meter).
                            </p>
                            <InputError message={errors.accuracy_limit_m} />
                        </div>
                    </Panel>

                    <Panel>
                        <div className="flex items-center justify-between gap-3">
                            <div>
                                <h2 className="text-label-lg">
                                    Perluasan dari Kepala Sekolah
                                </h2>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Nilai aktif saat ini (baca saja)
                                </p>
                            </div>
                            <span className="shrink-0 rounded-md bg-accent px-3 py-2 text-label-lg text-primary tabular-nums">
                                +{area?.expansion_m ?? 0} m
                            </span>
                        </div>
                    </Panel>

                    {(errors.geojson || errors['geojson.coordinates.0']) && (
                        <InputError
                            message={
                                errors.geojson ??
                                errors['geojson.coordinates.0']
                            }
                        />
                    )}
                    <Button
                        type="button"
                        disabled={!canSave}
                        onClick={() => setConfirming(true)}
                    >
                        Simpan area
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={!changed}
                        onClick={reset}
                    >
                        Batal
                    </Button>
                </div>
            </div>

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent>
                    <DialogTitle>Konfirmasi kata sandi</DialogTitle>
                    <DialogDescription>
                        Perubahan area tercatat di riwayat aktivitas dan dikirim
                        ke Super Admin.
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
                            label="Kata sandi"
                            error={errors.password}
                        >
                            <PasswordInput
                                id="password"
                                value={password}
                                onChange={(event) =>
                                    setPassword(event.target.value)
                                }
                                autoComplete="current-password"
                                placeholder="Masukkan kata sandi akun Anda"
                                required
                            />
                        </Field>
                        <div className="grid grid-cols-2 gap-3">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setConfirming(false)}
                            >
                                Batal
                            </Button>
                            <Button disabled={saving || !password}>
                                {saving && <Spinner />}
                                Simpan area
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </UserLayout>
    );
}
