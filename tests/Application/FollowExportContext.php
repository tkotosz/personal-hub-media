<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FollowExport\FollowExport;
use App\Application\ImportExport\Data\ExportToImport;
use App\Application\ImportExport\Data\ImportResult;
use App\Domain\Source;
use App\Infrastructure\InMemory\InMemoryEntries;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * The steps of the FollowExport use case (features/follow_export.feature). What an export has, and
 * what the owner imported before, are given with `ExportsContext`'s steps.
 */
final class FollowExportContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryEntries $entries,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('/^the hub followed IMDb\'s (ratings|watchlist) in "([^"]+)"$/')]
    public function theHubFollowed(string $export, string $path): void
    {
        $this->theHubFollows($export, $path);
        Assert::isInstanceOf($this->lastResult->value, ImportResult::class);
    }

    #[When('/^the hub follows IMDb\'s (ratings|watchlist) in "([^"]+)"$/')]
    public function theHubFollows(string $export, string $path): void
    {
        $this->lastResult->value = $this->pipelines->run(
            FollowExport::class,
            new ExportToImport($path, $export === 'ratings' ? Source::ImdbRatings : Source::ImdbWatchlist),
        );
    }

    #[Then(
        '/^(\d+) (?:entry was|entries were) read: (\d+) added, (\d+) updated, (\d+) already there, '
        . '(\d+) gone from IMDb$/',
    )]
    public function entriesWereFollowed(int $read, int $added, int $updated, int $alreadyThere, int $gone): void
    {
        $result = $this->lastResult->value;
        Assert::isInstanceOf($result, ImportResult::class);
        Assert::same(
            [$result->read, $result->added, $result->updated, $result->alreadyThere, $result->goneFromSource],
            [$read, $added, $updated, $alreadyThere, $gone],
        );
    }

    #[Then('/^"([^"]+)" is rated (\d+) out of 10 on (\S+)$/')]
    public function theEntryIsRatedOn(string $title, int $score, string $ratedOn): void
    {
        $details = Owner::entry($this->entries, $title)->details;
        Assert::same([$details->rating?->score, $details->rating?->scale], [$score, 10]);
        Assert::same($details->ratedOn?->asString(), $ratedOn);
    }

    #[Then('/^the change of "([^"]+)" is announced and sent to search$/')]
    public function theChangeIsAnnounced(string $title): void
    {
        $id = Owner::entry($this->entries, $title)->id;
        Assert::inArray("media.entry.updated $id", $this->entries->announced);
        Assert::inArray("media.searchDocument.updated $id", $this->entries->announced);
    }
}
