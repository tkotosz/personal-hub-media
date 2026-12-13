<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ReindexSearch\Data\Reindexed;
use App\Application\ReindexSearch\Data\ReindexRequested;
use App\Application\ReindexSearch\ReindexSearch;
use App\Infrastructure\InMemory\InMemoryEntries;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ReindexSearch use case (features/reindex_search.feature). */
final class ReindexSearchContext implements Context
{
    private const string REINDEX = '01a27107-0000-7000-8000-00000000beef';

    /** what was announced before the request */
    private int $before = 0;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryEntries $entries,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('/^the search service asks every service to send its documents again$/')]
    public function everyService(): void
    {
        $this->ask(null);
    }

    #[When('/^the search service asks (\w+) to send its documents again$/')]
    public function oneService(string $service): void
    {
        $this->ask([$service]);
    }

    #[Then('/^(\d+) entries are sent again and the reindex is completed$/')]
    public function entriesAreSentAgain(int $count): void
    {
        Assert::eq($this->lastResult->value, new Reindexed($count));
        $sent = array_slice($this->entries->announced, $this->before);
        Assert::count($sent, $count + 1);
        Assert::same($sent[$count], 'media.searchReindex.completed ' . self::REINDEX);
    }

    #[Then('/^nothing is sent again$/')]
    public function nothingIsSentAgain(): void
    {
        Assert::eq($this->lastResult->value, new Reindexed(null));
        Assert::count($this->entries->announced, $this->before);
    }

    /** @param list<string>|null $services */
    private function ask(?array $services): void
    {
        $this->before = count($this->entries->announced);
        $this->lastResult->value = $this->pipelines->run(
            ReindexSearch::class,
            new ReindexRequested(self::REINDEX, $services),
        );
    }
}
