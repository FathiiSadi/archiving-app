<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\SponsorStatus;
use App\Enums\Team;
use App\Models\Contracts\TeamOwned;
use Illuminate\Database\Eloquent\Model;

class Sponsor extends Model implements TeamOwned
{
    protected $fillable = [
        'name', 'contact_person', 'phone', 'contribution', 'expectations', 'dealing_notes', 'do_not_deal_again', 'do_not_deal_reason',
        'gender', 'responsible_member', 'contact_details', 'contact_method', 'contacted_on', 'follow_up_on', 'status', 'response', 'next_step',
    ];

    protected $hidden = ['phone', 'contact_details'];

    protected $attributes = ['status' => 'not_contacted'];

    protected function casts(): array
    {
        return [
            'phone' => 'encrypted',
            'contact_details' => 'encrypted',
            'do_not_deal_again' => 'boolean',
            'gender' => Gender::class,
            'status' => SponsorStatus::class,
            'contacted_on' => 'date',
            'follow_up_on' => 'date',
        ];
    }

    public static function owningTeam(): Team
    {
        return Team::Activities;
    }
}
