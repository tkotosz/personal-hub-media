<?php

declare(strict_types=1);

namespace App\Application\DeleteEntry\Component;

use App\Application\Shared\EntryId;
use App\Domain\Entries;
use App\Domain\Entry;
use App\Domain\NoSuchEntry;
use Psr\Clock\ClockInterface;

/** The entry moved to the bin now (and announced). The store can be down: that throws. */
final readonly class BinEntry
{
    public function __construct(private Entries $entries, private ClockInterface $clock)
    {
    }

    public function __invoke(EntryId $entry): Entry|NoSuchEntry
    {
        return $this->entries->delete($entry->id, $this->clock->now()) ?? new NoSuchEntry($entry->id);
    }
}
