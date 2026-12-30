// Foto dari kamera HP bisa 5-12 MB; dikecilkan dulu di perangkat agar unggahan cepat
// dan lolos batas unggah. Server tetap mengubahnya ke WebP.
export async function shrinkImage(
    file: File,
    maxSide: number,
    name: string,
): Promise<File> {
    const bitmap = await createImageBitmap(file, {
        imageOrientation: 'from-image',
    });
    const ratio = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * ratio);
    canvas.height = Math.round(bitmap.height * ratio);
    const context = canvas.getContext('2d');

    if (context) {
        // JPEG tanpa transparansi: bagian bening PNG menjadi putih, bukan hitam.
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    }

    bitmap.close();
    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.9),
    );

    if (!blob) {
        throw new Error('encode');
    }

    return new File([blob], name, { type: 'image/jpeg' });
}

/**
 * Tanda tangan atau stempel dari foto kertas: kertas dibuat transparan, lalu dipotong pas di tintanya.
 * Berkas yang latarnya sudah transparan hanya dipotong.
 */
export async function extractInk(file: File): Promise<File> {
    const bitmap = await createImageBitmap(file, {
        imageOrientation: 'from-image',
    });
    const ratio = Math.min(1, 1000 / Math.max(bitmap.width, bitmap.height));
    const width = Math.round(bitmap.width * ratio);
    const height = Math.round(bitmap.height * ratio);
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });

    if (!ctx) {
        throw new Error('canvas');
    }

    ctx.drawImage(bitmap, 0, 0, width, height);
    bitmap.close();
    const image = ctx.getImageData(0, 0, width, height);
    const data = image.data;
    // Tinta warna apa pun gelap di salah satu kanal, sedangkan kertas terang di ketiganya.
    const light = (i: number) => Math.min(data[i], data[i + 1], data[i + 2]);
    const paper = (x0: number, y0: number, x1: number, y1: number) => {
        const values: number[] = [];
        for (let y = y0; y < y1; y += 2) {
            for (let x = x0; x < x1; x += 2) {
                values.push(light((y * width + x) * 4));
            }
        }

        return values.sort((a, b) => a - b)[Math.floor(values.length * 0.8)];
    };

    let opaque = true;
    for (let i = 3; i < data.length && opaque; i += 4) {
        opaque = data[i] > 250;
    }

    if (opaque) {
        const whole = paper(0, 0, width, height);
        const cell = 50; // terang kertas diukur per petak karena foto HP sering berbayang di satu sisi
        for (let y0 = 0; y0 < height; y0 += cell) {
            for (let x0 = 0; x0 < width; x0 += cell) {
                const x1 = Math.min(width, x0 + cell);
                const y1 = Math.min(height, y0 + cell);
                // Petak yang penuh tinta tidak boleh dianggap kertas gelap.
                const base = Math.max(paper(x0, y0, x1, y1), whole * 0.6);
                for (let y = y0; y < y1; y++) {
                    for (let x = x0; x < x1; x++) {
                        const i = (y * width + x) * 4;
                        const ink = (0.86 - light(i) / base) / 0.3;
                        data[i + 3] = 255 * Math.min(1, Math.max(0, ink));
                    }
                }
            }
        }
        ctx.putImageData(image, 0, 0);
    }

    // Kotak pembatas tinta; baris atau kolom dengan sebutir noda saja diabaikan.
    const rows = new Uint32Array(height);
    const columns = new Uint32Array(width);
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            if (data[(y * width + x) * 4 + 3] > 110) {
                rows[y]++;
                columns[x]++;
            }
        }
    }
    const top = rows.findIndex((n) => n > 2);
    const left = columns.findIndex((n) => n > 2);

    if (top < 0 || left < 0) {
        throw new Error('ink');
    }

    const cropWidth = columns.findLastIndex((n) => n > 2) - left + 1;
    const cropHeight = rows.findLastIndex((n) => n > 2) - top + 1;
    const output = document.createElement('canvas');
    output.width = cropWidth;
    output.height = cropHeight;
    output.getContext('2d')?.drawImage(canvas, -left, -top);
    const blob = await new Promise<Blob | null>((resolve) =>
        output.toBlob(resolve, 'image/png'),
    );

    if (!blob) {
        throw new Error('encode');
    }

    return new File([blob], 'tinta.png', { type: 'image/png' });
}
