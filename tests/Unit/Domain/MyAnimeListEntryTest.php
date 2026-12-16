<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\EntryDetails;
use App\Domain\EntryFields;
use App\Domain\InvalidEntry;
use App\Domain\MyAnimeListEntry;
use App\Infrastructure\Imports\MyAnimeListExport;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Safe\file_get_contents;

/**
 * The edges of a MyAnimeList list entry the feature leaves out: every value checked, each status,
 * media type, count and date mapped as the list export's import maps them, and what following it
 * changes in an entry the hub has.
 */
final class MyAnimeListEntryTest extends TestCase
{
    public function testAnEntryIsWhatTheListExportsImportMakesOfIt(): void
    {
        $exported = MyAnimeListExport::entries(file_get_contents(__DIR__ . '/../../Fixtures/animelist.xml'));
        self::assertIsArray($exported);

        $listed = self::listed(
            id: '90001',
            title: 'Hoshi no Umi',
            mediaType: 'tv',
            status: 'completed',
            score: '9',
            progress: '24',
            total: '24',
            startDate: '2021-04',
            finishDate: '2021-06-12',
            timesAgain: '1',
        );

        self::assertSame($exported[0]->sourceIds, [$listed->sourceId()]);
        // the list's API gives no comments: the rest is the same
        self::assertEquals($exported[0]->fields->overlay(new EntryFields(), ['note']), $listed->fields());
    }

    public function testAMangaIsReadInChaptersWithItsMediaTypeAsTheFormat(): void
    {
        $listed = self::listed(
            kind: 'manga',
            id: '70001',
            englishTitle: 'Letters of Wind',
            mediaType: 'light_novel',
            status: 'reading',
            progress: '45',
            total: '120',
        );

        self::assertSame('myanimelist-manga:70001', $listed->sourceId());
        self::assertEquals(new EntryFields(
            kind: 'manga',
            englishTitle: 'Letters of Wind',
            originalTitle: 'Kaze no Tegami',
            format: 'Light Novel',
            links: [['site' => 'myanimelist', 'url' => 'https://myanimelist.net/manga/70001']],
            status: 'in_progress',
            progress: '45/120 chapters',
            times: 0,
        ), $listed->fields());
    }

    /** @return iterable<string, array{string, string, string}> MyAnimeList's status and re-watches; the hub's status and times */
    public static function statuses(): iterable
    {
        yield 'completed: once and every re-watch' => ['completed', '2', 'finished 3'];
        yield 'completed, never again' => ['completed', '', 'finished 1'];
        yield 'watching (a re-watch counted)' => ['watching', '1', 'in_progress 1'];
        yield 'reading' => ['reading', '', 'in_progress 0'];
        yield 'on hold' => ['on_hold', '', 'paused 0'];
        yield 'dropped' => ['dropped', '', 'dropped 0'];
        yield 'plan to watch' => ['plan_to_watch', '', 'want_to 0'];
        yield 'plan to read' => ['plan_to_read', '', 'want_to 0'];
    }

    #[DataProvider('statuses')]
    public function testEachStatusIsTheHubsAndCompletedCountsTheReWatches(
        string $status,
        string $again,
        string $expected,
    ): void {
        $fields = self::listed(status: $status, timesAgain: $again)->fields();

        self::assertSame($expected, "$fields->status $fields->times");
    }

    /** @return iterable<string, array{string, string|null}> */
    public static function mediaTypes(): iterable
    {
        yield 'tv' => ['tv', 'TV'];
        yield 'movie' => ['movie', 'Movie'];
        yield 'ova' => ['ova', 'OVA'];
        yield 'tv special' => ['tv_special', 'TV Special'];
        yield 'one-shot' => ['one_shot', 'One-shot'];
        yield 'one MyAnimeList adds later' => ['web_novel', 'Web novel'];
        yield 'unknown' => ['unknown', null];
        yield 'none' => ['', null];
    }

    #[DataProvider('mediaTypes')]
    public function testTheMediaTypeIsTheFormatAsMyAnimeListWritesIt(string $mediaType, ?string $format): void
    {
        self::assertSame($format, self::listed(mediaType: $mediaType)->fields()->format);
    }

    public function testCountsAndDatesGivenAsNothingAreNone(): void
    {
        $fields = self::listed(progress: '', total: '', score: '', startDate: ' ', finishDate: '')->fields();

        self::assertNull($fields->progress, 'nothing watched yet');
        self::assertNull($fields->ratingScore, 'not rated');
        self::assertNull($fields->startedOn);
        self::assertNull($fields->finishedOn);
        self::assertSame('5 episodes', self::listed(progress: '5', total: '0')->fields()->progress, 'total not known');
    }

    public function testEveryProblemIsNamedAsTheValueGiven(): void
    {
        $refused = MyAnimeListEntry::from(
            kind: 'novel',
            malId: '12a',
            title: ' ',
            englishTitle: '',
            mediaType: 'TV!',
            status: 'Completed',
            score: '11',
            progress: '-1',
            total: 'x',
            startDate: '2025-13-01',
            finishDate: 'soon',
            timesAgain: '1000',
        );

        self::assertInstanceOf(InvalidEntry::class, $refused);
        self::assertSame(
            [
                'kind', 'malId', 'title', 'mediaType', 'status', 'score', 'progress', 'total', 'startDate',
                'finishDate', 'timesAgain',
            ],
            array_keys($refused->problems),
        );
        $zero = MyAnimeListEntry::from('anime', '0', 'A', '', '', 'watching', '', '', '', '', '', '');
        self::assertInstanceOf(InvalidEntry::class, $zero);
        self::assertSame(['malId'], array_keys($zero->problems));
    }

    public function testFollowingChangesOnlyWhatMyAnimeListOwns(): void
    {
        $kept = self::kept(new EntryFields(
            kind: 'anime',
            hungarianTitle: 'Csillagtenger',
            originalTitle: 'Hoshi no Umi (owner)',
            format: 'Series',
            links: [['site' => 'wiki', 'url' => 'https://example.com/hoshi']],
            status: 'in_progress',
            ratingScore: 4,
            ratingScale: 5,
            note: 'With friends',
            progress: 'halfway',
            startedOn: '2026',
            finishedOn: '2026-01',
            times: 4,
        ));

        $followed = self::listed(status: 'dropped', score: '6', progress: '7', total: '12')->follow($kept);

        self::assertEquals(new EntryFields(
            kind: 'anime',
            hungarianTitle: 'Csillagtenger',
            originalTitle: 'Hoshi no Umi (owner)',
            format: 'Series',
            links: [['site' => 'wiki', 'url' => 'https://example.com/hoshi']],
            status: 'dropped',
            ratingScore: 6,
            ratingScale: 10,
            note: 'With friends',
            progress: '7/12 episodes',
            startedOn: null,
            finishedOn: null,
            times: 0,
        ), $followed, 'a date MyAnimeList has not is cleared: it owns the dates');
    }

    public function testAScoreOfZeroKeepsTheHubsRatingAndTheSameEntryChangesNothing(): void
    {
        $listed = self::listed(score: '0', progress: '3', total: '12');
        $kept = self::kept($listed->fields()->overlay(new EntryFields(ratingScore: 8, ratingScale: 10), ['rating']));

        self::assertNull($listed->follow($kept), 'not rated on MyAnimeList: the hub\'s 8 stays');
        self::assertSame(9, self::listed(score: '9', progress: '3', total: '12')->follow($kept)?->ratingScore);
        self::assertSame(
            '4/12 episodes',
            self::listed(score: '0', progress: '4', total: '12')->follow($kept)?->progress,
        );
    }

    /** An entry as MyAnimeList's API lists it: an anime watched from nothing, unless said otherwise. */
    private static function listed(
        string $kind = 'anime',
        string $id = '90001',
        string $title = 'Kaze no Tegami',
        string $englishTitle = '',
        string $mediaType = 'tv',
        string $status = 'watching',
        string $score = '0',
        string $progress = '0',
        string $total = '12',
        string $startDate = '',
        string $finishDate = '',
        string $timesAgain = '0',
    ): MyAnimeListEntry {
        $listed = MyAnimeListEntry::from(
            $kind,
            $id,
            $title,
            $englishTitle,
            $mediaType,
            $status,
            $score,
            $progress,
            $total,
            $startDate,
            $finishDate,
            $timesAgain,
        );
        if (!$listed instanceof MyAnimeListEntry) {
            throw new LogicException('not a MyAnimeList entry: ' . $listed->asText());
        }

        return $listed;
    }

    /** the fields of an entry the hub keeps, as the store gives them back */
    private static function kept(EntryFields $fields): EntryFields
    {
        $details = EntryDetails::from($fields);
        if (!$details instanceof EntryDetails) {
            throw new LogicException('not an entry: ' . $details->asText());
        }

        return $details->fields();
    }
}
