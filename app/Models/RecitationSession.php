<?php

namespace App\Models;

use App\Enums\RecitationType;
use App\Enums\SessionMode;
use App\Enums\TeacherAttendance;
use App\Enums\Team;
use App\Models\Contracts\TeacherAccessible;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecitationSession extends Model implements TeacherAccessible
{
    protected $fillable = [
        'quran_circle_id', 'held_on', 'duration_minutes', 'mode', 'teacher_attendance', 'is_compensation',
        'total_students', 'present_students', 'new_pages', 'revision_pages', 'notes',
        'tafsir_summary', 'preparation_source', 'online_methods', 'online_methods_other',
    ];

    protected function casts(): array
    {
        return [
            'held_on' => 'date',
            'mode' => SessionMode::class,
            'teacher_attendance' => TeacherAttendance::class,
            'is_compensation' => 'boolean',
            'duration_minutes' => 'integer',
            'total_students' => 'integer',
            'present_students' => 'integer',
            'new_pages' => 'decimal:2',
            'revision_pages' => 'decimal:2',
            'pages_recited' => 'decimal:2',
            'online_methods' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (RecitationSession $session): void {
            // A session the teacher apologised for did not take place.
            if ($session->teacher_attendance === TeacherAttendance::Apologized) {
                $session->present_students = 0;
                $session->new_pages = 0;
                $session->revision_pages = 0;
                $session->duration_minutes = 0;
            }

            // BR-06: pages recited = new memorisation + revision.
            $session->pages_recited = (float) $session->new_pages + (float) $session->revision_pages;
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
        return (bool) $this->loadMissing('circle')->circle?->isTaughtBy($user);
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return $user?->isTeacher()
            ? $query->whereHas('circle', fn (Builder $q) => $q->visibleTo($user))
            : $query;
    }

    public function circle(): BelongsTo
    {
        return $this->belongsTo(QuranCircle::class, 'quran_circle_id');
    }

    /** Students who attended (anyone on the roster not listed here was absent). */
    public function presentStudents(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'recitation_session_attendance');
    }

    public function recitations(): HasMany
    {
        return $this->hasMany(Recitation::class);
    }

    /**
     * Refresh the session totals from the attendance list and each student's recitation.
     * Sessions recorded before per-student entry (no roster) keep their typed-in totals.
     */
    public function recalculate(): void
    {
        $rosterSize = $this->circle?->enrollments()->count() ?? 0;

        if ($rosterSize === 0 && ! $this->recitations()->exists() && ! $this->presentStudents()->exists()) {
            return;
        }

        $held = $this->teacher_attendance !== TeacherAttendance::Apologized;
        $pages = $this->recitations()->selectRaw('type, sum(pages) as pages')->groupBy('type')->pluck('pages', 'type');
        $new = $held ? (float) ($pages[RecitationType::Memorization->value] ?? 0) : 0;
        $revision = $held ? (float) ($pages[RecitationType::Revision->value] ?? 0) : 0;

        $this->forceFill([
            'total_students' => $rosterSize,
            'present_students' => $held ? $this->presentStudents()->count() : 0,
            'new_pages' => $new,
            'revision_pages' => $revision,
            'pages_recited' => $new + $revision,
        ])->save();
    }
}
