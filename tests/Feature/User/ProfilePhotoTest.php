<?php

namespace Tests\Feature\User;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Intervention\Image\Laravel\Facades\Image;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    public function test_user_sets_own_photo_cropped_to_pasfoto_2x3_webp_and_others_can_see_it()
    {
        $student = User::factory()->create()->assignRole(Role::Siswa->value);
        $teacher = User::factory()->create()->assignRole(Role::Guru->value);

        $this->actingAs($student)->post(route('profil.photo.update'), ['photo' => UploadedFile::fake()->image('me.jpg', 900, 600)])
            ->assertSessionHasNoErrors();

        $path = $student->refresh()->avatar_path;
        Storage::disk('local')->assertExists($path);
        $image = Image::decode(Storage::disk('local')->get($path));
        $this->assertSame([400, 600], [$image->width(), $image->height()]);
        $this->assertStringStartsWith('/pengguna/'.$student->id.'/foto?v=', $student->avatar);

        // Semua pengguna yang masuk boleh melihat; tamu tidak.
        $this->actingAs($teacher)->get($student->avatar)->assertOk();
        auth()->logout();
        $this->get($student->avatar)->assertRedirect(route('login'));
    }

    public function test_replacing_and_deleting_remove_the_old_file_and_path_is_never_shared()
    {
        $user = User::factory()->create()->assignRole(Role::Guru->value);
        $this->actingAs($user)->post(route('profil.photo.update'), ['photo' => UploadedFile::fake()->image('a.png', 400, 400)]);
        $first = $user->refresh()->avatar_path;
        $this->actingAs($user)->post(route('profil.photo.update'), ['photo' => UploadedFile::fake()->image('b.png', 400, 400)]);
        Storage::disk('local')->assertMissing($first);

        $this->actingAs($user)->get(route('profil'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.avatar', $user->refresh()->avatar)
            ->missing('auth.user.avatar_path'));

        $second = $user->avatar_path;
        $this->actingAs($user)->delete(route('profil.photo.destroy'));
        Storage::disk('local')->assertMissing($second);
        $this->assertNull($user->refresh()->avatar);
    }

    public function test_rejects_non_images_and_tiny_images()
    {
        $user = User::factory()->create()->assignRole(Role::Siswa->value);

        foreach ([UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'), UploadedFile::fake()->image('g.gif', 400, 400), UploadedFile::fake()->image('s.jpg', 100, 100)] as $file) {
            $this->actingAs($user)->post(route('profil.photo.update'), ['photo' => $file])->assertSessionHasErrors('photo');
        }

        $this->assertNull($user->refresh()->avatar_path);
    }
}
