<?php

declare(strict_types=1);

namespace App\Application\ListEntries\Component;

use App\Application\ListEntries\Data\EntriesQuery;
use App\Application\ListEntries\ReadModel\EntryPage;
use App\Application\ListEntries\ReadModel\ListedEntries;

/** The page asked for. The store can be down: that throws. */
final readonly class FindPage
{
    public function __construct(private ListedEntries $entries)
    {
    }

    public function __invoke(EntriesQuery $query): EntryPage
    {
        return $this->entries->page($query->filter, $query->order, $query->first, $query->after);
    }
}
