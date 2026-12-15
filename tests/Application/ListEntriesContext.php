<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddEntry\AddEntry;
use App\Application\AddEntry\Data\NewEntry;
use App\Application\ListEntries\Data\EntriesQuery;
use App\Application\ListEntries\Error\InvalidFilter;
use App\Application\ListEntries\ListEntries;
use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Application\ListEntries\ReadModel\EntryOrder;
use App\Application\ListEntries\ReadModel\EntryPage;
use App\Domain\Entry;
use App\Domain\EntryFields;
use App\Domain\Kind;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\preg_match_all;

/** The steps of the ListEntries use case (features/list_entries.feature). */
final class ListEntriesContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[Given('/^the owner has the (\w+) "([^"]+)", finished (?:on|in) (\S+)$/')]
    public function theOwnerHasFinishedOn(string $kind, string $title, string $finishedOn): void
    {
        $entry = $this->pipelines->run(AddEntry::class, new NewEntry(new EntryFields(
            kind: $kind,
            originalTitle: $title,
            status: 'finished',
            finishedOn: $finishedOn,
        )));
        Assert::isInstanceOf($entry, Entry::class);
    }

    /** by title, so entries added in the same millisecond list the same each time */
    #[When('/^the owner lists the (\w+)s finished from (\S+)$/')]
    public function theOwnerListsFinishedFrom(string $kind, string $day): void
    {
        $this->lastResult->value = $this->pipelines->run(
            ListEntries::class,
            new EntriesQuery(new EntryFilter([Kind::from($kind)]), EntryOrder::Title, 10, finishedFrom: $day),
        );
    }

    #[Then('/^the list is (.+), (\d+) in all$/')]
    public function theListIs(string $titles, int $total): void
    {
        $page = $this->lastResult->value;
        Assert::isInstanceOf($page, EntryPage::class);
        preg_match_all('/"([^"]+)"/', $titles, $expected);
        Assert::same(
            array_map(static fn (Entry $entry): string => $entry->details->titles->shown(), $page->entries),
            $expected[1],
        );
        Assert::same($page->totalCount, $total);
    }

    #[Then('/^the list is refused for "([^"]+)"$/')]
    public function theListIsRefusedFor(string $argument): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidFilter::class);
        Assert::same($this->lastResult->value->argument, $argument);
    }
}
