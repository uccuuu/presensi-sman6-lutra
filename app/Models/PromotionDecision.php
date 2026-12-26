<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keputusan wali kelas untuk satu siswa. Tetap tersimpan setelah diproses sebagai catatan
 * siswa mana pernah di kelas mana.
 *
 * @property int $student_id
 * @property string $decision
 * @property string|null $note
 */
#[Fillable(['student_id', 'decision', 'note'])]
class PromotionDecision extends Model
{
    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
