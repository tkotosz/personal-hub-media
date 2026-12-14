<?php

declare(strict_types=1);

namespace App\Application\ListEntries\ReadModel;

use App\Domain\Entry;
use RuntimeException;

/** The entries as lists read them. It can be down: that throws. */
interface ListedEntries
{
    /**
     * Up to `$first` entries the filter keeps, in the order given, after the entry with the id
     * given (from the start when null).
     *
     * @param int<1, 500> $first
     * @throws RuntimeException the store is down
     */
    public function page(EntryFilter $filter, EntryOrder $order, int $first, ?string $afterId): EntryPage;

    /**
     * Every entry the filter keeps, by kind, then by the title shown.
     *
     * @return list<Entry>
     * @throws RuntimeException the store is down
     */
    public function all(EntryFilter $filter): array;
}
