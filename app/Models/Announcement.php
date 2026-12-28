<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string|null $image_path
 * @property-read string|null $image
 */
#[Fillable(['target_type', 'target_id', 'title', 'body'])]
#[Hidden(['image_path'])]
class Announcement extends Model
{
    /** @var list<string> */
    protected $appends = ['image'];

    /**
     * Alamat gambar lewat rute yang memeriksa penerima; berkasnya sendiri tidak bisa dibuka langsung.
     *
     * @return Attribute<string|null, never>
     */
    protected function image(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->image_path
            ? route('announcements.image', ['announcement' => $this->id, 'v' => substr(md5($this->image_path), 0, 8)], false)
            : null);
    }

    /** Nama penerima, mis. "Kelas 10" atau "Kelas X-1". */
    public function targetLabel(): string
    {
        return match ($this->target_type) {
            'semua' => 'Semua',
            'jenjang' => "Kelas {$this->target_id}",
            'kelas' => 'Kelas '.(SchoolClass::find($this->target_id)->name ?? '-'),
            default => Activity::find($this->target_id)->name ?? 'Kelas kegiatan',
        };
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
