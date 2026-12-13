<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Something the owner watched, read or played (or wants to): its details, the ids it was imported
 * from (`imdb:tt9000001`; what makes an import add nothing the second time), and when it was
 * added, last changed and, while in the bin, deleted.
 */
final readonly class Entry
{
    /**
     * @param non-empty-string $id a UUIDv7, given by the store
     * @param list<string> $sourceIds
     */
    public function __construct(
        public string $id,
        public EntryDetails $details,
        public array $sourceIds,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $deletedAt = null,
    ) {
    }
}
