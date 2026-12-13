<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Exports;
use App\Domain\ImportedEntry;
use App\Domain\NoSuchExport;
use App\Domain\Source;
use App\Domain\UnreadableExport;

/** Exports in memory: for the application tests, the entries (or the problem) each path reads as. */
final class InMemoryExports implements Exports
{
    /** @var array<string, list<ImportedEntry>|string> by path: the entries, or why the file is unreadable */
    public array $files = [];

    public function read(string $path, Source $source): array|NoSuchExport|UnreadableExport
    {
        $file = $this->files[$path] ?? null;

        return match (true) {
            $file === null => new NoSuchExport($path),
            is_string($file) => new UnreadableExport($path, $file),
            default => $file,
        };
    }
}
