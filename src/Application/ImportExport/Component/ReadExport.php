<?php

declare(strict_types=1);

namespace App\Application\ImportExport\Component;

use App\Application\ImportExport\Data\ExportRead;
use App\Application\ImportExport\Data\ExportToImport;
use App\Domain\Exports;
use App\Domain\NoSuchExport;
use App\Domain\UnreadableExport;

/** The export read as entries, or why it can't be. The files can be out of reach: that throws. */
final readonly class ReadExport
{
    public function __construct(private Exports $exports)
    {
    }

    public function __invoke(ExportToImport $export): ExportRead|NoSuchExport|UnreadableExport
    {
        $entries = $this->exports->read($export->path, $export->source);

        return is_array($entries) ? new ExportRead($export->source, $entries) : $entries;
    }
}
