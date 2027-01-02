<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable(['user_id', 'nip', 'code', 'gender', 'position'])]
class Teacher extends Model
{
    /**
     * Pilihan guru untuk daftar turun, urut nama. Guru nonaktif hanya ikut di saringan data lama.
     *
     * @return Collection<int, array{id: int, name: string}>
     */
    public static function options(bool $withInactive = false): Collection
    {
        return self::whereHas('user', fn (Builder $user) => $user->when(! $withInactive, fn (Builder $query) => $query->where('is_active', true)))
            ->with('user:id,name')->get()->toBase()
            ->map(fn (self $teacher) => ['id' => $teacher->id, 'name' => $teacher->user->name ?? ''])
            ->sortBy('name')->values();
    }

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

    /** @return HasMany<Journal, $this> */
    public function journals(): HasMany
    {
        return $this->hasMany(Journal::class);
    }

    /**
     * Kelas yang diajar dalam seminggu: satu baris per hari dan kelas, dengan jam pelajarannya.
     *
     * @return Collection<int, array{day: int, school_class_id: int, class: string, subject: string, periods: list<int>}>
     */
    public function weeklyClasses(): Collection
    {
        return $this->schedules()->inActiveYear()->with(['schoolClass:id,name', 'subject:id,name'])
            ->orderBy('day')->orderBy('period')->get()->toBase()
            ->groupBy(fn (Schedule $lesson) => "{$lesson->day}|{$lesson->school_class_id}")
            ->map(fn (Collection $lessons) => [
                'day' => (int) $lessons->firstOrFail()->day,
                'school_class_id' => (int) $lessons->firstOrFail()->school_class_id,
                'class' => $lessons->firstOrFail()->schoolClass->name ?? '',
                'subject' => $lessons->pluck('subject.name')->filter()->unique()->implode(', '),
                'periods' => array_values($lessons->map(fn (Schedule $lesson) => (int) $lesson->period)->all()),
            ])->values();
    }

    /** @return HasMany<Schedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    /** @return HasMany<PastSchedule, $this> */
    public function pastSchedules(): HasMany
    {
        return $this->hasMany(PastSchedule::class);
    }
}
