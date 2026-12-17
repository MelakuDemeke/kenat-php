<?php

declare(strict_types=1);

namespace Kenat;

use Kenat\Exceptions\GeezConverterException;

/**
 * Converts Arabic numerals to their equivalent Ethiopic (Ge'ez) numerals, and back.
 * Supports numbers from 1 up to 99999999.
 *
 * Example:
 *   GeezConverter::toGeez(1);     // '፩'
 *   GeezConverter::toGeez(30);    // '፴'
 *   GeezConverter::toGeez(123);   // '፻፳፫'
 *   GeezConverter::toGeez(10000); // '፼'
 *
 * Ported from kenat/src/geezConverter.ts.
 */
final class GeezConverter
{
    private const ONES = ['', '፩', '፪', '፫', '፬', '፭', '፮', '፯', '፰', '፱'];
    private const TENS = ['', '፲', '፳', '፴', '፵', '፶', '፷', '፸', '፹', '፺'];
    private const HUNDRED = '፻';
    private const TEN_THOUSAND = '፼';

    private function __construct()
    {
    }

    /**
     * Converts a non-negative integer to an Ethiopic numeral string.
     *
     * @param int|string $input The number to convert (positive integer only).
     * @throws GeezConverterException If input is not a valid non-negative integer.
     */
    public static function toGeez(int|string $input): string
    {
        if (!is_int($input) && !is_string($input)) {
            throw new GeezConverterException('Input must be a number or a string.');
        }

        if (is_string($input) && !is_numeric($input)) {
            throw new GeezConverterException('Input must be a non-negative integer.');
        }

        $numValue = (float) $input;

        if (is_nan($numValue) || floor($numValue) !== $numValue || $numValue < 0) {
            throw new GeezConverterException('Input must be a non-negative integer.');
        }

        $num = (int) $numValue;

        if ($num === 0) {
            return '0'; // Ge'ez has no zero, but useful for modern contexts.
        }

        if ($num < 100) {
            return self::convertBelow100($num);
        }

        if ($num === 100) {
            return self::HUNDRED;
        }

        if ($num < 10000) {
            $hundreds = intdiv($num, 100);
            $remainder = $num % 100;
            // For numbers like 101, it's ፻፩, not ፩፻፩. If the hundred part is 1, don't add a prefix.
            $hundredPart = ($hundreds > 1 ? self::convertBelow100($hundreds) : '') . self::HUNDRED;
            return $hundredPart . self::convertBelow100($remainder);
        }

        // For numbers >= 10000, use recursion.
        $tenThousandPart = intdiv($num, 10000);
        $remainder = $num % 10000;

        // If the ten-thousand part is 1, no prefix is needed (e.g., ፼, not ፩፼).
        $tenThousandGeez = ($tenThousandPart > 1 ? self::toGeez($tenThousandPart) : '') . self::TEN_THOUSAND;

        return $tenThousandGeez . ($remainder > 0 ? self::toGeez($remainder) : '');
    }

    /**
     * Converts a Ge'ez numeral string to its Arabic numeral equivalent.
     *
     * @throws GeezConverterException If the input is not a valid Ge'ez numeral string.
     */
    public static function toArabic(string $geezStr): int
    {
        if (trim($geezStr) === '') {
            return 0;
        }

        $reverseMap = [];
        foreach (self::ONES as $i => $char) {
            if ($char !== '') {
                $reverseMap[$char] = $i;
            }
        }
        foreach (self::TENS as $i => $char) {
            if ($char !== '') {
                $reverseMap[$char] = $i * 10;
            }
        }
        $reverseMap[self::HUNDRED] = 100;
        $reverseMap[self::TEN_THOUSAND] = 10000;

        foreach (mb_str_split($geezStr) as $char) {
            if (!array_key_exists($char, $reverseMap)) {
                throw new GeezConverterException("Unknown Ge'ez numeral: {$char}");
            }
        }

        return self::parseSegment($geezStr, $reverseMap);
    }

    /**
     * ፼ multiplies everything before it by 10000, so ፼፼ is 10^8. Split at the
     * last ፼: the part after it is below 10000; the part before it (empty means 1)
     * is parsed the same way and multiplied.
     *
     * @param array<string, int> $reverseMap
     */
    private static function parseSegment(string $segment, array $reverseMap): int
    {
        $split = mb_strrpos($segment, self::TEN_THOUSAND);
        if ($split === false) {
            return self::parseBelowTenThousand($segment, $reverseMap);
        }
        $head = mb_substr($segment, 0, $split);
        $tail = mb_substr($segment, $split + 1);
        return ($head === '' ? 1 : self::parseSegment($head, $reverseMap)) * 10000
            + self::parseBelowTenThousand($tail, $reverseMap);
    }

    /**
     * Parses a segment without ፼ (a value below 10000).
     *
     * @param array<string, int> $reverseMap
     */
    private static function parseBelowTenThousand(string $segment, array $reverseMap): int
    {
        $currentNumber = 0;
        foreach (mb_str_split($segment) as $char) {
            $value = $reverseMap[$char];
            if ($value === 100) {
                // A standalone ፻ means one hundred.
                $currentNumber = ($currentNumber ?: 1) * $value;
            } else {
                $currentNumber += $value;
            }
        }
        return $currentNumber;
    }

    private static function convertBelow100(int $n): string
    {
        if ($n <= 0) {
            return '';
        }
        $tensDigit = intdiv($n, 10);
        $onesDigit = $n % 10;
        return self::TENS[$tensDigit] . self::ONES[$onesDigit];
    }
}
