<?php

namespace App\Models;

use App\Enums\Team;
use App\Models\Contracts\TeamOwned;
use Illuminate\Database\Eloquent\Model;

class Sponsor extends Model implements TeamOwned
{
    protected $fillable = [
        'name', 'contact_person', 'phone', 'contribution', 'expectations', 'dealing_notes', 'do_not_deal_again', 'do_not_deal_reason',
    ];

    protected $hidden = ['phone'];

    protected function casts(): array
    {
        return [
            'phone' => 'encrypted',
            'do_not_deal_again' => 'boolean',
        ];
    }

    public static function owningTeam(): Team
    {
        return Team::Activities;
    }
}
