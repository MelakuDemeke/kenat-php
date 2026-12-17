<?php

declare(strict_types=1);

namespace Kenat\Tests;

use Kenat\Constants;
use Kenat\Conversions;
use Kenat\EthiopianDate;
use Kenat\Fasting;
use Kenat\FastingKeys;
use Kenat\Holiday;
use Kenat\HolidayTags;
use Kenat\Holidays;
use Kenat\Kenat;
use Kenat\Utils;
use PHPUnit\Framework\TestCase;

/**
 * Confirmed Islamic dates, year-limited holidays and fasting exceptions.
 */
final class AccuracyImprovementsTest extends TestCase
{
    private const ISLAMIC_KEYS = ['eidFitr', 'eidAdha', 'moulid'];

    private static function iso(Holiday $h): string
    {
        return sprintf('%04d-%02d-%02d', $h->gregorian->year, $h->gregorian->month, $h->gregorian->day);
    }

    // --- Islamic holidays -------------------------------------------------------

    /**
     * @dataProvider islamicKeyProvider
     */
    public function testEveryConfirmedDateIsUsedAndNotEstimated(string $key): void
    {
        foreach (Constants::confirmedIslamicHolidays()[$key] as [$y, $m, $d]) {
            $iso = sprintf('%04d-%02d-%02d', $y, $m, $d);
            $ethYear = Conversions::toEC($y, $m, $d)->year;
            $matches = array_values(array_filter(
                Holidays::getHolidaysForYear($ethYear, ['lang' => 'english']),
                fn (Holiday $h) => $h->key === $key && self::iso($h) === $iso
            ));
            $this->assertCount(1, $matches, "{$key} {$iso}");
            $this->assertNotContains(HolidayTags::ESTIMATED, $matches[0]->tags);
        }
    }

    public static function islamicKeyProvider(): array
    {
        return ['eidFitr' => ['eidFitr'], 'eidAdha' => ['eidAdha'], 'moulid' => ['moulid']];
    }

    public function testUnconfirmedIslamicDatesAreTaggedEstimated(): void
    {
        // Ethiopian year 2022 (September 2029 - September 2030) is outside the confirmed table.
        $holidays = Holidays::getHolidaysForYear(2022, ['lang' => 'english']);
        $islamic = array_filter($holidays, fn (Holiday $h) => in_array($h->key, self::ISLAMIC_KEYS, true));
        $others = array_filter($holidays, fn (Holiday $h) => !in_array($h->key, self::ISLAMIC_KEYS, true));

        $this->assertNotEmpty($islamic);
        foreach ($islamic as $h) {
            $this->assertContains(HolidayTags::ESTIMATED, $h->tags, $h->key);
        }
        // Christian and state holidays are never estimated.
        foreach ($others as $h) {
            $this->assertNotContains(HolidayTags::ESTIMATED, $h->tags, $h->key);
        }
    }

    public function testEstimatedTagAppliesToSingleLookupAndMonthLists(): void
    {
        $eid = Holidays::getHoliday('eidFitr', 2022);
        $this->assertNotNull($eid);
        $this->assertContains(HolidayTags::ESTIMATED, $eid->tags);

        $inMonth = array_values(array_filter(
            Holidays::getHolidaysInMonth(2022, $eid->ethiopian->month),
            fn (Holiday $h) => $h->key === 'eidFitr'
        ));
        $this->assertNotEmpty($inMonth);
        $this->assertContains(HolidayTags::ESTIMATED, $inMonth[0]->tags);

        $onDay = array_values(array_filter(
            (new Kenat($eid->ethiopian))->isHoliday(),
            fn (Holiday $h) => $h->key === 'eidFitr'
        ));
        $this->assertCount(1, $onDay);
        $this->assertContains(HolidayTags::ESTIMATED, $onDay[0]->tags);
    }

    public function testConfirmedDateIsReturnedByMonthListsAndIsHoliday(): void
    {
        // Eid al-Fitr 2024 was observed on 10 April 2024 = Miazia 2, 2016.
        $inMonth = array_values(array_filter(
            Holidays::getHolidaysInMonth(2016, 8),
            fn (Holiday $h) => $h->key === 'eidFitr'
        ));
        $this->assertCount(1, $inMonth);
        $this->assertSame(2, $inMonth[0]->ethiopian->day);
        $this->assertNotContains(HolidayTags::ESTIMATED, $inMonth[0]->tags);

        $keys = array_map(fn (Holiday $h) => $h->key, (new Kenat(new EthiopianDate(2016, 8, 2)))->isHoliday());
        $this->assertContains('eidFitr', $keys);
    }

    public function testEstimatedFilterReturnsOnlyIslamicHolidays(): void
    {
        $keys = array_unique(array_map(
            fn (Holiday $h) => $h->key,
            Holidays::getHolidaysForYear(2022, ['filter' => HolidayTags::ESTIMATED])
        ));
        $this->assertNotEmpty($keys);
        $this->assertSame([], array_diff($keys, self::ISLAMIC_KEYS));
    }

    public function testRamadan2024EndsTheDayBeforeConfirmedEid(): void
    {
        $period = Fasting::getFastingPeriod(FastingKeys::RAMADAN, 2016);
        $this->assertNotNull($period);
        $end = Conversions::toGC($period->end->year, $period->end->month, $period->end->day);
        $this->assertSame(['year' => 2024, 'month' => 4, 'day' => 9], $end->toArray());
    }

    // --- Downfall of the Derg ---------------------------------------------------

    /**
     * @dataProvider dergYearProvider
     */
    public function testDergDownfallOnlyBetween1992And2024(int $ethYear, bool $expected): void
    {
        $holiday = Holidays::getHoliday('dergDownfall', $ethYear, ['lang' => 'english']);
        $this->assertSame($expected, $holiday !== null);
        if ($holiday !== null) {
            $this->assertSame(['year' => $ethYear, 'month' => 9, 'day' => 20], $holiday->ethiopian->toArray());
            $g = Conversions::toGC($ethYear, 9, 20);
            $this->assertSame([5, 28], [$g->month, $g->day]);
            $this->assertContains(HolidayTags::PUBLIC, $holiday->tags);
            $this->assertSame('Downfall of the Derg', $holiday->name);
        }
    }

    public static function dergYearProvider(): array
    {
        return [
            '1983' => [1983, false],
            '1984' => [1984, true],
            '2000' => [2000, true],
            '2016' => [2016, true],
            '2017' => [2017, false],
        ];
    }

    public function testDergDownfallInYearAndMonthLists(): void
    {
        $keys = fn (array $list) => array_map(fn (Holiday $h) => $h->key, $list);
        $this->assertContains('dergDownfall', $keys(Holidays::getHolidaysForYear(2010)));
        $this->assertNotContains('dergDownfall', $keys(Holidays::getHolidaysForYear(2018)));
        $this->assertContains('dergDownfall', $keys(Holidays::getHolidaysInMonth(2010, 9)));
        $this->assertNotContains('dergDownfall', $keys(Holidays::getHolidaysInMonth(2018, 9)));
        $this->assertArrayHasKey('dergDownfall', Constants::holidayNames());
    }

    // --- Fasting exceptions -----------------------------------------------------

    /**
     * @param int[] $weekdays
     * @return list<int>
     */
    private static function yearsWhere(int $month, int $day, array $weekdays): array
    {
        $years = [];
        for ($y = 1990; $y < 2060; $y++) {
            if (in_array(Utils::getWeekday(new EthiopianDate($y, $month, $day)), $weekdays, true)) {
                $years[] = $y;
            }
        }
        return $years;
    }

    public function testGennaOnWednesdayOrFridayIsNotAWeeklyFastDay(): void
    {
        $checked = 0;
        for ($y = 1990; $y < 2060; $y++) {
            $gennaDay = Utils::isEthiopianLeapYear($y - 1) ? 28 : 29;
            $weekday = Utils::getWeekday(new EthiopianDate($y, 4, $gennaDay));
            if ($weekday === 3 || $weekday === 5) {
                $this->assertNotContains($gennaDay, Fasting::getFastingDays(FastingKeys::TSOME_DIHENET, $y, 4), (string) $y);
                $checked++;
            }
        }
        $this->assertGreaterThan(0, $checked);

        // Genna 2018 (7 January 2026) was a Wednesday.
        $this->assertSame(3, Utils::getWeekday(new EthiopianDate(2018, 4, 29)));
        $this->assertNotContains(29, Fasting::getFastingDays(FastingKeys::TSOME_DIHENET, 2018, 4));
    }

    public function testTimketOnWednesdayOrFridayMovesTheFastToGahad(): void
    {
        $years = self::yearsWhere(5, 11, [3, 5]);
        $this->assertNotEmpty($years);
        foreach ($years as $year) {
            $this->assertNotContains(11, Fasting::getFastingDays(FastingKeys::TSOME_DIHENET, $year, 5), (string) $year);
            $period = Fasting::getFastingPeriod(FastingKeys::GAHAD, $year);
            $this->assertNotNull($period);
            $this->assertSame(['year' => $year, 'month' => 5, 'day' => 10], $period->start->toArray());
            $this->assertSame(['year' => $year, 'month' => 5, 'day' => 10], $period->end->toArray());
            $this->assertSame([10], Fasting::getFastingDays(FastingKeys::GAHAD, $year, 5));
        }
    }

    public function testNoGahadWhenTimketIsNotOnWednesdayOrFriday(): void
    {
        foreach (self::yearsWhere(5, 11, [0, 1, 2, 4, 6]) as $year) {
            $this->assertNull(Fasting::getFastingPeriod(FastingKeys::GAHAD, $year));
            $this->assertSame([], Fasting::getFastingDays(FastingKeys::GAHAD, $year, 5));
        }
    }

    public function testOtherWednesdaysAndFridaysAreStillFastDays(): void
    {
        // Tir 2018: Timket (Tir 11) is a Monday, so every Wednesday and Friday is a fast day.
        $days = Fasting::getFastingDays(FastingKeys::TSOME_DIHENET, 2018, 5);
        $this->assertNotEmpty($days);
        $expected = [];
        for ($d = 1; $d <= 30; $d++) {
            if (in_array(Utils::getWeekday(new EthiopianDate(2018, 5, $d)), [3, 5], true)) {
                $expected[] = $d;
            }
        }
        $this->assertSame($expected, $days);
    }

    public function testGahadHasFastingInfo(): void
    {
        $info = Fasting::getFastingInfo(FastingKeys::GAHAD, self::yearsWhere(5, 11, [3, 5])[0], ['lang' => 'english']);
        $this->assertNotNull($info);
        $this->assertSame('Gahad (Eve of Timket)', $info['name']);
        $this->assertSame([HolidayTags::RELIGIOUS, HolidayTags::CHRISTIAN], $info['tags']);
    }

    public function testTsomeNebiyatDescriptionMentionsTheEveOfGenna(): void
    {
        $info = Fasting::getFastingInfo(FastingKeys::TSOME_NEBIYAT, 2017, ['lang' => 'english']);
        $this->assertStringContainsString('eve of Genna', $info['description']);
    }

    // --- Distance to holidays that only existed in some years -------------------

    public function testDistanceToAHolidayOutsideItsYears(): void
    {
        // Today is Tahsas 8, 2019 (17 December 2026): the last Downfall of the
        // Derg holiday was Ginbot 20, 2016 (28 May 2024), 933 days earlier.
        $today = new EthiopianDate(2019, 4, 8);
        $this->assertSame(['year' => 2026, 'month' => 12, 'day' => 17], Conversions::toGC(2019, 4, 8)->toArray());

        $past = Kenat::distanceToHoliday('dergDownfall', ['direction' => 'past', 'units' => ['days'], 'today' => $today]);
        $this->assertSame(933, $past->totalDays);
        $auto = Kenat::distanceToHoliday('dergDownfall', ['units' => ['days'], 'today' => $today]);
        $this->assertSame(933, $auto->totalDays);

        try {
            Kenat::distanceToHoliday('dergDownfall', ['direction' => 'future', 'today' => $today]);
            $this->fail('Expected KenatException');
        } catch (\Kenat\Exceptions\KenatException $e) {
            $this->assertNotInstanceOf(\Kenat\Exceptions\UnknownHolidayException::class, $e);
            $this->assertStringContainsString("No upcoming occurrence of holiday 'dergDownfall'", $e->getMessage());
        }

        $this->expectException(\Kenat\Exceptions\UnknownHolidayException::class);
        Kenat::distanceToHoliday('notAHoliday', ['today' => $today]);
    }

    public function testDistanceToHolidayTodayOptionKeepsNormalHolidaysWorking(): void
    {
        // Genna 2019 is Tahsas 29 (7 January 2027), 21 days after Tahsas 8.
        $today = new EthiopianDate(2019, 4, 8);
        $this->assertSame(21, Kenat::distanceToHoliday('gena', ['units' => ['days'], 'today' => $today])->totalDays);
        $this->assertSame(21, Kenat::distanceToHoliday('gena', ['direction' => 'future', 'units' => ['days'], 'today' => $today])->totalDays);
    }
}
