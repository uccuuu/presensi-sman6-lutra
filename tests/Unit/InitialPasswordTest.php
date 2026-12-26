<?php

namespace Tests\Unit;

use App\Actions\CreatePerson;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InitialPasswordTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function names(): array
    {
        return [
            'biasa' => ['Ahmad Fauzi', 'ahma'],
            'gelar depan dan belakang' => ['Drs. Muhammad Arif, M.Pd.', 'muha'],
            'hajjah' => ['Hj. Rina Sari, S.Pd.', 'rina'],
            'nama pendek' => ['Ani Lestari', 'anil'],
            'apostrof' => ["Muh. Yusuf Ma'ruf", 'muhy'],
        ];
    }

    #[DataProvider('names')]
    public function test_four_letters_of_the_name_and_two_digits(string $name, string $prefix)
    {
        $this->assertMatchesRegularExpression("/^{$prefix}\\d{2}$/", CreatePerson::initialPassword($name));
    }
}
