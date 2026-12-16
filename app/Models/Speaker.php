<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\SpeakerStatus;
use App\Enums\Team;
use App\Models\Contracts\TeamOwned;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A sheikh / speaker in the Activities team's standing directory. */
class Speaker extends Model implements TeamOwned
{
    protected $fillable = ['name', 'gender', 'phone', 'affiliation', 'status', 'notes'];

    protected $hidden = ['phone'];

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'phone' => 'encrypted',
            'status' => SpeakerStatus::class,
        ];
    }

    public static function owningTeam(): Team
    {
        return Team::Activities;
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(ActivityGuest::class);
    }
}
