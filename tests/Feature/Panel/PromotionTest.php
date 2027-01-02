<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\PromotionClass;
use App\Models\PromotionPeriod;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\PromotionOpened;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PromotionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private AcademicYear $old;

    private AcademicYear $new;

    private SchoolClass $x1;

    private SchoolClass $xii;

    private SchoolClass $xi1;

    private SchoolClass $x1new;

    private User $wali;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Notification::fake();
        $this->admin = User::factory()->create()->assignRole(Role::Admin->value);
        $this->old = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $this->new = AcademicYear::create(['name' => '2027/2028', 'starts_on' => '2027-07-12', 'ends_on' => '2028-06-30', 'is_active' => false]);
        $this->wali = User::factory()->create()->assignRole(Role::Guru->value, Role::WaliKelas->value);
        $teacher = $this->wali->teacher()->create(['nip' => '198001012005011001']);
        $this->x1 = SchoolClass::create(['academic_year_id' => $this->old->id, 'name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => $teacher->id]);
        $this->xii = SchoolClass::create(['academic_year_id' => $this->old->id, 'name' => 'XII-1', 'grade' => 12]);
        $this->xi1 = SchoolClass::create(['academic_year_id' => $this->new->id, 'name' => 'XI-1', 'grade' => 11]);
        $this->x1new = SchoolClass::create(['academic_year_id' => $this->new->id, 'name' => 'X-1', 'grade' => 10]);
    }

    private function student(SchoolClass $class, string $nisn): Student
    {
        $user = User::factory()->create()->assignRole(Role::Siswa->value);

        return $user->student()->create(['nisn' => $nisn, 'gender' => 'L', 'school_class_id' => $class->id]);
    }

    private function openPeriod(): PromotionPeriod
    {
        $this->actingAs($this->admin)->post(route('panel.promotions.open'), [
            'to_year_id' => $this->new->id,
            'mapping' => [
                $this->x1->id => ['next_class_id' => $this->xi1->id, 'repeat_class_id' => $this->x1new->id],
                $this->xii->id => ['next_class_id' => null, 'repeat_class_id' => null],
            ],
        ])->assertSessionHasNoErrors();

        return PromotionPeriod::open() ?? $this->fail('periode tidak terbuka');
    }

    private function row(PromotionPeriod $period, SchoolClass $class): PromotionClass
    {
        return $period->classes()->where('school_class_id', $class->id)->firstOrFail();
    }

    public function test_full_flow_moves_students_and_activates_the_new_year()
    {
        $naik = $this->student($this->x1, '0071000001');
        $tinggal = $this->student($this->x1, '0071000002');
        $pindah = $this->student($this->x1, '0071000003');
        $lulus = $this->student($this->xii, '0071000004');
        $keluar = $this->student($this->xii, '0071000005');

        $period = $this->openPeriod();
        Notification::assertSentTo($this->wali, PromotionOpened::class);

        $this->actingAs($this->wali)->put(route('promotions.decide', $this->row($period, $this->x1)), ['decisions' => [
            ['student_id' => $naik->id, 'decision' => 'naik'],
            ['student_id' => $tinggal->id, 'decision' => 'tidak_naik', 'note' => 'Nilai belum tuntas'],
            ['student_id' => $pindah->id, 'decision' => 'pindah', 'note' => 'Ikut orang tua'],
        ]])->assertSessionHasNoErrors();

        // Kelas XII tanpa wali kelas diisi admin.
        $this->actingAs($this->admin)->put(route('promotions.decide', $this->row($period, $this->xii)), ['decisions' => [
            ['student_id' => $lulus->id, 'decision' => 'lulus'],
            ['student_id' => $keluar->id, 'decision' => 'keluar'],
        ]])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post(route('panel.promotions.process'))->assertRedirect(route('panel.students.index'));

        $this->assertSame($this->xi1->id, $naik->fresh()?->school_class_id);
        $this->assertSame($this->x1new->id, $tinggal->fresh()?->school_class_id);
        $this->assertSame('pindah', $pindah->fresh()?->status);
        $this->assertSame('lulus', $lulus->fresh()?->status);
        $this->assertSame('keluar', $keluar->fresh()?->status);
        $this->assertFalse((bool) $lulus->user()->value('is_active'));
        $this->assertTrue((bool) $this->new->fresh()?->is_active);
        $this->assertFalse((bool) $this->old->fresh()?->is_active);
        $this->assertNull(PromotionPeriod::open());
        $this->assertDatabaseHas('activity_log', ['description' => 'Kenaikan kelas diproses ke tahun ajaran 2027/2028']);
    }

    public function test_process_waits_for_every_class_and_decisions_lock_after_submit()
    {
        $a = $this->student($this->x1, '0071000001');
        $this->student($this->xii, '0071000002');
        $period = $this->openPeriod();
        $row = $this->row($period, $this->x1);

        $this->actingAs($this->wali)->put(route('promotions.decide', $row), ['decisions' => [['student_id' => $a->id, 'decision' => 'naik']]])->assertSessionHasNoErrors();
        $this->actingAs($this->wali)->put(route('promotions.decide', $row), ['decisions' => [['student_id' => $a->id, 'decision' => 'tidak_naik']]])->assertStatus(409);

        $this->actingAs($this->admin)->post(route('panel.promotions.process'))->assertSessionHasErrors(['period' => 'Belum dikonfirmasi: XII-1.']);
        $this->assertTrue((bool) $this->old->fresh()?->is_active);

        $this->actingAs($this->admin)->put(route('panel.promotions.reopen', $row))->assertSessionHasNoErrors();
        $this->actingAs($this->wali)->put(route('promotions.decide', $row), ['decisions' => [['student_id' => $a->id, 'decision' => 'tidak_naik']]])->assertSessionHasNoErrors();
    }

    public function test_decisions_are_validated_and_scoped_to_the_homeroom_teacher()
    {
        $a = $this->student($this->x1, '0071000001');
        $b = $this->student($this->x1, '0071000002');
        $other = $this->student($this->xii, '0071000003');
        $period = $this->openPeriod();
        $row = $this->row($period, $this->x1);

        // Semua siswa wajib diputuskan, siswa kelas lain ditolak, kelas X tidak bisa "lulus".
        $this->actingAs($this->wali)->put(route('promotions.decide', $row), ['decisions' => [['student_id' => $a->id, 'decision' => 'naik']]])->assertSessionHasErrors('decisions');
        $this->actingAs($this->wali)->put(route('promotions.decide', $row), ['decisions' => [
            ['student_id' => $a->id, 'decision' => 'naik'], ['student_id' => $other->id, 'decision' => 'naik'],
        ]])->assertSessionHasErrors('decisions.1.student_id');
        $this->actingAs($this->wali)->put(route('promotions.decide', $row), ['decisions' => [
            ['student_id' => $a->id, 'decision' => 'lulus'], ['student_id' => $b->id, 'decision' => 'naik'],
        ]])->assertSessionHasErrors('decisions.0.decision');

        // Wali kelas lain dan siswa tidak berhak.
        $otherWali = User::factory()->create()->assignRole(Role::Guru->value, Role::WaliKelas->value);
        $this->actingAs($otherWali)->put(route('promotions.decide', $this->row($period, $this->xii)), ['decisions' => [['student_id' => $other->id, 'decision' => 'lulus']]])->assertForbidden();
        $this->actingAs($this->wali)->put(route('promotions.decide', $this->row($period, $this->xii)), ['decisions' => [['student_id' => $other->id, 'decision' => 'lulus']]])->assertForbidden();
        $this->actingAs($a->user)->get(route('panel.promotions.index'))->assertForbidden();
    }

    public function test_open_requires_target_classes_from_the_new_year()
    {
        $this->actingAs($this->admin)->post(route('panel.promotions.open'), [
            'to_year_id' => $this->new->id,
            'mapping' => [
                $this->x1->id => ['next_class_id' => $this->xii->id],
                $this->xii->id => [],
            ],
        ])->assertSessionHasErrors('mapping.'.$this->x1->id.'.next_class_id');

        $this->actingAs($this->admin)->post(route('panel.promotions.open'), [
            'to_year_id' => $this->new->id,
            'mapping' => [$this->xii->id => []],
        ])->assertSessionHasErrors('mapping.'.$this->x1->id.'.next_class_id');

        $this->assertNull(PromotionPeriod::open());
    }

    public function test_tidak_naik_needs_a_repeat_class_and_cancel_removes_the_period()
    {
        $a = $this->student($this->xii, '0071000001');
        $period = $this->openPeriod();

        $this->actingAs($this->admin)->put(route('promotions.decide', $this->row($period, $this->xii)), ['decisions' => [['student_id' => $a->id, 'decision' => 'tidak_naik']]])
            ->assertSessionHasErrors('decisions');

        $this->actingAs($this->admin)->delete(route('panel.promotions.cancel'))->assertSessionHasNoErrors();
        $this->assertNull(PromotionPeriod::open());
        $this->assertDatabaseCount('promotion_classes', 0);
    }

    public function test_pages_show_the_open_form_progress_and_the_homeroom_list()
    {
        $a = $this->student($this->x1, '0071000001');

        $this->actingAs($this->admin)->get(route('panel.promotions.index'))
            ->assertInertia(fn ($page) => $page->component('panel/promotion')
                ->where('period', null)
                ->has('classes', 2)
                ->where('years.0.name', '2027/2028'));

        $this->actingAs($this->wali)->get(route('homeroom.promotion'))
            ->assertInertia(fn ($page) => $page->component('teacher/promotion')->where('promotion', null));

        $period = $this->openPeriod();
        $row = $this->row($period, $this->x1);

        $this->actingAs($this->admin)->get(route('panel.promotions.index'))
            ->assertInertia(fn ($page) => $page->where('period.to_year', '2027/2028')
                ->where('period.classes.0.class', 'X-1')
                ->where('period.classes.0.next', 'XI-1')
                ->where('period.classes.0.submitted_at', null));

        $this->actingAs($this->wali)->get(route('homeroom'))
            ->assertInertia(fn ($page) => $page->where('promotion.submitted', false));
        $this->actingAs($this->wali)->get(route('homeroom.promotion'))
            ->assertInertia(fn ($page) => $page->where('promotion.next', 'XI-1')
                ->where('promotion.repeat', 'X-1')
                ->where('students.0.id', $a->id)
                ->where('students.0.decision', null));

        $this->actingAs($this->admin)->get(route('panel.promotions.edit', $row))
            ->assertInertia(fn ($page) => $page->component('panel/promotion-class')->where('promotion.class', 'X-1'));
    }

    public function test_last_years_classes_can_still_be_reported_after_promotion()
    {
        $up = $this->student($this->x1, '0070000001');
        $graduate = $this->student($this->xii, '0070000002');
        foreach ([$up, $graduate] as $student) {
            $student->user?->dailyStatuses()->create(['date' => '2027-03-01', 'status' => 'hadir']);
        }
        $this->actingAs($this->admin)->post(route('panel.promotions.open'), ['to_year_id' => $this->new->id, 'mapping' => [
            $this->x1->id => ['next_class_id' => $this->xi1->id, 'repeat_class_id' => $this->x1new->id], $this->xii->id => ['next_class_id' => null, 'repeat_class_id' => null]]])->assertSessionHasNoErrors();
        foreach ([[$this->x1, $up, 'naik'], [$this->xii, $graduate, 'lulus']] as [$class, $student, $decision]) {
            $this->actingAs($this->admin)->put(route('promotions.decide', PromotionClass::where('school_class_id', $class->id)->firstOrFail()),
                ['decisions' => [['student_id' => $student->id, 'decision' => $decision]]])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->admin)->post(route('panel.promotions.process'))->assertSessionHasNoErrors();
        $this->travelTo('2027-08-02 08:00');

        $query = ['group' => 'kelas', 'year' => $this->old->id, 'from' => '2026-07-13', 'to' => '2027-06-30'];
        $this->actingAs($this->admin)->get(route('panel.reports.index', [...$query, 'scope' => 'semua']))->assertInertia(fn ($page) => $page
            ->where('title', 'Rekap Presensi Siswa Semua Kelas (2026/2027)')->has('classes', 2)->has('years', 2)
            ->where('rows.0.1', 'X-1')->where('rows.1.1', 'XII-1')->where('people', 2));
        $this->actingAs($this->admin)->get(route('panel.reports.index', [...$query, 'school_class_id' => $this->x1->id]))->assertInertia(fn ($page) => $page
            ->where('title', 'Rekap Presensi Siswa Kelas X-1 (2026/2027)')->where('year', $this->old->id)->where('rows.0.1', $up->user?->name));
        // Tanpa pilihan tahun: tahun ajaran yang aktif.
        $this->actingAs($this->admin)->get(route('panel.reports.index', ['group' => 'kelas', 'scope' => 'semua']))->assertInertia(fn ($page) => $page
            ->where('people', 1)->where('rows.0.1', 'XI-1'));
    }
}
