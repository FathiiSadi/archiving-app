<?php

namespace App\Models;

use App\Enums\ArchiveStatus;
use App\Enums\Team;
use App\Models\Concerns\HasAyahTarget;
use App\Models\Concerns\InSemester;
use App\Models\Concerns\TracksAuthor;
use App\Models\Contracts\TeacherAccessible;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuranCircle extends Model implements TeacherAccessible
{
    use HasAyahTarget, InSemester, TracksAuthor;

    protected $fillable = [
        'semester_id', 'quran_teacher_id', 'name', 'capacity', 'teacher_rating', 'schedule', 'location',
        'archive_status', 'drive_folder_url', 'notes', 'quran_course_id', 'planned_sessions',
        'target_from_surah', 'target_from_ayah', 'target_to_surah', 'target_to_ayah',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'planned_sessions' => 'integer',
            'teacher_rating' => 'decimal:1',
            'archive_status' => ArchiveStatus::class,
        ];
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
        return $user->quranTeacher !== null && $this->quran_teacher_id === $user->quranTeacher->id;
    }

    /** Circles a teacher may see: their own. Everyone else's list is not narrowed here. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return $user?->isTeacher()
            ? $query->where($this->qualifyColumn('quran_teacher_id'), $user->quranTeacher?->id ?? 0)
            : $query;
    }

    /** Where a new student's target comes from: the circle's own, else its course's. */
    public function defaultTargetSource(): QuranCircle|QuranCourse|null
    {
        return $this->hasTarget() ? $this : ($this->loadMissing('course')->course?->hasTarget() ? $this->course : null);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(QuranCourse::class, 'quran_course_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(QuranCircleStudent::class);
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'quran_circle_students')->withTimestamps();
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(QuranTeacher::class, 'quran_teacher_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(RecitationSession::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(CircleEvaluation::class);
    }
}
