<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ApplySteamGame\ApplySteamGame;
use App\Application\ApplySteamGame\Data\AppliedGame;
use App\Application\ApplySteamGame\Data\GameOutcome;
use App\Application\ApplySteamGame\Data\SteamGameToApply;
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
 * The steps of the ApplySteamGame use case (features/apply_steam_game.feature). A game is given as
 * a table row with Steam's values, as the sync service passes them (texts); a column left out is
 * empty.
 */
final class ApplySteamGameContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryEntries $entries,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('/^Steam had$/')]
    public function steamHad(TableNode $table): void
    {
        $this->steamHas($table);
        Assert::isInstanceOf($this->lastResult->value, AppliedGame::class);
    }

    /** Columns: app id, name, playtime minutes, last played. */
    #[When('/^Steam has$/')]
    public function steamHas(TableNode $table): void
    {
        foreach ($table->getColumnsHash() as $row) {
            $value = static fn (string $column): string => $row[$column] ?? '';
            $this->lastResult->value = $this->pipelines->run(ApplySteamGame::class, new SteamGameToApply(
                appId: $value('app id'),
                name: $value('name'),
                playtimeMinutes: $value('playtime minutes'),
                lastPlayed: $value('last played'),
            ));
        }
    }

    #[Given('/^the owner changed "([^"]+)" to ' . Owner::STATUS . '$/')]
    public function theOwnerChangedItsStatus(string $title, string $status): void
    {
        $changed = $this->pipelines->run(ChangeEntry::class, new EntryChange(
            Owner::entry($this->entries, $title)->id,
            new EntryFields(status: Owner::status($status)),
            ['status'],
        ));
        Assert::isInstanceOf($changed, Entry::class);
    }

    #[Then('/^the game was (added|updated|left as it was|left in the bin)$/')]
    public function theGameWas(string $outcome): void
    {
        $applied = $this->lastResult->value;
        Assert::isInstanceOf($applied, AppliedGame::class);
        Assert::same($applied->outcome, match ($outcome) {
            'added' => GameOutcome::Added,
            'updated' => GameOutcome::Updated,
            'left as it was' => GameOutcome::Unchanged,
            'left in the bin' => GameOutcome::InBin,
            default => throw new LogicException("No outcome \"$outcome\""),
        });
    }

    /** Rows: a field in the owner's words, and its value as the owner reads it. */
    #[Then('/^the game "([^"]+)" has$/')]
    public function theGameHas(string $title, TableNode $table): void
    {
        $entry = Owner::entry($this->entries, $title);
        foreach ($table->getRowsHash() as $field => $expected) {
            Assert::same(self::field($entry, $field), $expected, "$field of \"$title\"");
        }
    }

    #[Then('/^no change of "([^"]+)" was announced$/')]
    public function noChangeWasAnnounced(string $title): void
    {
        $id = Owner::entry($this->entries, $title)->id;
        Assert::notContains(implode("\n", $this->entries->announced), "media.entry.updated $id");
    }

    private static function field(Entry $entry, string $field): string
    {
        $details = $entry->details;

        return match ($field) {
            'kind' => $details->kind->value,
            'status' => str_replace('_', ' ', $details->status->value),
            'rating' => $details->rating === null
                ? 'none'
                : "{$details->rating->score} out of {$details->rating->scale}",
            'progress' => $details->progress ?? 'none',
            'source id' => implode(', ', $entry->sourceIds),
            'link' => implode(', ', array_map(static fn (Link $link): string => $link->url, $details->links)),
            default => throw new LogicException("No field \"$field\""),
        };
    }
}
