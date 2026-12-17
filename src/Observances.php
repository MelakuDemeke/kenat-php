<?php

declare(strict_types=1);

namespace Kenat;

use Kenat\Exceptions\InvalidInputTypeException;

/**
 * Islamic observances for Muslim mode: notable days and nights, Ramadan's start
 * and end, the first ten days of Dhul Hijjah, and Sunnah (voluntary) fast days.
 *
 * Hijri dates come from the Umm al-Qura calendar (Hijri), shifted by the optional
 * `hijriAdjustment` (-2..2). Days tied to an Eid (end of Ramadan, six days of
 * Shawwal, Day of Arafah, first ten of Dhul Hijjah) follow the Eid date Kenat
 * reports, so they use Ethiopia's observed Eid when it is known.
 *
 * Ported from kenat_py/kenat/observances.py.
 */
final class Observances
{
    private const OBSERVANCE = [HolidayTags::MUSLIM, HolidayTags::RELIGIOUS, HolidayTags::OBSERVANCE];
    private const SUNNAH = [HolidayTags::MUSLIM, HolidayTags::RELIGIOUS, HolidayTags::SUNNAH_FAST];
    private const BOTH = [HolidayTags::MUSLIM, HolidayTags::RELIGIOUS, HolidayTags::OBSERVANCE, HolidayTags::SUNNAH_FAST];

    /** "hijriMonth-hijriDay" => [key, kind, tags] */
    private const BY_HIJRI_DATE = [
        '1-1' => ['islamicNewYear', 'day', self::OBSERVANCE],
        '1-9' => ['tasua', 'fast', self::SUNNAH],
        '1-10' => ['ashura', 'day', self::BOTH],
        '7-27' => ['israMiraj', 'night', self::OBSERVANCE],
        '8-15' => ['midShaban', 'night', self::OBSERVANCE],
        '9-1' => ['ramadanStart', 'start', self::OBSERVANCE],
        '9-27' => ['laylatAlQadr', 'night', self::OBSERVANCE],
    ];

    private function __construct()
    {
    }

    /**
     * Islamic observances in an Ethiopian year, or in one month of it.
     *
     * Each has a kind ('day', 'night', 'fast', 'start' or 'end'). Sunnah fast days
     * carry the 'sunnah-fast' tag; notable days, nights and period markers carry
     * 'observance'. Sunnah fasts are not marked in Ramadan, on Eid al-Fitr, or on
     * Eid al-Adha and the three days of Tashriq.
     *
     * @param int|null $ethMonth Ethiopian month (1-13), or null for the whole year.
     * @param array{lang?: string, hijriAdjustment?: int} $options
     * @return list<IslamicObservance> Sorted by date, then key.
     * @throws InvalidInputTypeException If the month or Hijri adjustment is invalid.
     */
    public static function getIslamicObservances(int $ethYear, ?int $ethMonth = null, array $options = []): array
    {
        $lang = $options['lang'] ?? 'amharic';
        $adjustment = $options['hijriAdjustment'] ?? 0;
        Hijri::validateAdjustment($adjustment);

        if ($ethMonth === null) {
            $start = self::ethToJdn($ethYear, 1, 1);
            $end = self::ethToJdn($ethYear + 1, 1, 1) - 1;
        } else {
            if ($ethMonth < 1 || $ethMonth > 13) {
                throw new InvalidInputTypeException('getIslamicObservances', 'ethMonth', 'number between 1 and 13', $ethMonth);
            }
            $start = self::ethToJdn($ethYear, $ethMonth, 1);
            $end = $start + Utils::getEthiopianDaysInMonth($ethYear, $ethMonth) - 1;
        }

        /** @var array<string, IslamicObservance> $found "jdn|key" => observance */
        $found = [];
        $add = static function (string $key, string $kind, array $tags, int $jdn) use (&$found, $start, $end, $lang, $adjustment): void {
            if ($jdn >= $start && $jdn <= $end) {
                $found[sprintf('%09d|%s', $jdn, $key)] = self::entry($key, $kind, $tags, $jdn, $lang, $adjustment);
            }
        };

        // Days that depend on an Eid follow Kenat's Eid dates.
        $noSunnahFast = [];
        foreach (self::eidJdns('eidFitr', $ethYear - 1, $ethYear + 1, $adjustment) as $eid) {
            $add('ramadanEnd', 'end', self::OBSERVANCE, $eid - 1);
            $add('shawwalSixStart', 'start', self::SUNNAH, $eid + 1);
            $add('shawwalSixEnd', 'end', self::SUNNAH, $eid + 6);
            $noSunnahFast[$eid] = true;
        }
        foreach (self::eidJdns('eidAdha', $ethYear - 1, $ethYear + 1, $adjustment) as $eid) {
            $add('dhulHijjahStart', 'start', self::OBSERVANCE, $eid - 9);
            $add('arafah', 'day', self::BOTH, $eid - 1);
            $add('dhulHijjahEnd', 'end', self::OBSERVANCE, $eid);
            // Eid al-Adha and the three days of Tashriq are not fast days.
            for ($i = 0; $i < 4; $i++) {
                $noSunnahFast[$eid + $i] = true;
            }
        }

        for ($jdn = $start; $jdn <= $end; $jdn++) {
            $h = Hijri::fromJdn($jdn + $adjustment);
            $fixed = self::BY_HIJRI_DATE["{$h['month']}-{$h['day']}"] ?? null;
            if ($fixed !== null) {
                $add($fixed[0], $fixed[1], $fixed[2], $jdn);
            }
            // Ramadan is an obligatory fast, so Sunnah fasts are not marked in it.
            if ($h['month'] !== 9 && !isset($noSunnahFast[$jdn])) {
                if (in_array($h['day'], [13, 14, 15], true)) {
                    $add('ayyamAlBid', 'fast', self::SUNNAH, $jdn);
                }
                $weekday = Utils::mod($jdn + 1, 7); // 0 = Sunday
                if ($weekday === 1 || $weekday === 4) { // Monday, Thursday
                    $add('mondayThursdayFast', 'fast', self::SUNNAH, $jdn);
                }
            }
        }

        ksort($found, SORT_STRING);
        return array_values($found);
    }

    /**
     * JDNs of an Eid for Ethiopian years $firstYear..$lastYear. A calculated
     * (unconfirmed) date moves with the Hijri adjustment.
     *
     * @return list<int>
     */
    private static function eidJdns(string $key, int $firstYear, int $lastYear, int $adjustment): array
    {
        $jdns = [];
        for ($year = $firstYear; $year <= $lastYear; $year++) {
            foreach (Holidays::findAllIslamicOccurrences($year, $key) as $occurrence) {
                $g = $occurrence['gregorian'];
                $jdn = Utils::gregorianToJdn($g->year, $g->month, $g->day);
                if (!$occurrence['confirmed']) {
                    $jdn -= $adjustment;
                }
                $jdns[$jdn] = $jdn;
            }
        }
        ksort($jdns);
        return array_values($jdns);
    }

    /** @param string[] $tags */
    private static function entry(string $key, string $kind, array $tags, int $jdn, string $lang, int $adjustment): IslamicObservance
    {
        $info = Constants::islamicObservanceInfo()[$key];
        $g = Utils::jdnToGregorian($jdn);
        return new IslamicObservance(
            key: $key,
            kind: $kind,
            name: $info['name'][$lang] ?? $info['name']['english'],
            description: $info['description'][$lang] ?? $info['description']['english'],
            tags: $tags,
            ethiopian: Conversions::toEC($g->year, $g->month, $g->day),
            gregorian: $g,
            hijri: Hijri::fromJdn($jdn + $adjustment)
        );
    }

    private static function ethToJdn(int $year, int $month, int $day): int
    {
        $g = Conversions::toGC($year, $month, $day);
        return Utils::gregorianToJdn($g->year, $g->month, $g->day);
    }
}
