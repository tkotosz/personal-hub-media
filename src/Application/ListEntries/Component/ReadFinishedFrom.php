<?php

declare(strict_types=1);

namespace App\Application\ListEntries\Component;

use App\Application\ListEntries\Data\EntriesQuery;
use App\Application\ListEntries\Error\InvalidFilter;
use App\Domain\PartialDate;

/** The day given as `finishedFrom` read into the filter; a text that is no day is refused. */
final readonly class ReadFinishedFrom
{
    public function __invoke(EntriesQuery $query): EntriesQuery|InvalidFilter
    {
        if ($query->finishedFrom === null) {
            return $query;
        }
        $day = PartialDate::day($query->finishedFrom);
        if ($day === null) {
            return new InvalidFilter('finishedFrom', 'a day is YYYY-MM-DD');
        }

        return new EntriesQuery($query->filter->finishedFrom($day), $query->order, $query->first, $query->after);
    }
}
