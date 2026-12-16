<?php

namespace App\Models;

use App\Enums\RecitationType;
use App\Enums\Team;
use App\Models\Contracts\TeacherAccessible;
use App\Support\Quran\Mushaf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one student recited in a session: memorisation or revision, from surah:ayah to surah:ayah. */
class Recitation extends Model implements TeacherAccessible
{
    protected $fillable = ['recitation_session_id', 'student_id', 'type', 'from_surah', 'from_ayah', 'to_surah', 'to_ayah'];

    protected function casts(): array
    {
        return [
            'type' => RecitationType::class,
            'from_surah' => 'integer',
            'from_ayah' => 'integer',
            'to_surah' => 'integer',
            'to_ayah' => 'integer',
            'from_id' => 'integer',
            'to_id' => 'integer',
            'pages' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Recitation $recitation): void {
            $from = Mushaf::ayahId($recitation->from_surah, $recitation->from_ayah);
            $to = Mushaf::ayahId($recitation->to_surah, $recitation->to_ayah);

            [$recitation->from_id, $recitation->to_id] = [min($from, $to), max($from, $to)];
            $recitation->pages = Mushaf::pages($from, $to);
        });
    }

    public static function owningTeam(): Team
    {
        return Team::Quran;
    }

    public static function teachersMayWrite(): bool
    {
        return true;
    }

    public function isTaughtBy(User $user): bool
    {
        return (bool) $this->loadMissing('session')->session?->isTaughtBy($user);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(RecitationSession::class, 'recitation_session_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function label(): string
    {
        return Mushaf::describe($this->from_id, $this->to_id);
    }
}
