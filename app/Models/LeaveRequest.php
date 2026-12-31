<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// status, approver_id, dan decided_at sengaja tidak fillable: hanya diubah lewat alur persetujuan.
/**
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string $type
 * @property string $status
 * @property string $reason
 * @property string|null $rejection_reason
 */
#[Fillable(['type', 'starts_on', 'ends_on', 'reason', 'attachment_path'])]
class LeaveRequest extends Model
{
    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'decided_at' => 'datetime'];
    }

    /**
     * Pengajuan yang disetujui dan mencakup tanggal ini.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function approvedOn(Builder $query, string $date): void
    {
        $query->where('status', 'disetujui')->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date);
    }

    /**
     * Harus diputuskan admin: pengajuan guru dan tenaga kependidikan, serta siswa yang kelasnya belum punya wali kelas.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function decidedByAdmin(Builder $query): void
    {
        $query->whereDoesntHave('user.student.schoolClass.homeroomTeacher');
    }

    /** @return array<string, mixed> isi kartu pengajuan di halaman persetujuan wali kelas dan admin */
    public function card(): array
    {
        return [
            'id' => $this->id,
            'version' => $this->updated_at?->timestamp,
            'name' => $this->user->name ?? '',
            'avatar' => $this->user?->avatar,
            'type' => $this->type,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on->toDateString(),
            'reason' => $this->reason,
            'has_attachment' => $this->attachment_path !== null,
            'rejection_reason' => $this->rejection_reason,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
