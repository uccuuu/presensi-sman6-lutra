<?php

namespace Tests\Unit;

use App\Actions\CreatePerson;
use PHPUnit\Framework\TestCase;

class InitialPasswordTest extends TestCase
{
    public function test_initial_password_is_six_readable_characters()
    {
        foreach (range(1, 200) as $_) {
            $this->assertMatchesRegularExpression('/^[a-hjkmnp-z2-9]{6}$/', CreatePerson::initialPassword());
        }
    }
}
