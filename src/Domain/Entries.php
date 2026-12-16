<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * Where entries are kept. Every change is announced in the same transaction: the entry's event
 * (`media.entry.created`, `.updated`, `.deleted`, `.restored`) and its search document
 * (`media.searchDocument.updated` or `.deleted`). It can be down, as a database can: that throws.
 */
interface Entries
{
    /**
     * @param list<string> $sourceIds
     * @throws RuntimeException the store is down
     */
    public function add(EntryDetails $details, array $sourceIds, DateTimeImmutable $at): Entry;

    /**
     * The entry, deleted or not; null when there is none.
     *
     * @throws RuntimeException the store is down
     */
    public function get(string $id): ?Entry;

    /**
     * Replaces the details of an entry that is not deleted.
     *
     * @return Entry|null the entry as changed; null when there is no such entry (or it is deleted)
     * @throws RuntimeException the store is down
     */
    public function update(string $id, EntryDetails $details, DateTimeImmutable $at): ?Entry;

    /**
     * Moves an entry to the bin (restorable for 30 days).
     *
     * @return Entry|null the entry as deleted; null when there is no such entry not deleted
     * @throws RuntimeException the store is down
     */
    public function delete(string $id, DateTimeImmutable $at): ?Entry;

    /**
     * Brings a deleted entry back.
     *
     * @return Entry|null the entry restored; null when there is no such deleted entry
     * @throws RuntimeException the store is down
     */
    public function restore(string $id, DateTimeImmutable $at): ?Entry;

    /**
     * Which of these source ids an entry has already (deleted ones count: an import does not
     * bring back what the owner deleted).
     *
     * @param list<string> $sourceIds
     * @return list<string>
     * @throws RuntimeException the store is down
     */
    public function knownSourceIds(array $sourceIds): array;

    /**
     * The entry with this source id (`myanimelist-anime:52991`), deleted or not; null when there is none.
     *
     * @throws RuntimeException the store is down
     */
    public function withSourceId(string $sourceId): ?Entry;

    /**
     * Every entry with a source id that starts with the prefix (`imdb:`), deleted ones too: what
     * the hub has from a source it follows.
     *
     * @return list<Entry> oldest added first
     * @throws RuntimeException the store is down
     */
    public function fromSource(string $sourceIdPrefix): array;

    /**
     * Announces every entry not deleted to the search service again (`media.searchDocument.updated`
     * each), then `media.searchReindex.completed` with the reindex's id and the count.
     *
     * @return int how many it announced
     * @throws RuntimeException the store is down
     */
    public function announceAllForSearch(string $reindexId): int;
}
