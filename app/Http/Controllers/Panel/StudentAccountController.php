<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ClassScope;
use App\Support\SheetStyle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Daftar username dan sandi awal siswa untuk dibagikan wali kelas (PA-08), satu lembar per kelas. */
class StudentAccountController extends Controller
{
    public function download(Request $request): RedirectResponse|BinaryFileResponse
    {
        Gate::authorize('manage-school');
        $scope = $request->validate(['cakupan' => ['required', 'string', ClassScope::ANY]])['cakupan'];

        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');
        $options = new Options;
        $writer = new Writer($options);
        $writer->openToFile($path);
        $sheets = 0;
        $label = ClassScope::label($scope);
        foreach (ClassScope::classes($scope) as $class) {
            $users = User::whereHas('student', fn ($query) => $query->where('school_class_id', $class->id)->where('status', 'aktif'))->orderBy('name')->get();
            if ($users->isEmpty()) {
                continue;
            }
            ($sheets === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent())->setName(ClassScope::sheetName($class));
            // Sandi yang sudah diganti pemiliknya tidak pernah tersimpan dalam bentuk terbaca.
            SheetStyle::table($writer, $options, $sheets++, "AKUN SISWA KELAS {$class->name} - ".SheetStyle::SCHOOL,
                'Diunduh '.now()->format('d/m/Y H:i').' WITA. Berisi sandi: bagikan ke pemilik akunnya saja.', ['NO', 'NAMA', 'USERNAME (NISN)', 'SANDI AWAL'],
                $users->values()->map(fn (User $user, int $index) => [$index + 1, $user->name, $user->username, $user->initial_password ?? 'Sudah diganti'])->all(),
                left: [1], widths: [6, 38, 22, 22]);
        }
        $writer->close();
        if ($sheets === 0) {
            unlink($path);

            return $this->failure('Belum ada siswa aktif di kelas yang dipilih.');
        }
        activity('akun')->causedBy($request->user())->log("Daftar sandi awal siswa diunduh: {$label}");

        return $this->xlsx($path, Str::slug("akun siswa {$label}"));
    }
}
