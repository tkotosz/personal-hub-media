<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\EntryDetails;
use App\Domain\EntryFields;
use App\Domain\InvalidEntry;
use App\Domain\SteamGame;
use App\Infrastructure\Imports\SteamGamesPage;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Safe\file_get_contents;

/**
 * The edges of a Steam game the feature leaves out: every value checked, the playtime and the day
 * last played written as the Steam games page's import writes them, and what following it changes
 * in an entry the hub has.
 */
final class SteamGameTest extends TestCase
{
    public function testAGameIsWhatTheGamesPagesImportMakesOfIt(): void
    {
        $imported = SteamGamesPage::entries(file_get_contents(__DIR__ . '/../../Fixtures/steam_games.mhtml'));
        self::assertIsArray($imported);

        $neverPlayed = self::game(appId: '700002', name: 'Moss & Gears');
        $played = self::game(appId: '700001', name: 'Star Lanes', minutes: '46722', lastPlayed: '2026-05-12T10:00:00Z');

        self::assertSame($imported[1]->sourceIds, [$neverPlayed->sourceId()]);
        self::assertEquals($imported[1]->fields, $neverPlayed->fields());
        self::assertSame($imported[0]->sourceIds, [$played->sourceId()]);
        // the page shows no year for this year's days; a played game is in progress, not paused
        self::assertEquals(
            $imported[0]->fields->overlay(new EntryFields(
                status: 'in_progress',
                progress: '778.7 hours played, last played 12 May 2026',
            ), ['status', 'progress']),
            $played->fields(),
        );
    }

    /** @return iterable<string, array{string, string, string|null}> minutes, last played; the progress */
    public static function playtimes(): iterable
    {
        yield 'never played' => ['0', '', null];
        yield 'nothing given: never played' => ['', '', null];
        yield 'a minute' => ['1', '', '1 minute played'];
        yield 'under an hour: minutes' => ['59', '', '59 minutes played'];
        yield 'an hour and more: hours to a tenth' => ['60', '', '1.0 hours played'];
        yield 'rounded to the nearest tenth' => ['125', '', '2.1 hours played'];
        yield 'with the day last played' => ['45', '2026-01-03T23:59:59Z', '45 minutes played, last played 3 Jan 2026'];
        yield 'the day in the time\'s own offset' => [
            '45',
            '2026-01-03T23:30:00-05:00',
            '45 minutes played, last played 3 Jan 2026',
        ];
        yield 'a fraction of a second and a short offset' => [
            '45',
            '2025-10-31T08:00:00.123+01',
            '45 minutes played, last played 31 Oct 2025',
        ];
        yield 'a last played without a playtime: none' => ['0', '2026-01-03T10:00:00Z', null];
    }

    #[DataProvider('playtimes')]
    public function testThePlaytimeIsTheProgressAsTheImportWritesIt(
        string $minutes,
        string $lastPlayed,
        ?string $progress,
    ): void {
        $fields = self::game(minutes: $minutes, lastPlayed: $lastPlayed)->fields();

        self::assertSame($progress, $fields->progress);
        self::assertSame($progress === null ? 'want_to' : 'in_progress', $fields->status);
    }

    public function testEveryProblemIsNamedAsTheValueGiven(): void
    {
        $refused = SteamGame::from(appId: '12a', name: ' ', playtimeMinutes: '-5', lastPlayed: '2026-02-30T10:00:00Z');

        self::assertInstanceOf(InvalidEntry::class, $refused);
        self::assertSame(['appId', 'name', 'playtimeMinutes', 'lastPlayed'], array_keys($refused->problems));
        foreach (['', '0'] as $appId) {
            $noId = SteamGame::from($appId, 'A', '', '');
            self::assertInstanceOf(InvalidEntry::class, $noId);
            self::assertSame(['appId'], array_keys($noId->problems), "app id \"$appId\"");
        }
        $long = SteamGame::from('1', str_repeat('a', 301), '', '');
        self::assertInstanceOf(InvalidEntry::class, $long);
        self::assertSame(['name'], array_keys($long->problems));
        foreach (['2026-11-02', '2026-11-02 19:30:00', '2026-11-02T24:00:00Z', '1730575800', 'yesterday'] as $time) {
            $notATime = SteamGame::from('1', 'A', '10', $time);
            self::assertInstanceOf(InvalidEntry::class, $notATime, $time);
            self::assertSame(['lastPlayed'], array_keys($notATime->problems), $time);
        }
    }

    public function testFollowingChangesOnlyTheProgress(): void
    {
        $kept = self::kept(new EntryFields(
            kind: 'game',
            hungarianTitle: 'Vaskert',
            originalTitle: 'Iron Orchard (owner)',
            links: [['site' => 'wiki', 'url' => 'https://example.com/iron']],
            status: 'paused',
            ratingScore: 7,
            ratingScale: 10,
            note: 'Co-op',
            progress: '2.1 hours played, last played 2 Nov 2026',
            finishedOn: '2026-11',
            times: 1,
        ));

        $followed = self::game(minutes: '300', lastPlayed: '2026-12-14T18:00:00Z')->follow($kept);

        self::assertEquals(
            $kept->overlay(new EntryFields(progress: '5.0 hours played, last played 14 Dec 2026'), ['progress']),
            $followed,
            'paused stays paused',
        );
    }

    /**
     * @return iterable<string, array{string|null, string, string|null}> the hub's progress, Steam's minutes; the
     *     status after it (null: nothing changes)
     */
    public static function wantedGames(): iterable
    {
        yield 'never played, now played' => [null, '1', 'in_progress'];
        yield 'never played, still not' => [null, '0', null];
        yield 'played more than the hub knew' => ['2.1 hours played', '200', 'in_progress'];
        yield 'the same playtime, to the tenth the line keeps' => ['2.1 hours played, last played 2 Nov', '127', null];
        yield 'a playtime as the games page showed it' => ['778.7 hours played, last played 12 May', '46722', null];
        yield 'minutes the import wrote' => ['45 minutes played', '45', null];
        yield 'less than the hub knew: progress follows, status stays' => ['5.0 hours played', '120', 'want_to'];
        yield 'the owner\'s own words count as never played' => ['bought on sale', '0', null];
        yield 'the owner\'s own words, then played' => ['bought on sale', '30', 'in_progress'];
    }

    #[DataProvider('wantedGames')]
    public function testAWantedGamePlayedMoreThanTheHubKnewIsInProgress(
        ?string $progress,
        string $minutes,
        ?string $status,
    ): void {
        $kept = self::kept(
            new EntryFields(kind: 'game', originalTitle: 'Lantern Bay', status: 'want_to', progress: $progress),
        );

        self::assertSame($status, self::game(minutes: $minutes)->follow($kept)?->status);
    }

    /** A game as Steam's Web API gives it: never played, unless said otherwise. */
    private static function game(
        string $appId = '4001',
        string $name = 'Lantern Bay',
        string $minutes = '0',
        string $lastPlayed = '',
    ): SteamGame {
        $game = SteamGame::from($appId, $name, $minutes, $lastPlayed);
        if (!$game instanceof SteamGame) {
            throw new LogicException('not a Steam game: ' . $game->asText());
        }

        return $game;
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
