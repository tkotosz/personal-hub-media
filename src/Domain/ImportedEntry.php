<?php

declare(strict_types=1);

namespace App\Domain;

/** One entry read from an export: the ids it has there (`imdb:tt9000001`) and its fields, not checked yet. */
final readonly class ImportedEntry
{
    /** @param non-empty-list<string> $sourceIds */
    public function __construct(
        public array $sourceIds,
        public EntryFields $fields,
        public bool $knownShelf = true,
    ) {
    }
}
