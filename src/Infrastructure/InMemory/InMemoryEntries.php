<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Application\ListEntries\ReadModel\EntryOrder;
use App\Application\ListEntries\ReadModel\EntryPage;
use App\Application\ListEntries\ReadModel\Folding;
use App\Application\ListEntries\ReadModel\ListedEntries;
use App\Domain\Entries;
use App\Domain\Entry;
use App\Domain\EntryDetails;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;

/**
 * The entries in memory: for the application tests. The events a real store records are only
 * listed (`announced`: the event's type and the entry's id).
 */
final class InMemoryEntries implements Entries, ListedEntries
{
    /** @var array<string, Entry> by id, oldest first */
    private array $entries = [];

    /** @var list<string> */
    public array $announced = [];

    public function add(EntryDetails $details, array $sourceIds, DateTimeImmutable $at): Entry
    {
        $entry = new Entry(Uuid7::at($at), $details, $sourceIds, $at, $at);
        $this->entries[$entry->id] = $entry;
        $this->announced[] = "media.entry.created $entry->id";
        $this->announced[] = "media.searchDocument.updated $entry->id";

        return $entry;
    }

    public function get(string $id): ?Entry
    {
        return $this->entries[$id] ?? null;
    }

    public function update(string $id, EntryDetails $details, DateTimeImmutable $at): ?Entry
    {
        $entry = $this->entries[$id] ?? null;
        if ($entry === null || $entry->deletedAt !== null) {
            return null;
        }
        $this->entries[$id] = new Entry($entry->id, $details, $entry->sourceIds, $entry->createdAt, $at);
        $this->announced[] = "media.entry.updated $id";
        $this->announced[] = "media.searchDocument.updated $id";

        return $this->entries[$id];
    }

    public function delete(string $id, DateTimeImmutable $at): ?Entry
    {
        $entry = $this->entries[$id] ?? null;
        if ($entry === null || $entry->deletedAt !== null) {
            return null;
        }
        $this->entries[$id] = new Entry($entry->id, $entry->details, $entry->sourceIds, $entry->createdAt, $at, $at);
        $this->announced[] = "media.entry.deleted $id";
        $this->announced[] = "media.searchDocument.deleted $id";

        return $this->entries[$id];
    }

    public function restore(string $id, DateTimeImmutable $at): ?Entry
    {
        $entry = $this->entries[$id] ?? null;
        if ($entry === null || $entry->deletedAt === null) {
            return null;
        }
        $this->entries[$id] = new Entry($entry->id, $entry->details, $entry->sourceIds, $entry->createdAt, $at);
        $this->announced[] = "media.entry.restored $id";
        $this->announced[] = "media.searchDocument.updated $id";

        return $this->entries[$id];
    }

    public function knownSourceIds(array $sourceIds): array
    {
        $known = [];
        foreach ($this->entries as $entry) {
            $known = [...$known, ...array_intersect($sourceIds, $entry->sourceIds)];
        }

        return array_values(array_unique($known));
    }

    public function withSourceId(string $sourceId): ?Entry
    {
        return array_find(
            $this->entries,
            static fn (Entry $entry): bool => in_array($sourceId, $entry->sourceIds, true),
        );
    }

    public function fromSource(string $sourceIdPrefix): array
    {
        return array_values(array_filter(
            $this->entries,
            static fn (Entry $entry): bool => array_any(
                $entry->sourceIds,
                static fn (string $sourceId): bool => str_starts_with($sourceId, $sourceIdPrefix),
            ),
        ));
    }

    public function announceAllForSearch(string $reindexId): int
    {
        $count = 0;
        foreach ($this->entries as $entry) {
            if ($entry->deletedAt === null) {
                $this->announced[] = "media.searchDocument.updated $entry->id";
                ++$count;
            }
        }
        $this->announced[] = "media.searchReindex.completed $reindexId";

        return $count;
    }

    public function page(EntryFilter $filter, EntryOrder $order, int $first, ?string $afterId): EntryPage
    {
        $kept = array_values(array_filter($this->entries, $filter->keeps(...)));
        usort($kept, static fn (Entry $a, Entry $b): int => self::compare($order, $a, $b));
        $total = count($kept);
        if ($afterId !== null) {
            $ids = array_map(static fn (Entry $entry): string => $entry->id, $kept);
            $at = array_search($afterId, $ids, true);
            $kept = $at === false ? [] : array_slice($kept, $at + 1);
        }

        return new EntryPage(array_slice($kept, 0, $first), count($kept) > $first, $total);
    }

    /** Which of two entries comes first in the order (what PostgresEntries' ORDER BY does). */
    private static function compare(EntryOrder $order, Entry $a, Entry $b): int
    {
        $newestFirst = strcmp($b->id, $a->id);

        return match ($order) {
            EntryOrder::Added => $newestFirst,
            EntryOrder::Title => [Folding::fold($a->details->titles->shown()), $a->id]
                <=> [Folding::fold($b->details->titles->shown()), $b->id],
            EntryOrder::Rating => self::outOfTen($b) <=> self::outOfTen($a) ?: $newestFirst,
            EntryOrder::Finished => strcmp(self::finished($b), self::finished($a)) ?: $newestFirst,
        };
    }

    /** the rating out of 10, -1 when unrated (sorts last) */
    private static function outOfTen(Entry $entry): float
    {
        return $entry->details->rating?->outOfTen() ?? -1.0;
    }

    /** the day finished, else the day rated, else nothing (sorts last) */
    private static function finished(Entry $entry): string
    {
        return ($entry->details->finishedOn ?? $entry->details->ratedOn)?->asString() ?? '';
    }

    public function all(EntryFilter $filter): array
    {
        $kept = array_values(array_filter($this->entries, $filter->keeps(...)));
        $order = static fn (Entry $entry): array => [
            $entry->details->kind->value,
            mb_strtolower($entry->details->titles->shown()),
        ];
        usort($kept, static fn (Entry $a, Entry $b): int => $order($a) <=> $order($b));

        return $kept;
    }
}
