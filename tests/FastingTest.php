<?php

declare(strict_types=1);

namespace Kenat\Tests;

use Kenat\BahireHasab;
use Kenat\Conversions;
use Kenat\DayArithmetic;
use Kenat\Fasting;
use Kenat\FastingKeys;
use Kenat\Holidays;
use PHPUnit\Framework\TestCase;

final class FastingTest extends TestCase
{
    public function testAbiyTsomePeriodFor2016(): void
    {
        // Abiy Tsome starts and Siklet (Good Friday) ends the period.
        $period = Fasting::getFastingPeriod(FastingKeys::ABIY_TSOME, 2016);
        $this->assertNotNull($period);
        $this->assertSame(['year' => 2016, 'month' => 7, 'day' => 2], $period->start->toArray());
        $this->assertSame(['year' => 2016, 'month' => 8, 'day' => 26], $period->end->toArray());
    }

    public function testNinevehPeriodIsThreeDaysInclusive(): void
    {
        $period = Fasting::getFastingPeriod(FastingKeys::NINEVEH, 2016);
        $this->assertNotNull($period);
        $this->assertSame(['year' => 2016, 'month' => 6, 'day' => 18], $period->start->toArray());
        $this->assertSame(['year' => 2016, 'month' => 6, 'day' => 20], $period->end->toArray());
    }

    public function testFilsetaIsFixed(): void
    {
        $period = Fasting::getFastingPeriod(FastingKeys::FILSETA, 2016);
        $this->assertSame(['year' => 2016, 'month' => 12, 'day' => 1], $period->start->toArray());
        // Nehase 1-15; the Feast of the Assumption is Nehase 16.
        $this->assertSame(['year' => 2016, 'month' => 12, 'day' => 15], $period->end->toArray());
    }

    public function testGetFastingInfoReturnsNameAndDescription(): void
    {
        $info = Fasting::getFastingInfo(FastingKeys::NINEVEH, 2016, ['lang' => 'english']);
        $this->assertNotNull($info);
        $this->assertSame('Fast of Nineveh', $info['name']);
        $this->assertNotNull($info['period']);
    }

    public function testTsomeDihenetHasNoContiguousPeriod(): void
    {
        $info = Fasting::getFastingInfo(FastingKeys::TSOME_DIHENET, 2016, ['lang' => 'english']);
        $this->assertNotNull($info);
        $this->assertNull($info['period']);
    }

    public function testGetFastingDaysForFilsetaWithinNehase(): void
    {
        // Nehase is Ethiopian month 12; Filseta runs day 1-15.
        $days = Fasting::getFastingDays(FastingKeys::FILSETA, 2016, 12);
        $this->assertSame(range(1, 15), $days);
    }

    public function testGetFastingDaysOutsideRangeIsEmpty(): void
    {
        $days = Fasting::getFastingDays(FastingKeys::FILSETA, 2016, 1);
        $this->assertSame([], $days);
    }

    public function testUnknownFastKeyReturnsNull(): void
    {
        $this->assertNull(Fasting::getFastingPeriod('NOT_A_FAST', 2016));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function lentYears(): array
    {
        $years = [];
        foreach ([1893, 1950, 2000, 2016, 2017, 2018, 2050, 2091] as $y) {
            $years["year {$y}"] = [$y];
        }
        return $years;
    }

    /**
     * @dataProvider lentYears
     */
    public function testAbiyTsomeIs55DaysEndingTheDayBeforeFasika(int $year): void
    {
        $period = Fasting::getFastingPeriod(FastingKeys::ABIY_TSOME, $year);
        $this->assertNotNull($period);
        $fasika = BahireHasab::calculate($year)['movableFeasts']['fasika']->ethiopian;
        $this->assertSame(55, DayArithmetic::diffInDays($period->end, $period->start) + 1);
        $this->assertSame($fasika->toArray(), DayArithmetic::addDays($period->end, 1)->toArray());
        $end = Conversions::toGCDate($period->end->year, $period->end->month, $period->end->day);
        $this->assertSame('Saturday', $end->format('l'));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function nebiyatYears(): array
    {
        $years = [];
        foreach ([1893, 1950, 2000, 2015, 2016, 2017, 2018, 2019, 2020, 2050, 2091] as $y) {
            $years["year {$y}"] = [$y];
        }
        return $years;
    }

    /**
     * @dataProvider nebiyatYears
     */
    public function testTsomeNebiyatEndsTheDayBeforeGenna(int $year): void
    {
        $period = Fasting::getFastingPeriod(FastingKeys::TSOME_NEBIYAT, $year);
        $this->assertNotNull($period);
        $genna = Holidays::getHoliday('gena', $year)->ethiopian;
        $this->assertSame(['year' => $year, 'month' => 3, 'day' => 15], $period->start->toArray());
        $this->assertSame($genna->toArray(), DayArithmetic::addDays($period->end, 1)->toArray());
    }

    public function testTsomeNebiyatEndsTahsas27AfterALeapYearAnd28Otherwise(): void
    {
        $this->assertSame(27, Fasting::getFastingPeriod(FastingKeys::TSOME_NEBIYAT, 2016)->end->day);
        $this->assertSame(28, Fasting::getFastingPeriod(FastingKeys::TSOME_NEBIYAT, 2017)->end->day);
    }
}
