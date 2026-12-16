<?php

namespace App\Models;

use App\Enums\Team;
use App\Models\Contracts\TeamOwned;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An extra file attached to an activity (competition files, media document, …). */
class ActivityFile extends Model implements TeamOwned
{
    protected $fillable = ['activity_id', 'title', 'url', 'sort'];

    public static function owningTeam(): Team
    {
        return Team::Activities;
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }
}
