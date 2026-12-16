<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\GuestRole;
use App\Enums\InvitationStatus;
use App\Enums\SpeakerStatus;
use App\Enums\Team;
use App\Models\Contracts\TeamOwned;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityGuest extends Model implements TeamOwned
{
    protected $fillable = ['activity_id', 'speaker_id', 'name', 'gender', 'phone', 'role', 'affiliation', 'topic', 'invitation_status', 'notes'];

    protected $hidden = ['phone'];

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'phone' => 'encrypted',
            'role' => GuestRole::class,
            'invitation_status' => InvitationStatus::class,
        ];
    }

    public static function owningTeam(): Team
    {
        return Team::Activities;
    }

    protected static function booted(): void
    {
        // Contact details live in the speakers directory; the invitation keeps a copy.
        static::saving(function (ActivityGuest $guest): void {
            if ($guest->speaker_id && ($speaker = Speaker::find($guest->speaker_id))) {
                $guest->name = $speaker->name;
                $guest->gender = $speaker->gender;
                $guest->phone = $speaker->phone;
                $guest->affiliation = $speaker->affiliation;
            }
        });

        // Keep the speakers directory current: attending marks them hosted; apologising is noted
        // unless we have hosted them before.
        static::saved(function (ActivityGuest $guest): void {
            $speaker = $guest->speaker;

            $status = match ($guest->invitation_status) {
                InvitationStatus::Attended => SpeakerStatus::Hosted,
                InvitationStatus::Apologized => $speaker?->status === SpeakerStatus::Hosted ? null : SpeakerStatus::Apologized,
                default => null,
            };

            if ($speaker && $status && $speaker->status !== $status) {
                $speaker->update(['status' => $status]);
            }
        });
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function speaker(): BelongsTo
    {
        return $this->belongsTo(Speaker::class);
    }
}
