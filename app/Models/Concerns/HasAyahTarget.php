<?php

namespace App\Models\Concerns;

use App\Support\Quran\Mushaf;

/** A target_from_surah/ayah … target_to_surah/ayah range (semester target). */
trait HasAyahTarget
{
    public const TARGET_FIELDS = ['target_from_surah', 'target_from_ayah', 'target_to_surah', 'target_to_ayah'];

    public function hasTarget(): bool
    {
        return Mushaf::isValid($this->target_from_surah, $this->target_from_ayah)
            && Mushaf::isValid($this->target_to_surah, $this->target_to_ayah);
    }

    /** @return array{0: int, 1: int}|null [from id, to id] */
    public function targetRange(): ?array
    {
        if (! $this->hasTarget()) {
            return null;
        }

        $from = Mushaf::ayahId($this->target_from_surah, $this->target_from_ayah);
        $to = Mushaf::ayahId($this->target_to_surah, $this->target_to_ayah);

        return [min($from, $to), max($from, $to)];
    }

    public function targetPages(): ?float
    {
        $range = $this->targetRange();

        return $range ? Mushaf::pages(...$range) : null;
    }

    public function targetLabel(): ?string
    {
        $range = $this->targetRange();

        return $range ? Mushaf::describe(...$range) : null;
    }

    /** @return array<string, int|null> */
    public function targetAttributes(): array
    {
        return collect(self::TARGET_FIELDS)->mapWithKeys(fn ($f) => [$f => $this->{$f}])->all();
    }
}
