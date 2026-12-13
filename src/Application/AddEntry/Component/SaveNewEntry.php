<?php

declare(strict_types=1);

namespace App\Application\AddEntry\Component;

use App\Domain\Entries;
use App\Domain\Entry;
use App\Domain\EntryDetails;
use Psr\Clock\ClockInterface;

/** The entry kept (and announced), added now, with no source ids. The store can be down: that throws. */
final readonly class SaveNewEntry
{
    public function __construct(private Entries $entries, private ClockInterface $clock)
    {
    }

    public function __invoke(EntryDetails $details): Entry
    {
        return $this->entries->add($details, [], $this->clock->now());
    }
}
