<?php

declare(strict_types=1);

namespace App\Application\ReindexSearch;

use App\Application\ReindexSearch\Component\AnnounceAll;
use App\Application\ReindexSearch\Data\Reindexed;
use App\Application\ReindexSearch\Data\ReindexRequested;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind `search.reindex.requested`: the entries sent to the search service again. */
final readonly class ReindexSearch
{
    /** @return Pipeline<ReindexRequested, Reindexed, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReindexRequested::class, 'Reindex search')
            ->pipe(AnnounceAll::class);
    }
}
