<?php

namespace Tests\Unit;

use App\Actions\CreatePerson;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InitialPasswordTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function teachers(): array
    {
        return [
            'biasa' => ['Ahmad Fauzi', '/^ahma\d{2}$/'],
            'gelar depan dan belakang' => ['Drs. Muhammad Arif, M.Pd.', '/^muha\d{2}$/'],
            'hajjah' => ['Hj. Rina Sari, S.Pd.', '/^rina\d{2}$/'],
            'nama pendek' => ['Ani Lestari', '/^anil\d{2}$/'],
        ];
    }

    /** @return array<string, array{string, string}> */
    public static function students(): array
    {
        return [
            'kata kedua dipotong 6 huruf' => ['Andi Saputra', '/^saputr\d{2}$/'],
            'kata kedua pendek' => ['Andi Sau', '/^sau\d{5}$/'],
            'satu kata' => ['Ani', '/^ani\d{5}$/'],
            'apostrof' => ["Muh. Yusuf Ma'ruf", '/^yusuf\d{3}$/'],
        ];
    }

    #[DataProvider('teachers')]
    public function test_teacher_gets_four_letters_and_two_digits(string $name, string $pattern)
    {
        $this->assertMatchesRegularExpression($pattern, CreatePerson::initialPassword($name));
    }

    #[DataProvider('students')]
    public function test_student_gets_the_second_word_padded_with_digits_to_eight(string $name, string $pattern)
    {
        $password = CreatePerson::initialPassword($name, student: true);
        $this->assertSame(8, strlen($password));
        $this->assertMatchesRegularExpression($pattern, $password);
    }
}
