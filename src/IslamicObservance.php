<?php

declare(strict_types=1);

namespace Kenat;

use JsonSerializable;

/**
 * One Islamic observance (a notable day or night, a period start/end marker, or a
 * Sunnah fast day) shown in Muslim mode. See Observances::getIslamicObservances().
 */
final class IslamicObservance implements JsonSerializable
{
    /**
     * @param string $kind 'day', 'night', 'fast', 'start' or 'end'.
     * @param string[] $tags
     * @param array{year: int, month: int, day: int} $hijri
     */
    public function __construct(
        public readonly string $key,
        public readonly string $kind,
        public readonly string $name,
        public readonly string $description,
        public readonly array $tags,
        public readonly EthiopianDate $ethiopian,
        public readonly GregorianDate $gregorian,
        public readonly array $hijri
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'kind' => $this->kind,
            'name' => $this->name,
            'description' => $this->description,
            'tags' => $this->tags,
            'ethiopian' => $this->ethiopian->toArray(),
            'gregorian' => $this->gregorian->toArray(),
            'hijri' => $this->hijri,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
