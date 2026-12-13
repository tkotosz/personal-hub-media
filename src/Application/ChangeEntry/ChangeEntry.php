<?php

declare(strict_types=1);

namespace App\Application\ChangeEntry;

use App\Application\ChangeEntry\Component\ApplyChange;
use App\Application\ChangeEntry\Component\SaveChange;
use App\Application\ChangeEntry\Data\EntryChange;
use App\Domain\Entry;
use App\Domain\InvalidEntry;
use App\Domain\NoSuchEntry;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: some fields of an entry changed (a status, a rating, a title added), checked, kept, announced. */
final readonly class ChangeEntry
{
    /** @return Pipeline<EntryChange, Entry, NoSuchEntry|InvalidEntry|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EntryChange::class, 'Change entry')
            ->pipe(ApplyChange::class)
            ->pipe(SaveChange::class);
    }
}
