<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Application\ReadHistory\Data\History;
use App\Application\ReadHistory\ReadHistory;
use App\Domain\Entry;
use App\Domain\Kind;
use App\Domain\Status;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\preg_match_all;

/** The steps of the ReadHistory use case (features/read_history.feature). */
final class ReadHistoryContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('/^Claude reads the history$/')]
    public function claudeReadsTheHistory(): void
    {
        $this->read(new EntryFilter());
    }

    #[When('/^Claude reads the history of entries rated at least (\d+)$/')]
    public function claudeReadsTheRatedHistory(int $least): void
    {
        $this->read(new EntryFilter(minOutOfTen: $least));
    }

    #[When('/^Claude reads the history of (\w+) (\w+)$/')]
    public function claudeReadsTheHistoryOf(string $status, string $kind): void
    {
        $this->read(new EntryFilter([Kind::from($kind)], [Status::from(Owner::status($status))]));
    }

    #[Then('/^the history is (.+)$/')]
    public function theHistoryIs(string $titles): void
    {
        $history = $this->lastResult->value;
        Assert::isInstanceOf($history, History::class);
        preg_match_all('/"([^"]+)"/', $titles, $expected);
        Assert::same(
            array_map(static fn (Entry $entry): string => $entry->details->titles->shown(), $history->entries),
            $expected[1],
        );
    }

    private function read(EntryFilter $filter): void
    {
        $this->lastResult->value = $this->pipelines->run(ReadHistory::class, $filter);
    }
}
