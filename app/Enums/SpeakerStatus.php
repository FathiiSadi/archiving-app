<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SpeakerStatus: string implements HasColor, HasLabel
{
    case Hosted = 'hosted';
    case Apologized = 'apologized';
    case CanContact = 'can_contact';

    public function getLabel(): string
    {
        return match ($this) {
            self::Hosted => 'استضفناه من قبل',
            self::Apologized => 'اعتذر',
            self::CanContact => 'ممكن نتواصل معه',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Hosted => 'success',
            self::Apologized => 'warning',
            self::CanContact => 'info',
        };
    }
}
