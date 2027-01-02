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
use App\Support\StoredImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Laravel\Facades\Image;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pengumuman (FR-ANN-01, FR-ANN-02): admin, kepala sekolah, guru, dan pengurus OSIS ke semua, jenjang, atau kelas;
 * pembina dari luar sekolah hanya ke anggota kegiatannya. Tanpa persetujuan, dengan nama pengirim di tiap pengumuman.
 */
class AnnouncementController extends Controller
{
    private const CONTENT_RULES = [
        'title' => ['required', 'string', 'max:150'],
        'body' => ['required', 'string', 'max:5000'],
        'image' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:5120', 'dimensions:max_width=4096,max_height=4096'],
    ];

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 403);

        $data = $request->validate([
            'target_type' => ['required', Rule::in(['semua', 'jenjang', 'kelas', 'kegiatan'])],
            'target_id' => ['required_unless:target_type,semua', 'nullable', 'integer'],
            ...self::CONTENT_RULES,
        ], [], ['image' => 'gambar']);
        unset($data['image']);
        $data['target_id'] = $data['target_type'] === 'semua' ? null : (int) $data['target_id'];

        $recipients = $this->recipients($user, $data['target_type'], $data['target_id']);

        $announcement = new Announcement($data);
        $announcement->image_path = $this->storeImage($request);
        $announcement->author()->associate($user)->save();

        Notification::send($recipients->reject(fn (User $recipient) => $recipient->is($user)), new NewAnnouncement($announcement));

        activity('pengumuman')->causedBy($user)->performedOn($announcement)->log("Pengumuman \"{$announcement->title}\" dikirim");

        return $this->success("Pengumuman dikirim ke {$recipients->count()} pengguna.");
    }

    /** Isi dan gambar bisa diperbaiki; penerimanya tetap, karena notifikasinya sudah terkirim ke mereka. */
    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $user = $this->manager($request, $announcement);
        // Yang izinnya sudah dicabut (mis. bukan pengurus OSIS lagi) hanya bisa menghapus.
        abort_unless($announcement->target_type === 'kegiatan'
            ? Activity::sendableBy($user)->whereKey($announcement->target_id)->exists()
            : $user->can('announce'), 403);
        $data = $request->validate([...self::CONTENT_RULES, 'remove_image' => ['boolean']], [], ['image' => 'gambar']);

        $old = $announcement->image_path;
        $announcement->fill(['title' => $data['title'], 'body' => $data['body']]);
        $announcement->image_path = $this->storeImage($request) ?? ($request->boolean('remove_image') ? null : $old);
        $announcement->save();
        if ($old && $old !== $announcement->image_path) {
            Storage::disk('local')->delete($old);
        }

        // Kabar di halaman Notifikasi penerima ikut berubah, tanpa notifikasi baru.
        $content = (new NewAnnouncement($announcement))->toArray($user);
        $this->sentNotifications($announcement)->update(['data->title' => $content['title'], 'data->body' => $content['body']]);
        activity('pengumuman')->causedBy($user)->performedOn($announcement)->log("Pengumuman \"{$announcement->title}\" diubah");

        return $this->success('Pengumuman diperbarui.');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        $user = $this->manager($request, $announcement);

        $announcement->delete();
        if ($announcement->image_path) {
            Storage::disk('local')->delete($announcement->image_path);
        }
        // Kabar yang sudah masuk ke halaman Notifikasi penerima ikut ditarik.
        $this->sentNotifications($announcement)->delete();
        activity('pengumuman')->causedBy($user)->log("Pengumuman \"{$announcement->title}\" dihapus");

        return $this->success('Pengumuman dihapus.');
    }

    /** Pengirim mengelola pengumumannya sendiri; admin semua pengumuman. */
    private function manager(Request $request, Announcement $announcement): User
    {
        $user = $request->user() ?? abort(403);
        abort_unless($announcement->author_id === $user->id || $user->hasRole(Role::Admin->value), 403);

        return $user;
    }

    private function storeImage(Request $request): ?string
    {
        $image = $request->file('image');

        return $image ? StoredImage::put(Image::decodePath($image->getRealPath())->scaleDown(1600, 1600), 'announcements/'.now()->format('Y-m')) : null;
    }

    /** @return Builder<DatabaseNotification> */
    private function sentNotifications(Announcement $announcement): Builder
    {
        return DatabaseNotification::where('type', NewAnnouncement::class)->where('data->announcement_id', $announcement->id);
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

    /**
     * Sekaligus memeriksa hak pengirim atas sasarannya; 403 bila tidak berhak.
     *
     * @return Collection<int, User>
     */
    private function recipients(User $sender, string $type, ?int $targetId): Collection
    {
        abort_unless(match ($type) {
            'kegiatan' => Activity::sendableBy($sender)->whereKey($targetId)->exists(),
            'kelas' => $sender->can('announce') && SchoolClass::inActiveYear()->whereKey($targetId)->exists(),
            default => $sender->can('announce'),
        }, 403);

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
}
