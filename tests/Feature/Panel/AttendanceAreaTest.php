<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AttendanceArea;
use App\Models\User;
use App\Notifications\AttendanceAreaChanged;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AttendanceAreaTest extends TestCase
{
    use RefreshDatabase;

    private const RING = [[120, -2], [120.001, -2], [120.001, -2.001], [120, -2.001]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Notification::fake();
    }

    private function userWith(Role $role): User
    {
        return User::factory()->create()->assignRole($role->value);
    }

    private function drawBase(User $user, array $overrides = [])
    {
        return $this->actingAs($user)->put(route('panel.area.base'), array_merge([
            'password' => 'password',
            'geojson' => ['type' => 'Polygon', 'coordinates' => [self::RING]],
            'accuracy_limit_m' => 50,
        ], $overrides));
    }

    public function test_super_admin_can_draw_the_base_area()
    {
        $superAdmin = $this->userWith(Role::SuperAdmin);

        $this->drawBase($superAdmin)->assertSessionHasNoErrors();

        $area = AttendanceArea::firstOrFail();
        $this->assertCount(5, $area->base_geojson['coordinates'][0], 'polygon ditutup otomatis');
        $this->assertSame($superAdmin->id, $area->updated_by);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'area', 'causer_id' => $superAdmin->id]);
        Notification::assertSentTo($superAdmin, AttendanceAreaChanged::class);
    }

    public function test_base_area_requires_the_correct_password()
    {
        $this->drawBase($this->userWith(Role::SuperAdmin), ['password' => 'salah'])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseCount('attendance_areas', 0);
    }

    public function test_principal_can_draw_the_base_area_but_admin_cannot()
    {
        $principal = $this->userWith(Role::KepalaSekolah);
        $this->actingAs($principal)->get(route('panel.area.draw'))->assertOk();
        $this->drawBase($principal)->assertSessionHasNoErrors();
        $this->assertNotNull(AttendanceArea::first()?->base_geojson);
        $this->drawBase($this->userWith(Role::Admin))->assertForbidden();
    }

    public function test_principal_can_expand_the_area_in_steps_of_five_meters()
    {
        $this->drawBase($this->userWith(Role::SuperAdmin));
        $principal = $this->userWith(Role::KepalaSekolah);

        $this->actingAs($principal)
            ->put(route('panel.area.expansion'), ['password' => 'password', 'expansion_m' => 15])
            ->assertSessionHasNoErrors();
        $this->assertSame(15, AttendanceArea::firstOrFail()->expansion_m);

        foreach ([7, 55, -5] as $invalid) {
            $this->actingAs($principal)
                ->put(route('panel.area.expansion'), ['password' => 'password', 'expansion_m' => $invalid])
                ->assertSessionHasErrors('expansion_m');
        }
    }

    public function test_other_roles_cannot_change_the_expansion()
    {
        $this->drawBase($this->userWith(Role::SuperAdmin));

        foreach ([Role::Admin, Role::Guru, Role::Siswa] as $role) {
            $this->actingAs($this->userWith($role))
                ->put(route('panel.area.expansion'), ['password' => 'password', 'expansion_m' => 10])
                ->assertForbidden();
        }
    }

    public function test_area_page_for_principal_and_super_admin_only()
    {
        $this->drawBase($this->userWith(Role::SuperAdmin));

        $this->actingAs($this->userWith(Role::KepalaSekolah))->get(route('panel.area.index'))
            ->assertInertia(fn ($page) => $page->component('panel/area')
                ->where('area.accuracy_limit_m', 50)
                ->where('maxExpansion', 50)->where('step', 5));
        $this->actingAs($this->userWith(Role::Admin))->get(route('panel.area.index'))->assertForbidden();

        $this->actingAs($this->userWith(Role::SuperAdmin))->get(route('panel.area.draw'))
            ->assertInertia(fn ($page) => $page->component('panel/area-draw')->where('area.accuracy_limit_m', 50));
        $this->actingAs($this->userWith(Role::Admin))->get(route('panel.area.draw'))->assertForbidden();
    }
}
