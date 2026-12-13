<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\EntryDetails;
use App\Domain\EntryFields;
use App\Domain\InvalidEntry;
use PHPUnit\Framework\TestCase;

/** The edges of an entry's fields the features leave out: lengths, lines, links, dates and the round trip. */
final class EntryDetailsTest extends TestCase
{
    public function testTheFieldsComeBackAsGivenTrimmed(): void
    {
        $details = EntryDetails::from(new EntryFields(
            kind: 'book',
            hungarianTitle: '  A szél háza ',
            originalTitle: '',
            creators: [' Kis Anna', 'Kis Anna', ''],
            links: [['site' => 'goodreads', 'url' => 'https://www.goodreads.com/book/show/1']],
            status: 'paused',
            ratingScore: 3,
            ratingScale: 5,
            startedOn: '2024-02-29',
        ));

        self::assertInstanceOf(EntryDetails::class, $details);
        self::assertSame('A szél háza', $details->titles->shown());
        self::assertNull($details->titles->original, 'blank is none');
        self::assertSame(['Kis Anna'], $details->creators, 'trimmed, each once');
        self::assertSame(0, $details->times, 'not finished');
        self::assertEquals($details, EntryDetails::from($details->fields()), 'the fields make the same details');
    }

    public function testEveryProblemIsNamed(): void
    {
        $refused = EntryDetails::from(new EntryFields(
            kind: 'podcast',
            originalTitle: str_repeat('x', 301),
            year: 1700,
            links: [['site' => 'IMDb!', 'url' => 'https://www.imdb.com/']],
            status: 'watched',
            note: "two\nlines",
            startedOn: '2023-02-29',
            times: -1,
        ));

        self::assertInstanceOf(InvalidEntry::class, $refused);
        self::assertSame(
            ['kind', 'status', 'originalTitle', 'year', 'links', 'note', 'startedOn', 'times'],
            array_keys($refused->problems),
        );
    }

    public function testALinkIsAnHttpAddress(): void
    {
        $refused = EntryDetails::from(new EntryFields(
            kind: 'movie',
            originalTitle: 'A Film',
            links: [['site' => 'imdb', 'url' => 'javascript:alert(1)']],
            status: 'finished',
        ));

        self::assertInstanceOf(InvalidEntry::class, $refused);
        self::assertArrayHasKey('links', $refused->problems);
    }
}
