<?php

namespace Tests\Unit;

use App\Support\Quran\Mushaf;
use PHPUnit\Framework\TestCase;

class MushafTest extends TestCase
{
    public function test_known_page_boundaries_of_the_madani_mushaf(): void
    {
        $this->assertSame(1, Mushaf::pageOf(Mushaf::ayahId(1, 1)));
        $this->assertSame(2, Mushaf::pageOf(Mushaf::ayahId(2, 1)));
        $this->assertSame(3, Mushaf::pageOf(Mushaf::ayahId(2, 6)));
        $this->assertSame(50, Mushaf::pageOf(Mushaf::ayahId(3, 1)));
        $this->assertSame(582, Mushaf::pageOf(Mushaf::ayahId(78, 1)));
        $this->assertSame(604, Mushaf::pageOf(Mushaf::ayahId(112, 1)));
        $this->assertSame(604, Mushaf::pageOf(Mushaf::AYAHS));
        $this->assertSame(286, Mushaf::ayahCount(2));
        $this->assertSame([2, 255], Mushaf::surahAyah(Mushaf::ayahId(2, 255)));
    }

    public function test_page_counts_include_partial_pages(): void
    {
        // Al-Baqarah 1–5 is exactly page 2.
        $this->assertSame(1.0, Mushaf::pages(Mushaf::ayahId(2, 1), Mushaf::ayahId(2, 5)));
        // Whole Al-Baqarah spans pages 2–49.
        $this->assertSame(48.0, Mushaf::pages(Mushaf::ayahId(2, 1), Mushaf::ayahId(2, 286)));
        // Juz' Amma (An-Naba' to An-Nas) is 23 pages.
        $this->assertSame(23.0, Mushaf::pages(Mushaf::ayahId(78, 1), Mushaf::AYAHS));
    }

    public function test_overlapping_ranges_count_once(): void
    {
        $a = [Mushaf::ayahId(2, 1), Mushaf::ayahId(2, 5)];
        $b = [Mushaf::ayahId(2, 3), Mushaf::ayahId(2, 5)];

        $this->assertSame(1.0, Mushaf::pagesOfUnion([$a, $b]));
        $this->assertSame(1.0, Mushaf::pagesOfUnion([$a], Mushaf::ayahId(2, 1), Mushaf::ayahId(2, 286)));
        $this->assertSame(0.0, Mushaf::pagesOfUnion([$a], Mushaf::ayahId(3, 1), Mushaf::ayahId(3, 200)));
    }
}
