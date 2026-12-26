<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AttendanceArea;
use App\Models\User;
use App\Notifications\AttendanceAreaChanged;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Pengaturan area absensi (FR-AREA-01 sampai FR-AREA-05). */
class AttendanceAreaController extends Controller
{
    /** Area absensi sederhana (PA-06): kepala sekolah memperluas atau memperkecil area per 5 m. */
    public function index(): Response
    {
        Gate::authorize('adjust-area');
        $area = AttendanceArea::first();

        return Inertia::render('panel/area', [
            'area' => $area ? [
                'geojson' => $area->base_geojson,
                'expansion_m' => $area->expansion_m,
                'accuracy_limit_m' => $area->accuracy_limit_m,
            ] : null,
            'maxExpansion' => AttendanceArea::MAX_EXPANSION_M,
            'step' => AttendanceArea::EXPANSION_STEP_M,
        ]);
    }

    /** Penggambaran area absensi (PA-17): Super Admin menaruh titik sudut di peta satelit. */
    public function draw(): Response
    {
        Gate::authorize('draw-area');
        $area = AttendanceArea::first();

        return Inertia::render('panel/area-draw', [
            'area' => $area ? [
                'geojson' => $area->base_geojson,
                'expansion_m' => $area->expansion_m,
                'accuracy_limit_m' => $area->accuracy_limit_m,
            ] : null,
        ]);
    }

    /** Super Admin menyimpan polygon dasar dan batas akurasi GPS. */
    public function updateBase(Request $request): RedirectResponse
    {
        Gate::authorize('draw-area');

        $data = $request->validate([
            'password' => ['required', 'current_password'],
            'geojson' => ['required', 'array'],
            'geojson.type' => ['required', Rule::in(['Polygon'])],
            'geojson.coordinates' => ['required', 'array', 'size:1'],
            'geojson.coordinates.0' => ['required', 'array', 'min:4', 'max:200'],
            'geojson.coordinates.0.*' => ['required', 'array', 'size:2'],
            'geojson.coordinates.0.*.0' => ['required', 'numeric', 'between:-180,180'],
            'geojson.coordinates.0.*.1' => ['required', 'numeric', 'between:-90,90'],
            'accuracy_limit_m' => ['required', 'integer', 'between:5,200'],
        ]);

        $ring = array_map(fn ($point) => [(float) $point[0], (float) $point[1]], $data['geojson']['coordinates'][0]);
        if ($ring[0] !== end($ring)) {
            $ring[] = $ring[0]; // tutup polygon sesuai aturan GeoJSON
        }

        $area = AttendanceArea::firstOrNew();
        $this->save($request, $area, [
            'base_geojson' => ['type' => 'Polygon', 'coordinates' => [$ring]],
            'accuracy_limit_m' => $data['accuracy_limit_m'],
        ], 'Area dasar diperbarui');

        return back();
    }

    /** Kepala Sekolah atau Super Admin memperluas atau memperkecil area per 5 meter. */
    public function updateExpansion(Request $request): RedirectResponse
    {
        Gate::authorize('adjust-area');

        $data = $request->validate([
            'password' => ['required', 'current_password'],
            'expansion_m' => ['required', 'integer', 'between:0,'.AttendanceArea::MAX_EXPANSION_M, 'multiple_of:'.AttendanceArea::EXPANSION_STEP_M],
        ]);

        $area = AttendanceArea::first()
            ?? throw ValidationException::withMessages(['expansion_m' => 'Area dasar belum digambar oleh Super Admin.']);

        $this->save($request, $area, ['expansion_m' => $data['expansion_m']], 'Perluasan area diubah');

        return back();
    }

    /** @param  array<string, mixed>  $changes */
    private function save(Request $request, AttendanceArea $area, array $changes, string $description): void
    {
        $old = $area->only(array_keys($changes));
        $area->fill($changes);
        $area->updated_by = $request->user()->id;
        $area->save();

        activity('area')
            ->causedBy($request->user())
            ->performedOn($area)
            ->withProperties(['old' => $old, 'new' => $changes])
            ->log($description);

        Notification::send(
            User::role(Role::SuperAdmin->value)->get(),
            new AttendanceAreaChanged($request->user(), $description),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => $description.'.']);
    }
}
