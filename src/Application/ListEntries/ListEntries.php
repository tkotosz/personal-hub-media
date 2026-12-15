<?php

declare(strict_types=1);

namespace App\Application\ListEntries;

use App\Application\ListEntries\Component\FindPage;
use App\Application\ListEntries\Component\ReadFinishedFrom;
use App\Application\ListEntries\Data\EntriesQuery;
use App\Application\ListEntries\Error\InvalidFilter;
use App\Application\ListEntries\ReadModel\EntryPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a page of entries, through its read model. */
final readonly class ListEntries
{
    /** @return Pipeline<EntriesQuery, EntryPage, InvalidFilter|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EntriesQuery::class, 'List entries')
            ->pipe(ReadFinishedFrom::class)
            ->pipe(FindPage::class);
    }
}
