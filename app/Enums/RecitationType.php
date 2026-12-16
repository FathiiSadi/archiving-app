<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum RecitationType: string implements HasColor, HasLabel
{
    case Memorization = 'memorization';
    case Revision = 'revision';

    public function getLabel(): string
    {
        return match ($this) {
            self::Memorization => 'حفظ',
            self::Revision => 'مراجعة',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Memorization => 'success',
            self::Revision => 'info',
        };
    }
}
