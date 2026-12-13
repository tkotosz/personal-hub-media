<?php

declare(strict_types=1);

namespace App\Application\ReadHistory;

use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Application\ReadHistory\Component\FindAll;
use App\Application\ReadHistory\Data\History;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the whole history a filter keeps, unpaged (what Claude recommends from). */
final readonly class ReadHistory
{
    /** @return Pipeline<EntryFilter, History, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EntryFilter::class, 'Read history')
            ->pipe(FindAll::class);
    }
}
