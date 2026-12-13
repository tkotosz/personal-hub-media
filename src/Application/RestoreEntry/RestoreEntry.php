<?php

declare(strict_types=1);

namespace App\Application\RestoreEntry;

use App\Application\RestoreEntry\Component\TakeBack;
use App\Application\Shared\EntryId;
use App\Domain\Entry;
use App\Domain\NoSuchEntry;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a deleted entry brought back (within the 30 days). */
final readonly class RestoreEntry
{
    /** @return Pipeline<EntryId, Entry, NoSuchEntry|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EntryId::class, 'Restore entry')
            ->pipe(TakeBack::class);
    }
}
