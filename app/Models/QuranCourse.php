<?php

namespace App\Models;

use App\Enums\CourseKind;
use App\Enums\Team;
use App\Models\Concerns\HasAyahTarget;
use App\Models\Concerns\InSemester;
use App\Models\Concerns\TracksAuthor;
use App\Models\Contracts\TeamOwned;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A course (مساق): a semester plan followed by one or more circles. */
class QuranCourse extends Model implements TeamOwned
{
    use HasAyahTarget, InSemester, TracksAuthor;

    protected $fillable = [
        'semester_id', 'name', 'kind', 'plan', 'plan_url', 'achievement_rate', 'notes',
        'target_from_surah', 'target_from_ayah', 'target_to_surah', 'target_to_ayah',
    ];

    protected function casts(): array
    {
        return [
            'kind' => CourseKind::class,
            'achievement_rate' => 'integer',
        ];
    }

    public static function owningTeam(): Team
    {
        return Team::Quran;
    }

    public function circles(): HasMany
    {
        return $this->hasMany(QuranCircle::class);
    }
}
