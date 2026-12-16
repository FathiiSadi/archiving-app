<?php

namespace App\Models;

use App\Enums\Team;
use App\Models\Concerns\HasAyahTarget;
use App\Models\Contracts\TeacherAccessible;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student in a circle's roster, with their own semester target. */
class QuranCircleStudent extends Model implements TeacherAccessible
{
    use HasAyahTarget;

    protected $fillable = [
        'quran_circle_id', 'student_id', 'notes',
        'target_from_surah', 'target_from_ayah', 'target_to_surah', 'target_to_ayah',
    ];

    protected function casts(): array
    {
        return ['target_pages' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::saving(function (QuranCircleStudent $enrollment): void {
            // New students start from the circle's (or its course's) shared target.
            if (! $enrollment->exists && ! $enrollment->hasTarget()
                && ($source = QuranCircle::find($enrollment->quran_circle_id)?->defaultTargetSource())) {
                $enrollment->fill($source->targetAttributes());
            }

            $enrollment->target_pages = $enrollment->targetPages();
        });
    }

    public static function owningTeam(): Team
    {
        return Team::Quran;
    }

    public static function teachersMayWrite(): bool
    {
        return false;
    }

    public function isTaughtBy(User $user): bool
    {
        return (bool) $this->loadMissing('circle')->circle?->isTaughtBy($user);
    }

    public function circle(): BelongsTo
    {
        return $this->belongsTo(QuranCircle::class, 'quran_circle_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
