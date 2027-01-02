<?php

namespace Tests\Feature\User;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Journal;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image;
use Tests\TestCase;

class JournalAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private SchoolClass $classA;

    private SchoolClass $classB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $this->classA = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        $this->classB = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'XI-1', 'grade' => 11]);
    }

    private function teacher(Role ...$extra): User
    {
        $user = User::factory()->create()->assignRole(Role::Guru->value, ...array_map(fn ($r) => $r->value, $extra));
        $user->teacher()->create(['nip' => fake()->unique()->numerify('19########')]);

        return $user;
    }

    private function student(SchoolClass $class, string $status = 'aktif'): User
    {
        $user = User::factory()->create()->assignRole(Role::Siswa->value);
        $user->student()->create(['nisn' => fake()->unique()->numerify('00########'), 'gender' => 'L', 'school_class_id' => $class->id, 'status' => $status]);

        return $user;
    }

    public function test_teacher_writes_and_edits_only_own_journal()
    {
        $teacher = $this->teacher();
        $this->classA->schedules()->create(['teacher_id' => $teacher->teacher?->id, 'subject_id' => Subject::create(['name' => 'Matematika'])->id, 'day' => min(6, today()->isoWeekday()), 'period' => 2, 'starts_at' => '08:15', 'ends_at' => '09:00']);
        $this->actingAs($teacher)->post(route('journals.store'), ['date' => today()->toDateString(), 'school_class_id' => $this->classB->id, 'period' => 1, 'material' => 'x'])
            ->assertSessionHasErrors('school_class_id');
        $entry = ['date' => today()->toDateString(), 'school_class_id' => $this->classA->id, 'period' => 2, 'material' => 'Persamaan kuadrat'];

        $this->actingAs($teacher)->post(route('journals.store'), $entry)->assertSessionHasNoErrors();
        $journal = Journal::firstOrFail();
        $this->assertSame($teacher->teacher?->id, $journal->teacher_id);
        $this->assertSame(today()->isSunday() ? null : 'Matematika', $journal->subject?->name);

        // Satu jam pelajaran satu jurnal; jurnalnya sendiri tetap bisa diubah.
        $this->actingAs($teacher)->post(route('journals.store'), $entry)->assertSessionHasErrors('period');
        $this->actingAs($teacher)->put(route('journals.update', $journal), [...$entry, 'material' => 'Akar persamaan'])->assertSessionHasNoErrors();
        $this->assertSame('Akar persamaan', $journal->fresh()?->material);

        $this->actingAs($this->teacher())->put(route('journals.update', $journal), $entry)->assertForbidden();
        $this->actingAs($teacher)->post(route('journals.store'), [...$entry, 'date' => today()->addDay()->toDateString()])->assertSessionHasErrors('date');

        $student = $this->student($this->classA);
        $this->actingAs($student)->post(route('journals.store'), $entry)->assertForbidden();
    }

    public function test_announcement_reaches_only_its_target()
    {
        Notification::fake();
        $inA = $this->student($this->classA);
        $inB = $this->student($this->classB);
        $graduated = $this->student($this->classA, 'lulus');
        $admin = User::factory()->create()->assignRole(Role::Admin->value);

        $this->actingAs($admin)->post(route('announcements.store'), ['target_type' => 'jenjang', 'target_id' => 10, 'title' => 'Ujian', 'body' => 'Senin'])->assertSessionHasNoErrors();

        Notification::assertSentTo($inA, NewAnnouncement::class);
        Notification::assertNotSentTo([$inB, $graduated], NewAnnouncement::class);
        $this->assertSame(1, Announcement::count());
    }

    public function test_teachers_announce_to_anyone_but_outside_coaches_only_to_their_own_members()
    {
        Notification::fake();
        $homeroom = $this->teacher(Role::WaliKelas);
        $this->classA->update(['homeroom_teacher_id' => $homeroom->teacher?->id]);
        $student = $this->student($this->classA);
        $post = fn (User $user, string $type, ?int $id) => $this->actingAs($user)->post(route('announcements.store'), ['target_type' => $type, 'target_id' => $id, 'title' => 'Info', 'body' => 'Isi']);

        $post($homeroom, 'kelas', $this->classA->id)->assertSessionHasNoErrors();
        Notification::assertSentTo($student, NewAnnouncement::class);
        $post($homeroom, 'kelas', $this->classB->id)->assertSessionHasNoErrors();
        $post($homeroom, 'semua', null)->assertSessionHasNoErrors();

        $coach = User::factory()->create()->assignRole(Role::Pembina->value);
        $activity = Activity::create(['name' => 'Pramuka', 'type' => 'ekstrakurikuler', 'coach_id' => $coach->id]);
        $activity->members()->attach($student->student?->id);
        $otherActivity = Activity::create(['name' => 'PMR', 'type' => 'ekstrakurikuler', 'coach_id' => null]);

        $post($coach, 'kegiatan', $activity->id)->assertSessionHasNoErrors();
        $post($coach, 'kegiatan', $otherActivity->id)->assertForbidden();
        $post($coach, 'semua', null)->assertForbidden();
        $post($coach, 'kelas', $this->classA->id)->assertForbidden();
        $post($homeroom, 'kegiatan', $otherActivity->id)->assertSessionHasNoErrors();
    }

    public function test_only_students_marked_as_osis_announce_and_everyone_sees_who_sent_it()
    {
        $osis = $this->student($this->classA)->assignRole(Role::Osis->value);
        $osis->update(['name' => 'Andi Saputra']);
        $student = $this->student($this->classB);
        $activity = Activity::create(['name' => 'Pramuka', 'type' => 'ekstrakurikuler', 'coach_id' => null]);
        $post = fn (User $user, string $type, ?int $id = null) => $this->actingAs($user)->post(route('announcements.store'), ['target_type' => $type, 'target_id' => $id, 'title' => 'Class meeting', 'body' => 'Lomba antarkelas']);

        $post($student, 'semua')->assertForbidden();
        $this->actingAs($student)->get(route('announcements.create'))->assertForbidden();
        $post($osis, 'kegiatan', $activity->id)->assertForbidden();
        $this->actingAs($osis)->get(route('announcements.create'))->assertInertia(fn ($page) => $page
            ->component('panel/announcements')->where('panel', false)->has('classes', 2)->has('activities', 0));
        foreach (['semua' => null, 'jenjang' => 11, 'kelas' => $this->classB->id] as $type => $id) {
            $post($osis, $type, $id)->assertSessionHasNoErrors();
        }

        $this->actingAs($student)->get(route('announcements.index'))->assertInertia(fn ($page) => $page
            ->has('announcements', 3)->where('canCreate', false)
            ->where('announcements.0.sender', ['name' => 'Andi Saputra', 'role' => 'OSIS']));
        $this->assertStringStartsWith('Andi Saputra (OSIS): ', $student->notifications()->firstOrFail()->data['body']);

        // Pengurus OSIS hanya menghapus kirimannya sendiri; admin melihat dan bisa menghapus semuanya.
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $post($admin, 'semua');
        $this->actingAs($osis)->delete(route('announcements.destroy', Announcement::where('author_id', $admin->id)->firstOrFail()))->assertForbidden();
        $this->actingAs($admin)->get(route('panel.announcements.index'))->assertInertia(fn ($page) => $page->has('sent', 4)->where('sent.0.editable', true));
        $this->actingAs($admin)->delete(route('announcements.destroy', Announcement::where('author_id', $osis->id)->firstOrFail()))->assertSessionHasNoErrors();

        // Setelah izinnya dicabut ia tidak bisa mengirim lagi, tetapi pengumuman lamanya tetap berlabel OSIS.
        $osis->removeRole(Role::Osis->value);
        $post($osis->fresh() ?? $osis, 'semua')->assertForbidden();
        $this->assertSame('OSIS', Announcement::where('author_id', $osis->id)->firstOrFail()->sender()['role']);
    }

    public function test_announcement_image_is_reencoded_and_only_visible_to_its_recipients()
    {
        Storage::fake('local');
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $inClass = User::factory()->create()->assignRole(Role::Siswa->value);
        $inClass->student()->create(['nisn' => '0070000001', 'gender' => 'L', 'school_class_id' => $this->classA->id]);
        $otherClass = User::factory()->create()->assignRole(Role::Siswa->value);
        $otherClass->student()->create(['nisn' => '0070000002', 'gender' => 'P', 'school_class_id' => $this->classB->id]);

        $this->actingAs($admin)->post(route('announcements.store'), [
            'target_type' => 'kelas', 'target_id' => $this->classA->id, 'title' => 'Jadwal ujian', 'body' => 'Lihat gambar',
            'image' => UploadedFile::fake()->image('jadwal.png', 2400, 1200),
        ])->assertSessionHasNoErrors();

        $announcement = Announcement::firstOrFail();
        Storage::disk('local')->assertExists($announcement->image_path);
        $this->assertStringEndsWith('.webp', $announcement->image_path);
        $image = Image::decode(Storage::disk('local')->get($announcement->image_path));
        $this->assertSame([1600, 800], [$image->width(), $image->height()]);

        $this->actingAs($inClass)->get(route('announcements.index'))->assertInertia(fn ($page) => $page->where('announcements.0.image', $announcement->image));
        $this->actingAs($inClass)->get($announcement->image)->assertOk();
        $this->actingAs($admin)->get($announcement->image)->assertOk();
        $this->actingAs($otherClass)->get($announcement->image)->assertNotFound();

        $this->actingAs($admin)->post(route('announcements.store'), [
            'target_type' => 'semua', 'title' => 'X', 'body' => 'Y', 'image' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('image');

        $this->actingAs($admin)->delete(route('announcements.destroy', $announcement));
        Storage::disk('local')->assertMissing($announcement->image_path);
    }

    public function test_sender_can_correct_an_announcement_while_still_allowed_to_announce()
    {
        Storage::fake('local');
        $osis = $this->student($this->classA)->assignRole(Role::Osis->value);
        $student = $this->student($this->classB);
        $this->actingAs($osis)->post(route('announcements.store'), ['target_type' => 'semua', 'title' => 'Rapat jam 9', 'body' => 'Di aula', 'image' => UploadedFile::fake()->image('a.png')]);
        $announcement = Announcement::firstOrFail();
        $image = $announcement->image_path;
        $edit = fn (User $user, array $data = []) => $this->actingAs($user)->put(route('announcements.update', $announcement), ['title' => 'Rapat jam 10', 'body' => 'Di lapangan', ...$data]);

        $edit($student)->assertForbidden();
        $this->travel(5)->minutes();
        $edit($osis)->assertSessionHasNoErrors();
        $this->assertSame($image, $announcement->refresh()->image_path, 'gambar lama tetap bila tidak diganti');
        $this->assertSame(1, $student->notifications()->count(), 'tidak ada notifikasi baru');
        $this->assertSame('Rapat jam 10', $student->notifications()->firstOrFail()->data['title']);
        $this->assertStringEndsWith('(OSIS): Di lapangan', $student->notifications()->firstOrFail()->data['body']);
        $this->actingAs($student)->get(route('announcements.index'))->assertInertia(fn ($page) => $page
            ->where('announcements.0.title', 'Rapat jam 10')->where('announcements.0.edited', true));

        $edit($osis, ['remove_image' => true])->assertSessionHasNoErrors();
        $this->assertNull($announcement->refresh()->image_path);
        Storage::disk('local')->assertMissing($image);

        // Bukan pengurus lagi: isi pengumuman lamanya tidak bisa diubah, hanya dihapus.
        $osis->removeRole(Role::Osis->value);
        $edit($osis->fresh() ?? $osis)->assertForbidden();
        $this->actingAs($osis)->delete(route('announcements.destroy', $announcement))->assertSessionHasNoErrors();
    }

    public function test_sender_can_retract_an_announcement_from_every_recipient()
    {
        $homeroom = $this->teacher(Role::WaliKelas);
        $this->classA->update(['homeroom_teacher_id' => $homeroom->teacher?->id]);
        $student = $this->student($this->classA);

        $this->actingAs($homeroom)->post(route('announcements.store'), ['target_type' => 'kelas', 'target_id' => $this->classA->id, 'title' => 'Salah kirim', 'body' => 'Isi']);
        $announcement = Announcement::firstOrFail();
        $this->assertSame('/pengumuman', $student->notifications()->firstOrFail()->data['url']);
        $this->actingAs($homeroom)->get(route('homeroom.announcement'))->assertInertia(fn ($page) => $page
            ->where('sent.0.title', 'Salah kirim')->where('sent.0.target', 'Kelas X-1'));

        $this->actingAs($student)->delete(route('announcements.destroy', $announcement))->assertForbidden();
        $this->actingAs($homeroom)->delete(route('announcements.destroy', $announcement))->assertSessionHasNoErrors();

        $this->assertModelMissing($announcement);
        $this->assertSame(0, $student->notifications()->count());
    }
}
