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
    /** Eve of Timket (Tir 10), kept when Timket falls on a Wednesday or Friday. */
    public const GAHAD = 'GAHAD';

    private function __construct()
    {
    }
}
