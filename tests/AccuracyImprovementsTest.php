<?php

declare(strict_types=1);

namespace Kenat\Tests;

use Kenat\BahireHasab;
use Kenat\Constants;
use Kenat\Conversions;
use Kenat\DayArithmetic;
use Kenat\EthiopianDate;
use Kenat\Exceptions\InvalidGridConfigException;
use Kenat\Exceptions\KenatException;
use Kenat\Fasting;
use Kenat\FastingKeys;
use Kenat\Hijri;
use Kenat\Holiday;
use Kenat\HolidayTags;
use Kenat\Holidays;
use Kenat\IslamicObservance;
use Kenat\Kenat;
use Kenat\MonthGrid;
use Kenat\Observances;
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

    public function testTimketOnWednesdayOrFridayIsNotAWeeklyFastDay(): void
    {
        $years = self::yearsWhere(5, 11, [3, 5]);
        $this->assertNotEmpty($years);
        foreach ($years as $year) {
            $this->assertNotContains(11, Fasting::getFastingDays(FastingKeys::TSOME_DIHENET, $year, 5), (string) $year);
        }
    }

    public function testMeskelOnWednesdayOrFridayIsNotAWeeklyFastDay(): void
    {
        $years = self::yearsWhere(1, 17, [3, 5]);
        $this->assertNotEmpty($years);
        foreach ($years as $year) {
            $this->assertNotContains(17, Fasting::getFastingDays(FastingKeys::TSOME_DIHENET, $year, 1), (string) $year);
        }
    }

    public function testGahadIsTheEveOfTimketAndGennaEveryYear(): void
    {
        for ($year = 1990; $year < 2060; $year++) {
            $period = Fasting::getFastingPeriod(FastingKeys::GAHAD, $year);
            $this->assertNotNull($period);
            $this->assertSame(['year' => $year, 'month' => 5, 'day' => 10], $period->start->toArray());
            $this->assertSame(['year' => $year, 'month' => 5, 'day' => 10], $period->end->toArray());
            $this->assertSame([10], Fasting::getFastingDays(FastingKeys::GAHAD, $year, 5));
            $gennaEve = $year % 4 === 0 ? 27 : 28;
            $this->assertSame(
                ['year' => $year, 'month' => 4, 'day' => $gennaEve],
                Fasting::getFastingPeriod(FastingKeys::GAHAD_GENNA, $year)->start->toArray(),
                (string) $year
            );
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
        $info = Fasting::getFastingInfo(FastingKeys::GAHAD, 2018, ['lang' => 'english']);
        $this->assertNotNull($info);
        $this->assertSame('Gahad (Eve of Timket)', $info['name']);
        $this->assertSame([HolidayTags::RELIGIOUS, HolidayTags::CHRISTIAN], $info['tags']);
        $this->assertStringStartsWith('Gahad', Fasting::getFastingInfo(FastingKeys::GAHAD_GENNA, 2018, ['lang' => 'english'])['name']);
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

    // --- Hijri calendar, observances and Muslim mode ----------------------------

    public function testToHijriAndFromHijri(): void
    {
        // 17 December 2026 = Tahsas 8, 2019 = 8 Rajab 1448 (Umm al-Qura).
        $this->assertSame(['year' => 1448, 'month' => 7, 'day' => 8], Hijri::toHijri(2019, 4, 8));
        $this->assertSame(['year' => 2019, 'month' => 4, 'day' => 8], Hijri::fromHijri(1448, 7, 8)->toArray());
        $this->assertSame(['year' => 1448, 'month' => 7, 'day' => 7], Hijri::toHijri(2019, 4, 8, -1));
        $this->assertSame(['year' => 2019, 'month' => 4, 'day' => 8], Hijri::fromHijri(1448, 7, 7, -1)->toArray());
        $this->assertSame('1 Ramadan 1447 AH', Hijri::formatHijri(['year' => 1447, 'month' => 9, 'day' => 1], 'english'));
        $this->assertSame('ረመዳን 1 1447', Hijri::formatHijri(['year' => 1447, 'month' => 9, 'day' => 1], 'amharic'));
        $this->assertSame('1 رمضان 1447 هـ', Hijri::formatHijri(['year' => 1447, 'month' => 9, 'day' => 1], 'arabic'));
        $this->assertSame(['year' => 1448, 'month' => 7, 'day' => 8], Hijri::gregorianToHijri(2026, 12, 17));
        $this->assertSame(['year' => 2026, 'month' => 12, 'day' => 17], Hijri::hijriToGregorian(1448, 7, 8)->toArray());
    }

    public function testExistingConversionsHijriHelpersUseUmmAlQura(): void
    {
        $this->assertSame(1448, Conversions::getHijriYear(new \DateTimeImmutable('2026-12-17')));
        $this->assertSame('2026-12-17', Conversions::hijriToGregorian(1448, 7, 8, 2026)?->format('Y-m-d'));
        $this->assertNull(Conversions::hijriToGregorian(1448, 7, 8, 2025));
        $this->assertNull(Conversions::hijriToGregorian(1448, 13, 1, 2026));
    }

    /**
     * @dataProvider invalidAdjustmentProvider
     */
    public function testHijriAdjustmentIsValidated(mixed $adjustment): void
    {
        $this->expectException(KenatException::class);
        Hijri::toHijri(2019, 4, 8, $adjustment);
    }

    public static function invalidAdjustmentProvider(): array
    {
        return ['3' => [3], '-3' => [-3], '1.5' => [1.5], 'true' => [true], "'1'" => ['1']];
    }

    public function testInvalidHijriDate(): void
    {
        foreach ([[1447, 13, 1], [1447, 9, 31], [0, 1, 1], [1447, 9, 0]] as [$y, $m, $d]) {
            try {
                Hijri::hijriToGregorian($y, $m, $d);
                $this->fail("Expected an error for {$y}/{$m}/{$d}");
            } catch (KenatException $e) {
                $this->assertStringContainsString('Invalid Hijri date', $e->getMessage());
            }
        }
    }

    public function testHijriOutsideUmmAlQuraRangeRoundTrips(): void
    {
        foreach ([1200, 1320, 1600] as $year) {
            foreach ([1, 6, 12] as $month) {
                $g = Hijri::hijriToGregorian($year, $month, 1);
                $this->assertSame(['year' => $year, 'month' => $month, 'day' => 1], Hijri::gregorianToHijri($g->year, $g->month, $g->day));
            }
        }
    }

    public function testHijriMonthNamesAndLengths(): void
    {
        $this->assertSame('Ramadan', Hijri::hijriMonthName(9));
        $this->assertSame('ረመዳን', Hijri::hijriMonthName(9, 'amharic'));
        $this->assertSame('Ramadan', Hijri::hijriMonthName(9, 'oromo'));
        $this->assertContains(Hijri::hijriMonthLength(1447, 9), [29, 30]);
        $this->assertContains(Hijri::hijriMonthLength(1600, 9), [29, 30]);
    }

    private static function gIso(IslamicObservance|Holiday $o): string
    {
        return sprintf('%04d-%02d-%02d', $o->gregorian->year, $o->gregorian->month, $o->gregorian->day);
    }

    private static function shift(string $iso, int $days): string
    {
        return (new \DateTimeImmutable($iso))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    public function testIslamicObservances2018(): void
    {
        $obs = [];
        foreach (Observances::getIslamicObservances(2018, null, ['lang' => 'english']) as $o) {
            if ($o->kind !== 'fast') {
                $obs[$o->key] = $o;
            }
        }
        $this->assertSame('2026-02-18', self::gIso($obs['ramadanStart']));
        // Ramadan ends the day before Eid al-Fitr; Arafah is the day before Eid al-Adha.
        $eidFitr = self::iso(Holidays::getHoliday('eidFitr', 2018));
        $eidAdha = self::iso(Holidays::getHoliday('eidAdha', 2018));
        $this->assertSame(self::shift($eidFitr, -1), self::gIso($obs['ramadanEnd']));
        $this->assertSame(self::shift($eidFitr, 1), self::gIso($obs['shawwalSixStart']));
        $this->assertSame(self::shift($eidFitr, 6), self::gIso($obs['shawwalSixEnd']));
        $this->assertSame(self::shift($eidAdha, -1), self::gIso($obs['arafah']));
        $this->assertSame(self::shift($eidAdha, -9), self::gIso($obs['dhulHijjahStart']));
        $this->assertSame($eidAdha, self::gIso($obs['dhulHijjahEnd']));
        $this->assertSame([9, 27], [$obs['laylatAlQadr']->hijri['month'], $obs['laylatAlQadr']->hijri['day']]);
        $this->assertSame(['year' => 1448, 'month' => 1, 'day' => 1], $obs['islamicNewYear']->hijri);
        $this->assertSame('Islamic New Year', $obs['islamicNewYear']->name);
    }

    public function testObservancesAreSortedAndMonthFiltered(): void
    {
        $all = Observances::getIslamicObservances(2018, null, ['lang' => 'english']);
        $keys = array_map(fn (IslamicObservance $o) => self::gIso($o) . '|' . $o->key, $all);
        $sorted = $keys;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $keys);

        $month = Observances::getIslamicObservances(2018, 7, ['lang' => 'english']);
        $this->assertNotEmpty($month);
        foreach ($month as $o) {
            $this->assertSame([2018, 7], [$o->ethiopian->year, $o->ethiopian->month]);
        }
    }

    public function testSunnahFastsSkipRamadanEidAndTashriq(): void
    {
        $fasts = array_filter(
            Observances::getIslamicObservances(2018, null, ['lang' => 'english']),
            fn (IslamicObservance $o) => in_array($o->key, ['ayyamAlBid', 'mondayThursdayFast'], true)
        );
        $this->assertNotEmpty($fasts);
        $eidFitr = self::iso(Holidays::getHoliday('eidFitr', 2018));
        $eidAdha = self::iso(Holidays::getHoliday('eidAdha', 2018));
        $blocked = [$eidFitr];
        for ($i = 0; $i < 4; $i++) {
            $blocked[] = self::shift($eidAdha, $i);
        }
        foreach ($fasts as $o) {
            $this->assertNotSame(9, $o->hijri['month']);
            $this->assertNotContains(self::gIso($o), $blocked);
            $this->assertContains(HolidayTags::SUNNAH_FAST, $o->tags);
        }
    }

    /** @return array<int, array> Ethiopian day => grid day */
    private static function gridDays(array $grid): array
    {
        $byDay = [];
        foreach ($grid['days'] as $d) {
            if ($d !== null) {
                $byDay[$d['ethiopian']['day']] = $d;
            }
        }
        return $byDay;
    }

    /** @return list<string> */
    private static function dayKeys(array $day): array
    {
        return array_map(fn (array $h) => $h['key'], $day['holidays']);
    }

    public function testMuslimModeGridShowsHijriAndObservances(): void
    {
        $grid = MonthGrid::create(['year' => 2018, 'month' => 7, 'mode' => 'muslim', 'weekdayLang' => 'english']);
        $this->assertSame([9, 10], array_column($grid['hijriMonths'], 'month'));
        $this->assertSame('Ramadan', $grid['hijriMonths'][0]['monthName']);
        $byDay = self::gridDays($grid);
        foreach ($byDay as $d) {
            $this->assertArrayHasKey('hijri', $d);
        }
        $this->assertSame(1, $byDay[11]['hijri']['day']);
        $this->assertSame('Shawwal', $byDay[11]['hijri']['monthName']);
        $keys = self::dayKeys($byDay[11]);
        $this->assertContains('eidFitr', $keys);
        $this->assertContains('jummah', $keys);
        $this->assertSame('jummah', end($keys)); // observances come before Jummah
        $this->assertContains('ramadanEnd', self::dayKeys($byDay[10]));
    }

    public function testGridHijriAdjustmentMovesLabelsAndEstimatedEid(): void
    {
        $base = MonthGrid::create(['year' => 2018, 'month' => 7, 'mode' => 'muslim', 'weekdayLang' => 'english']);
        $later = MonthGrid::create(['year' => 2018, 'month' => 7, 'mode' => 'muslim', 'weekdayLang' => 'english', 'hijriAdjustment' => -1]);
        $eidDays = static fn (array $grid) => array_keys(array_filter(
            self::gridDays($grid),
            fn (array $d) => in_array('eidFitr', self::dayKeys($d), true)
        ));
        $this->assertSame([11], $eidDays($base));
        $this->assertSame([12], $eidDays($later)); // estimated (2026) Eid moves one day later
        $this->assertSame(self::gridDays($base)[1]['hijri']['day'] - 1, self::gridDays($later)[1]['hijri']['day']);
    }

    public function testGridAdjustmentCanMoveAnEstimatedHolidayIntoTheNextMonth(): void
    {
        // An estimated Islamic holiday on the last day of a month moves into the
        // next month's first day with an adjustment of -1 (one day later).
        for ($year = 2020; $year < 2100; $year++) {
            foreach (Holidays::getHolidaysForYear($year, ['filter' => HolidayTags::ESTIMATED]) as $h) {
                if ($h->ethiopian->day !== 30 || $h->ethiopian->month >= 12) {
                    continue;
                }
                $grid = MonthGrid::create(['year' => $year, 'month' => $h->ethiopian->month + 1, 'mode' => 'muslim', 'hijriAdjustment' => -1]);
                $this->assertContains($h->key, self::dayKeys(self::gridDays($grid)[1]));
                $same = MonthGrid::create(['year' => $year, 'month' => $h->ethiopian->month, 'mode' => 'muslim', 'hijriAdjustment' => -1]);
                $this->assertNotContains($h->key, self::dayKeys(self::gridDays($same)[30]));
                return;
            }
        }
        $this->fail('No estimated holiday on the 30th of a month found');
    }

    public function testOtherModesHaveNoHijriUnlessAsked(): void
    {
        $this->assertArrayNotHasKey('hijriMonths', MonthGrid::create(['year' => 2018, 'month' => 7, 'mode' => 'christian']));
        $grid = MonthGrid::create(['year' => 2018, 'month' => 7, 'showHijri' => true]);
        $this->assertArrayHasKey('hijriMonths', $grid);
        $this->assertArrayHasKey('hijri', self::gridDays($grid)[1]);
    }

    public function testGridUpAndDownKeepHijriOptions(): void
    {
        $grid = new MonthGrid(['year' => 2018, 'month' => 7, 'mode' => 'muslim', 'hijriAdjustment' => -1]);
        $next = $grid->generate()['up']();
        $this->assertSame(8, $next['month']);
        $this->assertArrayHasKey('hijriMonths', $next);
        $this->assertSame(-1, $grid->hijriAdjustment);
    }

    public function testInvalidHijriAdjustmentInGrid(): void
    {
        $this->expectException(InvalidGridConfigException::class);
        MonthGrid::create(['year' => 2018, 'month' => 7, 'mode' => 'muslim', 'hijriAdjustment' => 5]);
    }

    // --- New Orthodox fasts -----------------------------------------------------

    public function testLentPartsCoverGreatLent(): void
    {
        $lent = Fasting::getFastingPeriod(FastingKeys::ABIY_TSOME, 2018);
        $hirkal = Fasting::getFastingPeriod(FastingKeys::TSOME_HIRKAL, 2018);
        $arba = Fasting::getFastingPeriod(FastingKeys::TSOME_ARBA, 2018);
        $himamat = Fasting::getFastingPeriod(FastingKeys::HIMAMAT, 2018);
        $this->assertSame($lent->start->toArray(), $hirkal->start->toArray());
        $this->assertSame($lent->end->toArray(), $himamat->end->toArray());
        $this->assertSame(
            [8, 40, 7],
            array_map(fn ($p) => DayArithmetic::diffInDays($p->end, $p->start) + 1, [$hirkal, $arba, $himamat])
        );
        $this->assertSame(DayArithmetic::addDays($hirkal->end, 1)->toArray(), $arba->start->toArray());
        $this->assertSame(DayArithmetic::addDays($arba->end, 1)->toArray(), $himamat->start->toArray());
        $hosanna = BahireHasab::calculate(2018)['movableFeasts']['hosanna']->ethiopian;
        $this->assertSame($hosanna->toArray(), $himamat->start->toArray());
        // Multi-month range: Tsome Arba covers whole months between its ends.
        $this->assertNotEmpty(Fasting::getFastingDays(FastingKeys::TSOME_ARBA, 2018, $arba->start->month));
    }

    public function testFilsetaAndTsomeTsige(): void
    {
        $this->assertSame(['year' => 2018, 'month' => 12, 'day' => 15], Fasting::getFastingPeriod(FastingKeys::FILSETA, 2018)->end->toArray());
        $tsige = Fasting::getFastingPeriod(FastingKeys::TSOME_TSIGE, 2018);
        $this->assertSame(['year' => 2018, 'month' => 1, 'day' => 26], $tsige->start->toArray());
        $this->assertSame(['year' => 2018, 'month' => 3, 'day' => 6], $tsige->end->toArray());
        $this->assertSame(range(1, 30), Fasting::getFastingDays(FastingKeys::TSOME_TSIGE, 2018, 2));
        $this->assertSame(range(26, 30), Fasting::getFastingDays(FastingKeys::TSOME_TSIGE, 2018, 1));
        $this->assertSame(range(1, 6), Fasting::getFastingDays(FastingKeys::TSOME_TSIGE, 2018, 3));
        $info = Fasting::getFastingInfo(FastingKeys::TSOME_TSIGE, 2018, ['lang' => 'english']);
        $this->assertContains(HolidayTags::OPTIONAL, $info['tags']);
    }
}
