<?php

declare(strict_types=1);

namespace Kenat;

/**
 * Stable tag strings usable to filter holiday/fasting queries.
 */
final class HolidayTags
{
    public const PUBLIC = 'public';
    public const RELIGIOUS = 'religious';
    public const CHRISTIAN = 'christian';
    public const MUSLIM = 'muslim';
    public const STATE = 'state';
    public const CULTURAL = 'cultural';
    /** Commemorated nationally but not a day off (Proclamation No. 1334/2024). */
    public const MEMORIAL = 'memorial';
    /**
     * A calculated date (tabular Islamic calendar) that has not been confirmed
     * against the date Ethiopia actually observed; it may be off by a day.
     */
    public const ESTIMATED = 'estimated';
    /**
     * Islamic observances (not holidays): notable days and nights, and period
     * start/end markers such as the start of Ramadan.
     */
    public const OBSERVANCE = 'observance';
    /** Voluntary (Sunnah) fast days in Islam. */
    public const SUNNAH_FAST = 'sunnah-fast';
    /** Optional fasts, kept mainly by monastics and the devout (e.g. Tsome Tsige). */
    public const OPTIONAL = 'optional';
    public const OTHER = 'other';

    private function __construct()
    {
    }
}
