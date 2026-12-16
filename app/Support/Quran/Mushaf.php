<?php

namespace App\Support\Quran;

use InvalidArgumentException;

/**
 * The Madani Mushaf (Hafs, 604 pages). Ayahs are addressed by a global id from 1 (Al-Fatiha 1)
 * to 6236 (An-Nas 6), which makes ranges, overlaps and page maths simple integer work.
 */
final class Mushaf
{
    public const AYAHS = 6236;

    public const PAGES = 604;

    /** @var array{surahs: array<int, array{0: string, 1: int, 2: int}>, pages: array<int, int>}|null */
    private static ?array $data = null;

    private static function data(): array
    {
        return self::$data ??= require __DIR__.'/mushaf-data.php';
    }

    /** @return array<int, string> surah number => "2. البقرة" */
    public static function surahOptions(): array
    {
        return collect(self::data()['surahs'])->map(fn (array $s, int $n) => "{$n}. {$s[0]}")->all();
    }

    public static function surahName(int $surah): string
    {
        return self::data()['surahs'][$surah][0] ?? throw new InvalidArgumentException("Unknown surah {$surah}");
    }

    public static function ayahCount(int $surah): int
    {
        return self::data()['surahs'][$surah][1] ?? 0;
    }

    public static function isValid(?int $surah, ?int $ayah): bool
    {
        return $surah !== null && $ayah !== null && $ayah >= 1 && $ayah <= self::ayahCount($surah);
    }

    public static function ayahId(int $surah, int $ayah): int
    {
        if (! self::isValid($surah, $ayah)) {
            throw new InvalidArgumentException("Invalid ayah {$surah}:{$ayah}");
        }

        return self::data()['surahs'][$surah][2] + $ayah - 1;
    }

    /** @return array{0: int, 1: int} [surah, ayah] */
    public static function surahAyah(int $ayahId): array
    {
        foreach (self::data()['surahs'] as $n => [, $count, $first]) {
            if ($ayahId < $first + $count) {
                return [$n, $ayahId - $first + 1];
            }
        }

        throw new InvalidArgumentException("Invalid ayah id {$ayahId}");
    }

    public static function pageOf(int $ayahId): int
    {
        $pages = self::data()['pages'];
        [$lo, $hi] = [1, self::PAGES];

        while ($lo < $hi) {
            $mid = intdiv($lo + $hi + 1, 2);
            $pages[$mid] <= $ayahId ? $lo = $mid : $hi = $mid - 1;
        }

        return $lo;
    }

    /** First and last ayah id on a page. */
    public static function pageRange(int $page): array
    {
        $pages = self::data()['pages'];

        return [$pages[$page], $page < self::PAGES ? $pages[$page + 1] - 1 : self::AYAHS];
    }

    /** The first ayah id of a page — for ranges entered by page number. */
    public static function firstAyahOfPage(int $page): int
    {
        return self::pageRange($page)[0];
    }

    /**
     * Pages covered by an ayah range, counting a partly covered page by the share of its
     * ayahs that were read (e.g. 3 of 6 ayahs = half a page).
     */
    public static function pages(int $fromId, int $toId): float
    {
        [$fromId, $toId] = [min($fromId, $toId), max($fromId, $toId)];
        $total = 0.0;

        for ($page = self::pageOf($fromId), $last = self::pageOf($toId); $page <= $last; $page++) {
            [$first, $end] = self::pageRange($page);
            $covered = min($end, $toId) - max($first, $fromId) + 1;
            $total += $covered / ($end - $first + 1);
        }

        return round($total, 2);
    }

    /**
     * Pages covered by several ranges, counting overlaps once — used for "how much of the target
     * has the student memorised", where the same ayahs may be recited more than once.
     *
     * @param  array<int, array{0: int, 1: int}>  $ranges
     */
    public static function pagesOfUnion(array $ranges, ?int $clipFrom = null, ?int $clipTo = null): float
    {
        $merged = self::merge($ranges, $clipFrom, $clipTo);

        return round(array_sum(array_map(fn (array $r) => self::pages($r[0], $r[1]), $merged)), 2);
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $ranges
     * @return array<int, array{0: int, 1: int}>
     */
    public static function merge(array $ranges, ?int $clipFrom = null, ?int $clipTo = null): array
    {
        $ranges = array_values(array_filter(array_map(function (array $r) use ($clipFrom, $clipTo) {
            $from = max(min($r[0], $r[1]), $clipFrom ?? 1);
            $to = min(max($r[0], $r[1]), $clipTo ?? self::AYAHS);

            return $from <= $to ? [$from, $to] : null;
        }, $ranges)));

        usort($ranges, fn ($a, $b) => $a[0] <=> $b[0]);

        $merged = [];
        foreach ($ranges as $r) {
            $lastKey = array_key_last($merged);
            if ($lastKey !== null && $r[0] <= $merged[$lastKey][1] + 1) {
                $merged[$lastKey][1] = max($merged[$lastKey][1], $r[1]);
            } else {
                $merged[] = $r;
            }
        }

        return $merged;
    }

    /** "البقرة 1 – البقرة 20" or "البقرة 1–20". */
    public static function describe(int $fromId, int $toId): string
    {
        [$fs, $fa] = self::surahAyah($fromId);
        [$ts, $ta] = self::surahAyah($toId);

        return $fs === $ts
            ? self::surahName($fs)." {$fa}–{$ta}"
            : self::surahName($fs)." {$fa} – ".self::surahName($ts)." {$ta}";
    }
}
