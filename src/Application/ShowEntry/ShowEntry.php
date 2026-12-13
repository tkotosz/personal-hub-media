<?php

declare(strict_types=1);

namespace App\Application\ShowEntry;

use App\Application\Shared\EntryId;
use App\Application\ShowEntry\Component\FindEntry;
use App\Domain\Entry;
use App\Domain\NoSuchEntry;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: one entry by its id. */
final readonly class ShowEntry
{
    /** @return Pipeline<EntryId, Entry, NoSuchEntry|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EntryId::class, 'Show entry')
            ->pipe(FindEntry::class);
    }
}
