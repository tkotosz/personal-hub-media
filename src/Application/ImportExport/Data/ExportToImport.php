<?php

declare(strict_types=1);

namespace App\Application\ImportExport\Data;

use App\Domain\Source;

/** The command: the uploaded export to import (its path in files, `media/imports/…`) and where it comes from. */
final readonly class ExportToImport
{
    public function __construct(public string $path, public Source $source)
    {
    }
}
