<?php

namespace App\Models;

use App\Enums\Team;
use App\Models\Concerns\InSemester;
use App\Models\Concerns\TracksAuthor;
use App\Models\Contracts\TeamOwned;
use Illuminate\Database\Eloquent\Model;

/** A semester competition: its surah / hadith plan and the preparations before it. */
class QuranCompetition extends Model implements TeamOwned
{
    use InSemester, TracksAuthor;

    protected $fillable = [
        'semester_id', 'name', 'scope', 'held_on', 'plan', 'plan_url', 'preparations', 'participants', 'drive_folder_url', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'held_on' => 'date',
            'participants' => 'integer',
        ];
    }

    public static function owningTeam(): Team
    {
        return Team::Quran;
    }
}
