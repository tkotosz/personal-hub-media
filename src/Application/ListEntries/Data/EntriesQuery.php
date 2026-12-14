<?php

declare(strict_types=1);

namespace App\Application\ListEntries\Data;

use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Application\ListEntries\ReadModel\EntryOrder;

/** The query: a page of the entries the filter keeps, in the order asked, `first` of them after the cursor's entry. */
final readonly class EntriesQuery
{
    /** @param int<1, 500> $first */
    public function __construct(
        public EntryFilter $filter,
        public EntryOrder $order,
        public int $first,
        public ?string $after = null,
    ) {
    }
}
