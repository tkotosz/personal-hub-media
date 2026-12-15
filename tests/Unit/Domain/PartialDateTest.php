<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\PartialDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The edges of a whole day, as a list's `finishedFrom` is given. */
final class PartialDateTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function noDays(): iterable
    {
        yield 'a year' => ['2026'];
        yield 'a month' => ['2026-01'];
        yield 'a day that is not in the month' => ['2026-02-30'];
        yield 'a month that is no month' => ['2026-13-01'];
        yield 'no leading zeros' => ['2026-1-01'];
        yield 'a day and a time' => ['2026-01-01T00:00'];
        yield 'nothing' => [''];
    }

    #[DataProvider('noDays')]
    public function testOnlyAWholeDayIsADay(string $text): void
    {
        self::assertNull(PartialDate::day($text));
    }

    public function testAWholeDayIsADay(): void
    {
        self::assertSame('2024-02-29', PartialDate::day('2024-02-29')?->asString());
    }
}
