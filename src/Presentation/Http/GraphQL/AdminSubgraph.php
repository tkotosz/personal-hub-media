<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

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
use App\Application\DeleteEntry\DeleteEntry;
use App\Application\FollowExport\FollowExport;
use App\Application\ImportExport\Data\ExportToImport;
use App\Application\ImportExport\Data\ImportResult;
use App\Application\ImportExport\ImportExport;
use App\Application\ListEntries\Data\EntriesQuery;
use App\Application\ListEntries\Error\InvalidFilter;
use App\Application\ListEntries\ListEntries;
use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Application\ReadHistory\ReadHistory;
use App\Application\RestoreEntry\RestoreEntry;
use App\Application\Shared\EntryId;
use App\Application\ShowEntry\ShowEntry;
use App\Domain\Entry;
use App\Domain\InvalidEntry;
use App\Domain\NoSuchEntry;
use App\Domain\NoSuchExport;
use App\Domain\Source;
use App\Domain\UnreadableExport;
use GraphQL\Error\UserError;
use PersonalHub\Sdk\GraphQL\Connection;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field
 * resolved by running a use case, the arguments made into its command (`Arguments`) and its
 * entries answered as `EntryAnswer` writes them. Expected problems come back as `userErrors`; a
 * store that is down (a `BrokenPipe`) is a GraphQL error, as the conventions say.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.mediaEntries' => fn (mixed $root, array $args): array => $this->entries($args),
                'Query.mediaEntry' => fn (mixed $root, array $args): ?array => $this->entry($args),
                'Query.mediaHistory' => fn (mixed $root, array $args): string => $this->history($args),
                'Mutation.createMediaEntry' => fn (mixed $root, array $args): array => $this->create($args),
                'Mutation.updateMediaEntry' => fn (mixed $root, array $args): array => $this->update($args),
                'Mutation.deleteMediaEntry' => fn (mixed $root, array $args): array => $this->entryPayload(
                    $this->pipelines->run(DeleteEntry::class, new EntryId(Arguments::string($args, 'id'))),
                    'The entry could not be deleted',
                ),
                'Mutation.restoreMediaEntry' => fn (mixed $root, array $args): array => $this->entryPayload(
                    $this->pipelines->run(RestoreEntry::class, new EntryId(Arguments::string($args, 'id'))),
                    'The entry could not be restored',
                ),
                'Mutation.importMyAnimeListExport' => fn (mixed $root, array $args): array
                    => $this->import($args, Source::MyAnimeList),
                'Mutation.importGoodreadsExport' => fn (mixed $root, array $args): array
                    => $this->import($args, Source::Goodreads),
                'Mutation.followGoodreadsExport' => fn (mixed $root, array $args): array
                    => $this->import($args, Source::Goodreads, true),
                'Mutation.importImdbRatings' => fn (mixed $root, array $args): array
                    => $this->import($args, Source::ImdbRatings),
                'Mutation.importImdbWatchlist' => fn (mixed $root, array $args): array
                    => $this->import($args, Source::ImdbWatchlist),
                'Mutation.importSteamGamesPage' => fn (mixed $root, array $args): array
                    => $this->import($args, Source::SteamGamesPage),
                'Mutation.applyMyAnimeListEntry' => fn (mixed $root, array $args): array
                    => $this->applyMyAnimeListEntry($args),
                'Mutation.applySteamGame' => fn (mixed $root, array $args): array
                    => $this->applySteamGame($args),
            ],
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function entries(array $args): array
    {
        $first = max(1, min(100, Connection::first(is_int($args['first'] ?? null) ? $args['first'] : null)));
        $after = Connection::decodeCursor(is_string($args['after'] ?? null) ? $args['after'] : null);
        $page = $this->pipelines->run(
            ListEntries::class,
            new EntriesQuery(
                Arguments::filter($args),
                Arguments::order($args),
                $first,
                $after,
                Arguments::finishedFrom($args),
            ),
        );
        if ($page instanceof InvalidFilter) {
            throw new UserError("$page->argument: $page->problem.");
        }
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The entries could not be read', 0, $page->exception);
        }
        $last = $page->entries === [] ? null : $page->entries[array_key_last($page->entries)];

        return [
            'nodes' => array_map(EntryAnswer::of(...), $page->entries),
            'pageInfo' => [
                'hasNextPage' => $page->hasNextPage,
                'endCursor' => $last === null ? null : Connection::encodeCursor($last->id),
            ],
            'totalCount' => $page->totalCount,
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>|null
     */
    private function entry(array $args): ?array
    {
        $entry = $this->pipelines->run(ShowEntry::class, new EntryId(Arguments::string($args, 'id')));
        if ($entry instanceof BrokenPipe) {
            throw new RuntimeException('The entry could not be read', 0, $entry->exception);
        }

        return $entry instanceof Entry ? EntryAnswer::of($entry) : null;
    }

    /** @param array<string, mixed> $args */
    private function history(array $args): string
    {
        $filter = Arguments::filter($args);
        $history = $this->pipelines->run(
            ReadHistory::class,
            new EntryFilter($filter->kinds, $filter->statuses, $filter->minOutOfTen),
        );
        if ($history instanceof BrokenPipe) {
            throw new RuntimeException('The history could not be read', 0, $history->exception);
        }

        return HistoryText::of($history->entries);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function create(array $args): array
    {
        $input = Arguments::input($args);

        return $this->entryPayload(
            $this->pipelines->run(AddEntry::class, new NewEntry(Arguments::fields($input))),
            'The entry could not be saved',
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function update(array $args): array
    {
        $input = Arguments::input($args);

        return $this->entryPayload(
            $this->pipelines->run(ChangeEntry::class, new EntryChange(
                Arguments::string($input, 'id'),
                Arguments::fields($input),
                Arguments::given($input),
            )),
            'The entry could not be saved',
        );
    }

    /**
     * An import: the one that follows its source when the input asks (`follow: true`, IMDb's
     * inputs only), else the one that only adds.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function import(array $args, Source $source, bool $follow = false): array
    {
        $input = Arguments::input($args);
        $path = Arguments::string($input, 'path');
        $command = new ExportToImport($path, $source);
        $result = $follow || ($input['follow'] ?? false) === true
            ? $this->pipelines->run(FollowExport::class, $command)
            : $this->pipelines->run(ImportExport::class, $command);

        return match (true) {
            $result instanceof ImportResult => ['import' => [
                'source' => $result->source->value,
                'read' => $result->read,
                'added' => $result->added,
                'updated' => $result->updated,
                'alreadyThere' => $result->alreadyThere,
                'skipped' => $result->skipped,
                'goneFromSource' => $result->goneFromSource,
                'problems' => $result->problems,
            ], 'userErrors' => []],
            $result instanceof NoSuchExport => ['import' => null, 'userErrors' => [[
                'path' => ['input', 'path'],
                'code' => 'NO_SUCH_EXPORT',
                'message' => "No file at $path in the media folder of files (upload it to media/imports/ first).",
            ]]],
            $result instanceof UnreadableExport => ['import' => null, 'userErrors' => [[
                'path' => ['input', 'path'],
                'code' => 'UNREADABLE_EXPORT',
                'message' => "$path cannot be imported: $result->reason.",
            ]]],
            $result instanceof BrokenPipe => throw new RuntimeException(
                'The export could not be imported',
                0,
                $result->exception,
            ),
        };
    }

    /**
     * One MyAnimeList list entry applied: the input's texts are the command as they are (the use
     * case checks them), its outcome and entry answered, a refused value as a user error.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function applyMyAnimeListEntry(array $args): array
    {
        $input = Arguments::input($args);
        $result = $this->pipelines->run(ApplyMyAnimeListEntry::class, new ListEntryToApply(
            kind: Arguments::string($input, 'kind'),
            malId: Arguments::string($input, 'malId'),
            title: Arguments::string($input, 'title'),
            englishTitle: Arguments::string($input, 'englishTitle'),
            mediaType: Arguments::string($input, 'mediaType'),
            status: Arguments::string($input, 'status'),
            score: Arguments::string($input, 'score'),
            progress: Arguments::string($input, 'progress'),
            total: Arguments::string($input, 'total'),
            startDate: Arguments::string($input, 'startDate'),
            finishDate: Arguments::string($input, 'finishDate'),
            timesAgain: Arguments::string($input, 'timesAgain'),
        ));

        return match (true) {
            $result instanceof AppliedEntry => [
                'outcome' => match ($result->outcome) {
                    Outcome::Added => 'ADDED',
                    Outcome::Updated => 'UPDATED',
                    Outcome::Unchanged => 'UNCHANGED',
                    Outcome::InBin => 'IN_BIN',
                },
                'entry' => EntryAnswer::of($result->entry),
                'userErrors' => [],
            ],
            $result instanceof InvalidEntry => [
                'outcome' => null,
                'entry' => null,
                'userErrors' => self::userErrors($result),
            ],
            $result instanceof BrokenPipe => throw new RuntimeException(
                'The MyAnimeList entry could not be applied',
                0,
                $result->exception,
            ),
        };
    }

    /**
     * One Steam game applied: the input's texts are the command as they are (the use case checks
     * them), its outcome and entry answered, a refused value as a user error.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function applySteamGame(array $args): array
    {
        $input = Arguments::input($args);
        $result = $this->pipelines->run(ApplySteamGame::class, new SteamGameToApply(
            appId: Arguments::string($input, 'appId'),
            name: Arguments::string($input, 'name'),
            playtimeMinutes: Arguments::string($input, 'playtimeMinutes'),
            lastPlayed: Arguments::string($input, 'lastPlayed'),
        ));

        return match (true) {
            $result instanceof AppliedGame => [
                'outcome' => match ($result->outcome) {
                    GameOutcome::Added => 'ADDED',
                    GameOutcome::Updated => 'UPDATED',
                    GameOutcome::Unchanged => 'UNCHANGED',
                    GameOutcome::InBin => 'IN_BIN',
                },
                'entry' => EntryAnswer::of($result->entry),
                'userErrors' => [],
            ],
            $result instanceof InvalidEntry => [
                'outcome' => null,
                'entry' => null,
                'userErrors' => self::userErrors($result),
            ],
            $result instanceof BrokenPipe => throw new RuntimeException(
                'The Steam game could not be applied',
                0,
                $result->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private function entryPayload(Entry|InvalidEntry|NoSuchEntry|BrokenPipe $result, string $broke): array
    {
        return match (true) {
            $result instanceof Entry => ['entry' => EntryAnswer::of($result), 'userErrors' => []],
            $result instanceof InvalidEntry => ['entry' => null, 'userErrors' => self::userErrors($result)],
            $result instanceof NoSuchEntry => ['entry' => null, 'userErrors' => [[
                'path' => ['id'],
                'code' => 'NOT_FOUND',
                'message' => "No such entry: $result->id.",
            ]]],
            $result instanceof BrokenPipe => throw new RuntimeException($broke, 0, $result->exception),
        };
    }

    /**
     * Each problem of an input refused as an entry's, a user error on its field.
     *
     * @return list<array{path: list<string>, code: string, message: string}>
     */
    private static function userErrors(InvalidEntry $invalid): array
    {
        return array_map(
            static fn (string $field, string $problem): array => [
                'path' => ['input', $field],
                'code' => 'INVALID_ENTRY',
                'message' => ucfirst($problem) . '.',
            ],
            array_keys($invalid->problems),
            $invalid->problems,
        );
    }
}
