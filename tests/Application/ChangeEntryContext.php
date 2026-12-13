<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeEntry\ChangeEntry;
use App\Application\ChangeEntry\Data\EntryChange;
use App\Domain\Entry;
use App\Domain\EntryFields;
use App\Infrastructure\InMemory\InMemoryEntries;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ChangeEntry use case (features/change_entry.feature). */
final class ChangeEntryContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryEntries $entries,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('/^the owner changes "([^"]+)" to (finished|in progress|paused|dropped|want to), rated (\d+)$/')]
    public function theOwnerChanges(string $title, string $status, string $score): void
    {
        $this->change(
            Owner::entry($this->entries, $title)->id,
            new EntryFields(status: Owner::status($status), ratingScore: (int) $score, ratingScale: 10),
            ['status', 'rating'],
        );
    }

    #[When('/^the owner clears the note of "([^"]+)"$/')]
    public function theOwnerClearsTheNote(string $title): void
    {
        $this->change(Owner::entry($this->entries, $title)->id, new EntryFields(), ['note']);
    }

    #[When('/^the owner clears the original title of "([^"]+)"$/')]
    public function theOwnerClearsTheOriginalTitle(string $title): void
    {
        $this->change(Owner::entry($this->entries, $title)->id, new EntryFields(), ['originalTitle']);
    }

    #[When('/^the owner changes an entry that is not there$/')]
    public function theOwnerChangesAnEntryThatIsNotThere(): void
    {
        $this->change('01a27107-0000-7000-8000-000000000000', new EntryFields(status: 'finished'), ['status']);
    }

    #[Then('/^"([^"]+)" has no note$/')]
    public function theEntryHasNoNote(string $title): void
    {
        Assert::null(Owner::entry($this->entries, $title)->details->note);
    }

    #[Then('/^the change is announced and sent to search$/')]
    public function theChangeIsAnnounced(): void
    {
        $entry = $this->lastResult->value;
        Assert::isInstanceOf($entry, Entry::class);
        Assert::same(array_slice($this->entries->announced, -2), [
            "media.entry.updated $entry->id",
            "media.searchDocument.updated $entry->id",
        ]);
    }

    /** @param list<string> $given */
    private function change(string $id, EntryFields $changes, array $given): void
    {
        $this->lastResult->value = $this->pipelines->run(ChangeEntry::class, new EntryChange($id, $changes, $given));
    }
}
