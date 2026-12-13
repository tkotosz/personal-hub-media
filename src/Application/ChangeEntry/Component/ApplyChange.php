<?php

declare(strict_types=1);

namespace App\Application\ChangeEntry\Component;

use App\Application\ChangeEntry\Data\ChangedDetails;
use App\Application\ChangeEntry\Data\EntryChange;
use App\Domain\Entries;
use App\Domain\EntryDetails;
use App\Domain\InvalidEntry;
use App\Domain\NoSuchEntry;

/**
 * The entry's details with the change applied, checked as a whole. An entry that is not there
 * (or is in the bin) is no entry to change. The store can be down: that throws.
 */
final readonly class ApplyChange
{
    public function __construct(private Entries $entries)
    {
    }

    public function __invoke(EntryChange $change): ChangedDetails|NoSuchEntry|InvalidEntry
    {
        $entry = $this->entries->get($change->id);
        if ($entry === null || $entry->deletedAt !== null) {
            return new NoSuchEntry($change->id);
        }
        $details = EntryDetails::from($entry->details->fields()->overlay($change->changes, $change->given));

        return $details instanceof EntryDetails ? new ChangedDetails($entry->id, $details) : $details;
    }
}
