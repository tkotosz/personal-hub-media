<?php

declare(strict_types=1);

namespace App\Application\DeleteEntry;

use App\Application\DeleteEntry\Component\BinEntry;
use App\Application\Shared\EntryId;
use App\Domain\Entry;
use App\Domain\NoSuchEntry;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an entry deleted, restorable for 30 days (then the daily purge removes it). */
final readonly class DeleteEntry
{
    /** @return Pipeline<EntryId, Entry, NoSuchEntry|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EntryId::class, 'Delete entry')
            ->pipe(BinEntry::class);
    }
}
