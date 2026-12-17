<?php

declare(strict_types=1);

namespace Kenat;

/**
 * Fasting period calculations (Lent, Ramadan, etc.) built on top of BahireHasab
 * and Hijri conversion.
 *
 * Ported from kenat/src/fasting.ts.
 */
final class Fasting
{
    private function __construct()
    {
    }

    /**
     * Calculates the start and end dates of a specific fasting period for a given year.
     */
    public static function getFastingPeriod(string $fastKey, int $ethiopianYear): ?DateRange
    {
        $bh = BahireHasab::calculate($ethiopianYear);
        /** @var array<string, Holiday> $movableFeasts */
        $movableFeasts = $bh['movableFeasts'];

        switch ($fastKey) {
            case FastingKeys::ABIY_TSOME:
                $start = $movableFeasts['abiyTsome']->ethiopian ?? null;
                $fasika = $movableFeasts['fasika']->ethiopian ?? null;
                // The 55-day Lent runs through the Saturday before Fasika.
                return ($start && $fasika)
                    ? new DateRange($start, DayArithmetic::addDays($fasika, -1))
                    : null;

            case FastingKeys::TSOME_HAWARYAT:
                $start = $movableFeasts['tsomeHawaryat']->ethiopian ?? null;
                if ($start === null) {
                    return null;
                }
                return new DateRange($start, new EthiopianDate($ethiopianYear, 11, 4));

            case FastingKeys::NINEVEH:
                $start = $movableFeasts['nineveh']->ethiopian ?? null;
                if ($start === null) {
                    return null;
                }
                return new DateRange($start, DayArithmetic::addDays($start, 2));

            case FastingKeys::TSOME_NEBIYAT:
                // Ends on the eve of Genna, which falls on Tahsas 28 (not 29) in the
                // year after a leap year, so the fast then ends on Tahsas 27.
                return new DateRange(
                    new EthiopianDate($ethiopianYear, 3, 15),
                    new EthiopianDate($ethiopianYear, 4, Utils::isEthiopianLeapYear($ethiopianYear - 1) ? 27 : 28)
                );

            case FastingKeys::FILSETA:
                // Nehase 1 to Nehase 14.
                return new DateRange(
                    new EthiopianDate($ethiopianYear, 12, 1),
                    new EthiopianDate($ethiopianYear, 12, 14)
                );

            case FastingKeys::RAMADAN:
                $ranges = Holidays::findHijriMonthRanges($ethiopianYear, 9);
                return isset($ranges[0]) ? self::alignRamadanEndWithConfirmedEid($ranges[0]) : null;

            case FastingKeys::GAHAD:
                // When Timket (Tir 11) falls on a Wednesday or Friday, the weekly fast
                // moves to its eve, Tir 10. (Genna's eve is already inside Tsome Nebiyat.)
                $weekday = Utils::getWeekday(new EthiopianDate($ethiopianYear, 5, 11));
                if ($weekday === 3 || $weekday === 5) {
                    $eve = new EthiopianDate($ethiopianYear, 5, 10);
                    return new DateRange($eve, $eve);
                }
                return null;

            default:
                return null;
        }
    }

    /**
     * Ramadan ends the day before Eid al-Fitr. If Ethiopia's observed Eid date is
     * known (and within 3 days of the calculated one), end the fast the day before it.
     */
    private static function alignRamadanEndWithConfirmedEid(DateRange $period): DateRange
    {
        $endGc = Conversions::toGC($period->end->year, $period->end->month, $period->end->day);
        $calculatedEidJdn = Utils::gregorianToJdn($endGc->year, $endGc->month, $endGc->day) + 1;

        foreach (Constants::confirmedIslamicHolidays()['eidFitr'] ?? [] as [$y, $m, $d]) {
            $eidJdn = Utils::gregorianToJdn($y, $m, $d);
            if (abs($eidJdn - $calculatedEidJdn) <= 3) {
                $last = Utils::jdnToGregorian($eidJdn - 1);
                return new DateRange($period->start, Conversions::toEC($last->year, $last->month, $last->day));
            }
        }

        return $period;
    }

    /**
     * Genna (Tahsas 29, or Tahsas 28 in the year after a leap year) or Timket (Tir 11).
     */
    private static function isGennaOrTimket(EthiopianDate $etDate): bool
    {
        $gennaDay = Utils::isEthiopianLeapYear($etDate->year - 1) ? 28 : 29;
        return ($etDate->month === 4 && $etDate->day === $gennaDay)
            || ($etDate->month === 5 && $etDate->day === 11);
    }

    /**
     * Returns fasting information (names, descriptions, period) for a given fast and year.
     *
     * @param array{lang?: string} $options
     * @return array{key: string, name: string, description: string, tags: string[], period: ?DateRange}|null
     */
    public static function getFastingInfo(string $fastKey, int $ethiopianYear, array $options = []): ?array
    {
        $lang = $options['lang'] ?? 'amharic';
        $info = Constants::fastingInfo()[$fastKey] ?? null;
        if ($info === null) {
            return null;
        }

        $name = $info['name'][$lang] ?? $info['name']['english'];
        $description = $info['description'][$lang] ?? $info['description']['english'];

        // TSOME_DIHENET is a weekly fast (Wed/Fri) with an exception; it doesn't
        // have a single contiguous period.
        if ($fastKey === FastingKeys::TSOME_DIHENET) {
            return [
                'key' => $fastKey,
                'name' => $name,
                'description' => $description,
                'tags' => $info['tags'],
                'period' => null,
            ];
        }

        $period = self::getFastingPeriod($fastKey, $ethiopianYear);
        if ($period === null) {
            return null;
        }

        return [
            'key' => $fastKey,
            'name' => $name,
            'description' => $description,
            'tags' => $info['tags'],
            'period' => $period,
        ];
    }

    /**
     * Checks if a given Ethiopian date is an Orthodox weekly fasting day (Tsome Dihnet).
     *
     * Rules:
     * - Fasting occurs every Wednesday and Friday.
     * - Exception: for the 50 days after Easter (Fasika) up to and including Pentecost
     *   (Paraclete), Wednesdays and Fridays are NOT considered fasting days.
     * - Exception: Genna and Timket are not fasting days when they fall on a
     *   Wednesday or Friday (the fast moves to the eve, see FastingKeys::GAHAD).
     */
    private static function isTsomeDihnetFastDay(EthiopianDate $etDate): bool
    {
        $weekday = Utils::getWeekday($etDate); // 0=Sun ... 6=Sat
        $isWedOrFri = ($weekday === 3 || $weekday === 5);
        if (!$isWedOrFri) {
            return false;
        }

        if (self::isGennaOrTimket($etDate)) {
            return false;
        }

        $bh = BahireHasab::calculate($etDate->year);
        $fasika = $bh['movableFeasts']['fasika']->ethiopian ?? null;
        $paraclete = $bh['movableFeasts']['paraclete']->ethiopian ?? null;
        if ($fasika === null || $paraclete === null) {
            // If for some reason we cannot compute the window, default to standard Wed/Fri fasting.
            return true;
        }

        $daysFromEaster = DayArithmetic::diffInDays($etDate, $fasika);
        $inPentecostSeason = $daysFromEaster >= 1 && DayArithmetic::diffInDays($etDate, $paraclete) <= 0;
        return !$inPentecostSeason;
    }

    /**
     * Returns an array of day numbers in the given Ethiopian month that belong to a fasting period.
     * For TSOME_DIHENET, returns all Wednesdays and Fridays excluding the 50-day period after
     * Easter (through Pentecost). For fixed/range fasts, returns the days intersecting the period.
     *
     * @return int[]
     */
    public static function getFastingDays(string $fastKey, int $year, int $month): array
    {
        $daysInMonth = Utils::getEthiopianDaysInMonth($year, $month);

        if ($fastKey === FastingKeys::TSOME_DIHENET) {
            $out = [];
            for ($d = 1; $d <= $daysInMonth; $d++) {
                if (self::isTsomeDihnetFastDay(new EthiopianDate($year, $month, $d))) {
                    $out[] = $d;
                }
            }
            return $out;
        }

        $period = self::getFastingPeriod($fastKey, $year);
        if ($period === null) {
            return [];
        }

        $startYearMonth = ['y' => $period->start->year, 'm' => $period->start->month];
        $endYearMonth = ['y' => $period->end->year, 'm' => $period->end->month];

        $before = ($year < $startYearMonth['y']) || ($year === $startYearMonth['y'] && $month < $startYearMonth['m']);
        $after = ($year > $endYearMonth['y']) || ($year === $endYearMonth['y'] && $month > $endYearMonth['m']);
        if ($before || $after) {
            return [];
        }

        $startDay = ($year === $period->start->year && $month === $period->start->month) ? $period->start->day : 1;
        $endDay = ($year === $period->end->year && $month === $period->end->month) ? $period->end->day : $daysInMonth;

        $result = [];
        for ($d = $startDay; $d <= $endDay; $d++) {
            $result[] = $d;
        }
        return $result;
    }
}
