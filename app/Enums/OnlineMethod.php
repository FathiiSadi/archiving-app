<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Methods a teacher used in an online session (anything else goes in the "other" text). */
enum OnlineMethod: string implements HasLabel
{
    case Questions = 'questions';
    case Kahoot = 'kahoot';
    case Presentation = 'presentation';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Questions => 'أسئلة',
            self::Kahoot => 'كاهوت',
            self::Presentation => 'عرض تقديمي',
            self::Other => 'أخرى',
        };
    }

    /** "أسئلة، كاهوت، لعبة كلمات" */
    public static function describe(?array $methods, ?string $other): ?string
    {
        $labels = collect($methods ?? [])
            ->map(fn ($m) => $m instanceof self ? $m : self::tryFrom((string) $m))
            ->filter()
            ->reject(fn (self $m) => $m === self::Other)
            ->map->getLabel();

        if (filled($other)) {
            $labels->push($other);
        }

        return $labels->isEmpty() ? null : $labels->implode('، ');
    }
}
