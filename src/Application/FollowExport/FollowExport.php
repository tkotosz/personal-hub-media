<?php

declare(strict_types=1);

namespace App\Application\FollowExport;

use App\Application\FollowExport\Component\FollowEntries;
use App\Application\ImportExport\Component\ReadExport;
use App\Application\ImportExport\Data\ExportToImport;
use App\Application\ImportExport\Data\ImportResult;
use App\Domain\NoSuchExport;
use App\Domain\UnreadableExport;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: an import that follows its source (IMDb's ratings and watchlist, exported by the
 * sync service). It reads the export as an import does, adds what the hub lacks, brings the
 * entries the hub has up to date in the fields the source owns, and counts what the source no
 * longer lists. Running it again changes nothing.
 */
final readonly class FollowExport
{
    /** @return Pipeline<ExportToImport, ImportResult, NoSuchExport|UnreadableExport|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ExportToImport::class, 'Follow export')
            ->pipe(ReadExport::class)
            ->pipe(FollowEntries::class);
    }
}
