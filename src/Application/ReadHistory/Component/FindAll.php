<?php

declare(strict_types=1);

namespace App\Application\ReadHistory\Component;

use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Application\ListEntries\ReadModel\ListedEntries;
use App\Application\ReadHistory\Data\History;

/** Every entry the filter keeps. The store can be down: that throws. */
final readonly class FindAll
{
    public function __construct(private ListedEntries $entries)
    {
    }

    public function __invoke(EntryFilter $filter): History
    {
        return new History($this->entries->all($filter));
    }
}
