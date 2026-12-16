<?php

namespace App\Models;

use App\Enums\Eligibility;
use App\Enums\Team;
use App\Models\Concerns\InSemester;
use App\Models\Concerns\TracksAuthor;
use App\Models\Contracts\TeamOwned;
use App\Support\Kpi\Kpi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An end-of-course exam (course accreditation) for a level in a semester. */
class TajweedExam extends Model implements TeamOwned
{
    use InSemester, TracksAuthor;

    protected $fillable = ['semester_id', 'tajweed_level_id', 'name', 'held_on', 'exam_form_url', 'difficulty', 'notes'];

    protected function casts(): array
    {
        return [
            'held_on' => 'date',
            'difficulty' => 'integer',
        ];
    }

    public static function owningTeam(): Team
    {
        return Team::Tajweed;
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(TajweedLevel::class, 'tajweed_level_id');
    }

    /** @return array{passed: int, decided: int, rate: ?float} students of this level and semester who passed */
    public function results(): array
    {
        $counts = TajweedEnrollment::query()
            ->whereHas('section', fn ($q) => $q->where('semester_id', $this->semester_id)->where('tajweed_level_id', $this->tajweed_level_id))
            ->where('eligibility', '!=', Eligibility::Pending)
            ->selectRaw('count(*) as decided, sum(case when eligibility = ? then 1 else 0 end) as passed', [Eligibility::Eligible->value])
            ->first();

        return [
            'passed' => (int) $counts->passed,
            'decided' => (int) $counts->decided,
            'rate' => Kpi::rate((int) $counts->passed, (int) $counts->decided),
        ];
    }
}
