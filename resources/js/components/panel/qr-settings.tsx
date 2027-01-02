import { router } from '@inertiajs/react';
import QRCode from 'qrcode';
import { useEffect, useState } from 'react';
import { Icon } from '@/components/icon';
import { ConfirmDialog } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Panel } from '@/components/user/ui';
import { destroy, update } from '@/routes/panel/settings/qr-code';

const LOGO = '/images/logo-sekolah.png?v=2';
const FONT = "'Plus Jakarta Sans Variable', 'Plus Jakarta Sans', sans-serif";
// Lembar A4 tegak pada 150 dpi.
const PAGE_W = 1240;
const PAGE_H = 1754;

function loadImage(src: string): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve(image);
        image.onerror = reject;
        image.src = src;
    });
}

/**
 * Lembar cetak kode QR presensi: judul, kode QR berlogo sekolah di tengah, dan cara memakainya.
 * Koreksi galat tingkat H membuat kode tetap terbaca walau bagian tengahnya tertutup logo.
 */
async function drawPoster(code: string, school: string): Promise<string> {
    const qr = document.createElement('canvas');
    await QRCode.toCanvas(qr, code, {
        errorCorrectionLevel: 'H',
        margin: 2,
        width: 900,
        color: { dark: '#0A1D6C', light: '#FFFFFF' },
    });
    const logo = await loadImage(LOGO);
    await document.fonts.ready;

    const page = document.createElement('canvas');
    page.width = PAGE_W;
    page.height = PAGE_H;
    const ctx = page.getContext('2d');
    if (!ctx) {
        throw new Error('canvas');
    }
    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect(0, 0, PAGE_W, PAGE_H);
    ctx.textAlign = 'center';
    ctx.fillStyle = '#0A1D6C';
    ctx.font = `800 84px ${FONT}`;
    ctx.fillText('Absen SIMANEM', PAGE_W / 2, 210);
    ctx.fillStyle = '#4A5F82';
    ctx.font = `600 40px ${FONT}`;
    ctx.fillText(school, PAGE_W / 2, 280);

    const top = 360;
    const left = (PAGE_W - qr.width) / 2;
    ctx.drawImage(qr, left, top);
    // Logo di atas kotak putih seluas kira-kira 5 persen kode, masih di bawah batas koreksi galat 30 persen.
    const box = 210;
    const bx = left + (qr.width - box) / 2;
    const by = top + (qr.height - box) / 2;
    ctx.fillStyle = '#FFFFFF';
    ctx.beginPath();
    ctx.roundRect(bx, by, box, box, 28);
    ctx.fill();
    const lh = box - 36;
    const lw = (lh * logo.width) / logo.height;
    ctx.drawImage(logo, bx + (box - lw) / 2, by + 18, lw, lh);

    ctx.fillStyle = '#0A1D6C';
    ctx.font = `700 44px ${FONT}`;
    ctx.fillText(
        'Buka SIMANEM, ketuk Absen, lalu Pindai kode QR',
        PAGE_W / 2,
        1400,
    );
    ctx.fillStyle = '#4A5F82';
    ctx.font = `500 36px ${FONT}`;
    ctx.fillText('Hanya bisa dipakai di dalam area sekolah.', PAGE_W / 2, 1470);
    ctx.fillStyle = '#F6E00C';
    ctx.fillRect(0, PAGE_H - 48, PAGE_W, 48);

    return page.toDataURL('image/png');
}

/** Kode QR presensi (PA-12): nyalakan, unduh untuk dicetak, ganti bila tersebar, atau matikan. */
export function QrSettings({
    code,
    school,
}: {
    code: string | null;
    school: string;
}) {
    const [poster, setPoster] = useState<string | null>(null);
    const [failed, setFailed] = useState(false);
    const [confirming, setConfirming] = useState<'replace' | 'off' | null>(
        null,
    );
    const [busy, setBusy] = useState(false);
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => {
            setBusy(false);
            setConfirming(null);
        },
    };

    useEffect(() => {
        let active = true;
        setPoster(null);
        setFailed(false);
        if (code) {
            drawPoster(code, school)
                .then((url) => active && setPoster(url))
                .catch(() => active && setFailed(true));
        }

        return () => {
            active = false;
        };
    }, [code, school]);

    return (
        <Panel title="Absen dengan kode QR">
            <p className="-mt-1 mb-3 text-sm font-medium text-muted-foreground">
                Kode QR dicetak dan ditempel di sekolah. Siswa, guru, dan tenaga
                kependidikan bisa memindainya sebagai ganti swafoto, tetapi
                hanya bila sedang berada di dalam area absensi.
            </p>
            {code ? (
                <div className="flex flex-col gap-4 min-[840px]:flex-row min-[840px]:items-start">
                    <div className="mx-auto w-full max-w-60 shrink-0 overflow-hidden rounded-md border border-border bg-white min-[840px]:mx-0">
                        {poster ? (
                            <img
                                src={poster}
                                alt="Lembar kode QR presensi"
                                width={PAGE_W}
                                height={PAGE_H}
                                className="h-auto w-full"
                            />
                        ) : (
                            <div className="flex aspect-[1240/1754] items-center justify-center text-muted-foreground">
                                {failed ? (
                                    <span className="p-4 text-center text-sm font-medium">
                                        Kode QR tidak bisa digambar di peramban
                                        ini.
                                    </span>
                                ) : (
                                    <Spinner />
                                )}
                            </div>
                        )}
                    </div>
                    <div className="flex flex-col gap-3">
                        <Button
                            asChild={poster !== null}
                            disabled={!poster}
                            className="min-[600px]:self-start"
                        >
                            {poster ? (
                                <a
                                    href={poster}
                                    download="kode-qr-presensi.png"
                                >
                                    <Icon name="download" />
                                    Unduh untuk dicetak
                                </a>
                            ) : (
                                <span>
                                    <Icon name="download" />
                                    Unduh untuk dicetak
                                </span>
                            )}
                        </Button>
                        <p className="text-sm font-medium text-muted-foreground">
                            Cetak di kertas A4 sebanyak yang diperlukan, lalu
                            tempel di gerbang, ruang guru, dan tempat ramai
                            lainnya. Semua lembar memakai kode yang sama.
                        </p>
                        <div className="grid gap-2 min-[600px]:flex">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setConfirming('replace')}
                            >
                                <Icon name="refresh" />
                                Ganti kode QR
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                className="text-destructive hover:bg-destructive/10"
                                onClick={() => setConfirming('off')}
                            >
                                <Icon name="do_not_disturb_on" />
                                Matikan absen QR
                            </Button>
                        </div>
                    </div>
                </div>
            ) : (
                <Button
                    type="button"
                    disabled={busy}
                    className="min-[600px]:self-start"
                    onClick={() => router.put(update.url(), {}, options)}
                >
                    {busy ? <Spinner /> : <Icon name="qr_code_2" />}
                    Nyalakan absen QR
                </Button>
            )}

            <ConfirmDialog
                open={confirming === 'replace'}
                title="Ganti kode QR?"
                description="Semua lembar yang sudah dicetak langsung tidak berlaku. Pakai ini bila foto kode QR tersebar ke luar sekolah, lalu cetak dan tempel lembar yang baru."
                confirm="Ganti kode"
                destructive
                onCancel={() => setConfirming(null)}
                onConfirm={() => router.put(update.url(), {}, options)}
            />
            <ConfirmDialog
                open={confirming === 'off'}
                title="Matikan absen QR?"
                description="Pilihan Pindai kode QR hilang dari layar absen dan lembar yang sudah dicetak tidak berlaku. Absen kembali hanya dengan swafoto."
                confirm="Matikan"
                destructive
                onCancel={() => setConfirming(null)}
                onConfirm={() => router.delete(destroy.url(), options)}
            />
        </Panel>
    );
}
