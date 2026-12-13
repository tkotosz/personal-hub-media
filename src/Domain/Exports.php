<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** The exports the owner uploaded (to the service's folder of files), read as entries. */
interface Exports
{
    /**
     * @return list<ImportedEntry>|NoSuchExport|UnreadableExport
     * @throws RuntimeException the files are out of reach
     */
    public function read(string $path, Source $source): array|NoSuchExport|UnreadableExport;
}
