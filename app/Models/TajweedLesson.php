<?php

namespace App\Models;

use App\Enums\LessonType;
use App\Enums\SessionMode;
use App\Enums\Team;
use App\Models\Contracts\TeacherAccessible;
use App\Support\Quran\Mushaf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TajweedLesson extends Model implements TeacherAccessible
{
    protected $fillable = [
        'tajweed_section_id', 'held_on', 'type', 'topic', 'enrolled_count', 'present_count',
        'interaction_rating', 'correction_rating', 'notes',
        'mode', 'online_methods', 'online_methods_other',
        'reading_from_surah', 'reading_from_ayah', 'reading_to_surah', 'reading_to_ayah',
    ];

    public const READING_FIELDS = ['reading_from_surah', 'reading_from_ayah', 'reading_to_surah', 'reading_to_ayah'];

    protected function casts(): array
    {
        return [
            'held_on' => 'date',
            'type' => LessonType::class,
            'enrolled_count' => 'integer',
            'present_count' => 'integer',
            'interaction_rating' => 'integer',
            'correction_rating' => 'integer',
            'mode' => SessionMode::class,
            'online_methods' => 'array',
            'reading_pages' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (TajweedLesson $lesson): void {
            $range = $lesson->readingRange();
            $lesson->reading_pages = $range ? Mushaf::pages(...$range) : 0;
        });
    }

    /** @return array{0: int, 1: int}|null where the practical reading went, as ayah ids */
    public function readingRange(): ?array
    {
        if (! Mushaf::isValid($this->reading_from_surah, $this->reading_from_ayah)
            || ! Mushaf::isValid($this->reading_to_surah, $this->reading_to_ayah)) {
            return null;
        }

        $from = Mushaf::ayahId($this->reading_from_surah, $this->reading_from_ayah);
        $to = Mushaf::ayahId($this->reading_to_surah, $this->reading_to_ayah);

        return [min($from, $to), max($from, $to)];
    }

    public function readingLabel(): ?string
    {
        $range = $this->readingRange();

        return $range ? Mushaf::describe(...$range) : null;
    }

    public static function teachersMayWrite(): bool
    {
        return true;
    }

    public function isTaughtBy(User $user): bool
    {
        return (bool) $this->loadMissing('section')->section?->isTaughtBy($user);
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return $user?->isTeacher()
            ? $query->whereHas('section', fn (Builder $q) => $q->visibleTo($user))
            : $query;
    }

    /** Students who attended (anyone enrolled in the section and not listed here was absent). */
    public function presentStudents(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'tajweed_lesson_attendance');
    }

    /** Refresh the counts from the attendance list (sections without enrollments keep typed-in counts). */
    public function recalculate(): void
    {
        $enrolled = $this->section?->enrollments()->count() ?? 0;

        if ($enrolled === 0 && ! $this->presentStudents()->exists()) {
            return;
        }

        $this->forceFill([
            'enrolled_count' => $enrolled,
            'present_count' => $this->presentStudents()->count(),
        ])->save();
    }

    public static function owningTeam(): Team
    {
        return Team::Tajweed;
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(TajweedSection::class, 'tajweed_section_id');
    }

    public function attendanceRate(): ?float
    {
        return $this->enrolled_count ? round($this->present_count / $this->enrolled_count * 100, 1) : null;
    }
}
