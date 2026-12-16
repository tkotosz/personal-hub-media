<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ApplyMyAnimeListEntry\ApplyMyAnimeListEntry;
use App\Application\ApplyMyAnimeListEntry\Data\AppliedEntry;
use App\Application\ApplyMyAnimeListEntry\Data\ListEntryToApply;
use App\Application\ApplyMyAnimeListEntry\Data\Outcome;
use App\Application\ChangeEntry\ChangeEntry;
use App\Application\ChangeEntry\Data\EntryChange;
use App\Domain\Entry;
use App\Domain\EntryFields;
use App\Domain\Link;
use App\Infrastructure\InMemory\InMemoryEntries;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * The steps of the ApplyMyAnimeListEntry use case (features/apply_myanimelist_entry.feature). A
 * list entry is given as a table row with MyAnimeList's values, as the sync service passes them
 * (texts); a column left out is empty.
 */
final class ApplyMyAnimeListEntryContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryEntries $entries,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('/^MyAnimeList listed$/')]
    public function myAnimeListListed(TableNode $table): void
    {
        $this->myAnimeListLists($table);
        Assert::isInstanceOf($this->lastResult->value, AppliedEntry::class);
    }

    /** Columns: kind, id, title, english title, media type, status, score, progress, total, start date, finish date, times again. */
    #[When('/^MyAnimeList lists$/')]
    public function myAnimeListLists(TableNode $table): void
    {
        foreach ($table->getColumnsHash() as $row) {
            $value = static fn (string $column): string => $row[$column] ?? '';
            $this->lastResult->value = $this->pipelines->run(ApplyMyAnimeListEntry::class, new ListEntryToApply(
                kind: $value('kind'),
                malId: $value('id'),
                title: $value('title'),
                englishTitle: $value('english title'),
                mediaType: $value('media type'),
                status: $value('status'),
                score: $value('score'),
                progress: $value('progress'),
                total: $value('total'),
                startDate: $value('start date'),
                finishDate: $value('finish date'),
                timesAgain: $value('times again'),
            ));
        }
    }

    #[Given(
        '/^the owner changed the note of "([^"]+)" to "([^"]*)", its format to "([^"]*)" '
        . 'and its English title to "([^"]*)"$/',
    )]
    public function theOwnerChangedTheirFields(string $title, string $note, string $format, string $english): void
    {
        $changed = $this->pipelines->run(ChangeEntry::class, new EntryChange(
            Owner::entry($this->entries, $title)->id,
            new EntryFields(englishTitle: $english, format: $format, note: $note),
            ['englishTitle', 'format', 'note'],
        ));
        Assert::isInstanceOf($changed, Entry::class);
    }

    #[Then('/^the entry was (added|updated|left as it was|left in the bin)$/')]
    public function theEntryWas(string $outcome): void
    {
        $applied = $this->lastResult->value;
        Assert::isInstanceOf($applied, AppliedEntry::class);
        Assert::same($applied->outcome, match ($outcome) {
            'added' => Outcome::Added,
            'updated' => Outcome::Updated,
            'left as it was' => Outcome::Unchanged,
            'left in the bin' => Outcome::InBin,
            default => throw new LogicException("No outcome \"$outcome\""),
        });
    }

    /** Rows: a field in the owner's words, and its value as the owner reads it. */
    #[Then('/^the entry "([^"]+)" has$/')]
    public function theEntryHas(string $title, TableNode $table): void
    {
        $entry = Owner::entry($this->entries, $title);
        foreach ($table->getRowsHash() as $field => $expected) {
            Assert::same(self::field($entry, $field), $expected, "$field of \"$title\"");
        }
    }

    #[Then('/^no change was announced$/')]
    public function noChangeWasAnnounced(): void
    {
        $applied = $this->lastResult->value;
        Assert::isInstanceOf($applied, AppliedEntry::class);
        $id = $applied->entry->id;
        Assert::same(
            $this->entries->announced,
            ["media.entry.created $id", "media.searchDocument.updated $id"],
            'only the entry added',
        );
    }

    private static function field(Entry $entry, string $field): string
    {
        $details = $entry->details;

        return match ($field) {
            'kind' => $details->kind->value,
            'original title' => $details->titles->original ?? 'none',
            'English title' => $details->titles->english ?? 'none',
            'format' => $details->format ?? 'none',
            'note' => $details->note ?? 'none',
            'status' => str_replace('_', ' ', $details->status->value),
            'rating' => $details->rating === null
                ? 'none'
                : "{$details->rating->score} out of {$details->rating->scale}",
            'progress' => $details->progress ?? 'none',
            'started' => $details->startedOn?->asString() ?? 'none',
            'finished' => $details->finishedOn?->asString() ?? 'none',
            'times finished' => (string) $details->times,
            'source id' => implode(', ', $entry->sourceIds),
            'link' => implode(', ', array_map(static fn (Link $link): string => $link->url, $details->links)),
            default => throw new LogicException("No field \"$field\""),
        };
    }
}
