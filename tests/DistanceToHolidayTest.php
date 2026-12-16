<?php

declare(strict_types=1);

namespace Kenat\Tests;

use Kenat\DayArithmetic;
use Kenat\EthiopianDate;
use Kenat\Holidays;
use Kenat\Kenat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DistanceToHolidayTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function holidayKeys(): array
    {
        return [
            'enkutatash' => ['enkutatash'],
            'meskel' => ['meskel'],
            'gena' => ['gena'],
            'timket' => ['timket'],
            'fasika' => ['fasika'],
        ];
    }

    /**
     * Days since the most recent occurrence of $key on or before $today,
     * checked directly against the holiday calendar for this year and last year.
     */
    private static function daysSinceLatest(string $key, EthiopianDate $today): int
    {
        $best = null;
        foreach ([$today->year - 1, $today->year] as $year) {
            $holiday = Holidays::getHoliday($key, $year);
            if ($holiday === null) {
                continue;
            }
            $diff = DayArithmetic::diffInDays($holiday->ethiopian, $today);
            if ($diff <= 0 && ($best === null || $diff > $best)) {
                $best = $diff;
            }
        }
        self::assertNotNull($best, "No occurrence of $key on or before today");

        return abs($best);
    }

    #[DataProvider('holidayKeys')]
    public function testPastUsesTheMostRecentOccurrence(string $key): void
    {
        $today = Kenat::now()->getEthiopian();
        $result = Kenat::distanceToHoliday($key, ['direction' => 'past', 'units' => ['days']]);

        $this->assertSame(self::daysSinceLatest($key, $today), $result->totalDays);
        $this->assertLessThan(366, $result->totalDays);
    }

    #[DataProvider('holidayKeys')]
    public function testAutoPicksTheNearerOccurrence(string $key): void
    {
        $today = Kenat::now()->getEthiopian();
        $sincePast = self::daysSinceLatest($key, $today);
        $untilFuture = Kenat::distanceToHoliday($key, ['direction' => 'future', 'units' => ['days']])->totalDays;
        $auto = Kenat::distanceToHoliday($key, ['direction' => 'auto', 'units' => ['days']]);

        $this->assertSame(min($untilFuture, $sincePast), $auto->totalDays);
        $this->assertSame($untilFuture <= $sincePast ? 1 : -1, $auto->sign);
    }
}
