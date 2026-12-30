<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'nip', 'code', 'gender', 'position'])]
class Teacher extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<SchoolClass, $this> */
    public function homeroomClasses(): HasMany
    {
        return $this->hasMany(SchoolClass::class, 'homeroom_teacher_id');
    }

    /** Jadikan wali kelas ini saja di tahun ajaran aktif; null melepasnya dari kelas perwalian. */
    public function takeHomeroom(?SchoolClass $class): void
    {
        foreach ($this->homeroomClasses()->inActiveYear()->whereKeyNot($class?->id)->get() as $old) {
            $old->setHomeroom(null);
        }
        $class?->setHomeroom($this);
        $this->syncHomeroomRole();
    }

    /** Peran wali kelas mengikuti kelas perwalian di tahun ajaran aktif, jadi tidak ada wali kelas tanpa kelas. */
    public function syncHomeroomRole(): void
    {
        $this->homeroomClasses()->inActiveYear()->exists()
            ? $this->user?->assignRole(Role::WaliKelas->value)
            : $this->user?->removeRole(Role::WaliKelas->value);
    }

    /** @return HasMany<Schedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }
}
