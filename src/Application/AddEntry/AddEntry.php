<?php

declare(strict_types=1);

namespace App\Application\AddEntry;

use App\Application\AddEntry\Component\CheckNewEntry;
use App\Application\AddEntry\Component\SaveNewEntry;
use App\Application\AddEntry\Data\NewEntry;
use App\Domain\Entry;
use App\Domain\InvalidEntry;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an entry the owner (or Claude) adds by hand, checked, kept and announced. */
final readonly class AddEntry
{
    /** @return Pipeline<NewEntry, Entry, InvalidEntry|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewEntry::class, 'Add entry')
            ->pipe(CheckNewEntry::class)
            ->pipe(SaveNewEntry::class);
    }
}
