<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\AddEntry\AddEntry;
use App\Application\AddEntry\Data\NewEntry;
use App\Application\ApplyMyAnimeListEntry\ApplyMyAnimeListEntry;
use App\Application\ApplyMyAnimeListEntry\Data\AppliedEntry;
use App\Application\ApplyMyAnimeListEntry\Data\ListEntryToApply;
use App\Application\ApplyMyAnimeListEntry\Data\Outcome;
use App\Application\ApplySteamGame\ApplySteamGame;
use App\Application\ApplySteamGame\Data\AppliedGame;
use App\Application\ApplySteamGame\Data\GameOutcome;
use App\Application\ApplySteamGame\Data\SteamGameToApply;
use App\Application\ChangeEntry\ChangeEntry;
use App\Application\ChangeEntry\Data\EntryChange;
use App\Application\FollowExport\FollowExport;
use App\Application\ImportExport\Data\ExportToImport;
use App\Application\ImportExport\Data\ImportResult;
use App\Application\ImportExport\ImportExport;
use App\Application\ListEntries\Data\EntriesQuery;
use App\Application\ListEntries\Error\InvalidFilter;
use App\Application\ListEntries\ListEntries;
use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Application\ListEntries\ReadModel\EntryOrder;
use App\Application\ListEntries\ReadModel\EntryPage;
use App\Application\ReadHistory\Data\History;
use App\Application\ReadHistory\ReadHistory;
use App\Domain\Entry;
use App\Domain\EntryDetails;
use App\Domain\EntryFields;
use App\Domain\InvalidEntry;
use App\Domain\Kind;
use App\Domain\NoSuchExport;
use App\Domain\Source;
use App\Domain\Status;
use App\Domain\UnreadableExport;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases. It checks
 * the endpoint's own work: the arguments made into the use cases' commands (enums into the
 * domain's values, the fields an update names), and each result and error answered in GraphQL's
 * shape (the entry, user errors, GraphQL errors).
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    private const string ID = '01a27107-56df-7b9b-a174-24084c7e6578';

    public function testTheInputIsTheNewEntryAndTheEntryIsAnswered(): void
    {
        $add = StandIn::giving(self::entry());

        $answer = self::send(self::query(
            'mutation($i: CreateMediaEntryInput!) { createMediaEntry(input: $i) '
            . '{ entry { id kind title status rating { score scale outOfTen } links { site url } } '
            . 'userErrors { code } } }',
            ['i' => [
                'kind' => 'BOOK',
                'originalTitle' => 'Glass Orchards',
                'status' => 'IN_PROGRESS',
                'rating' => ['score' => 4, 'scale' => 5],
                'links' => [['site' => 'goodreads', 'url' => 'https://www.goodreads.com/book/show/1']],
            ]],
        ), [AddEntry::class => $add]);

        self::assertEquals(new NewEntry(new EntryFields(
            kind: 'book',
            originalTitle: 'Glass Orchards',
            links: [['site' => 'goodreads', 'url' => 'https://www.goodreads.com/book/show/1']],
            status: 'in_progress',
            ratingScore: 4,
            ratingScale: 5,
        )), $add->received());
        self::assertSame(['data' => ['createMediaEntry' => [
            'entry' => [
                'id' => self::ID,
                'kind' => 'BOOK',
                'title' => 'Glass Orchards',
                'status' => 'IN_PROGRESS',
                'rating' => ['score' => 4, 'scale' => 5, 'outOfTen' => 8], // 8.0 in JSON
                'links' => [['site' => 'goodreads', 'url' => 'https://www.goodreads.com/book/show/1']],
            ],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testEveryProblemIsAUserError(): void
    {
        $answer = self::send(
            self::query('mutation { createMediaEntry(input: {kind: MOVIE, status: FINISHED}) { entry { id } '
                . 'userErrors { path code message } } }'),
            [AddEntry::class => StandIn::giving(new InvalidEntry([
                'titles' => 'an entry has a Hungarian, an English or an original title',
            ]))],
        );

        self::assertSame(['data' => ['createMediaEntry' => ['entry' => null, 'userErrors' => [[
            'path' => ['input', 'titles'],
            'code' => 'INVALID_ENTRY',
            'message' => 'An entry has a Hungarian, an English or an original title.',
        ]]]]], Responses::json($answer));
    }

    public function testAnUpdateNamesTheFieldsGivenANullOneToo(): void
    {
        $change = StandIn::giving(self::entry());

        self::send(self::query(
            'mutation { updateMediaEntry(input: {id: "' . self::ID . '", status: FINISHED, rating: {score: 8}, '
            . 'note: null}) '
            . '{ entry { id } userErrors { code } } }',
        ), [ChangeEntry::class => $change]);

        self::assertEquals(
            new EntryChange(
                self::ID,
                new EntryFields(status: 'finished', ratingScore: 8, ratingScale: 10),
                ['status', 'rating', 'note'],
            ),
            $change->received(),
        );
    }

    public function testAPageIsAConnectionAndTheFiltersAreTheQuery(): void
    {
        $list = StandIn::giving(new EntryPage([self::entry()], true, 7));

        $answer = self::send(self::query(
            '{ mediaEntries(first: 1, order: RATING, text: " glass ", kinds: [BOOK], '
            . 'statuses: [FINISHED, WANT_TO], minOutOfTen: 8, finishedFrom: "2026-01-01") '
            . '{ nodes { title } pageInfo { hasNextPage endCursor } totalCount } }',
        ), [ListEntries::class => $list]);

        self::assertEquals(
            new EntriesQuery(
                new EntryFilter([Kind::Book], [Status::Finished, Status::WantTo], 8.0, text: 'glass'),
                EntryOrder::Rating,
                1,
                finishedFrom: '2026-01-01',
            ),
            $list->received(),
        );
        self::assertSame(['data' => ['mediaEntries' => [
            'nodes' => [['title' => 'Glass Orchards']],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'MDFhMjcxMDctNTZkZi03YjliLWExNzQtMjQwODRjN2U2NTc4'],
            'totalCount' => 7,
        ]]], Responses::json($answer));
    }

    public function testAFilterThatIsNoFilterIsAGraphQLErrorNamingIt(): void
    {
        $answer = self::send(
            self::query('{ mediaEntries(finishedFrom: "2026-13-01") { totalCount } }'),
            [ListEntries::class => StandIn::giving(new InvalidFilter('finishedFrom', 'a day is YYYY-MM-DD'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertNull($json['data'] ?? null);
        self::assertIsArray($json['errors'] ?? null);
        self::assertIsArray($json['errors'][0] ?? null);
        self::assertSame('finishedFrom: a day is YYYY-MM-DD.', $json['errors'][0]['message'] ?? null);
    }

    public function testTheHistoryIsOneLinePerEntry(): void
    {
        $answer = self::send(
            self::query('{ mediaHistory(kinds: [BOOK]) }'),
            [ReadHistory::class => StandIn::giving(new History([self::entry()]))],
        );

        self::assertSame(['data' => ['mediaHistory' => "1 entries "
            . "(kind | titles | year | status | rating out of 10 | progress | note)\n"
            . "book | Glass Orchards | in progress | 8/10\n"]], Responses::json($answer));
    }

    public function testAnImportAnswersItsCountsOrItsProblem(): void
    {
        $import = StandIn::giving(new ImportResult(Source::ImdbRatings, 3, 2, 0, 1, 0, 0, []));
        $mutation = 'mutation { importImdbRatings(input: {path: "media/imports/r.csv"}) '
            . '{ import { source read added updated alreadyThere skipped goneFromSource problems } '
            . 'userErrors { path code } } }';

        $answer = self::send(self::query($mutation), [ImportExport::class => $import]);
        $missing = self::send(
            self::query($mutation),
            [ImportExport::class => StandIn::giving(new NoSuchExport('media/imports/r.csv'))],
        );
        $unreadable = self::send(
            self::query($mutation),
            [ImportExport::class => StandIn::giving(new UnreadableExport('media/imports/r.csv', 'no Const column'))],
        );

        self::assertEquals(new ExportToImport('media/imports/r.csv', Source::ImdbRatings), $import->received());
        self::assertSame(['data' => ['importImdbRatings' => ['import' => [
            'source' => 'imdb',
            'read' => 3,
            'added' => 2,
            'updated' => 0,
            'alreadyThere' => 1,
            'skipped' => 0,
            'goneFromSource' => 0,
            'problems' => [],
        ], 'userErrors' => []]]], Responses::json($answer));
        self::assertSame(['data' => ['importImdbRatings' => ['import' => null, 'userErrors' => [
            ['path' => ['input', 'path'], 'code' => 'NO_SUCH_EXPORT'],
        ]]]], Responses::json($missing));
        self::assertSame(['data' => ['importImdbRatings' => ['import' => null, 'userErrors' => [
            ['path' => ['input', 'path'], 'code' => 'UNREADABLE_EXPORT'],
        ]]]], Responses::json($unreadable));
    }

    public function testFollowRunsTheImportThatFollowsItsSourceAndAnswersItsCounts(): void
    {
        $follow = StandIn::giving(new ImportResult(Source::ImdbRatings, 5, 1, 2, 1, 1, 3, ['imdb:tt9: rating: x']));
        $addOnly = StandIn::giving(new ImportResult(Source::ImdbRatings, 0, 0, 0, 0, 0, 0, []));

        $answer = self::send(self::query(
            'mutation { importImdbRatings(input: {path: "media/imports/r.csv", follow: true}) '
            . '{ import { read added updated alreadyThere skipped goneFromSource problems } } }',
        ), [FollowExport::class => $follow, ImportExport::class => $addOnly]);

        self::assertEquals(new ExportToImport('media/imports/r.csv', Source::ImdbRatings), $follow->received());
        self::assertSame(['data' => ['importImdbRatings' => ['import' => [
            'read' => 5,
            'added' => 1,
            'updated' => 2,
            'alreadyThere' => 1,
            'skipped' => 1,
            'goneFromSource' => 3,
            'problems' => ['imdb:tt9: rating: x'],
        ]]]], Responses::json($answer));
    }

    public function testTheWatchlistIsImportedAsItsOwnSourceAddingOnlyUnlessFollowed(): void
    {
        $result = new ImportResult(Source::ImdbWatchlist, 0, 0, 0, 0, 0, 0, []);
        $mutation = 'mutation($follow: Boolean) { importImdbWatchlist(input: {path: "media/imports/w.csv", '
            . 'follow: $follow}) { import { source } } }';

        $addOnly = StandIn::giving($result);
        $added = self::send(self::query($mutation), [ImportExport::class => $addOnly]);
        $follow = StandIn::giving($result);
        self::send(self::query($mutation, ['follow' => true]), [FollowExport::class => $follow]);

        self::assertEquals(new ExportToImport('media/imports/w.csv', Source::ImdbWatchlist), $addOnly->received());
        self::assertEquals(new ExportToImport('media/imports/w.csv', Source::ImdbWatchlist), $follow->received());
        self::assertSame(
            ['data' => ['importImdbWatchlist' => ['import' => ['source' => 'imdb-watchlist']]]],
            Responses::json($added),
        );
    }

    public function testAMyAnimeListEntrysTextsAreTheCommandAndItsOutcomeIsAnswered(): void
    {
        $apply = StandIn::giving(new AppliedEntry(Outcome::Updated, self::entry()));
        $mutation = 'mutation($i: ApplyMyAnimeListEntryInput!) { applyMyAnimeListEntry(input: $i) '
            . '{ outcome entry { id } userErrors { path code message } } }';

        $answer = self::send(self::query($mutation, ['i' => [
            'kind' => 'manga',
            'malId' => '70001',
            'title' => 'Kaze no Tegami',
            'englishTitle' => 'Letters of Wind',
            'mediaType' => 'light_novel',
            'status' => 'completed',
            'score' => '9',
            'progress' => '40',
            'total' => '40',
            'startDate' => '2025-01-10',
            'finishDate' => '',
            'timesAgain' => '1',
        ]]), [ApplyMyAnimeListEntry::class => $apply]);
        $onlyRequired = StandIn::giving(new AppliedEntry(Outcome::InBin, self::entry()));
        $inBin = self::send(
            self::query($mutation, ['i' => ['kind' => 'anime', 'malId' => '1', 'title' => 'A', 'status' => 'dropped']]),
            [ApplyMyAnimeListEntry::class => $onlyRequired],
        );

        self::assertEquals(new ListEntryToApply(
            kind: 'manga',
            malId: '70001',
            title: 'Kaze no Tegami',
            englishTitle: 'Letters of Wind',
            mediaType: 'light_novel',
            status: 'completed',
            score: '9',
            progress: '40',
            total: '40',
            startDate: '2025-01-10',
            finishDate: '',
            timesAgain: '1',
        ), $apply->received());
        self::assertSame(['data' => ['applyMyAnimeListEntry' => [
            'outcome' => 'UPDATED',
            'entry' => ['id' => self::ID],
            'userErrors' => [],
        ]]], Responses::json($answer));
        self::assertEquals(
            new ListEntryToApply('anime', '1', 'A', '', '', 'dropped', '', '', '', '', '', ''),
            $onlyRequired->received(),
            'a value not given is empty',
        );
        self::assertSame(['data' => ['applyMyAnimeListEntry' => [
            'outcome' => 'IN_BIN',
            'entry' => ['id' => self::ID],
            'userErrors' => [],
        ]]], Responses::json($inBin));
    }

    public function testARefusedMyAnimeListValueIsAUserErrorOnIt(): void
    {
        $answer = self::send(
            self::query('mutation { applyMyAnimeListEntry(input: {kind: "anime", malId: "1", title: "A", '
                . 'status: "watching", score: "11"}) { outcome entry { id } userErrors { path code message } } }'),
            [ApplyMyAnimeListEntry::class => StandIn::giving(new InvalidEntry([
                'score' => 'a score is 0 to 10 (0: not rated)',
            ]))],
        );

        self::assertSame(['data' => ['applyMyAnimeListEntry' => [
            'outcome' => null,
            'entry' => null,
            'userErrors' => [[
                'path' => ['input', 'score'],
                'code' => 'INVALID_ENTRY',
                'message' => 'A score is 0 to 10 (0: not rated).',
            ]],
        ]]], Responses::json($answer));
    }

    public function testASteamGamesTextsAreTheCommandAndItsOutcomeIsAnswered(): void
    {
        $apply = StandIn::giving(new AppliedGame(GameOutcome::Added, self::entry()));
        $mutation = 'mutation($i: ApplySteamGameInput!) { applySteamGame(input: $i) '
            . '{ outcome entry { id } userErrors { path code message } } }';

        $answer = self::send(self::query($mutation, ['i' => [
            'appId' => '4002',
            'name' => 'Iron Orchard',
            'playtimeMinutes' => '125',
            'lastPlayed' => '2026-11-02T19:30:00Z',
        ]]), [ApplySteamGame::class => $apply]);
        $onlyRequired = StandIn::giving(new AppliedGame(GameOutcome::Unchanged, self::entry()));
        $unchanged = self::send(
            self::query($mutation, ['i' => ['appId' => '4001', 'name' => 'Lantern Bay']]),
            [ApplySteamGame::class => $onlyRequired],
        );

        self::assertEquals(
            new SteamGameToApply('4002', 'Iron Orchard', '125', '2026-11-02T19:30:00Z'),
            $apply->received(),
        );
        self::assertSame(['data' => ['applySteamGame' => [
            'outcome' => 'ADDED',
            'entry' => ['id' => self::ID],
            'userErrors' => [],
        ]]], Responses::json($answer));
        self::assertEquals(
            new SteamGameToApply('4001', 'Lantern Bay', '', ''),
            $onlyRequired->received(),
            'a value not given is empty',
        );
        self::assertSame(['data' => ['applySteamGame' => [
            'outcome' => 'UNCHANGED',
            'entry' => ['id' => self::ID],
            'userErrors' => [],
        ]]], Responses::json($unchanged));
    }

    public function testEachSteamOutcomeIsAnswered(): void
    {
        foreach (['UPDATED' => GameOutcome::Updated, 'IN_BIN' => GameOutcome::InBin] as $expected => $outcome) {
            $answer = self::send(
                self::query('mutation { applySteamGame(input: {appId: "1", name: "A"}) { outcome } }'),
                [ApplySteamGame::class => StandIn::giving(new AppliedGame($outcome, self::entry()))],
            );

            self::assertSame(['data' => ['applySteamGame' => ['outcome' => $expected]]], Responses::json($answer));
        }
    }

    public function testARefusedSteamValueIsAUserErrorOnIt(): void
    {
        $answer = self::send(
            self::query('mutation { applySteamGame(input: {appId: "1", name: "A", playtimeMinutes: "x"}) '
                . '{ outcome entry { id } userErrors { path code message } } }'),
            [ApplySteamGame::class => StandIn::giving(new InvalidEntry([
                'playtimeMinutes' => 'a playtime is a whole number of minutes',
            ]))],
        );

        self::assertSame(['data' => ['applySteamGame' => [
            'outcome' => null,
            'entry' => null,
            'userErrors' => [[
                'path' => ['input', 'playtimeMinutes'],
                'code' => 'INVALID_ENTRY',
                'message' => 'A playtime is a whole number of minutes.',
            ]],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = self::send(
            self::query('{ mediaEntries { totalCount } }'),
            [ListEntries::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'FindPage'))],
        );

        self::assertSame(200, Responses::status($answer));
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testTheSubgraphGivesItsSchemaToTheGateway(): void
    {
        $json = Responses::json(self::send(self::query('{ _service { sdl } }'), []));

        self::assertIsArray($json);
        self::assertIsArray($json['data'] ?? null);
        self::assertIsArray($json['data']['_service'] ?? null);
        self::assertIsString($json['data']['_service']['sdl'] ?? null);
        self::assertStringContainsString('type MediaEntry', $json['data']['_service']['sdl']);
    }

    /** @param array<string, mixed> $variables */
    private static function query(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    private static function entry(): Entry
    {
        $details = EntryDetails::from(new EntryFields(
            kind: 'book',
            originalTitle: 'Glass Orchards',
            links: [['site' => 'goodreads', 'url' => 'https://www.goodreads.com/book/show/1']],
            status: 'in_progress',
            ratingScore: 4,
            ratingScale: 5,
        ));
        if (!$details instanceof EntryDetails) {
            throw new LogicException('not an entry');
        }
        $at = new DateTimeImmutable('2026-12-13T20:10:36.127Z');

        return new Entry(self::ID, $details, [], $at, $at);
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function send(ServerRequestInterface $request, array $standIns): mixed
    {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return $answer;
    }
}
