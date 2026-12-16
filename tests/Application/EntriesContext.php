<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddEntry\AddEntry;
use App\Application\AddEntry\Data\NewEntry;
use App\Application\ChangeEntry\ChangeEntry;
use App\Application\ChangeEntry\Data\EntryChange;
use App\Application\DeleteEntry\DeleteEntry;
use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Application\ListEntries\ReadModel\EntryOrder;
use App\Application\Shared\EntryId;
use App\Domain\Entry;
use App\Domain\EntryFields;
use App\Domain\InvalidEntry;
use App\Domain\NoSuchEntry;
use App\Infrastructure\InMemory\InMemoryEntries;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps more than one feature uses: entries the owner has, changed or deleted before the scenario's use case, and what is kept. */
final class EntriesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryEntries $entries,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given(
        '/^the owner has the (\w+) "([^"]+)", ' . Owner::STATUS
        . '(?:, rated (\d+)(?: out of (\d+))?)?(?:, noted "([^"]*)")?$/',
    )]
    public function theOwnerHas(
        string $kind,
        string $title,
        string $status,
        string $score = '',
        string $scale = '',
        string $note = '',
    ): void {
        $entry = $this->pipelines->run(
            AddEntry::class,
            new NewEntry(Owner::fields($kind, $title, $status, $score, $scale, $note)),
        );
        Assert::isInstanceOf($entry, Entry::class);
    }

    #[Given('/^the owner deleted "([^"]+)"$/')]
    public function theOwnerDeleted(string $title): void
    {
        $deleted = $this->pipelines->run(DeleteEntry::class, new EntryId(Owner::entry($this->entries, $title)->id));
        Assert::isInstanceOf($deleted, Entry::class);
    }

    #[Given('/^the owner changed "([^"]+)" to (finished|in progress|paused|dropped|want to), rated (\d+)$/')]
    public function theOwnerChanged(string $title, string $status, string $score): void
    {
        $changed = $this->pipelines->run(ChangeEntry::class, new EntryChange(
            Owner::entry($this->entries, $title)->id,
            new EntryFields(status: Owner::status($status), ratingScore: (int) $score, ratingScale: 10),
            ['status', 'rating'],
        ));
        Assert::isInstanceOf($changed, Entry::class);
    }

    #[Then('/^the (\w+) "([^"]+)" is kept, finished (once|\d+ times)(?:, rated (\d+) out of 10)?$/')]
    public function theEntryIsKept(string $kind, string $title, string $times, string $outOfTen = ''): void
    {
        $entry = Owner::entry($this->entries, $title);
        Assert::same($entry->details->kind->value, $kind);
        Assert::same($entry->details->times, $times === 'once' ? 1 : (int) $times);
        if ($outOfTen !== '') {
            Assert::eq($entry->details->rating?->outOfTen(), (float) $outOfTen);
        }
    }

    #[Then('/^"([^"]+)" is ' . Owner::STATUS . '(?:, rated (\d+) out of 10)?(?:, noted "([^"]*)")?$/')]
    public function theEntryIs(string $title, string $status, string $outOfTen = '', string $note = ''): void
    {
        $details = Owner::entry($this->entries, $title)->details;
        Assert::same($details->status->value, Owner::status($status));
        if ($outOfTen !== '') {
            Assert::eq($details->rating?->outOfTen(), (float) $outOfTen);
        }
        if ($note !== '') {
            Assert::same($details->note, $note);
        }
    }

    #[Then('/^the change of "([^"]+)" is announced and sent to search$/')]
    public function theChangeIsAnnounced(string $title): void
    {
        $id = Owner::entry($this->entries, $title)->id;
        Assert::inArray("media.entry.updated $id", $this->entries->announced);
        Assert::inArray("media.searchDocument.updated $id", $this->entries->announced);
    }

    #[Then('/^"([^"]+)" is in the bin and not in the lists$/')]
    public function theEntryIsInTheBin(string $title): void
    {
        Assert::notNull(Owner::entry($this->entries, $title)->deletedAt);
        Assert::false(Owner::inLists($this->entries, $title));
    }

    #[Then('/^the entry is refused for "([^"]+)"$/')]
    public function theEntryIsRefusedFor(string $field): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidEntry::class);
        Assert::keyExists($this->lastResult->value->problems, $field);
    }

    #[Then('/^nothing is kept$/')]
    public function nothingIsKept(): void
    {
        Assert::same($this->entries->page(new EntryFilter(), EntryOrder::Added, 100, null)->totalCount, 0);
        Assert::same($this->entries->announced, []);
    }

    #[Then('/^there is no such entry$/')]
    public function thereIsNoSuchEntry(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NoSuchEntry::class);
    }
}
