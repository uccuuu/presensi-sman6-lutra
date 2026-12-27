<?php

namespace App\Actions;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Membuat akun beserta data guru, pegawai, atau siswa.
 * Username = NIP/NISN; sandi awal = 4 huruf pertama nama + 2 angka acak. Ganti sandi tidak wajib.
 */
class CreatePerson
{
    /** Gelar di depan nama yang dilewati saat mengambil 4 huruf pertama. */
    private const TITLES = ['dr', 'drs', 'dra', 'ir', 'h', 'hj', 'prof'];

    /**
     * Sandi dan kolom akun untuk akun baru atau reset sandi. Akun admin tetap sandi acak 10 karakter yang wajib
     * diganti dan tidak disimpan; peran lain memakai sandi awal pola nama yang bisa dilihat lagi oleh admin.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public static function passwordFor(Role $role, string $name): array
    {
        if ($role === Role::Admin) {
            $password = Str::password(10, symbols: false);

            return [$password, ['password' => $password, 'initial_password' => null, 'must_change_password' => true]];
        }

        $password = self::initialPassword($name, $role === Role::Siswa);

        return [$password, ['password' => $password, 'initial_password' => $password, 'must_change_password' => false]];
    }

    /**
     * Sandi awal mudah diingat; gelar dan huruf selain a-z dibuang, angka acaknya bagian yang tidak bisa ditebak.
     * - Siswa, 8 karakter: kata kedua nama (atau satu-satunya kata), paling banyak 6 huruf, lalu angka acak
     *   sampai 8 karakter. "Andi Saputra" menjadi "saputr47", "Bo Rahman" menjadi "rahman83", "Ani" menjadi "ani50371".
     * - Lainnya, 6 karakter: 4 huruf pertama nama + 2 angka acak. "Drs. Muhammad Arif, M.Pd." menjadi "muha47";
     *   nama kurang dari 4 huruf disambung dengan kata berikutnya.
     */
    public static function initialPassword(string $name, bool $student = false): string
    {
        $words = preg_split('/\s+/', Str::lower(Str::ascii(Str::before($name, ','))), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_map(fn (string $word) => preg_replace('/[^a-z]/', '', $word) ?? '',
            array_filter($words, fn (string $word) => ! in_array(rtrim($word, '.'), self::TITLES, true))));
        $words = array_values(array_filter($words));

        $letters = $student
            ? substr($words[1] ?? $words[0] ?? '', 0, 6)
            : substr(implode('', $words), 0, 4);
        $letters = $letters === '' ? 'user' : $letters;
        $digits = ($student ? 8 : 6) - strlen($letters);

        return $letters.str_pad((string) random_int(0, 10 ** $digits - 1), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $data  tervalidasi: name, identifier, dan gender/position/school_class_id sesuai peran
     * @return array{0: User, 1: string} akun dan sandi awalnya
     */
    public function __invoke(Role $role, array $data): array
    {
        [$password, $fields] = self::passwordFor($role, $data['name']);

        $user = DB::transaction(function () use ($role, $data, $fields) {
            $user = new User(['name' => $data['name'], 'username' => Str::lower($data['identifier'])]);
            $user->forceFill($fields)->save();
            $user->assignRole($role->value);

            match ($role) {
                Role::Siswa => $user->student()->create([
                    'nisn' => $data['identifier'],
                    'gender' => $data['gender'] ?? null,
                    'school_class_id' => $data['school_class_id'] ?? null,
                    'nis' => $data['nis'] ?? null,
                    'birth_place' => $data['birth_place'] ?? null,
                    'birth_date' => $data['birth_date'] ?? null,
                    'religion' => $data['religion'] ?? null,
                    'address' => $data['address'] ?? null,
                    'district' => $data['district'] ?? null,
                    'regency' => $data['regency'] ?? null,
                    'province' => $data['province'] ?? null,
                ]),
                Role::Pegawai => $user->staff()->create(['nip' => $data['identifier'], 'position' => $data['position'] ?? null]),
                Role::Pembina, Role::Admin, Role::KepalaSekolah => null,
                default => $user->teacher()->create(['nip' => $data['identifier'], 'gender' => $data['gender'] ?? null, 'position' => $data['position'] ?? null]),
            };

            return $user;
        });

        return [$user, $password];
    }
}
