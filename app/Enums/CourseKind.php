<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CourseKind: string implements HasColor, HasLabel
{
    case Quran = 'quran';
    case Hadith = 'hadith';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Quran => 'مساق قرآني',
            self::Hadith => 'مساق أحاديث',
            self::Other => 'مساق آخر',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Quran => 'primary',
            self::Hadith => 'info',
            self::Other => 'gray',
        };
    }
}
