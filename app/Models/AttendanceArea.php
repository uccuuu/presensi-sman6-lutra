<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Location\Coordinate;
use Location\Polygon;

/**
 * @property array{type: string, coordinates: list<list<array{0: float, 1: float}>>} $base_geojson
 * @property int $expansion_m
 * @property int $accuracy_limit_m
 * @property int|null $updated_by
 */
#[Fillable(['base_geojson', 'expansion_m', 'accuracy_limit_m'])]
class AttendanceArea extends Model
{
    public const MAX_EXPANSION_M = 50;

    public const EXPANSION_STEP_M = 5;

    protected function casts(): array
    {
        return ['base_geojson' => 'array'];
    }

    /**
     * Bentuk area untuk peta di halaman; null bila Super Admin belum menggambarnya.
     *
     * @return array{geojson: array<string, mixed>, expansion_m: int, accuracy_limit_m: int}|null
     */
    public static function forMap(): ?array
    {
        $area = self::first();

        return $area ? [
            'geojson' => $area->base_geojson,
            'expansion_m' => $area->expansion_m,
            'accuracy_limit_m' => $area->accuracy_limit_m,
        ] : null;
    }

    /** Jarak (meter) dari titik ke batas polygon dasar: negatif di dalam, positif di luar. */
    public function distanceToEdge(float $lat, float $lng): float
    {
        $ring = $this->base_geojson['coordinates'][0];

        // Proyeksi datar lokal (equirectangular) di sekitar titik: galat diabaikan untuk area seukuran sekolah.
        $metersPerDegLat = M_PI * 6371008.8 / 180;
        $metersPerDegLng = $metersPerDegLat * cos(deg2rad($lat));
        $toXY = fn (array $p) => [($p[0] - $lng) * $metersPerDegLng, ($p[1] - $lat) * $metersPerDegLat];

        $nearest = INF;
        $polygon = new Polygon;
        foreach ($ring as $i => $point) {
            $polygon->addPoint(new Coordinate($point[1], $point[0]));
            if ($i === 0) {
                continue;
            }
            [$ax, $ay] = $toXY($ring[$i - 1]);
            [$bx, $by] = $toXY($point);
            $lengthSq = ($bx - $ax) ** 2 + ($by - $ay) ** 2;
            $t = $lengthSq > 0 ? max(0, min(1, -($ax * ($bx - $ax) + $ay * ($by - $ay)) / $lengthSq)) : 0;
            $nearest = min($nearest, hypot($ax + $t * ($bx - $ax), $ay + $t * ($by - $ay)));
        }

        return $polygon->contains(new Coordinate($lat, $lng)) ? -$nearest : $nearest;
    }

    /** Titik berada di area dasar ditambah perluasan dari Kepala Sekolah (FR-ATT-02). */
    public function contains(float $lat, float $lng): bool
    {
        return $this->distanceToEdge($lat, $lng) <= $this->expansion_m;
    }
}
