<?php

declare(strict_types=1);

namespace Kenat;

/**
 * Canonical fasting keys, to avoid hardcoded strings in consumer code.
 */
final class FastingKeys
{
    public const ABIY_TSOME = 'ABIY_TSOME';
    public const TSOME_HAWARYAT = 'TSOME_HAWARYAT';
    public const TSOME_NEBIYAT = 'TSOME_NEBIYAT';
    public const NINEVEH = 'NINEVEH';
    public const FILSETA = 'FILSETA';
    public const RAMADAN = 'RAMADAN';
    public const TSOME_DIHENET = 'TSOME_DIHENET';
    /** Eve of Timket (Tir 10), every year. */
    public const GAHAD = 'GAHAD';
    /** Eve of Genna (Tahsas 28, or 27 in the year after a leap year), every year. */
    public const GAHAD_GENNA = 'GAHAD_GENNA';
    /** First 8 days of Great Lent. */
    public const TSOME_HIRKAL = 'TSOME_HIRKAL';
    /** The 40 days of Great Lent after Tsome Hirkal. */
    public const TSOME_ARBA = 'TSOME_ARBA';
    /** Holy Week: the last 7 days of Great Lent. */
    public const HIMAMAT = 'HIMAMAT';
    /** Optional fast of flowers, Meskerem 26 to Hidar 6. */
    public const TSOME_TSIGE = 'TSOME_TSIGE';

    private function __construct()
    {
    }
}
