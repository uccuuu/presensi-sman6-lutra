<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'type', 'coach_id'])]
class Activity extends Model
{
    /**
     * Kegiatan yang anggotanya boleh dikirimi pengumuman oleh pengguna ini: semua untuk admin, kepala sekolah, dan guru;
     * selain itu hanya kegiatan yang dibinanya.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function sendableBy(Builder $query, User $user): void
    {
        $query->when(! $user->hasAnyRole([Role::Admin->value, Role::KepalaSekolah->value, Role::Guru->value]),
            fn (Builder $query) => $query->where('coach_id', $user->id));
    }

    /** @return BelongsTo<User, $this> */
    public function coach(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coach_id');
    }

    /** @return BelongsToMany<Student, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'activity_members')->withTimestamps();
    }

    /** @return HasMany<ActivitySession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(ActivitySession::class);
    }
}
