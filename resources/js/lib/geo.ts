import type { Area } from '@/types/app';

/**
 * Jarak bertanda (meter) dari titik ke batas area: negatif di dalam polygon.
 * Rumus yang sama dengan AttendanceArea::distanceToEdge di server; server tetap penentu akhir.
 */
export function distanceToEdge(area: Area, lat: number, lng: number): number {
    const ring = area.geojson.coordinates[0];
    const metersPerDegLat = (Math.PI * 6371008.8) / 180;
    const metersPerDegLng = metersPerDegLat * Math.cos((lat * Math.PI) / 180);
    const toXY = ([x, y]: [number, number]) => [
        (x - lng) * metersPerDegLng,
        (y - lat) * metersPerDegLat,
    ];

    let nearest = Infinity;
    let inside = false;
    for (let i = 1; i < ring.length; i++) {
        const [ax, ay] = toXY(ring[i - 1]);
        const [bx, by] = toXY(ring[i]);
        const lengthSq = (bx - ax) ** 2 + (by - ay) ** 2;
        const t =
            lengthSq > 0
                ? Math.max(
                      0,
                      Math.min(
                          1,
                          -(ax * (bx - ax) + ay * (by - ay)) / lengthSq,
                      ),
                  )
                : 0;
        nearest = Math.min(
            nearest,
            Math.hypot(ax + t * (bx - ax), ay + t * (by - ay)),
        );
        // Ray casting dari titik asal (posisi pengguna) ke arah x positif.
        if (ay > 0 !== by > 0 && ax + ((0 - ay) * (bx - ax)) / (by - ay) > 0) {
            inside = !inside;
        }
    }

    return inside ? -nearest : nearest;
}

/** Titik tengah kasar polygon untuk memusatkan peta. */
export function center(area: Area): [number, number] {
    const ring = area.geojson.coordinates[0];
    const lat = ring.reduce((sum, p) => sum + p[1], 0) / ring.length;
    const lng = ring.reduce((sum, p) => sum + p[0], 0) / ring.length;

    return [lat, lng];
}
