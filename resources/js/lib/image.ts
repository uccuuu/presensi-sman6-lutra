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
    canvas
        .getContext('2d')
        ?.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();
    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.9),
    );

    if (!blob) {
        throw new Error('encode');
    }

    return new File([blob], name, { type: 'image/jpeg' });
}
