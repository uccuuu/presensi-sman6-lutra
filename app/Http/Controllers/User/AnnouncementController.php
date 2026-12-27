<?php

namespace App\Http\Controllers\User;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\SchoolClass;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use App\Support\AnnouncementFeed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Format;
use Intervention\Image\Laravel\Facades\Image;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pengumuman (FR-ANN-01, FR-ANN-02): admin dan kepala sekolah ke semua atau
 * satu jenjang, wali kelas ke kelasnya, pembina ke anggota kegiatannya.
 */
class AnnouncementController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 403);

        $data = $request->validate([
            'target_type' => ['required', Rule::in(['semua', 'jenjang', 'kelas', 'kegiatan'])],
            'target_id' => ['required_unless:target_type,semua', 'nullable', 'integer'],
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:5120', 'dimensions:max_width=4096,max_height=4096'],
        ], [], ['image' => 'gambar']);
        unset($data['image']);
        $data['target_id'] = $data['target_type'] === 'semua' ? null : (int) $data['target_id'];

        $recipients = $this->recipients($user, $data['target_type'], $data['target_id']);

        $announcement = new Announcement($data);
        $announcement->image_path = $request->hasFile('image') ? $this->storeImage($request->file('image')) : null;
        $announcement->author()->associate($user)->save();

        Notification::send($recipients->reject(fn (User $recipient) => $recipient->is($user)), new NewAnnouncement($announcement));

        activity('pengumuman')->causedBy($user)->performedOn($announcement)->log("Pengumuman \"{$announcement->title}\" dikirim");

        return $this->success("Pengumuman dikirim ke {$recipients->count()} pengguna.");
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && ($announcement->author_id === $user->id || $user->hasRole(Role::Admin->value)), 403);

        $announcement->delete();
        if ($announcement->image_path) {
            Storage::disk('local')->delete($announcement->image_path);
        }
        // Kabar yang sudah masuk ke halaman Notifikasi penerima ikut ditarik.
        DatabaseNotification::where('type', NewAnnouncement::class)->where('data->announcement_id', $announcement->id)->delete();
        activity('pengumuman')->causedBy($user)->log("Pengumuman \"{$announcement->title}\" dihapus");

        return $this->success('Pengumuman dihapus.');
    }

    /** Gambar untuk penerima, pengirim, serta admin dan kepala sekolah; selain itu 404 agar tidak bisa ditebak. */
    public function image(Request $request, Announcement $announcement): StreamedResponse
    {
        $user = $request->user() ?? abort(403);
        abort_unless($announcement->author_id === $user->id
            || $user->hasAnyRole([Role::Admin->value, Role::KepalaSekolah->value])
            || AnnouncementFeed::for($user)->whereKey($announcement->id)->exists(), 404);

        // URL memuat versi (?v=), jadi aman disimpan lama di cache peramban penerima.
        return $this->privateFile($announcement->image_path, 'private, max-age=604800, immutable');
    }

    /** Diencode ulang ke WebP sisi panjang 1600 px: membuang metadata dan isi berkas yang bukan gambar. */
    private function storeImage(UploadedFile $file): string
    {
        $path = 'announcements/'.now()->format('Y-m').'/'.Str::uuid().'.webp';
        $webp = Image::decodePath($file->getRealPath())->scaleDown(1600, 1600)->encodeUsingFormat(Format::WEBP, quality: 80);
        Storage::disk('local')->put($path, (string) $webp);

        return $path;
    }

    /**
     * Sekaligus memeriksa hak pengirim atas sasarannya; 403 bila tidak berhak.
     *
     * @return Collection<int, User>
     */
    private function recipients(User $sender, string $type, ?int $targetId): Collection
    {
        $schoolWide = $sender->hasAnyRole([Role::Admin->value, Role::KepalaSekolah->value]);

        $allowed = match ($type) {
            'semua', 'jenjang' => $schoolWide,
            'kelas' => $this->ownsClass($sender, $targetId, $schoolWide),
            default => $this->coaches($sender, $targetId, $schoolWide),
        };
        abort_unless($allowed, 403);

        if ($type === 'semua') {
            return User::where('is_active', true)->get();
        }
        if ($type === 'jenjang' && ! in_array($targetId, [10, 11, 12], true)) {
            throw ValidationException::withMessages(['target_id' => 'Jenjang harus 10, 11, atau 12.']);
        }

        return User::where('is_active', true)
            ->whereHas('student', fn ($student) => (match ($type) {
                'jenjang' => $student->whereHas('schoolClass', fn ($class) => $class->where('grade', $targetId)
                    ->inActiveYear()),
                'kelas' => $student->where('school_class_id', $targetId),
                default => $student->whereHas('activities', fn ($activity) => $activity->whereKey($targetId)),
            })->where('status', 'aktif'))
            ->get();
    }

    private function ownsClass(User $sender, ?int $classId, bool $schoolWide): bool
    {
        $class = SchoolClass::find($classId);

        return $class !== null && ($schoolWide
            || ($sender->hasRole(Role::WaliKelas->value) && $class->homeroom_teacher_id !== null && $class->homeroom_teacher_id === $sender->teacher?->id));
    }

    private function coaches(User $sender, ?int $activityId, bool $schoolWide): bool
    {
        $activity = Activity::find($activityId);

        return $activity !== null && ($schoolWide || $activity->coach_id === $sender->id);
    }
}
