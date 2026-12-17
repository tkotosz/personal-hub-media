<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddEntry\AddEntry;
use App\Application\AddEntry\Data\NewEntry;
use App\Domain\Entry;
use App\Domain\EntryFields;
use App\Infrastructure\InMemory\InMemoryEntries;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the AddEntry use case (features/add_entry.feature). */
final class AddEntryContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryEntries $entries,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('/^the owner adds the (\w+) "([^"]+)", ' . Owner::STATUS . '(?:, rated (\d+)(?: out of (\d+))?)?$/')]
    public function theOwnerAdds(
        string $kind,
        string $title,
        string $status,
        string $score = '',
        string $scale = '',
    ): void {
        $this->add(Owner::fields($kind, $title, $status, $score, $scale));
    }

    #[When('/^the owner adds a (\w+) without a title$/')]
    public function theOwnerAddsWithoutATitle(string $kind): void
    {
        $this->add(Owner::fields($kind, null, 'finished'));
    }

    #[When('/^the owner adds the (\w+) "([^"]+)" finished on "([^"]*)"$/')]
    public function theOwnerAddsFinishedOn(string $kind, string $title, string $date): void
    {
        $this->add(new EntryFields(kind: $kind, originalTitle: $title, status: 'finished', finishedOn: $date));
    }

    #[Then('/^it is announced and sent to search$/')]
    public function itIsAnnounced(): void
    {
        $entry = $this->lastResult->value;
        Assert::isInstanceOf($entry, Entry::class);
        Assert::same($this->entries->announced, [
            "media.entry.created $entry->id",
            "media.searchDocument.updated $entry->id",
        ]);
    }

    #[When('/^the owner plans IMDb movie "(tt\d+)"$/')]
    public function plan(string $id): void
    {
        $this->add(new EntryFields(
            kind: 'movie',
            originalTitle: 'New Moon',
            status: 'want_to',
            links: [['site' => 'imdb', 'url' => "https://www.imdb.com/title/$id/"]],
        ));
    }

    private function add(EntryFields $fields): void
    {
        $this->lastResult->value = $this->pipelines->run(AddEntry::class, new NewEntry($fields));
    }
}
