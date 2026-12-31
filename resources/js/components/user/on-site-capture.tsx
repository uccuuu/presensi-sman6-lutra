import { router, usePage } from '@inertiajs/react';
import { format } from 'date-fns';
import jsQR from 'jsqr';
import { id } from 'date-fns/locale';
import 'leaflet/dist/leaflet.css';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
    Circle,
    CircleMarker,
    MapContainer,
    Polygon,
    TileLayer,
    useMap,
} from 'react-leaflet';
import { Icon } from '@/components/icon';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { StatusChip } from '@/components/user/ui';
import { center, distanceToEdge } from '@/lib/geo';
import type { Area } from '@/types/app';

type Fix = { lat: number; lng: number; accuracy: number };
type Outcome =
    | { ok: true; time: string; status: string }
    | { ok: false; message: string };

type Props = {
    /** Judul langkah, misalnya "Absen masuk". */
    title: string;
    area: Area | null;
    url: string;
    /** Data tambahan yang ikut dikirim, misalnya jenis presensi. */
    data?: Record<string, string>;
    onCancel: () => void;
    /** Dipanggil saat pengguna menutup layar hasil berhasil. */
    onDone: () => void;
};

/**
 * Alur presensi di lokasi (PU-04 layar 2 sampai 5): cari lokasi, cek area, lalu swafoto atau pindai kode QR sekolah, kirim.
 * Pengecekan di perangkat hanya panduan; server memeriksa ulang lokasi, akurasi, perangkat, dan kode QR.
 */
export function OnSiteCapture({
    title,
    area,
    url,
    data = {},
    onCancel,
    onDone,
}: Props) {
    const [fix, setFix] = useState<Fix | null>(null);
    const [geoError, setGeoError] = useState<string | null>(null);
    const [step, setStep] = useState<'map' | 'selfie' | 'qr'>('map');
    const qrEnabled = usePage().props.qrAttendance;
    const [result, setResult] = useState<Outcome | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [watchKey, setWatchKey] = useState(0);

    useEffect(() => {
        if (!('geolocation' in navigator)) {
            setGeoError('Perangkat ini tidak mendukung lokasi.');

            return;
        }
        setGeoError(null);
        const id = navigator.geolocation.watchPosition(
            (pos) =>
                setFix({
                    lat: pos.coords.latitude,
                    lng: pos.coords.longitude,
                    accuracy: Math.round(pos.coords.accuracy),
                }),
            (err) =>
                setGeoError(
                    err.code === err.PERMISSION_DENIED
                        ? 'Izin lokasi ditolak. Aktifkan izin lokasi untuk aplikasi ini di pengaturan peramban.'
                        : 'Lokasi belum didapat. Pastikan GPS aktif dan coba di tempat terbuka.',
                ),
            { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 },
        );

        return () => navigator.geolocation.clearWatch(id);
    }, [watchKey]);

    if (!area) {
        return (
            <div className="rounded-lg border border-border bg-card p-4 text-center shadow-card">
                <p className="text-label-lg">Area sekolah belum diatur</p>
                <p className="mt-1 text-sm font-medium text-muted-foreground">
                    Hubungi admin sekolah.
                </p>
                <Button
                    variant="outline"
                    className="mt-4 w-full"
                    onClick={onCancel}
                >
                    Kembali
                </Button>
            </div>
        );
    }

    if (result) {
        return (
            <Result
                title={title}
                result={result}
                onDone={onDone}
                onRetry={() => {
                    setResult(null);
                    setStep('map');
                    setWatchKey((k) => k + 1);
                }}
            />
        );
    }

    const submit = (
        proof: { photo: File } | { qr_code: string },
        setBusy: (busy: boolean) => void,
    ) => {
        if (!fix) {
            return;
        }
        setBusy(true);
        router.post(
            url,
            {
                ...data,
                lat: String(fix.lat),
                lng: String(fix.lng),
                accuracy: String(fix.accuracy),
                ...proof,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: (page) => {
                    const flash = (page.flash ?? {}) as {
                        attendance?: { time: string; status: string };
                    };
                    setResult({
                        ok: true,
                        time:
                            flash.attendance?.time ??
                            new Date().toTimeString().slice(0, 5),
                        status: flash.attendance?.status ?? 'hadir',
                    });
                },
                onError: (errors) =>
                    setResult({
                        ok: false,
                        message:
                            errors.attendance ??
                            errors.photo ??
                            errors.qr_code ??
                            Object.values(errors)[0] ??
                            'Gagal mengirim presensi.',
                    }),
                onFinish: () => setBusy(false),
            },
        );
    };

    if (step === 'selfie' && fix) {
        return (
            <Selfie
                fix={fix}
                onBack={() => setStep('map')}
                onSubmit={(photo, setBusy) => submit({ photo }, setBusy)}
            />
        );
    }

    if (step === 'qr' && fix) {
        return (
            <QrScan
                onBack={() => setStep('map')}
                onCode={(code, setBusy) => submit({ qr_code: code }, setBusy)}
            />
        );
    }

    const distance = fix ? distanceToEdge(area, fix.lat, fix.lng) : null;
    const accurate = fix !== null && fix.accuracy <= area.accuracy_limit_m;
    const inside = distance !== null && distance <= area.expansion_m;

    return (
        <div className="flex flex-col gap-3">
            <div className="isolate h-[45svh] min-h-52 overflow-hidden rounded-lg border border-border shadow-card md:h-96">
                <MapContainer
                    center={center(area)}
                    zoom={18}
                    className="size-full"
                    attributionControl
                >
                    <TileLayer
                        url="https://tile.openstreetmap.org/{z}/{x}/{y}.png"
                        attribution="&copy; OpenStreetMap"
                        maxZoom={19}
                    />
                    <Polygon
                        positions={area.geojson.coordinates[0].map(
                            ([lng, lat]) => [lat, lng],
                        )}
                        pathOptions={{
                            color: '#1558D4',
                            weight: 2,
                            fillOpacity: 0.15,
                        }}
                    />
                    {fix && (
                        <>
                            <Circle
                                center={[fix.lat, fix.lng]}
                                radius={fix.accuracy}
                                pathOptions={{
                                    color: '#0A1D6C',
                                    weight: 1,
                                    dashArray: '4',
                                    fillOpacity: 0.08,
                                }}
                            />
                            <CircleMarker
                                center={[fix.lat, fix.lng]}
                                radius={7}
                                pathOptions={{
                                    color: '#FFFFFF',
                                    weight: 3,
                                    fillColor: '#0A1D6C',
                                    fillOpacity: 1,
                                }}
                            />
                            <FollowFix fix={fix} area={area} />
                        </>
                    )}
                </MapContainer>
            </div>

            <div
                role="status"
                aria-live="polite"
                className="flex items-start gap-3 rounded-lg border border-border bg-card p-4 shadow-card"
            >
                <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-primary">
                    <Icon
                        name={
                            geoError
                                ? 'location_off'
                                : !fix
                                  ? 'my_location'
                                  : inside
                                    ? 'location_on'
                                    : 'location_off'
                        }
                    />
                </span>
                <div className="min-w-0">
                    {geoError ? (
                        <p className="text-label-lg">{geoError}</p>
                    ) : !fix ? (
                        <>
                            <p className="text-label-lg">Mencari lokasi Anda</p>
                            <p className="text-sm font-medium text-muted-foreground">
                                Tunggu beberapa detik.
                            </p>
                        </>
                    ) : !accurate ? (
                        <>
                            <p className="text-label-lg">Lokasi belum akurat</p>
                            <p className="text-sm font-medium text-muted-foreground">
                                Akurasi {fix.accuracy} m, perlu{' '}
                                {area.accuracy_limit_m} m atau kurang. Pindah ke
                                tempat terbuka.
                            </p>
                        </>
                    ) : inside ? (
                        <>
                            <p className="text-label-lg">
                                Anda di dalam area sekolah
                            </p>
                            <p className="text-sm font-medium text-muted-foreground">
                                Akurasi {fix.accuracy} m · Siap absen
                            </p>
                        </>
                    ) : (
                        <>
                            <p className="text-label-lg">
                                Anda di luar area sekolah
                            </p>
                            <p className="text-sm font-medium text-muted-foreground">
                                Sekitar{' '}
                                {Math.round((distance ?? 0) - area.expansion_m)}{' '}
                                m dari batas
                            </p>
                        </>
                    )}
                </div>
            </div>

            {fix && accurate && inside ? (
                <div className="grid gap-2 min-[400px]:grid-cols-2">
                    <Button
                        className={qrEnabled ? '' : 'min-[400px]:col-span-2'}
                        onClick={() => setConfirming(true)}
                    >
                        <Icon name="photo_camera" />
                        {qrEnabled ? 'Absen dengan foto' : 'Absen sekarang'}
                    </Button>
                    {qrEnabled && (
                        <Button variant="outline" onClick={() => setStep('qr')}>
                            <Icon name="qr_code_scanner" />
                            Pindai kode QR
                        </Button>
                    )}
                </div>
            ) : (
                <Button
                    variant="outline"
                    className="w-full"
                    onClick={() => setWatchKey((k) => k + 1)}
                >
                    <Icon name="refresh" />
                    Cek lokasi lagi
                </Button>
            )}
            <Button variant="ghost" className="w-full" onClick={onCancel}>
                Batal
            </Button>
            {fix && !inside && accurate && (
                <p className="text-center text-sm font-medium text-muted-foreground">
                    Ponsel bermasalah? Lapor ke wali kelas.
                </p>
            )}

            {/* Konfirmasi sebelum kamera terbuka (FR-ATT-00B). */}
            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent>
                    <DialogTitle>{title} sekarang?</DialogTitle>
                    <DialogDescription>
                        Kamera depan akan terbuka untuk swafoto.
                    </DialogDescription>
                    <div className="grid grid-cols-2 gap-2">
                        <DialogClose asChild>
                            <Button variant="outline">Batal</Button>
                        </DialogClose>
                        <Button
                            onClick={() => {
                                setConfirming(false);
                                setStep('selfie');
                            }}
                        >
                            Ya, absen
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
        </div>
    );
}

/** Saat lokasi pertama didapat, tampilkan area sekolah dan posisi pengguna sekaligus. */
function FollowFix({ fix, area }: { fix: Fix; area: Area }) {
    const map = useMap();
    const fitted = useRef(false);
    useEffect(() => {
        if (!fitted.current) {
            const points: [number, number][] = [
                ...area.geojson.coordinates[0].map(
                    ([lng, lat]) => [lat, lng] as [number, number],
                ),
                [fix.lat, fix.lng],
            ];
            map.fitBounds(points, { padding: [24, 24], maxZoom: 18 });
            fitted.current = true;
        }
    }, [fix, area, map]);

    return null;
}

type SubmitFn = (photo: File, setBusy: (b: boolean) => void) => void;

const OUTPUT_W = 360;
const OUTPUT_H = 480;

type Stamp = {
    time: string;
    day: string;
    date: string;
    school: string;
    place: string;
    coords: string;
};

function useStamp(fix: Fix): Stamp {
    const { school } = usePage().props;
    const [now, setNow] = useState(() => new Date());
    useEffect(() => {
        const id = window.setInterval(() => setNow(new Date()), 1000);

        return () => window.clearInterval(id);
    }, []);

    return {
        time: format(now, 'HH:mm'),
        day: format(now, 'EEEE', { locale: id }),
        date: format(now, 'd MMMM yyyy', { locale: id }),
        school: school.name,
        place: school.place,
        coords: `${fix.lat.toFixed(5)}, ${fix.lng.toFixed(5)} · ±${fix.accuracy} m`,
    };
}

/**
 * Cetak stempel waktu dan lokasi ke foto, bergaya kamera stempel yang populer di Instagram.
 * Ukuran mengikuti kanvas keluaran 360 x 480; waktu resmi tetap dicatat server.
 */
function drawStamp(ctx: CanvasRenderingContext2D, stamp: Stamp) {
    const { width: w, height: h } = ctx.canvas;
    const font =
        "'Plus Jakarta Sans Variable', 'Plus Jakarta Sans', sans-serif";
    const shade = ctx.createLinearGradient(0, h * 0.55, 0, h);
    shade.addColorStop(0, 'rgba(10, 29, 108, 0)');
    shade.addColorStop(1, 'rgba(10, 29, 108, 0.85)');
    ctx.fillStyle = shade;
    ctx.fillRect(0, h * 0.55, w, h * 0.45);

    const left = 16;
    ctx.textBaseline = 'alphabetic';
    ctx.fillStyle = '#FFFFFF';
    ctx.font = `800 52px ${font}`;
    ctx.fillText(stamp.time, left, h - 74);
    const timeWidth = ctx.measureText(stamp.time).width;

    ctx.fillStyle = '#F6E00C';
    ctx.fillRect(left + timeWidth + 10, h - 116, 4, 44);

    ctx.fillStyle = '#FFFFFF';
    ctx.font = `700 15px ${font}`;
    ctx.fillText(stamp.day, left + timeWidth + 22, h - 98);
    ctx.font = `500 13px ${font}`;
    ctx.fillText(stamp.date, left + timeWidth + 22, h - 78);

    ctx.font = `700 14px ${font}`;
    ctx.fillText(stamp.school, left, h - 46, w - left * 2);
    ctx.font = `500 12px ${font}`;
    ctx.fillText(stamp.place, left, h - 28, w - left * 2);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.8)';
    ctx.font = `500 11px ${font}`;
    ctx.fillText(stamp.coords, left, h - 12, w - left * 2);
}

/** Lapisan stempel di atas pratinjau kamera, sama dengan yang dicetak ke foto. */
function StampOverlay({ stamp }: { stamp: Stamp }) {
    return (
        <div
            aria-hidden="true"
            // Pengecualian DESIGN §2.4 (permintaan pemilik: cap waktu gaya IG): bayangan bawah agar teks putih terbaca di atas foto apa pun.
            className="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-navy/85 to-transparent px-4 pt-16 pb-3 text-white"
        >
            <div className="flex items-center gap-2.5">
                <span className="text-[3.25rem] leading-none font-extrabold tabular-nums">
                    {stamp.time}
                </span>
                <span className="h-11 w-1 rounded-full bg-yellow" />
                <span className="flex flex-col leading-tight">
                    <span className="text-[0.95rem] font-bold capitalize">
                        {stamp.day}
                    </span>
                    <span className="text-[0.8rem] font-medium">
                        {stamp.date}
                    </span>
                </span>
            </div>
            <p className="mt-2 flex items-center gap-1 truncate text-sm font-bold">
                <Icon name="location_on" className="text-base text-yellow" />
                {stamp.school}
            </p>
            <p className="truncate text-xs font-medium">{stamp.place}</p>
            <p className="truncate text-xs font-medium text-white/80 tabular-nums">
                {stamp.coords}
            </p>
        </div>
    );
}

/**
 * Swafoto dari kamera depan secara langsung, tanpa unggah dari galeri (FR-PHOTO-01), dikompres ke WebP
 * 360 x 480 di perangkat (FR-PHOTO-02) dengan stempel waktu dan lokasi.
 */
function Selfie({
    fix,
    onBack,
    onSubmit,
}: {
    fix: Fix;
    onBack: () => void;
    onSubmit: SubmitFn;
}) {
    const video = useRef<HTMLVideoElement>(null);
    const mounted = useRef(true);
    const [stream, setStream] = useState<MediaStream | null>(null);
    const [cameraError, setCameraError] = useState(false);
    const [photo, setPhoto] = useState<File | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const stamp = useStamp(fix);

    const start = useCallback(async () => {
        setCameraError(false);
        try {
            const media = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'user', width: { ideal: 960 } },
                audio: false,
            });

            // Izin kamera baru diberikan setelah pengguna keluar dari layar ini: jangan biarkan kamera menyala.
            if (mounted.current) {
                setStream(media);
            } else {
                media.getTracks().forEach((track) => track.stop());
            }
        } catch {
            setCameraError(true);
        }
    }, []);

    useEffect(() => {
        mounted.current = true;
        void start();

        return () => {
            mounted.current = false;
        };
    }, [start]);

    useEffect(
        () => () => stream?.getTracks().forEach((track) => track.stop()),
        [stream],
    );

    // Elemen video dipasang ulang setelah "Ulangi foto", jadi siaran kamera disambungkan lagi.
    useEffect(() => {
        if (video.current) {
            video.current.srcObject = stream;
        }
    }, [stream, preview]);

    useEffect(
        () => () => {
            if (preview) URL.revokeObjectURL(preview);
        },
        [preview],
    );

    const capture = async () => {
        const v = video.current;
        if (!v || !v.videoWidth) return;
        await document.fonts.ready;
        const canvas = document.createElement('canvas');
        canvas.width = OUTPUT_W;
        canvas.height = OUTPUT_H;
        const ctx = canvas.getContext('2d');
        if (!ctx) return;
        // Potong tengah ke 3:4 seperti pratinjau, lalu cerminkan agar sama dengan yang dilihat pengguna.
        const scale = Math.max(
            OUTPUT_W / v.videoWidth,
            OUTPUT_H / v.videoHeight,
        );
        const sw = OUTPUT_W / scale;
        const sh = OUTPUT_H / scale;
        ctx.save();
        ctx.translate(OUTPUT_W, 0);
        ctx.scale(-1, 1);
        ctx.drawImage(
            v,
            (v.videoWidth - sw) / 2,
            (v.videoHeight - sh) / 2,
            sw,
            sh,
            0,
            0,
            OUTPUT_W,
            OUTPUT_H,
        );
        ctx.restore();
        drawStamp(ctx, stamp);
        canvas.toBlob(
            (blob) => {
                if (!blob) return;
                // Safari lama tidak bisa membuat WebP dan memberi PNG; JPEG lebih kecil sebagai cadangan.
                const finish = (b: Blob) => {
                    const file = new File(
                        [b],
                        b.type === 'image/webp'
                            ? 'swafoto.webp'
                            : 'swafoto.jpg',
                        { type: b.type },
                    );
                    setPhoto(file);
                    setPreview(URL.createObjectURL(file));
                };
                if (blob.type === 'image/webp') finish(blob);
                else
                    canvas.toBlob(
                        (jpeg) => jpeg && finish(jpeg),
                        'image/jpeg',
                        0.8,
                    );
            },
            'image/webp',
            0.8,
        );
    };

    return (
        <div className="flex flex-col gap-3">
            <p className="text-sm font-medium text-muted-foreground">
                {photo
                    ? 'Pastikan wajah terlihat jelas sebelum dikirim.'
                    : 'Hadapkan wajah ke kamera di tempat yang terang.'}
            </p>
            <div className="relative mx-auto aspect-[3/4] w-full max-w-[min(28rem,45svh)] overflow-hidden rounded-lg bg-navy">
                {preview ? (
                    <img
                        src={preview}
                        alt="Pratinjau swafoto dengan stempel waktu dan lokasi"
                        className="size-full object-cover"
                    />
                ) : cameraError ? (
                    <div className="flex size-full flex-col items-center justify-center gap-2 p-6 text-center text-primary-foreground">
                        <Icon name="photo_camera" className="text-4xl" />
                        <p className="text-label-lg">
                            Kamera tidak bisa dibuka
                        </p>
                        <p className="text-sm font-medium opacity-80">
                            Izinkan akses kamera untuk situs ini di pengaturan
                            peramban, lalu coba lagi.
                        </p>
                    </div>
                ) : (
                    <>
                        <video
                            ref={video}
                            autoPlay
                            playsInline
                            muted
                            className="size-full -scale-x-100 object-cover"
                        />
                        <StampOverlay stamp={stamp} />
                    </>
                )}
            </div>

            {photo ? (
                <>
                    <Button
                        className="w-full"
                        disabled={busy}
                        onClick={() => onSubmit(photo, setBusy)}
                    >
                        {busy ? <Spinner /> : <Icon name="check" />}
                        Kirim presensi
                    </Button>
                    <Button
                        variant="outline"
                        className="w-full"
                        disabled={busy}
                        onClick={() => {
                            setPhoto(null);
                            setPreview(null);
                        }}
                    >
                        <Icon name="refresh" />
                        Ulangi foto
                    </Button>
                </>
            ) : cameraError ? (
                <Button className="w-full" onClick={() => void start()}>
                    <Icon name="refresh" />
                    Coba buka kamera lagi
                </Button>
            ) : (
                <Button
                    className="w-full"
                    disabled={!stream}
                    onClick={() => void capture()}
                >
                    <Icon name="photo_camera" />
                    Ambil foto
                </Button>
            )}
            <Button
                variant="ghost"
                className="w-full"
                disabled={busy}
                onClick={onBack}
            >
                Kembali ke peta
            </Button>
        </div>
    );
}

const QR_PREFIX = 'SIMANEM:';

/**
 * Pindai kode QR presensi yang ditempel sekolah dengan kamera belakang. Isi kode dicocokkan server;
 * di sini hanya ditolak bila jelas bukan kode SIMANEM, supaya pengguna langsung tahu salah pindai.
 */
function QrScan({
    onBack,
    onCode,
}: {
    onBack: () => void;
    onCode: (code: string, setBusy: (busy: boolean) => void) => void;
}) {
    const video = useRef<HTMLVideoElement>(null);
    const [stream, setStream] = useState<MediaStream | null>(null);
    const [cameraError, setCameraError] = useState(false);
    const [wrongCode, setWrongCode] = useState(false);
    const [busy, setBusy] = useState(false);
    const found = useRef(false);
    // Fungsi kirim berganti tiap render; pemindai cukup memakai yang terbaru tanpa menyalakan ulang kamera.
    const send = useRef(onCode);
    useEffect(() => {
        send.current = onCode;
    }, [onCode]);

    const start = useCallback(async () => {
        setCameraError(false);
        try {
            setStream(
                await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'environment' },
                    audio: false,
                }),
            );
        } catch {
            setCameraError(true);
        }
    }, []);

    useEffect(() => {
        void start();
    }, [start]);

    useEffect(
        () => () => stream?.getTracks().forEach((track) => track.stop()),
        [stream],
    );

    useEffect(() => {
        const v = video.current;
        if (!v || !stream) {
            return;
        }
        v.srcObject = stream;
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        // Empat kali per detik cukup untuk memindai dan hemat baterai.
        const timer = window.setInterval(() => {
            if (found.current || !ctx || !v.videoWidth) {
                return;
            }
            const scale = Math.min(1, 640 / v.videoWidth);
            canvas.width = Math.round(v.videoWidth * scale);
            canvas.height = Math.round(v.videoHeight * scale);
            ctx.drawImage(v, 0, 0, canvas.width, canvas.height);
            const frame = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const code = jsQR(frame.data, frame.width, frame.height)?.data;
            if (!code) {
                return;
            }
            if (!code.startsWith(QR_PREFIX)) {
                setWrongCode(true);

                return;
            }
            found.current = true;
            stream.getTracks().forEach((track) => track.stop());
            send.current(code, setBusy);
        }, 250);

        return () => window.clearInterval(timer);
    }, [stream]);

    return (
        <div className="flex flex-col gap-3">
            <p className="text-sm font-medium text-muted-foreground">
                Arahkan kamera ke kode QR presensi yang tertempel di sekolah.
            </p>
            <div className="relative mx-auto aspect-square w-full max-w-[min(28rem,50svh)] overflow-hidden rounded-lg bg-navy">
                {cameraError ? (
                    <div className="flex size-full flex-col items-center justify-center gap-2 p-6 text-center text-primary-foreground">
                        <Icon name="qr_code_scanner" className="text-4xl" />
                        <p className="text-label-lg">
                            Kamera tidak bisa dibuka
                        </p>
                        <p className="text-sm font-medium opacity-80">
                            Izinkan akses kamera untuk situs ini di pengaturan
                            peramban, lalu coba lagi.
                        </p>
                    </div>
                ) : (
                    <>
                        <video
                            ref={video}
                            autoPlay
                            playsInline
                            muted
                            className="size-full object-cover"
                        />
                        {/* Bingkai bidik: kotak tengah tempat kode QR diarahkan. */}
                        <span
                            aria-hidden="true"
                            className="pointer-events-none absolute inset-[18%] rounded-lg border-4 border-yellow"
                        />
                        {busy && (
                            <span className="absolute inset-0 flex items-center justify-center bg-navy/60 text-white">
                                <Spinner className="size-8" />
                            </span>
                        )}
                    </>
                )}
            </div>
            {wrongCode && !busy && (
                <p
                    role="alert"
                    className="rounded-md bg-status-perhatian px-3 py-2 text-sm font-medium text-on-status-perhatian"
                >
                    Kode ini bukan kode QR presensi SIMANEM. Cari kode QR
                    berlogo sekolah.
                </p>
            )}
            {cameraError && (
                <Button className="w-full" onClick={() => void start()}>
                    <Icon name="refresh" />
                    Coba buka kamera lagi
                </Button>
            )}
            <Button
                variant="ghost"
                className="w-full"
                disabled={busy}
                onClick={onBack}
            >
                Kembali ke peta
            </Button>
        </div>
    );
}

/** Hasil presensi berhasil atau gagal (PU-04 layar 6). */
function Result({
    title,
    result,
    onDone,
    onRetry,
}: {
    title: string;
    result: Outcome;
    onDone: () => void;
    onRetry: () => void;
}) {
    return (
        <div
            role="status"
            aria-live="polite"
            className="mx-auto flex w-full max-w-md flex-col items-center gap-3 rounded-xl border border-border bg-card p-6 text-center shadow-dialog"
        >
            <span
                className={`inline-flex size-16 items-center justify-center rounded-lg ${result.ok ? 'bg-status-hadir text-on-status-hadir' : 'bg-status-pelanggaran text-on-status-pelanggaran'}`}
            >
                <Icon
                    name={result.ok ? 'check_circle' : 'cancel'}
                    className="text-4xl"
                />
            </span>
            {result.ok ? (
                <>
                    <p className="text-headline-md">{title} tercatat</p>
                    <p className="text-display tabular-nums">{result.time}</p>
                    <StatusChip status={result.status} />
                    <Button className="mt-2 w-full" onClick={onDone}>
                        Selesai
                    </Button>
                </>
            ) : (
                <>
                    <p className="text-headline-md">{title} gagal</p>
                    <p className="text-base">{result.message}</p>
                    <Button className="mt-2 w-full" onClick={onRetry}>
                        <Icon name="refresh" />
                        Coba lagi
                    </Button>
                </>
            )}
        </div>
    );
}
