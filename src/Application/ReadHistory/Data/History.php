<?php

declare(strict_types=1);

namespace App\Application\ReadHistory\Data;

use App\Domain\Entry;

/** The owner's history: every entry a filter keeps, by kind, then by title. */
final readonly class History
{
    /** @param list<Entry> $entries */
    public function __construct(public array $entries)
    {
    }
}
