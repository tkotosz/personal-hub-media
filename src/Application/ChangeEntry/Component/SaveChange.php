<?php

declare(strict_types=1);

namespace App\Application\ChangeEntry\Component;

use App\Application\ChangeEntry\Data\ChangedDetails;
use App\Domain\Entries;
use App\Domain\Entry;
use App\Domain\NoSuchEntry;
use Psr\Clock\ClockInterface;

/** The changed details kept (and announced). The store can be down: that throws. */
final readonly class SaveChange
{
    public function __construct(private Entries $entries, private ClockInterface $clock)
    {
    }

    public function __invoke(ChangedDetails $changed): Entry|NoSuchEntry
    {
        return $this->entries->update($changed->id, $changed->details, $this->clock->now())
            ?? new NoSuchEntry($changed->id);
    }
}
