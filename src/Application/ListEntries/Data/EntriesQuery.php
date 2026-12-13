<?php

declare(strict_types=1);

namespace App\Application\ListEntries\Data;

use App\Application\ListEntries\ReadModel\EntryFilter;

/** The query: a page of the entries the filter keeps, `first` of them after the cursor's entry. */
final readonly class EntriesQuery
{
    /** @param int<1, 500> $first */
    public function __construct(public EntryFilter $filter, public int $first, public ?string $after = null)
    {
    }
}
