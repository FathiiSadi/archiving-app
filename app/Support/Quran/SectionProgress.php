<?php

namespace App\Support\Quran;

use App\Enums\Eligibility;
use App\Models\TajweedEnrollment;
use App\Models\TajweedSection;
use App\Support\Kpi\Kpi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A Tajweed section's semester follow-up:
 *  - teacher commitment = lessons given ÷ lessons planned by the Tajweed leader;
 *  - practical reading  = pages read in class (overlaps counted once) and where, e.g. "البقرة 1–141";
 *  - student attendance = lessons the student attended ÷ lessons given;
 *  - pass rate          = students who passed the exam (60% practical + 40% theory ≥ 70%) ÷ students examined.
 */
final class SectionProgress
{
    /** @var \WeakMap<TajweedSection, self>|null */
    private static ?\WeakMap $cache = null;

    private ?array $summary = null;

    private ?Collection $students = null;

    public function __construct(private readonly TajweedSection $section) {}

    public static function for(TajweedSection $section): self
    {
        self::$cache ??= new \WeakMap;

        return self::$cache[$section] ??= new self($section);
    }

    /** @return array{held: int, planned: int, teacher_commitment: ?float, reading_pages: float, reading: ?string, students: int, avg_attendance: ?float, passed: int, pass_rate: ?float} */
    public function summary(): array
    {
        return $this->summary ??= (function () {
            $lessons = $this->section->lessons()->get(['id', 'reading_from_surah', 'reading_from_ayah', 'reading_to_surah', 'reading_to_ayah']);
            $ranges = $lessons->map->readingRange()->filter()->values()->all();
            $merged = Mushaf::merge($ranges);

            return [
                'held' => $lessons->count(),
                'planned' => (int) $this->section->planned_lessons,
                'teacher_commitment' => Kpi::rate($lessons->count(), (int) $this->section->planned_lessons),
                'reading_pages' => Mushaf::pagesOfUnion($ranges),
                'reading' => $merged ? implode('، ', array_map(fn ($r) => Mushaf::describe(...$r), $merged)) : null,
                'students' => $this->students()->count(),
                'avg_attendance' => Kpi::avg($this->students()->avg('attendance_rate')),
                'passed' => $passed = $this->students()->filter(fn ($r) => $r['enrollment']->eligibility === Eligibility::Eligible)->count(),
                'pass_rate' => Kpi::rate($passed, $this->students()->filter(fn ($r) => $r['enrollment']->eligibility !== Eligibility::Pending)->count()),
            ];
        })();
    }

    /** @return Collection<int, array{enrollment: TajweedEnrollment, name: string, present: int, attendance_rate: ?float}> */
    public function students(): Collection
    {
        return $this->students ??= (function () {
            $lessonIds = $this->section->lessons()->pluck('id');

            $present = DB::table('tajweed_lesson_attendance')
                ->whereIn('tajweed_lesson_id', $lessonIds)
                ->selectRaw('student_id, count(*) as n')
                ->groupBy('student_id')
                ->pluck('n', 'student_id');

            return $this->section->enrollments()->with('student')->get()
                ->map(fn (TajweedEnrollment $e) => [
                    'enrollment' => $e,
                    'name' => $e->student->name,
                    'present' => (int) ($present[$e->student_id] ?? 0),
                    'attendance_rate' => Kpi::rate((int) ($present[$e->student_id] ?? 0), $lessonIds->count()),
                ])
                ->sortBy('name')
                ->values();
        })();
    }
}
