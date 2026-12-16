<?php

declare(strict_types=1);

namespace App\Application\ApplySteamGame\Data;

use App\Domain\Entry;

/** What applying a Steam game did, and the hub's entry after it (in the bin, for `InBin`). */
final readonly class AppliedGame
{
    public function __construct(public GameOutcome $outcome, public Entry $entry)
    {
    }
}
