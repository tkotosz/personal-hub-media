<?php

declare(strict_types=1);

namespace App\Application\RestoreEntry\Component;

use App\Application\Shared\EntryId;
use App\Domain\Entries;
use App\Domain\Entry;
use App\Domain\NoSuchEntry;
use Psr\Clock\ClockInterface;

/** The deleted entry taken out of the bin (and announced). The store can be down: that throws. */
final readonly class TakeBack
{
    public function __construct(private Entries $entries, private ClockInterface $clock)
    {
    }

    public function __invoke(EntryId $entry): Entry|NoSuchEntry
    {
        return $this->entries->restore($entry->id, $this->clock->now()) ?? new NoSuchEntry($entry->id);
    }
}
