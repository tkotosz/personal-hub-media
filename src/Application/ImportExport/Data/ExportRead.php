<?php

declare(strict_types=1);

namespace App\Application\ImportExport\Data;

use App\Domain\ImportedEntry;
use App\Domain\Source;

/** An export's entries, read. */
final readonly class ExportRead
{
    /** @param list<ImportedEntry> $entries */
    public function __construct(public Source $source, public array $entries)
    {
    }
}
