<?php

namespace App\Actions;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Membuat akun beserta data guru, pegawai, atau siswa.
 * Username = NIP/NISN; sandi awal acak yang wajib diganti saat login pertama.
 */
class CreatePerson
{
    /** Huruf kecil dan angka tanpa yang mirip (o/0, l/1/i): mudah dibaca dari kertas dan diketik guru. */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /**
     * Sandi awal 6 karakter. Cukup karena hanya dipakai sekali: wajib diganti saat masuk pertama,
     * dan login dibatasi 5 percobaan per menit.
     */
    public static function initialPassword(): string
    {
        $password = '';
        for ($i = 0; $i < 6; $i++) {
            $password .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $password;
    }

    /**
     * @param  array<string, mixed>  $data  tervalidasi: name, identifier, dan gender/position/school_class_id sesuai peran
     * @return array{0: User, 1: string} akun dan sandi awalnya
     */
    public function __invoke(Role $role, array $data): array
    {
        $password = self::initialPassword();

        $user = DB::transaction(function () use ($role, $data, $password) {
            $user = new User(['name' => $data['name'], 'username' => Str::lower($data['identifier'])]);
            $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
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
                ]),
                Role::Pegawai => $user->staff()->create(['nip' => $data['identifier'], 'position' => $data['position'] ?? null]),
                Role::Pembina, Role::Admin, Role::KepalaSekolah => null,
                default => $user->teacher()->create(['nip' => $data['identifier'], 'gender' => $data['gender'] ?? null]),
            };

            return $user;
        });

        return [$user, $password];
    }
}
