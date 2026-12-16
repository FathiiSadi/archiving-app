<?php

namespace App\Models;

use App\Enums\Eligibility;
use App\Enums\Team;
use App\Models\Contracts\TeacherAccessible;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TajweedEnrollment extends Model implements TeacherAccessible
{
    protected $fillable = [
        'tajweed_section_id', 'student_id', 'recitation_score', 'practical_score',
        'final_exam_score', 'eligibility', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'recitation_score' => 'decimal:2',
            'practical_score' => 'decimal:2',
            'final_exam_score' => 'decimal:2',
            'eligibility' => Eligibility::class,
        ];
    }

    public static function owningTeam(): Team
    {
        return Team::Tajweed;
    }

    /** The exam: 60% practical + 40% theory; 70% passes. */
    public const PRACTICAL_WEIGHT = 0.6;

    public const THEORY_WEIGHT = 0.4;

    public const PASS_MARK = 70;

    protected static function booted(): void
    {
        static::saving(function (TajweedEnrollment $enrollment): void {
            [$enrollment->final_exam_score, $enrollment->eligibility] = self::result($enrollment->practical_score, $enrollment->recitation_score);
        });
    }

    /** @return array{0: ?float, 1: Eligibility} the weighted result and whether it passes */
    public static function result(mixed $practical, mixed $theory): array
    {
        if ($practical === null || $practical === '' || $theory === null || $theory === '') {
            return [null, Eligibility::Pending];
        }

        $final = round((float) $practical * self::PRACTICAL_WEIGHT + (float) $theory * self::THEORY_WEIGHT, 2);

        return [$final, $final >= self::PASS_MARK ? Eligibility::Eligible : Eligibility::NotEligible];
    }

    public static function teachersMayWrite(): bool
    {
        return false;
    }

    public function isTaughtBy(User $user): bool
    {
        return (bool) $this->loadMissing('section')->section?->isTaughtBy($user);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(TajweedSection::class, 'tajweed_section_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }
}
