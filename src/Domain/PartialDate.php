<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A day, a month or only a year (`2024-03-15`, `2024-03`, `2024`): when the owner started or finished something. */
final readonly class PartialDate
{
    #[NoThrow]
    private function __construct(private string $date)
    {
    }

    /** The date, or null when the text is none. */
    #[NoThrow]
    public static function from(string $text): ?self
    {
        // PHP's own preg_match: a fixed pattern, never false (the safe one throws, which the domain does not)
        // @phpstan-ignore theCodingMachineSafe.function
        if (preg_match('/^(\d{4})(?:-(\d{2})(?:-(\d{2}))?)?$/', $text, $parts) !== 1) {
            return null;
        }
        $year = (int) $parts[1];
        $month = isset($parts[2]) ? (int) $parts[2] : null;
        $day = isset($parts[3]) ? (int) $parts[3] : null;
        if ($year < 1800 || $year > 2200 || ($month !== null && ($month < 1 || $month > 12))) {
            return null;
        }
        if ($month !== null && $day !== null && !checkdate($month, $day, $year)) {
            return null;
        }

        return new self($text);
    }

    /** The date when the text is a whole day (`2024-03-15`), else null. */
    #[NoThrow]
    public static function day(string $text): ?self
    {
        return strlen($text) === 10 ? self::from($text) : null;
    }

    #[NoThrow]
    public function asString(): string
    {
        return $this->date;
    }

    /** The first day it can mean, `YYYY-MM-DD`: a year as its January 1st, a month as its 1st. */
    #[NoThrow]
    public function firstDay(): string
    {
        return str_pad($this->date, 10, '-01-01');
    }
}
