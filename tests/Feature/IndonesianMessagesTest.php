<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class IndonesianMessagesTest extends TestCase
{
    public function test_validation_messages_are_in_indonesian()
    {
        app()->setLocale('id');

        $errors = Validator::make(['username' => ''], ['username' => 'required'])->errors();

        $this->assertSame('NIP/NISN wajib diisi.', $errors->first('username'));
        $this->assertSame('NIP/NISN atau kata sandi salah.', __('auth.failed'));
    }
}
