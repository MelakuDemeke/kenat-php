# Kenat PHP / ቀናት

![Kenat / ቀናት — Ethiopian calendar library for PHP](assets/img/kenat-php-banner.png)

A modern PHP library for the Ethiopian calendar: bidirectional Ethiopian ↔ Gregorian date
conversion, Amharic/English/Geez formatting, date arithmetic, calendar grid generation, and a
full **Bahire Hasab (ባሕረ ሃሳብ)** implementation for computing movable religious holidays and
fasting periods.

This is a PHP port of [`kenat`](https://github.com/MelakuDemeke/kenat) (the JavaScript/TypeScript
original), sharing the same holiday data, Bahire Hasab algorithm, and API shape — adapted to
idiomatic, typed, modern PHP (PHP 8.1+, PSR-4, immutable value objects, zero runtime dependencies).

## Features

- **Bidirectional conversion** between Ethiopian and Gregorian calendars.
- **Calendar preference**: read or format any date as Ethiopian *or* Gregorian.
- **Complete holiday system**: public, religious (Christian & Muslim), and cultural holidays,
  filterable by tag. `HolidayTags::PUBLIC` returns the 12 days off set by Proclamation No. 1334/2024;
  Martyrs' Day and Nations, Nationalities and Peoples' Day are tagged `HolidayTags::MEMORIAL` (not a day off).
- **Bahire Hasab (ባሕረ ሃሳብ)**: the traditional algorithm for movable feasts and fasts.
- **Localized formatting**: Amharic and English, including Geez numerals.
- **Full date arithmetic**: add/subtract days, months, years across the 13-month calendar.
- **Start/end of period**, date comparison, distance/diff helpers.
- **Ethiopian time**: 12-hour day/night time system, with conversion to/from Gregorian 24-hour time.
- **Calendar grid generation**: month/year grids with holiday and Orthodox saints-day overlays.
- **Fasting periods**: Lent (and its parts), Nineveh, Gahad, Filseta, Tsome Tsige, Ramadan, and more.
- **Hijri calendar and Muslim mode**: Umm al-Qura Hijri dates side by side with Ethiopian dates, Islamic observances and Sunnah fast days.
- **Immutable & chainable**: every method that changes a date returns a *new* `Kenat` instance.
- **Zero runtime dependencies.**

## Installation

```bash
composer require melakudemeke/kenat-php
```

Requires PHP 8.1 or later.

## Quick Start

```php
use Kenat\Kenat;

$today = new Kenat();
echo $today->format(); // e.g. "ጥቅምት 5 2018"

$date = new Kenat('2016/10/5');
echo $date->formatInGeezAmharic(); // "ሰኔ ፭ ፳፻፲፮"
echo $date->getGregorian()->year;  // 2024

$nextWeek = $date->addDays(7);
echo $nextWeek->formatShort(); // "2016/10/12"
```

## Date Conversion

```php
use Kenat\Conversions;

$gregorian = Conversions::toGC(2016, 1, 1); // GregorianDate{ year: 2023, month: 9, day: 12 }
$ethiopian = Conversions::toEC(2024, 6, 7); // EthiopianDate{ year: 2016, month: 9, day: 30 }
```

`toEC` accepts any valid Gregorian date from the start of the Ethiopian era onward; it is no
longer limited to 1900-2100 (e.g. `Conversions::toEC(1800, 1, 1)` is Tahsas 24, 1792). Invalid
dates and dates before Ethiopian year 1 throw `InvalidGregorianDateException`.

## Holidays & Bahire Hasab

```php
use Kenat\BahireHasab;
use Kenat\Holidays;
use Kenat\HolidayTags;

$bahireHasab = BahireHasab::calculate(2016);
echo $bahireHasab['evangelist']['name']; // "ዮሐንስ"
echo $bahireHasab['movableFeasts']['fasika']->ethiopian->day; // 27 (Fasika/Easter)

$publicHolidays = Holidays::getHolidaysForYear(2016, ['filter' => HolidayTags::PUBLIC]);
foreach ($publicHolidays as $holiday) {
    echo "{$holiday->name}: {$holiday->ethiopian->month}/{$holiday->ethiopian->day}\n";
}
```

## Date Arithmetic & Comparison

```php
use Kenat\Kenat;

$k = new Kenat('2015/6/10');
$result = $k->addDays(5)->addMonths(-1)->addYears(2);
// { year: 2017, month: 5, day: 15 }

$a = new Kenat('2016/06/10');
$b = new Kenat('2016/06/05');
$a->diffInDays($b); // 5
$a->isAfter($b);    // true
```

## Calendar Grid Generation

```php
use Kenat\MonthGrid;

$grid = MonthGrid::create([
    'year' => 2016,
    'month' => 1,
    'mode' => 'christian', // 'public' | 'christian' | 'muslim' | null
    'weekdayLang' => 'amharic',
]);

echo $grid['monthName']; // "መስከረም"
foreach ($grid['days'] as $day) {
    if ($day === null) continue; // leading padding cell
    // $day['holidays'] includes fixed/movable holidays and, in 'christian'
    // mode, Orthodox monthly commemorations (Nigs days). In 'muslim' mode it
    // also has Islamic observances and Jummah, and $day['hijri'] has the Hijri date.
}
```

## Ethiopian Time

```php
use Kenat\Time;

$time = Time::fromGregorian(17, 30);
echo $time->format(); // "፲፩:፴ ጠዋት"

$time->toGregorian(); // ['hour' => 17, 'minute' => 30]
```

## Fasting Periods

```php
use Kenat\Fasting;
use Kenat\FastingKeys;

// Start/end of the fast (Great Lent: 55 days, through the Saturday before Fasika)
$period = Fasting::getFastingPeriod(FastingKeys::ABIY_TSOME, 2016);
echo "{$period->start->month}/{$period->start->day} - {$period->end->month}/{$period->end->day}"; // "7/2 - 8/26"

// Days of a fast that fall in a given month (Nineveh 2017 is Yekatit 3-5)
Fasting::getFastingDays(FastingKeys::NINEVEH, 2017, 6); // [3, 4, 5]

// Weekly Wednesday/Friday fast. Not kept in the 50 days after Fasika, or on
// Genna, Timket and Meskel when they fall on a Wednesday or Friday.
Fasting::getFastingDays(FastingKeys::TSOME_DIHENET, 2018, 5);

// Gahad: the eves of Timket (Tir 10) and Genna, kept as fast days every year.
Fasting::getFastingPeriod(FastingKeys::GAHAD, 2017);       // Tir 10, 2017 as start and end
Fasting::getFastingPeriod(FastingKeys::GAHAD_GENNA, 2017); // Tahsas 28 (27 after a leap year)
```

Orthodox fasts available as `FastingKeys`: `TSOME_NEBIYAT` (Hidar 15 to the eve of
Genna), `GAHAD_GENNA`, `GAHAD`, `NINEVEH`, `ABIY_TSOME` (55 days) and its three
parts `TSOME_HIRKAL` (8 days), `TSOME_ARBA` (40 days) and `HIMAMAT` (Holy Week,
7 days), `TSOME_HAWARYAT`, `FILSETA` (Nehase 1-15), `TSOME_DIHENET` (Wednesdays
and Fridays) and the optional `TSOME_TSIGE` (Meskerem 26 to Hidar 6, tagged
`optional`). The weekly fast is not kept in the 50 days after Fasika, or on
Genna, Timket and Meskel when they fall on a Wednesday or Friday.

### Hijri Calendar and Muslim Mode

Hijri dates use the Umm al-Qura calendar (1924-2077; the arithmetic Islamic
calendar outside that range). The same table is built into every Kenat port.
The real month start depends on moon sighting, so every method takes an
`$adjustment` of -2 to 2 days.

```php
use Kenat\Hijri;
use Kenat\MonthGrid;
use Kenat\Observances;

Hijri::toHijri(2019, 4, 8);        // ['year' => 1448, 'month' => 7, 'day' => 8]
Hijri::toHijri(2019, 4, 8, -1);    // ['year' => 1448, 'month' => 7, 'day' => 7]
Hijri::fromHijri(1447, 9, 1);      // EthiopianDate{ year: 2018, month: 6, day: 11 } (1 Ramadan 1447)
Hijri::formatHijri(Hijri::toHijri(2019, 4, 8), 'english'); // "8 Rajab 1448 AH"
Hijri::gregorianToHijri(2026, 12, 17);  // ['year' => 1448, 'month' => 7, 'day' => 8]
Hijri::hijriToGregorian(1448, 7, 8);    // GregorianDate{ year: 2026, month: 12, day: 17 }

// Islamic New Year, Ashura, Isra and Mi'raj, Mid-Sha'ban, Ramadan start/end,
// Laylat al-Qadr, first ten of Dhul Hijjah (start/end), Day of Arafah, six days
// of Shawwal (start/end), and Sunnah fast days (Mondays/Thursdays, Ayyam al-Bid).
Observances::getIslamicObservances(2018, null, ['lang' => 'english']); // list<IslamicObservance>

// Muslim mode: Hijri date on every day, Islamic holidays, observances and Jummah.
$grid = MonthGrid::create(['year' => 2018, 'month' => 7, 'mode' => 'muslim', 'weekdayLang' => 'english', 'hijriAdjustment' => 0]);
$grid['hijriMonths'];       // Ramadan and Shawwal 1447
$grid['days'][5]['hijri'];  // ['year' => 1447, 'month' => 9, 'day' => 25, 'monthName' => 'Ramadan']
```

Each observance has a `kind` (`day`, `night`, `fast`, `start` or `end`) and tags:
`observance` for notable days, nights and period markers, `sunnah-fast` for
voluntary fast days. Sunnah fasts are not marked during Ramadan, on Eid, or on
the days of Tashriq. Days tied to an Eid (end of Ramadan, Day of Arafah, ...)
follow Kenat's Eid date, which uses Ethiopia's observed date when it is known.
Pass `'showHijri' => true` to show Hijri dates in any other mode. A non-zero
`hijriAdjustment` also moves Islamic holidays tagged `estimated` by that many days.

### Islamic Holidays

Eid al-Fitr, Eid al-Adha and Moulid use the dates Ethiopia actually observed for
2018-2025 (Gregorian). Other years are calculated with the Umm al-Qura
calendar and tagged `HolidayTags::ESTIMATED`, because the real date depends on
moon sighting and can differ by a day. Ramadan ends the day before the observed
Eid al-Fitr when that date is known.

### Holidays That Changed Over Time

Downfall of the Derg (Ginbot 20, May 28) was a public holiday from 1992 until
Proclamation No. 1334/2024, so `Holidays::getHoliday('dergDownfall', $year)` returns it
only for Ethiopian years 1984-2016.

## Design Notes

- **Value objects, not arrays**: `EthiopianDate`, `GregorianDate`, `Holiday`, `DateRange`, and
  `DiffBreakdown` are immutable, typed, `JsonSerializable` value objects rather than loose
  associative arrays, so IDEs and static analysis can follow the data through the API.
- **Static utility classes** (`Conversions`, `DayArithmetic`, `Formatting`, `GeezConverter`,
  `Holidays`, `BahireHasab`, `Fasting`, `Utils`) operate on those value objects — mirroring the
  original library's "pure functions operate on plain dates; `Kenat` is a thin stateful wrapper"
  architecture.
- **Islamic calendar dates** (Eid al-Fitr, Eid al-Adha, Moulid, Ramadan) are computed with the
  Umm al-Qura calendar embedded as a month-length table (no `ext-intl` needed), the same table
  every Kenat port uses. Real dates depend on moon sighting and can differ by a day, so the
  dates Ethiopia observed in 2018-2025 override the calculation and other years are tagged
  `HolidayTags::ESTIMATED` (see [Islamic Holidays](#islamic-holidays)).
- **Orthodox saints data** (`resources/nigs.json`) is copied verbatim from the upstream `kenat`
  project and consumed by `MonthGrid` in `'christian'` mode.

## Testing

```bash
composer install
composer test
```

## License

MIT — see [LICENSE](LICENSE).

## Related Projects

- [`kenat`](https://github.com/MelakuDemeke/kenat) — the original JavaScript/TypeScript library.
- [`kenat_py`](https://github.com/MelakuDemeke/kenat_py) — Python port.
- [`kenat-dart`](https://github.com/MelakuDemeke/kenat-dart) — Dart port.
