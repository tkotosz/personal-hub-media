<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Application\ListEntries\ReadModel\EntryOrder;
use App\Application\ListEntries\ReadModel\ListedEntries;
use App\Domain\Entries;
use App\Domain\Entry;
use App\Domain\EntryDetails;
use App\Domain\EntryFields;
use App\Domain\Kind;
use App\Domain\PartialDate;
use App\Domain\Status;
use App\Infrastructure\InMemory\InMemoryEntries;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresEntries;
use Closure;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;

/**
 * A contract test: the same cases for the in-memory entries the application tests use and the
 * PostgreSQL ones the service runs on. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make test`
 * sets it to the service's own database): each case in a schema of its own, dropped after it.
 */
final class EntriesTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): (Entries&ListedEntries)}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): InMemoryEntries => new InMemoryEntries()];
        yield 'PostgreSQL' => [static fn (): PostgresEntries => self::postgres()];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): (Entries&ListedEntries) $adapter */
    #[DataProvider('adapters')]
    public function testAnEntryIsKeptWithEveryFieldAndItsSourceIds(Closure $adapter): void
    {
        $entries = $adapter();
        $details = self::details(new EntryFields(
            kind: 'anime',
            hungarianTitle: 'Csillagtenger',
            englishTitle: 'Sea of Stars',
            originalTitle: 'Hoshi no Umi',
            format: 'TV',
            year: 2021,
            creators: ['Studio Kaze', 'Ren Aoki'],
            links: [['site' => 'myanimelist', 'url' => 'https://myanimelist.net/anime/90001']],
            status: 'finished',
            ratingScore: 9,
            ratingScale: 10,
            note: 'The ending!',
            progress: '24/24 episodes',
            startedOn: '2021-04',
            finishedOn: '2021-06-12',
            ratedOn: '2021-06-13',
            times: 2,
        ));

        $at = new DateTimeImmutable('2026-12-13T20:00:00.001Z');
        $added = $entries->add($details, ['myanimelist-anime:90001'], $at);
        $got = $entries->get($added->id);

        self::assertNotNull($got);
        self::assertEquals($details, $got->details);
        self::assertSame(['myanimelist-anime:90001'], $got->sourceIds);
        self::assertSame('2026-12-13T20:00:00.001', $got->createdAt->format('Y-m-d\TH:i:s.v'));
        self::assertNull($got->deletedAt);
        self::assertSame(
            ['myanimelist-anime:90001'],
            $entries->knownSourceIds(['imdb:tt1', 'myanimelist-anime:90001']),
        );
        self::assertSame([], $entries->knownSourceIds([]));
        self::assertNull($entries->get('01a27107-0000-7000-8000-000000000000'));
        self::assertNull($entries->get('not an id'));
    }

    /** @param Closure(): (Entries&ListedEntries) $adapter */
    #[DataProvider('adapters')]
    public function testTheEntriesFromASourceAreFoundByTheirSourceIdsPrefixDeletedOnesToo(Closure $adapter): void
    {
        $entries = $adapter();
        $at = new DateTimeImmutable('2026-12-13T20:00:00.001Z');
        $details = self::details(new EntryFields(kind: 'movie', originalTitle: 'Paper Rivers', status: 'finished'));
        $rated = $entries->add($details, ['imdb:tt9000001'], $at);
        $entries->add($details, ['goodreads:70001'], new DateTimeImmutable('2026-12-13T20:00:00.002Z'));
        $binned = $entries->add($details, ['imdb:tt9000002'], new DateTimeImmutable('2026-12-13T20:00:00.003Z'));
        $entries->add($details, ['imdbx:tt1', 'xximdb:tt2'], new DateTimeImmutable('2026-12-13T20:00:00.004Z'));
        $entries->add($details, ['imdb_tt3'], new DateTimeImmutable('2026-12-13T20:00:00.005Z'));
        $entries->delete($binned->id, $at);

        $found = $entries->fromSource('imdb:');

        self::assertSame([$rated->id, $binned->id], self::ids($found), 'oldest first; only that prefix');
        self::assertSame(['imdb:tt9000001'], $found[0]->sourceIds);
        self::assertNotNull($found[1]->deletedAt);
        self::assertSame([], $entries->fromSource('imdb%'), 'the prefix is no pattern');
        self::assertSame([], $entries->fromSource('steam:'));
    }

    /** @param Closure(): (Entries&ListedEntries) $adapter */
    #[DataProvider('adapters')]
    public function testAnEntryIsFoundByOneOfItsSourceIdsDeletedOrNot(Closure $adapter): void
    {
        $entries = $adapter();
        $at = new DateTimeImmutable('2026-12-13T20:00:00.001Z');
        $details = self::details(new EntryFields(kind: 'anime', originalTitle: 'Hoshi no Umi', status: 'finished'));
        $entries->add($details, ['myanimelist-anime:9000'], $at);
        $listed = $entries->add(
            $details,
            ['imdb:tt9000001', 'myanimelist-anime:90001'],
            new DateTimeImmutable('2026-12-13T20:00:00.002Z'),
        );
        $binned = $entries->add(
            $details,
            ['myanimelist-manga:90001'],
            new DateTimeImmutable('2026-12-13T20:00:00.003Z'),
        );
        $entries->delete($binned->id, $at);

        self::assertSame($listed->id, $entries->withSourceId('myanimelist-anime:90001')?->id);
        self::assertSame($listed->id, $entries->withSourceId('imdb:tt9000001')?->id);
        self::assertSame(
            ['imdb:tt9000001', 'myanimelist-anime:90001'],
            $entries->withSourceId('imdb:tt9000001')->sourceIds,
            'with all its source ids',
        );
        self::assertNotNull($entries->withSourceId('myanimelist-manga:90001')?->deletedAt, 'in the bin too');
        self::assertNull($entries->withSourceId('myanimelist-anime:9000%'), 'the id is no pattern');
        self::assertNull($entries->withSourceId('myanimelist-anime:900'));
    }

    /** @param Closure(): (Entries&ListedEntries) $adapter */
    #[DataProvider('adapters')]
    public function testAnEntryIsChangedDeletedAndRestored(Closure $adapter): void
    {
        $entries = $adapter();
        $entry = self::add($entries, 'movie', 'Paper Rivers', 'finished', 7);
        $at = new DateTimeImmutable('2026-12-13T21:00:00Z');

        $changed = $entries->update($entry->id, self::details(new EntryFields(
            kind: 'movie',
            originalTitle: 'Paper Rivers',
            status: 'finished',
            ratingScore: 9,
        )), $at);
        self::assertSame(9, $changed?->details->rating?->score);
        self::assertSame('2026-12-13T21:00:00', $changed->updatedAt->format('Y-m-d\TH:i:s'));

        self::assertNotNull($entries->delete($entry->id, $at));
        self::assertNull($entries->delete($entry->id, $at), 'in the bin already');
        self::assertNull($entries->update($entry->id, $entry->details, $at), 'in the bin');
        self::assertSame(0, $entries->page(new EntryFilter(), EntryOrder::Added, 10, null)->totalCount);
        self::assertSame([$entry->id], array_map(
            static fn (Entry $e): string => $e->id,
            $entries->page(new EntryFilter(deleted: true), EntryOrder::Added, 10, null)->entries,
        ));
        self::assertNotNull($entries->get($entry->id)?->deletedAt);

        self::assertNotNull($entries->restore($entry->id, $at));
        self::assertNull($entries->restore($entry->id, $at), 'not in the bin');
        self::assertSame(1, $entries->page(new EntryFilter(), EntryOrder::Added, 10, null)->totalCount);
    }

    /** @param Closure(): (Entries&ListedEntries) $adapter */
    #[DataProvider('adapters')]
    public function testListsArePagedFilteredAndOrdered(Closure $adapter): void
    {
        $entries = $adapter();
        $salt = self::add($entries, 'movie', 'Salt and Signals', 'finished', 9, at: '2026-12-13T20:00:00.001Z');
        $hoshi = self::add($entries, 'anime', 'Hoshi no Umi', 'dropped', at: '2026-12-13T20:00:00.002Z');
        $paper = self::add($entries, 'movie', 'paper Rivers', 'finished', 6, at: '2026-12-13T20:00:00.003Z');
        $glass = self::add($entries, 'book', 'Glass Orchards', 'finished', 5, 5, at: '2026-12-13T20:00:00.004Z');

        $page = $entries->page(new EntryFilter(), EntryOrder::Added, 3, null);
        self::assertSame([$glass->id, $paper->id, $hoshi->id], self::ids($page->entries));
        self::assertTrue($page->hasNextPage);
        self::assertSame(4, $page->totalCount);
        $rest = $entries->page(new EntryFilter(), EntryOrder::Added, 3, $hoshi->id);
        self::assertSame([$salt->id], self::ids($rest->entries));
        self::assertFalse($rest->hasNextPage);

        $movies = $entries->page(new EntryFilter([Kind::Movie]), EntryOrder::Added, 10, null);
        self::assertSame([$paper->id, $salt->id], self::ids($movies->entries));
        $dropped = $entries->page(new EntryFilter([], [Status::Dropped]), EntryOrder::Added, 10, null);
        self::assertSame([$hoshi->id], self::ids($dropped->entries));
        self::assertSame(
            [$glass->id, $salt->id],
            self::ids($entries->all(new EntryFilter(minOutOfTen: 8.0))),
            'rated at least 8 out of 10, by kind and title',
        );
        self::assertSame(
            [$hoshi->id, $glass->id, $paper->id, $salt->id],
            self::ids($entries->all(new EntryFilter())),
            'by kind, then by title, whatever its case',
        );
    }

    /** @param Closure(): (Entries&ListedEntries) $adapter */
    #[DataProvider('adapters')]
    public function testListsAreOrderedAndPagedAcrossEntriesRankedTheSame(Closure $adapter): void
    {
        $entries = $adapter();
        $first = self::entry($entries, new EntryFields(
            kind: 'movie',
            originalTitle: 'Salt and Signals',
            status: 'finished',
            ratingScore: 8,
            finishedOn: '2025-03',
        ), '2026-12-13T20:00:00.001Z');
        $second = self::entry($entries, new EntryFields(
            kind: 'book',
            originalTitle: 'glass Orchards',
            status: 'finished',
            ratingScore: 4,
            ratingScale: 5,
            ratedOn: '2025-03',
        ), '2026-12-13T20:00:00.002Z');
        $third = self::entry($entries, new EntryFields(
            kind: 'anime',
            originalTitle: 'Hoshi no Umi',
            status: 'dropped',
        ), '2026-12-13T20:00:00.003Z');
        $fourth = self::entry($entries, new EntryFields(
            kind: 'movie',
            originalTitle: 'Ámber Line',
            status: 'finished',
            ratingScore: 9,
            finishedOn: '2026-01-05',
        ), '2026-12-13T20:00:00.004Z');

        $orders = [
            'added' => [EntryOrder::Added, [$fourth, $third, $second, $first]],
            'title, whatever its case and accents' => [EntryOrder::Title, [$fourth, $second, $third, $first]],
            'rating out of 10, ties newest added first, unrated last' => [
                EntryOrder::Rating,
                [$fourth, $second, $first, $third],
            ],
            'finished or rated, ties newest added first, neither last' => [
                EntryOrder::Finished,
                [$fourth, $second, $first, $third],
            ],
        ];
        foreach ($orders as $name => [$order, $expected]) {
            $pages = [];
            $after = null;
            do {
                $page = $entries->page(new EntryFilter(), $order, 1, $after);
                self::assertSame(4, $page->totalCount, $name);
                $pages = [...$pages, ...$page->entries];
                $after = $page->entries === [] ? null : $page->entries[0]->id;
            } while ($page->hasNextPage);
            self::assertSame(self::ids($expected), self::ids($pages), $name . ', one at a time');
        }
    }

    /** @param Closure(): (Entries&ListedEntries) $adapter */
    #[DataProvider('adapters')]
    public function testTextFindsEveryWordInTitlesAndCreatorsWhateverTheCaseAndAccents(Closure $adapter): void
    {
        $entries = $adapter();
        $tide = self::entry($entries, new EntryFields(
            kind: 'book',
            hungarianTitle: 'Őszi Árapály',
            originalTitle: 'Autumn Tide',
            creators: ['Réka Fenyő'],
            status: 'finished',
        ), '2026-12-13T20:00:00.001Z');
        $orchards = self::entry($entries, new EntryFields(
            kind: 'book',
            originalTitle: 'Glass Orchards',
            creators: ['Mira Holt'],
            status: 'want_to',
        ), '2026-12-13T20:00:00.002Z');

        $found = static fn (string $text): array
            => self::ids($entries->page(new EntryFilter(text: $text), EntryOrder::Added, 10, null)->entries);
        self::assertSame([$tide->id], $found('oszi arapaly'), 'accents ignored');
        self::assertSame([$tide->id], $found('ÁRAPÁLY'), 'case ignored');
        self::assertSame([$tide->id], $found('tide fenyo'), 'words from the original title and the creators');
        self::assertSame([$orchards->id], $found('  holt  '), 'spaces around words');
        self::assertSame([], $found('tide holt'), 'every word');
        self::assertSame([], $found('100%'), 'a percent sign is a letter');
        self::assertSame(
            [$tide->id],
            self::ids($entries->all(new EntryFilter(text: 'autumn'))),
            'the history filters too',
        );
    }

    /** @param Closure(): (Entries&ListedEntries) $adapter */
    #[DataProvider('adapters')]
    public function testFinishedFromKeepsWhatWasFinishedSinceTheDayAPartialDateFromItsFirstDay(Closure $adapter): void
    {
        $entries = $adapter();
        $finished = static fn (string $title, ?string $on, string $at): Entry => self::entry(
            $entries,
            new EntryFields(kind: 'movie', originalTitle: $title, status: 'finished', finishedOn: $on),
            $at,
        );
        $day = $finished('Salt and Signals', '2026-03-14', '2026-12-13T20:00:00.001Z');
        $month = $finished('Paper Rivers', '2026-01', '2026-12-13T20:00:00.002Z');
        $year = $finished('Copper Bells', '2026', '2026-12-13T20:00:00.003Z');
        $finished('Glass Orchards', '2025-12-31', '2026-12-13T20:00:00.004Z');
        $finished('Lanterns', null, '2026-12-13T20:00:00.005Z');
        self::entry($entries, new EntryFields(
            kind: 'movie',
            originalTitle: 'Hoshi no Umi',
            status: 'finished',
            ratingScore: 8,
            ratedOn: '2026-05-01',
        ), '2026-12-13T20:00:00.006Z');

        $from = static function (string $day, ?Kind $kind = null) use ($entries): array {
            $date = PartialDate::day($day) ?? throw new LogicException("not a day: $day");
            $page = $entries->page(
                new EntryFilter($kind === null ? [] : [$kind])->finishedFrom($date),
                EntryOrder::Added,
                1,
                null,
            );

            return [$page->totalCount, self::ids($page->entries)];
        };
        self::assertSame([3, [$year->id]], $from('2026-01-01'), 'a year and a month from their first day');
        self::assertSame([1, [$day->id]], $from('2026-01-02'), 'past the first day of the month and the year');
        self::assertSame([1, [$day->id]], $from('2026-03-14'), 'on the day');
        self::assertSame([0, []], $from('2026-03-15'), 'none since');
        self::assertSame([0, []], $from('2020-01-01', Kind::Book), 'with the other filters');
        self::assertSame(4, $from('2020-01-01')[0], 'no finish date (only rated, or none), not kept');
    }

    /** @param Closure(): (Entries&ListedEntries) $adapter */
    #[DataProvider('adapters')]
    public function testEveryEntryNotDeletedIsAnnouncedForSearch(Closure $adapter): void
    {
        $entries = $adapter();
        self::add($entries, 'movie', 'Paper Rivers', 'finished');
        self::add($entries, 'book', 'Glass Orchards', 'finished');
        $gone = self::add($entries, 'game', 'Lanterns', 'want_to');
        $entries->delete($gone->id, new DateTimeImmutable('2026-12-13T21:00:00Z'));

        self::assertSame(2, $entries->announceAllForSearch('01a27107-0000-7000-8000-00000000beef'));
    }

    public function testPostgresPurgesWhatWasDeletedBeforeTheCutoff(): void
    {
        $entries = self::postgres();
        $old = self::add($entries, 'movie', 'Paper Rivers', 'finished');
        $recent = self::add($entries, 'movie', 'Salt and Signals', 'finished');
        $entries->delete($old->id, new DateTimeImmutable('2026-10-01T00:00:00Z'));
        $entries->delete($recent->id, new DateTimeImmutable('2026-12-10T00:00:00Z'));

        self::assertSame(1, $entries->purge(new DateTimeImmutable('2026-11-13T00:00:00Z')));
        self::assertNull($entries->get($old->id));
        self::assertNotNull($entries->get($recent->id));
    }

    /** @param Entries&ListedEntries $entries */
    private static function add(
        Entries $entries,
        string $kind,
        string $title,
        string $status,
        ?int $score = null,
        ?int $scale = null,
        string $at = '2026-12-13T20:00:00Z',
    ): Entry {
        return $entries->add(self::details(new EntryFields(
            kind: $kind,
            originalTitle: $title,
            status: $status,
            ratingScore: $score,
            ratingScale: $scale,
        )), [], new DateTimeImmutable($at));
    }

    private static function entry(Entries $entries, EntryFields $fields, string $at): Entry
    {
        return $entries->add(self::details($fields), [], new DateTimeImmutable($at));
    }

    private static function details(EntryFields $fields): EntryDetails
    {
        $details = EntryDetails::from($fields);

        return $details instanceof EntryDetails ? $details : throw new LogicException('not an entry');
    }

    /**
     * @param list<Entry> $entries
     * @return list<string>
     */
    private static function ids(array $entries): array
    {
        return array_map(static fn (Entry $entry): string => $entry->id, $entries);
    }

    private static function postgres(): PostgresEntries
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS contract_test CASCADE; CREATE SCHEMA contract_test; '
            . 'SET search_path TO contract_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return new PostgresEntries(self::$pdo, new EventRecorder(new PdoOutbox(self::$pdo), 'media'));
    }
}
