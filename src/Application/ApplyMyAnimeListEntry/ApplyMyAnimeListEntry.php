<?php

declare(strict_types=1);

namespace App\Application\ApplyMyAnimeListEntry;

use App\Application\ApplyMyAnimeListEntry\Component\CheckListEntry;
use App\Application\ApplyMyAnimeListEntry\Component\FollowListEntry;
use App\Application\ApplyMyAnimeListEntry\Data\AppliedEntry;
use App\Application\ApplyMyAnimeListEntry\Data\ListEntryToApply;
use App\Domain\InvalidEntry;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: one entry of the owner's MyAnimeList list (changed there, read by the sync
 * service) applied to the hub, which follows MyAnimeList. An entry the hub lacks is added; one it
 * has gets what MyAnimeList owns when it differs; one in the bin is left there. Applying the same
 * entry again changes nothing.
 */
final readonly class ApplyMyAnimeListEntry
{
    /** @return Pipeline<ListEntryToApply, AppliedEntry, InvalidEntry|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ListEntryToApply::class, 'Apply MyAnimeList entry')
            ->pipe(CheckListEntry::class)
            ->pipe(FollowListEntry::class);
    }
}
