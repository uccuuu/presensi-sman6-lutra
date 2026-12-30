<?php

namespace App\Console\Commands;

use App\Actions\CreatePerson;
use App\Enums\Role;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\SheetStyle;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Daftar akun per peran untuk uji coba pihak sekolah. Peran yang belum punya akun dibuatkan satu akun uji lewat
 * CreatePerson, jadi username (NIP/NISN) dan pola sandi awalnya sama dengan akun yang dibuat admin dari panel.
 */
#[Signature('simanem:akun-uji {--excel= : simpan daftar ke berkas .xlsx ini juga} {--tanpa-buat : hanya tampilkan, jangan buat akun}
    {--perangkat= : batas perangkat akun uji (nama memuat "Uji"), mis. 50 saat uji coba dan 1 sesudahnya}')]
#[Description('Tampilkan nama dan username tiap peran; buat akun uji untuk peran yang belum punya akun')]
class TestAccounts extends Command
{
    /** Akun uji per peran, dengan pola nama akun uji yang sudah ada ("Admin Uji", "Siswa Uji"); NIP/NISN palsu. */
    private const SAMPLES = [
        'admin' => ['Admin Uji', 'ujiadmin'],
        'kepala_sekolah' => ['Kepala Sekolah Uji', 'ujikepsek'],
        'guru' => ['Guru Uji', '199901012026011001'],
        'wali_kelas' => ['Wali Kelas Uji', '199901012026011002'],
        'pembina' => ['Pembina Uji', 'uji-pembina'],
        'pegawai' => ['Tenaga Kependidikan Uji', '199901012026011003'],
        'siswa' => ['Siswa Uji Baru', '0099990001'],
    ];

    public function handle(CreatePerson $createPerson): int
    {
        $path = $this->option('excel');
        if ($path && ! is_dir(dirname((string) $path))) {
            $this->error('Folder untuk berkas Excel tidak ada: '.dirname((string) $path).'. Contoh: --excel=akun-simanem.xlsx');

            return self::FAILURE;
        }

        $limit = $this->option('perangkat');
        if ($limit !== null && (! ctype_digit((string) $limit) || $limit < 1 || $limit > 255)) {
            $this->error('--perangkat harus angka 1 sampai 255.');

            return self::FAILURE;
        }

        $created = [];
        if (! $this->option('tanpa-buat')) {
            foreach (self::SAMPLES as $role => [$name, $identifier]) {
                if (User::role($role)->exists()) {
                    continue;
                }
                if (User::where('username', $identifier)->exists()) {
                    $this->warn("Username {$identifier} sudah dipakai akun lain, akun uji {$role} tidak dibuat.");

                    continue;
                }
                $created[$role] = $this->create($createPerson, Role::from($role), $name, $identifier);
            }
        }

        if ($limit !== null) {
            $this->setDeviceLimit((int) $limit);
        }

        $rows = [];
        foreach (Role::cases() as $role) {
            if ($role === Role::SuperAdmin) {
                continue; // hanya dipegang pengembang
            }
            $users = User::role($role->value)->orderBy('name')->get();
            $this->line('');
            $this->info(self::label($role).' ('.$users->count().' akun)');
            $table = $this->rows($users, $created);
            $this->table(['No', 'Nama', 'Username (NIP/NISN)', 'Sandi awal'], $table);
            foreach ($table as $row) {
                $rows[] = [self::label($role), ...$row];
            }
        }
        if ($created !== []) {
            activity('akun')->log('Akun uji dibuat: '.implode(', ', array_map(fn (string $role) => self::label(Role::from($role)), array_keys($created))));
        }
        $this->line('');
        $this->comment('Sandi admin dan kepala sekolah tidak disimpan: hanya tampil sekali saat akun dibuat. Untuk akun lama, reset dari panel.');

        if ($path) {
            $this->excel((string) $path, $rows);
            $this->info("Daftar disimpan di {$path}. Berkas ini memuat sandi: hapus setelah dibagikan.");
        }

        return self::SUCCESS;
    }

    /**
     * Uji coba: satu akun dipakai bersama di banyak HP. Kunci salah sandi ikut dibuka, karena satu akun dicoba banyak
     * orang. Kembali ke 1: perangkat yang sempat dipakai ikut dihapus, jadi akun kembali bersih.
     */
    private function setDeviceLimit(int $limit): void
    {
        $users = User::where('name', 'like', '%Uji%')->get();
        foreach ($users as $user) {
            $user->forceFill(['device_limit' => $limit])->save();
            RateLimiter::clear(User::lockKey($user->username));
            if ($limit === 1) {
                $user->devices()->delete();
            }
        }
        activity('akun')->log("Batas perangkat {$users->count()} akun uji diatur ke {$limit}");
        $this->info("Batas perangkat {$users->count()} akun uji: {$limit}".($limit === 1 ? ' (perangkat lama dihapus)' : '').'; kunci salah sandi dibuka.');
    }

    /** @return array{0: User, 1: string} */
    private function create(CreatePerson $createPerson, Role $role, string $name, string $identifier): array
    {
        $class = SchoolClass::inActiveYear()->orderBy('grade')->orderBy('name')->first();
        // Wali kelas = guru yang diberi peran wali kelas dan kelas perwalian (seperti impor jadwal Waka).
        [$user, $password] = $createPerson($role === Role::WaliKelas ? Role::Guru : $role, [
            'name' => $name, 'identifier' => $identifier, 'gender' => 'L',
            'position' => $role === Role::Pegawai ? 'Tata usaha' : 'Guru mata pelajaran',
            'school_class_id' => $role === Role::Siswa ? $class?->id : null,
        ]);
        if ($role === Role::WaliKelas) {
            $user->assignRole(Role::WaliKelas->value);
            $free = SchoolClass::inActiveYear()->whereNull('homeroom_teacher_id')->orderBy('grade')->orderBy('name')->first();
            $free?->update(['homeroom_teacher_id' => $user->teacher?->id]);
            if (! $free) {
                $this->warn('Semua kelas sudah punya wali kelas; akun uji wali kelas dibuat tanpa kelas perwalian.');
            }
        }
        if ($role === Role::Siswa && ! $class) {
            $this->warn('Belum ada kelas di tahun ajaran aktif; akun uji siswa dibuat tanpa kelas.');
        }

        return [$user, $password];
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  array<string, array{0: User, 1: string}>  $created  akun yang baru dibuat, per peran
     * @return array<int, array{int, string, string, string}>
     */
    private function rows(Collection $users, array $created): array
    {
        $passwords = collect($created)->mapWithKeys(fn (array $pair) => [$pair[0]->id => $pair[1]]);

        return $users->values()->map(fn (User $user, int $index) => [
            $index + 1,
            $user->name.($passwords->has($user->id) ? ' (baru)' : ''),
            $user->username,
            match (true) {
                $passwords->has($user->id) => (string) $passwords[$user->id],
                $user->initial_password !== null => (string) $user->initial_password,
                default => '(sudah diganti / tidak disimpan)',
            },
        ])->all();
    }

    /** @param  list<array<int, int|string>>  $rows */
    private function excel(string $path, array $rows): void
    {
        $options = new Options;
        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Akun');
        SheetStyle::table($writer, $options, 0, 'DAFTAR AKUN SIMANEM - '.SheetStyle::SCHOOL, 'Dibuat '.now()->format('d/m/Y H:i').' WITA',
            ['PERAN', 'NO', 'NAMA', 'USERNAME', 'SANDI AWAL'], $rows, null, left: [0, 2, 3, 4], widths: [24, 6, 34, 24, 30]);
        $writer->close();
    }

    private static function label(Role $role): string
    {
        return match ($role) {
            Role::SuperAdmin => 'Super Admin',
            Role::Admin => 'Admin',
            Role::KepalaSekolah => 'Kepala sekolah',
            Role::Guru => 'Guru',
            Role::WaliKelas => 'Wali kelas',
            Role::Pembina => 'Pembina',
            Role::Pegawai => 'Tenaga kependidikan',
            Role::Siswa => 'Siswa',
        };
    }
}
