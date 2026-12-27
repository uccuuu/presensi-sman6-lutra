<?php

namespace Tests\Unit;

use App\Support\StudentAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StudentAddressTest extends TestCase
{
    /** @return array<string, array{?string, ?string}> */
    public static function addresses(): array
    {
        return [
            'lengkap dengan Kec.' => ['Jl. Poros Masamba, Desa Baloli, Kec. Masamba, Kab. Luwu Utara, Sulawesi Selatan', 'Jl. Poros Masamba, Desa Baloli, Kec. Masamba'],
            'Kecamatan ditulis penuh' => ['Dusun Amassangan, Kecamatan Malangke Barat, Kabupaten Luwu Utara', 'Dusun Amassangan, Kecamatan Malangke Barat'],
            'tanpa Kec., ada Kab.' => ['Desa Baloli, Masamba, Kab. Luwu Utara, Prov. Sulawesi Selatan', 'Desa Baloli, Masamba'],
            'tanpa penanda kecuali provinsi' => ['Desa Baloli, Masamba, Sulawesi Selatan', 'Desa Baloli, Masamba'],
            'tanpa penanda' => ['Desa Baloli, Masamba', 'Desa Baloli, Masamba'],
            'kosong' => [null, null],
            'kota bukan di awal tidak dipotong' => ['Kota Baru, Kec. Masamba', 'Kota Baru, Kec. Masamba'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_card_shows_the_address_up_to_the_district(?string $address, ?string $expected)
    {
        $this->assertSame($expected, StudentAddress::upToDistrict($address));
    }
}
