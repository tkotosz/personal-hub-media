<?php

declare(strict_types=1);

namespace App\Application\ShowEntry\Component;

use App\Application\Shared\EntryId;
use App\Domain\Entries;
use App\Domain\Entry;
use App\Domain\NoSuchEntry;

/** The entry, deleted or not. The store can be down: that throws. */
final readonly class FindEntry
{
    public function __construct(private Entries $entries)
    {
    }

    public function __invoke(EntryId $entry): Entry|NoSuchEntry
    {
        return $this->entries->get($entry->id) ?? new NoSuchEntry($entry->id);
    }
}
