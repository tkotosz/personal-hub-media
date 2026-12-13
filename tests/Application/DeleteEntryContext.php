<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\DeleteEntry\DeleteEntry;
use App\Application\RestoreEntry\RestoreEntry;
use App\Application\Shared\EntryId;
use App\Domain\Entry;
use App\Infrastructure\InMemory\InMemoryEntries;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the DeleteEntry and RestoreEntry use cases (features/delete_entry.feature). */
final class DeleteEntryContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryEntries $entries,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('/^the owner deletes "([^"]+)"$/')]
    public function theOwnerDeletes(string $title): void
    {
        $this->lastResult->value = $this->pipelines->run(
            DeleteEntry::class,
            new EntryId(Owner::entry($this->entries, $title)->id),
        );
    }

    #[When('/^the owner restores "([^"]+)"$/')]
    public function theOwnerRestores(string $title): void
    {
        $this->lastResult->value = $this->pipelines->run(
            RestoreEntry::class,
            new EntryId(Owner::entry($this->entries, $title)->id),
        );
    }

    #[Then('/^"([^"]+)" is in the lists, (finished|in progress|paused|dropped|want to)$/')]
    public function theEntryIsInTheLists(string $title, string $status): void
    {
        Assert::true(Owner::inLists($this->entries, $title));
        Assert::same(Owner::entry($this->entries, $title)->details->status->value, Owner::status($status));
    }

    #[Then('/^the (deletion|restore) is announced and sent to search$/')]
    public function theChangeIsAnnounced(string $what): void
    {
        $entry = $this->lastResult->value;
        Assert::isInstanceOf($entry, Entry::class);
        Assert::same(array_slice($this->entries->announced, -2), $what === 'deletion'
            ? ["media.entry.deleted $entry->id", "media.searchDocument.deleted $entry->id"]
            : ["media.entry.restored $entry->id", "media.searchDocument.updated $entry->id"]);
    }
}
