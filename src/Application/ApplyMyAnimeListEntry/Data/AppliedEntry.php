<?php

declare(strict_types=1);

namespace App\Application\ApplyMyAnimeListEntry\Data;

use App\Domain\Entry;

/** What applying a MyAnimeList entry did, and the hub's entry after it (in the bin, for `InBin`). */
final readonly class AppliedEntry
{
    public function __construct(public Outcome $outcome, public Entry $entry)
    {
    }
}
