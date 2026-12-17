<?php

declare(strict_types=1);

namespace Kenat;

use DateTimeInterface;
use Kenat\Exceptions\InvalidInputTypeException;
use Kenat\Exceptions\KenatException;

/**
 * Hijri (Islamic) calendar support based on the Umm al-Qura calendar.
 *
 * The same month table is embedded in every Kenat port, so all of them show the
 * same Hijri date for a given day. It covers 1 Muharram 1343 AH (1 August 1924)
 * to the end of 1500 AH (October 2077). Outside that range the tabular
 * (arithmetic) Islamic calendar is used.
 *
 * The real start of a Hijri month depends on moon sighting and can differ from
 * Umm al-Qura by a day or two locally. Every method takes an optional
 * `$adjustment` (-2..2): the number of days to shift the Hijri calendar by. With
 * `$adjustment = -1` the Hijri date shown for a day is the previous day's Umm
 * al-Qura date (the month starts one day later).
 *
 * Ported from kenat_py/kenat/hijri.py.
 */
final class Hijri
{
    public const UMM_AL_QURA_FIRST_YEAR = 1343;
    public const UMM_AL_QURA_LAST_YEAR = 1500;

    /** Gregorian date of 1 Muharram 1343: [year, month, day]. */
    public const UMM_AL_QURA_FIRST_DAY = [1924, 8, 1];

    /**
     * One digit per month from Muharram 1343 to Dhu al-Hijjah 1500: month length - 28
     * (so 1 = 29 days, 2 = 30 days; a few early months are 28 or 31 days long).
     */
    public const UMM_AL_QURA_MONTH_LENGTHS =
        '212212220222112121212121212131202212112212211221112212212211212121221130212121222032121211212212'
        . '212121112212212121212121212212122112121212212121212121212212112121221121212121212122221211211221'
        . '222121121121212121212122212121212121212121212121212121212122212121202221212121212122212121212121'
        . '212121212121212121212122212121221221212121212121212112121222121212112122121212121212212121221122'
        . '212121211221121122212121211212122122212121212121121212121212212121212121212212112121212212211212'
        . '121221212121212121212121212211212221221121212122112121212122122121212121212121212122212121221211'
        . '212121212122112121212122212111212122212121211221212212112121212221211212121221212121212121221212'
        . '121212121221221211212122121212112121222121211212122212121121122122212112112212212121212121212212'
        . '121212121212212121211212212212121121212221212112121221221211211221222121121122122122112112122212'
        . '121211212212212121211212212122121211212122212121121212212212121121222212112111222212211211122212'
        . '212121121212212212112121212212122121121212212212112121221221211211222122121121122122122112121212'
        . '122121212112122212121211212212212121121212212211212121212212121212121212212211212112212221121121'
        . '212221212112121222121211212122122121121212122121212121212122121221121212122212112112122212211211'
        . '212221212121121221221212112121221221212112121221221211212121222121121212122211212121122212121212'
        . '112212122121211212122212121121122122212112112212221211211221221212121122121221212121212121212212'
        . '121121221221212112121222121211211222212121121212212212112121212212121212112212212211211221212221'
        . '121121221221212121121221212212112121221221211212121222121121121222122112112122122211211212212212'
        . '121121212212122112121212122122121121212212212112112212221211211221221221121122121222112121212122'
        . '121212112122122121211212122212121121212212212112121212212122112121212212211212112212221121121212'
        . '221212112121222121211212122122112121212122121212121212121221221121121222';

    public const HIJRI_MONTH_NAMES = [
        'english' => [
            'Muharram', 'Safar', "Rabi' al-Awwal", "Rabi' al-Thani", 'Jumada al-Ula', 'Jumada al-Akhirah',
            'Rajab', "Sha'ban", 'Ramadan', 'Shawwal', "Dhu al-Qa'dah", 'Dhu al-Hijjah',
        ],
        'amharic' => [
            'ሙሐረም', 'ሰፈር', 'ረቢዑል አወል', 'ረቢዑል አኺር', 'ጁማደል ኡላ', 'ጁማደል አኺራ',
            'ረጀብ', 'ሻዕባን', 'ረመዳን', 'ሸዋል', 'ዙልቂዕዳ', 'ዙልሒጃ',
        ],
        'arabic' => [
            'محرم', 'صفر', 'ربيع الأول', 'ربيع الآخر', 'جمادى الأولى', 'جمادى الآخرة',
            'رجب', 'شعبان', 'رمضان', 'شوال', 'ذو القعدة', 'ذو الحجة',
        ],
    ];

    /** JDN of 1 Muharram 1 AH (16 July 622, Julian) in the tabular (civil) calendar. */
    private const TABULAR_EPOCH = 1948440;

    /** @var list<int>|null JDN of the first day of each Umm al-Qura month, plus the day after the last. */
    private static ?array $monthStarts = null;

    private function __construct()
    {
    }

    /**
     * Hijri date of an Ethiopian date.
     *
     * @return array{year: int, month: int, day: int}
     * @throws InvalidInputTypeException If the adjustment is not an integer from -2 to 2.
     */
    public static function toHijri(int $ethYear, int $ethMonth, int $ethDay, mixed $adjustment = 0): array
    {
        $g = Conversions::toGC($ethYear, $ethMonth, $ethDay);
        return self::gregorianToHijri($g->year, $g->month, $g->day, $adjustment);
    }

    /**
     * Ethiopian date of a Hijri date.
     *
     * @throws KenatException If the Hijri date is invalid.
     * @throws InvalidInputTypeException If the adjustment is not an integer from -2 to 2.
     */
    public static function fromHijri(int $hYear, int $hMonth, int $hDay, mixed $adjustment = 0): EthiopianDate
    {
        $g = self::hijriToGregorian($hYear, $hMonth, $hDay, $adjustment);
        return Conversions::toEC($g->year, $g->month, $g->day);
    }

    /**
     * Hijri date of a Gregorian date.
     *
     * @return array{year: int, month: int, day: int}
     * @throws InvalidInputTypeException If the adjustment is not an integer from -2 to 2.
     */
    public static function gregorianToHijri(int $gYear, int $gMonth, int $gDay, mixed $adjustment = 0): array
    {
        self::validateAdjustment($adjustment);
        return self::fromJdn(Utils::gregorianToJdn($gYear, $gMonth, $gDay) + $adjustment);
    }

    /**
     * Hijri date of a Gregorian DateTimeInterface (its calendar date is used).
     *
     * @return array{year: int, month: int, day: int}
     */
    public static function fromDateToHijri(DateTimeInterface $date, mixed $adjustment = 0): array
    {
        return self::gregorianToHijri((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'), $adjustment);
    }

    /**
     * Gregorian date of a Hijri date.
     *
     * @throws KenatException If the Hijri date is invalid (year < 1, month not 1-12, day past the month's end).
     * @throws InvalidInputTypeException If the adjustment is not an integer from -2 to 2.
     */
    public static function hijriToGregorian(int $hYear, int $hMonth, int $hDay, mixed $adjustment = 0): GregorianDate
    {
        self::validateAdjustment($adjustment);
        if ($hYear < 1 || $hMonth < 1 || $hMonth > 12 || $hDay < 1 || $hDay > self::hijriMonthLength($hYear, $hMonth)) {
            throw new KenatException("Invalid Hijri date: {$hYear}/{$hMonth}/{$hDay}");
        }
        return Utils::jdnToGregorian(self::toJdn($hYear, $hMonth, $hDay) - $adjustment);
    }

    /**
     * Number of days (29 or 30) in a Hijri month.
     */
    public static function hijriMonthLength(int $year, int $month): int
    {
        if ($year >= self::UMM_AL_QURA_FIRST_YEAR && $year <= self::UMM_AL_QURA_LAST_YEAR) {
            return 28 + (int) self::UMM_AL_QURA_MONTH_LENGTHS[($year - self::UMM_AL_QURA_FIRST_YEAR) * 12 + $month - 1];
        }
        [$nextYear, $nextMonth] = $month === 12 ? [$year + 1, 1] : [$year, $month + 1];
        return self::tabularToJdn($nextYear, $nextMonth, 1) - self::tabularToJdn($year, $month, 1);
    }

    /**
     * Name of a Hijri month (1-12) in 'english', 'amharic' or 'arabic' (English for any other language).
     */
    public static function hijriMonthName(int $month, string $lang = 'english'): string
    {
        $names = self::HIJRI_MONTH_NAMES[$lang] ?? self::HIJRI_MONTH_NAMES['english'];
        return $names[$month - 1];
    }

    /**
     * Formats a Hijri date, e.g. "1 Ramadan 1447 AH", "ረመዳን 1 1447" or "1 رمضان 1447 هـ".
     *
     * @param array{year: int, month: int, day: int} $hijri
     */
    public static function formatHijri(array $hijri, string $lang = 'english'): string
    {
        $name = self::hijriMonthName($hijri['month'], $lang);
        return match ($lang) {
            'amharic' => "{$name} {$hijri['day']} {$hijri['year']}",
            'arabic' => "{$hijri['day']} {$name} {$hijri['year']} هـ",
            default => "{$hijri['day']} {$name} {$hijri['year']} AH",
        };
    }

    /**
     * Hijri date of a Julian Day Number (no adjustment).
     *
     * @return array{year: int, month: int, day: int}
     */
    public static function fromJdn(int $jdn): array
    {
        $starts = self::monthStarts();
        $last = count($starts) - 1;
        if ($jdn >= $starts[0] && $jdn < $starts[$last]) {
            $lo = 0;
            $hi = $last - 1;
            while ($lo < $hi) { // last month start <= jdn
                $mid = intdiv($lo + $hi + 1, 2);
                if ($starts[$mid] <= $jdn) {
                    $lo = $mid;
                } else {
                    $hi = $mid - 1;
                }
            }
            return [
                'year' => self::UMM_AL_QURA_FIRST_YEAR + intdiv($lo, 12),
                'month' => $lo % 12 + 1,
                'day' => $jdn - $starts[$lo] + 1,
            ];
        }
        return self::tabularFromJdn($jdn);
    }

    /**
     * Julian Day Number of a Hijri date (no adjustment, no validation).
     */
    public static function toJdn(int $year, int $month, int $day): int
    {
        if ($year >= self::UMM_AL_QURA_FIRST_YEAR && $year <= self::UMM_AL_QURA_LAST_YEAR) {
            return self::monthStarts()[($year - self::UMM_AL_QURA_FIRST_YEAR) * 12 + $month - 1] + $day - 1;
        }
        return self::tabularToJdn($year, $month, $day);
    }

    /**
     * @throws InvalidInputTypeException If the adjustment is not an integer from -2 to 2.
     */
    public static function validateAdjustment(mixed $adjustment): void
    {
        if (!is_int($adjustment) || $adjustment < -2 || $adjustment > 2) {
            throw new InvalidInputTypeException('hijri', 'adjustment', 'integer from -2 to 2', $adjustment);
        }
    }

    /** @return list<int> */
    private static function monthStarts(): array
    {
        if (self::$monthStarts === null) {
            [$y, $m, $d] = self::UMM_AL_QURA_FIRST_DAY;
            $jdn = Utils::gregorianToJdn($y, $m, $d);
            $starts = [];
            $length = strlen(self::UMM_AL_QURA_MONTH_LENGTHS);
            for ($i = 0; $i < $length; $i++) {
                $starts[] = $jdn;
                $jdn += 28 + (int) self::UMM_AL_QURA_MONTH_LENGTHS[$i];
            }
            $starts[] = $jdn;
            self::$monthStarts = $starts;
        }
        return self::$monthStarts;
    }

    private static function tabularToJdn(int $year, int $month, int $day): int
    {
        return $day + self::floorDiv(59 * ($month - 1) + 1, 2) + 354 * ($year - 1)
            + self::floorDiv(3 + 11 * $year, 30) + self::TABULAR_EPOCH - 1;
    }

    /** @return array{year: int, month: int, day: int} */
    private static function tabularFromJdn(int $jdn): array
    {
        $year = self::floorDiv(30 * ($jdn - self::TABULAR_EPOCH) + 10646, 10631);
        // ceil(2 * (jdn - 29 - start of year) / 59) + 1
        $month = -self::floorDiv(-($jdn - 29 - self::tabularToJdn($year, 1, 1)) * 2, 59) + 1;
        $month = max(1, min(12, $month));
        $day = $jdn - self::tabularToJdn($year, $month, 1) + 1;
        return ['year' => $year, 'month' => $month, 'day' => $day];
    }

    /** Exact integer floor division (Python's //). */
    private static function floorDiv(int $a, int $b): int
    {
        $q = intdiv($a, $b);
        return ($a % $b !== 0 && (($a < 0) !== ($b < 0))) ? $q - 1 : $q;
    }
}
