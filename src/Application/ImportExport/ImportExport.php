<?php

declare(strict_types=1);

namespace App\Application\ImportExport;

use App\Application\ImportExport\Component\AddNewEntries;
use App\Application\ImportExport\Component\ReadExport;
use App\Application\ImportExport\Data\ExportToImport;
use App\Application\ImportExport\Data\ImportResult;
use App\Domain\NoSuchExport;
use App\Domain\UnreadableExport;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: an export the owner uploaded (MyAnimeList, Goodreads, IMDb, Steam) read, and the
 * entries the service lacks added. Running it again adds nothing.
 */
final readonly class ImportExport
{
    /** @return Pipeline<ExportToImport, ImportResult, NoSuchExport|UnreadableExport|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ExportToImport::class, 'Import export')
            ->pipe(ReadExport::class)
            ->pipe(AddNewEntries::class);
    }
}
