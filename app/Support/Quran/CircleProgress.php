<?php

namespace App\Support\Quran;

use App\Enums\RecitationType;
use App\Enums\TeacherAttendance;
use App\Models\QuranCircle;
use App\Models\QuranCircleStudent;
use App\Support\Kpi\Kpi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A circle's semester follow-up, computed from its sessions:
 *  - teacher commitment   = sessions held ÷ sessions planned by the Quran leader;
 *  - student attendance   = sessions the student attended ÷ sessions held;
 *  - recitation commitment = sessions the student recited in ÷ sessions they attended;
 *  - achievement          = share of the student's target range memorised (overlaps counted once);
 *  - circle achievement   = average of its students' achievement;
 *  - points               = 5 per new page memorised + 1.5 per page revised.
 */
final class CircleProgress
{
    /** Quran team points: each new page memorised and each page revised. */
    public const POINTS_PER_NEW_PAGE = 5;

    public const POINTS_PER_REVISION_PAGE = 1.5;

    public static function points(float $memorizedPages, float $revisionPages): float
    {
        return round($memorizedPages * self::POINTS_PER_NEW_PAGE + $revisionPages * self::POINTS_PER_REVISION_PAGE, 1);
    }

    private ?Collection $students = null;

    private ?array $summary = null;

    public function __construct(private readonly QuranCircle $circle) {}

    /** @var \WeakMap<QuranCircle, self>|null one calculation per loaded circle (table columns share it) */
    private static ?\WeakMap $cache = null;

    public static function for(QuranCircle $circle): self
    {
        self::$cache ??= new \WeakMap;

        return self::$cache[$circle] ??= new self($circle);
    }

    /** @return array{held: int, planned: int, teacher_commitment: ?float, pages: float, students: int, avg_attendance: ?float, avg_achievement: ?float, points: float} */
    public function summary(): array
    {
        return $this->summary ??= (function () {
            $students = $this->students();
            $held = $this->heldSessionIds()->count();

            return [
                'held' => $held,
                'planned' => (int) $this->circle->planned_sessions,
                'teacher_commitment' => Kpi::rate($held, (int) $this->circle->planned_sessions),
                'pages' => (float) $this->circle->sessions()->sum('pages_recited'),
                'students' => $students->count(),
                'avg_attendance' => Kpi::avg($students->avg('attendance_rate')),
                'avg_achievement' => Kpi::avg($students->whereNotNull('achievement')->avg('achievement')),
                'points' => round((float) $students->sum('points'), 1),
            ];
        })();
    }

    /**
     * One row per student on the roster.
     *
     * @return Collection<int, array{enrollment: QuranCircleStudent, name: string, present: int, attendance_rate: ?float, recited_sessions: int, recitation_commitment: ?float, memorized_pages: float, revision_pages: float, points: float, achievement: ?float, target: ?string, target_pages: ?float}>
     */
    public function students(): Collection
    {
        return $this->students ??= (function () {
            $held = $this->heldSessionIds();

            $present = DB::table('recitation_session_attendance')
                ->whereIn('recitation_session_id', $held)
                ->selectRaw('student_id, count(*) as n')
                ->groupBy('student_id')
                ->pluck('n', 'student_id');

            $recitations = DB::table('recitations')
                ->whereIn('recitation_session_id', $held)
                ->get(['recitation_session_id', 'student_id', 'type', 'from_id', 'to_id', 'pages'])
                ->groupBy('student_id');

            return $this->circle->enrollments()->with('student')->get()
                ->map(function (QuranCircleStudent $enrollment) use ($held, $present, $recitations) {
                    $mine = $recitations->get($enrollment->student_id, collect());
                    $memorized = $mine->where('type', RecitationType::Memorization->value);
                    $presentCount = (int) ($present[$enrollment->student_id] ?? 0);
                    $recitedSessions = $mine->pluck('recitation_session_id')->unique()->count();

                    $range = $enrollment->targetRange();
                    $targetPages = $range ? Mushaf::pages(...$range) : null;
                    $done = $range
                        ? Mushaf::pagesOfUnion($memorized->map(fn ($r) => [(int) $r->from_id, (int) $r->to_id])->all(), ...$range)
                        : null;

                    $memorizedPages = round((float) $memorized->sum('pages'), 2);
                    $revisionPages = round((float) $mine->where('type', RecitationType::Revision->value)->sum('pages'), 2);

                    return [
                        'enrollment' => $enrollment,
                        'name' => $enrollment->student->name,
                        'present' => $presentCount,
                        'attendance_rate' => Kpi::rate($presentCount, $held->count()),
                        'recited_sessions' => $recitedSessions,
                        'recitation_commitment' => Kpi::rate($recitedSessions, $presentCount),
                        'memorized_pages' => $memorizedPages,
                        'revision_pages' => $revisionPages,
                        'points' => self::points($memorizedPages, $revisionPages),
                        'achievement' => $targetPages ? min(100.0, Kpi::rate($done, $targetPages)) : null,
                        'target' => $enrollment->targetLabel(),
                        'target_pages' => $targetPages,
                    ];
                })
                ->sortBy('name')
                ->values();
        })();
    }

    private function heldSessionIds(): Collection
    {
        return $this->circle->sessions()
            ->where('teacher_attendance', '!=', TeacherAttendance::Apologized)
            ->pluck('id');
    }
}
