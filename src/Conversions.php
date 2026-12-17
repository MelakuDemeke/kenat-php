<?php

declare(strict_types=1);

namespace Kenat;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Kenat\Exceptions\InvalidEthiopianDateException;
use Kenat\Exceptions\InvalidGregorianDateException;
use Kenat\Exceptions\KenatException;

/**
 * The Ethiopian<->Gregorian conversion core, plus compatibility Hijri helpers.
 *
 * Ported from kenat/src/conversions.ts. Hijri dates (and so the Muslim holidays
 * and Ramadan) now come from the Umm al-Qura calendar in Hijri, the same table
 * every Kenat port uses; see that class for the full Hijri API.
 */
final class Conversions
{
    private function __construct()
    {
    }

    /**
     * Converts an Ethiopian date to its corresponding Gregorian date.
     *
     * @throws InvalidEthiopianDateException If the provided Ethiopian date is invalid.
     */
    public static function toGC(int $ethYear, int $ethMonth, int $ethDay): GregorianDate
    {
        if ($ethMonth < 1 || $ethMonth > 13) {
            throw new InvalidEthiopianDateException($ethYear, $ethMonth, $ethDay);
        }
        $maxDay = $ethMonth === 13 ? (Utils::isEthiopianLeapYear($ethYear) ? 6 : 5) : 30;
        if ($ethDay < 1 || $ethDay > $maxDay) {
            throw new InvalidEthiopianDateException($ethYear, $ethMonth, $ethDay);
        }

        $newYear = Utils::getGregorianDateOfEthiopianNewYear($ethYear);
        $daysSinceNewYear = ($ethMonth - 1) * 30 + $ethDay - 1;
        $newYearJdn = Utils::gregorianToJdn($newYear['gregorianYear'], $newYear['month'], $newYear['day']);

        return Utils::jdnToGregorian($newYearJdn + $daysSinceNewYear);
    }

    /**
     * Converts a Gregorian date to the Ethiopian calendar (EC) date.
     *
     * Any valid (proleptic) Gregorian date from the start of the Ethiopian era
     * onward is accepted: years are counted in 4-year cycles from a fixed anchor,
     * so there is no 1900-2100 limit.
     *
     * @throws InvalidGregorianDateException If the input date is invalid or falls before Ethiopian year 1.
     */
    public static function toEC(int $gYear, int $gMonth, int $gDay): EthiopianDate
    {
        if (!checkdate($gMonth, $gDay, $gYear)) {
            throw new InvalidGregorianDateException($gYear, $gMonth, $gDay);
        }

        $inputJdn = Utils::gregorianToJdn($gYear, $gMonth, $gDay);
        $baseJdn = Utils::gregorianToJdn(1971, 9, 12);

        $diffDays = $inputJdn - $baseJdn;
        // Dates before the 1971-09-12 base make $diffDays negative, so this must floor toward
        // negative infinity like JS's Math.floor(), not truncate toward zero.
        $fourYearCycles = Utils::floorDiv($diffDays, 1461);
        $remainingDays = $diffDays - $fourYearCycles * 1461;
        $remainingYears = intdiv($remainingDays, 365);

        if ($remainingYears === 4) {
            $remainingYears = 3;
        }

        $remainingMonths = intdiv($remainingDays - $remainingYears * 365, 30);
        $remainingDayOfMonth = $remainingDays - $remainingYears * 365 - $remainingMonths * 30;

        $ethYear = 1964 + $fourYearCycles * 4 + $remainingYears;
        $month = $remainingMonths + 1;
        $day = $remainingDayOfMonth + 1;

        if ($ethYear < 1) {
            // Before Meskerem 1 of year 1 (August 27, 8 A.D.), the start of the Ethiopian era.
            throw new InvalidGregorianDateException($gYear, $gMonth, $gDay);
        }

        return new EthiopianDate($ethYear, $month, $day);
    }

    /**
     * Converts an Ethiopian date to a Gregorian calendar DateTimeImmutable (UTC midnight).
     */
    public static function toGCDate(int $ethYear, int $ethMonth, int $ethDay): DateTimeImmutable
    {
        $g = self::toGC($ethYear, $ethMonth, $ethDay);
        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $g->year, $g->month, $g->day), new DateTimeZone('UTC'));
    }

    /**
     * Converts a Gregorian DateTimeInterface to the Ethiopian Calendar (EC) date.
     */
    public static function fromDateToEC(DateTimeInterface $date): EthiopianDate
    {
        return self::toEC((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));
    }

    // --- Hijri (Islamic calendar) conversions ---

    /**
     * Gets the Hijri (Umm al-Qura) year of a Gregorian date.
     */
    public static function getHijriYear(DateTimeInterface $date): int
    {
        return Hijri::fromDateToHijri($date)['year'];
    }

    /**
     * Gregorian date of a Hijri (Umm al-Qura) date, or null if it is invalid or does
     * not fall in $gregorianYear. Kept for compatibility; see Hijri::hijriToGregorian().
     */
    public static function hijriToGregorian(int $hYear, int $hMonth, int $hDay, int $gregorianYear): ?DateTimeImmutable
    {
        try {
            $g = Hijri::hijriToGregorian($hYear, $hMonth, $hDay);
        } catch (KenatException) {
            return null;
        }
        if ($g->year !== $gregorianYear) {
            return null;
        }
        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $g->year, $g->month, $g->day), new DateTimeZone('UTC'));
    }

    /**
     * Converts a Julian Day Number to a Hijri date in the tabular Islamic calendar.
     *
     * Kept for backward compatibility only: Kenat uses the Umm al-Qura calendar
     * (Hijri::fromJdn()) for Hijri dates and Islamic holidays.
     *
     * Same epoch/formula as kenat_py's `_jd_to_hijri` (a standard tabular Islamic
     * calendar algorithm), adapted to integer JDN input instead of a
     * fractional-day Julian Date.
     *
     * @return array{year: int, month: int, day: int}
     */
    public static function jdnToHijri(int $jdn): array
    {
        // kenat_py takes `floor(jd) + 0.5 - 1948439.5`; for an integer JDN input
        // that reduces to a plain integer offset.
        $jd = $jdn - 1948439;

        $year = (int) floor((30 * $jd + 10646) / 10631);
        $startOfYear = 354 * ($year - 1) + (int) floor((3 + 11 * $year) / 30);
        $dayOfYear = $jd - $startOfYear;
        $month = (int) floor($dayOfYear / 29.5) + 1;
        if ($month > 12) {
            $month = 12;
        }
        $startOfMonth = 29.5 * ($month - 1);
        $day = (int) floor($jd - ($startOfYear + $startOfMonth)) + 1;

        return ['year' => $year, 'month' => $month, 'day' => $day];
    }
}
