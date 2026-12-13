<?php

declare(strict_types=1);

namespace App\Application\ReindexSearch\Component;

use App\Application\ReindexSearch\Data\Reindexed;
use App\Application\ReindexSearch\Data\ReindexRequested;
use App\Domain\Entries;

/**
 * Every entry announced to the search service again, when the request names this service (or
 * every service), then the reindex answered as completed. The store can be down: that throws.
 */
final readonly class AnnounceAll
{
    public const string SERVICE = 'media';

    public function __construct(private Entries $entries)
    {
    }

    public function __invoke(ReindexRequested $request): Reindexed
    {
        if ($request->services !== null && !in_array(self::SERVICE, $request->services, true)) {
            return new Reindexed(null);
        }

        return new Reindexed($this->entries->announceAllForSearch($request->reindexId));
    }
}
