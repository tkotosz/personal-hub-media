<?php

declare(strict_types=1);

namespace App\Application\ListEntries\ReadModel;

use App\Domain\Entry;
use App\Domain\Kind;
use App\Domain\Status;

/**
 * Which entries a list shows: of these kinds and statuses (any when empty), rated at least
 * `minOutOfTen` (then only rated ones), and deleted ones only when asked.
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
    ) {
    }

    /** Whether the entry is one the filter keeps (what the stores' queries do, for the in-memory one). */
    public function keeps(Entry $entry): bool
    {
        $details = $entry->details;

        return ($this->kinds === [] || in_array($details->kind, $this->kinds, true))
            && ($this->statuses === [] || in_array($details->status, $this->statuses, true))
            && ($this->minOutOfTen === null
                || ($details->rating !== null && $details->rating->outOfTen() >= $this->minOutOfTen))
            && ($entry->deletedAt !== null) === $this->deleted;
    }
}
