<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Where the outreach to a sponsor stands. */
enum SponsorStatus: string implements HasColor, HasLabel
{
    case NotContacted = 'not_contacted';
    case Contacted = 'contacted';
    case FollowUp = 'follow_up';
    case Agreed = 'agreed';
    case Declined = 'declined';

    public function getLabel(): string
    {
        return match ($this) {
            self::NotContacted => 'لم يُتواصل معه',
            self::Contacted => 'تم التواصل',
            self::FollowUp => 'بانتظار الرد',
            self::Agreed => 'وافق على الرعاية',
            self::Declined => 'اعتذر / غير مهتم',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::NotContacted => 'gray',
            self::Contacted => 'info',
            self::FollowUp => 'warning',
            self::Agreed => 'success',
            self::Declined => 'danger',
        };
    }
}
