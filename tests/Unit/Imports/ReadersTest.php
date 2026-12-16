<?php

declare(strict_types=1);

namespace App\Tests\Unit\Imports;

use App\Domain\EntryFields;
use App\Domain\ImportedEntry;
use App\Infrastructure\Imports\GoodreadsExport;
use App\Infrastructure\Imports\ImdbRatingsExport;
use App\Infrastructure\Imports\ImdbWatchlistExport;
use App\Infrastructure\Imports\MyAnimeListExport;
use App\Infrastructure\Imports\SteamGamesPage;
use PHPUnit\Framework\TestCase;

use function Safe\file_get_contents;
use function Safe\gzencode;

/**
 * The readers of each source's export, on made-up files in the sources' formats
 * (tests/Fixtures/): what each column or element becomes, and a file of another kind refused.
 */
final class ReadersTest extends TestCase
{
    public function testMyAnimeListAnimeGzipped(): void
    {
        $entries = MyAnimeListExport::entries(gzencode(self::fixture('animelist.xml')));

        self::assertIsArray($entries);
        self::assertCount(4, $entries);
        self::assertEquals(new ImportedEntry(['myanimelist-anime:90001'], new EntryFields(
            kind: 'anime',
            originalTitle: 'Hoshi no Umi',
            format: 'TV',
            links: [['site' => 'myanimelist', 'url' => 'https://myanimelist.net/anime/90001']],
            status: 'finished',
            ratingScore: 9,
            ratingScale: 10,
            note: 'The ending!',
            progress: '24/24 episodes',
            startedOn: '2021-04',
            finishedOn: '2021-06-12',
            times: 2,
        )), $entries[0]);
        self::assertSame(
            ['want_to', 'paused', 'dropped'],
            [$entries[1]->fields->status, $entries[2]->fields->status, $entries[3]->fields->status],
        );
        self::assertNull($entries[1]->fields->ratingScore, '0 is not rated');
        self::assertSame('5 episodes', $entries[2]->fields->progress, 'no episode count known');
        self::assertSame('2020', $entries[3]->fields->startedOn, 'a year only');
    }

    public function testMyAnimeListManga(): void
    {
        $entries = MyAnimeListExport::entries(self::fixture('mangalist.xml'));

        self::assertIsArray($entries);
        self::assertSame(['myanimelist-manga:80001'], $entries[0]->sourceIds);
        self::assertSame('manga', $entries[0]->fields->kind);
        self::assertSame('in_progress', $entries[0]->fields->status);
        self::assertSame('45/120 chapters', $entries[0]->fields->progress);
        self::assertSame('want_to', $entries[1]->fields->status);
    }

    public function testGoodreads(): void
    {
        $entries = GoodreadsExport::entries(self::fixture('goodreads_library_export.csv'));

        self::assertIsArray($entries);
        self::assertEquals(new ImportedEntry(['goodreads:70001'], new EntryFields(
            kind: 'book',
            originalTitle: 'Glass Orchards',
            format: 'Paperback',
            year: 2017,
            creators: ['Mara Vell'],
            links: [['site' => 'goodreads', 'url' => 'https://www.goodreads.com/book/show/70001']],
            status: 'finished',
            ratingScore: 4,
            ratingScale: 5,
            note: 'Loved it. Would read again.',
            finishedOn: '2023-08-14',
            times: 2,
        )), $entries[0]);
        self::assertSame('A szél háza (Szélház, #1)', $entries[1]->fields->hungarianTitle, 'accented: Hungarian');
        self::assertSame(['Kis Anna', 'Nagy Béla', 'Szabó Cili'], $entries[1]->fields->creators);
        self::assertSame(2021, $entries[1]->fields->year, 'no original year: the edition\'s');
        self::assertSame(
            ['want_to', 'dropped', 'in_progress'],
            [$entries[1]->fields->status, $entries[2]->fields->status, $entries[3]->fields->status],
        );
    }

    public function testImdbRatings(): void
    {
        $entries = ImdbRatingsExport::entries(self::fixture('imdb_ratings.csv'));

        self::assertIsArray($entries);
        self::assertEquals(new ImportedEntry(['imdb:tt9000001'], new EntryFields(
            kind: 'movie',
            hungarianTitle: 'Papírfolyók',
            originalTitle: 'Paper Rivers',
            format: 'Movie',
            year: 2011,
            creators: ['Lena Moor', 'Tom Quill'],
            links: [['site' => 'imdb', 'url' => 'https://www.imdb.com/title/tt9000001/']],
            status: 'finished',
            ratingScore: 8,
            ratingScale: 10,
            ratedOn: '2023-05-20',
            times: 1,
        )), $entries[0]);
        self::assertNull($entries[1]->fields->hungarianTitle, 'the same title: original only');
        self::assertSame(['series', 'series', 'game'], [
            $entries[1]->fields->kind,
            $entries[2]->fields->kind,
            $entries[3]->fields->kind,
        ]);
    }

    public function testImdbWatchlist(): void
    {
        $entries = ImdbWatchlistExport::entries(self::fixture('imdb_watchlist.csv'));

        self::assertIsArray($entries);
        self::assertCount(3, $entries, 'a row without an IMDb id is left out');
        self::assertEquals(new ImportedEntry(['imdb:tt9100001'], new EntryFields(
            kind: 'movie',
            hungarianTitle: 'Üvegkertek',
            originalTitle: 'Glass Orchards',
            format: 'Movie',
            year: 2025,
            creators: ['Mira Holt', 'Ada Wren'],
            links: [['site' => 'imdb', 'url' => 'https://www.imdb.com/title/tt9100001/']],
            status: 'want_to',
            ratingScale: 10,
            times: 0,
        )), $entries[0], 'the same source id and fields as a rated title, wanted; the description left out');
        self::assertSame('series', $entries[1]->fields->kind);
        self::assertNull($entries[1]->fields->hungarianTitle, 'the same title: original only');
        self::assertSame([], $entries[1]->fields->creators);
        self::assertSame('Copper Bells', $entries[2]->fields->originalTitle, 'no original title: the title');
        self::assertNull($entries[2]->fields->year, 'not a year');
        self::assertSame(
            ['want_to', null, null, 0],
            [
                $entries[2]->fields->status,
                $entries[2]->fields->ratingScore,
                $entries[2]->fields->ratedOn,
                $entries[2]->fields->times,
            ],
            'a rating on the watchlist is left to the ratings export',
        );
        self::assertSame([], ImdbWatchlistExport::entries("Position,Const,Title,Title Type\n"), 'an empty watchlist');
    }

    public function testSteamGamesPage(): void
    {
        $entries = SteamGamesPage::entries(self::fixture('steam_games.mhtml'));

        self::assertIsArray($entries);
        self::assertCount(3, $entries, 'each game once (its picture links to the store too)');
        self::assertEquals(new ImportedEntry(['steam:700001'], new EntryFields(
            kind: 'game',
            originalTitle: 'Star Lanes',
            links: [['site' => 'steam', 'url' => 'https://store.steampowered.com/app/700001']],
            status: 'paused',
            progress: '778.7 hours played, last played 12 May',
            times: 0,
        )), $entries[0]);
        self::assertSame('Moss & Gears', $entries[1]->fields->originalTitle);
        self::assertSame('want_to', $entries[1]->fields->status, 'never played');
        self::assertNull($entries[1]->fields->progress);
        self::assertSame('45 minutes played, last played 3 Jan 2024', $entries[2]->fields->progress);
    }

    public function testAFileOfAnotherKindIsRefused(): void
    {
        $csv = self::fixture('imdb_ratings.csv');

        self::assertIsString(MyAnimeListExport::entries($csv));
        self::assertIsString(MyAnimeListExport::entries("\x1f\x8b broken"));
        self::assertIsString(GoodreadsExport::entries($csv));
        self::assertIsString(ImdbRatingsExport::entries(self::fixture('goodreads_library_export.csv')));
        $watchlistAsRatings = ImdbRatingsExport::entries(self::fixture('imdb_watchlist.csv'));
        self::assertIsString($watchlistAsRatings, 'the watchlist has the ratings\' columns too');
        self::assertStringContainsString('watchlist', $watchlistAsRatings);
        self::assertIsString(ImdbWatchlistExport::entries($csv), 'the ratings have no Position');
        self::assertIsString(SteamGamesPage::entries($csv));
        self::assertIsString(SteamGamesPage::entries('<html><body>nothing here: steamcommunity.com</body></html>'));
    }

    private static function fixture(string $name): string
    {
        return file_get_contents(dirname(__DIR__, 2) . "/Fixtures/$name");
    }
}
