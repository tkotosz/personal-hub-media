<?php

declare(strict_types=1);

namespace App\Application\ListEntries\ReadModel;

use App\Domain\Entry;

/** A page of entries, in the order asked: the entries, whether more follow, how many match in all. */
final readonly class EntryPage
{
    /** @param list<Entry> $entries */
    public function __construct(public array $entries, public bool $hasNextPage, public int $totalCount)
    {
    }
}
