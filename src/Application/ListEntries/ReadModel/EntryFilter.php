<?php

declare(strict_types=1);

namespace App\Application\ListEntries\ReadModel;

use App\Domain\Entry;
use App\Domain\Kind;
use App\Domain\PartialDate;
use App\Domain\Status;

/**
 * Which entries a list shows: of these kinds and statuses (any when empty), rated at least
 * `minOutOfTen` (then only rated ones), with every word of `text` in their titles or creators
 * (case and accents ignored, `Folding`), finished on or after `finishedFrom` (then only ones with
 * a finish date; a year or a month finished counts from its first day), and deleted ones only
 * when asked.
 */
final readonly class EntryFilter
{
    /**
     * @param list<Kind> $kinds
     * @param list<Status> $statuses
     */
    public function __construct(
        public array $kinds = [],
        public array $statuses = [],
        public ?float $minOutOfTen = null,
        public bool $deleted = false,
        public ?string $text = null,
        public ?PartialDate $finishedFrom = null,
    ) {
    }

    /** @return list<string> the words of `text`, folded (none when there is no text) */
    public function words(): array
    {
        return $this->text === null
            ? []
            : array_values(array_filter(
                explode(' ', Folding::fold($this->text)),
                static fn (string $word): bool => $word !== '',
            ));
    }

    /** Whether the entry is one the filter keeps (what the stores' queries do, for the in-memory one). */
    public function keeps(Entry $entry): bool
    {
        $details = $entry->details;

        return ($this->kinds === [] || in_array($details->kind, $this->kinds, true))
            && ($this->statuses === [] || in_array($details->status, $this->statuses, true))
            && ($this->minOutOfTen === null
                || ($details->rating !== null && $details->rating->outOfTen() >= $this->minOutOfTen))
            && ($entry->deletedAt !== null) === $this->deleted
            && $this->hasEveryWord($entry)
            && $this->isFinishedFrom($entry);
    }

    /** the same filter, keeping only the entries finished on or after the day given */
    public function finishedFrom(PartialDate $day): self
    {
        return new self($this->kinds, $this->statuses, $this->minOutOfTen, $this->deleted, $this->text, $day);
    }

    private function isFinishedFrom(Entry $entry): bool
    {
        $finishedOn = $entry->details->finishedOn;

        return $this->finishedFrom === null
            || ($finishedOn !== null && strcmp($finishedOn->firstDay(), $this->finishedFrom->firstDay()) >= 0);
    }

    private function hasEveryWord(Entry $entry): bool
    {
        $text = Folding::fold(implode(' ', [...$entry->details->titles->all(), ...$entry->details->creators]));
        foreach ($this->words() as $word) {
            if (!str_contains($text, $word)) {
                return false;
            }
        }

        return true;
    }
}
