<?php

declare(strict_types=1);

namespace App\Application\FollowExport\Component;

use App\Application\ImportExport\Data\ExportRead;
use App\Application\ImportExport\Data\ImportResult;
use App\Domain\Entries;
use App\Domain\Entry;
use App\Domain\EntryDetails;
use App\Domain\Source;
use Psr\Clock\ClockInterface;

/**
 * The export's entries followed, one by one (by their source ids):
 * - one the hub lacks is checked and added, as an import adds it;
 * - one the hub has is changed in the fields its source owns (`Source::follow()`), when they
 *   differ, through the store, so the change is announced as the owner's are; otherwise it is
 *   left as it is;
 * - one in the bin is never touched, nor brought back.
 * Then the entries the hub has from the source (not deleted) that the export no longer lists are
 * counted (`Source::lists()`): nothing is deleted or cleared. An entry whose fields are not an
 * entry's is left out and its problem noted. The store can be down: that throws (what changed
 * before stays: following the export again does the rest).
 */
final readonly class FollowEntries
{
    private const int PROBLEMS = 20;

    public function __construct(private Entries $entries, private ClockInterface $clock)
    {
    }

    public function __invoke(ExportRead $export): ImportResult
    {
        $source = $export->source;
        $at = $this->clock->now();
        /** @var array<string, Entry> $known the entries the hub has from the source, by each of their source ids */
        $known = [];
        foreach ($this->entries->fromSource($source->sourceIdPrefix()) as $entry) {
            foreach ($entry->sourceIds as $sourceId) {
                $known[$sourceId] = $entry;
            }
        }
        /** @var array<string, true> $listed the source ids the export lists */
        $listed = [];
        $added = 0;
        $updated = 0;
        $alreadyThere = 0;
        $skipped = 0;
        $problems = [];
        foreach ($export->entries as $imported) {
            $entry = null;
            foreach ($imported->sourceIds as $sourceId) {
                $listed[$sourceId] = true;
                $entry ??= $known[$sourceId] ?? null;
            }
            if ($entry !== null && $entry->deletedAt !== null) {
                ++$alreadyThere; // in the bin: never touched
                continue;
            }
            if (
                $source === Source::Goodreads && $entry !== null && count($problems) < self::PROBLEMS
                && $entry->details->finishedOn !== null && $imported->fields->finishedOn !== null
                && $entry->details->finishedOn->asString() !== $imported->fields->finishedOn
            ) {
                $problems[] = $imported->sourceIds[0] . ': kept a different finish date';
            }
            $fields = $entry === null
                ? $imported->fields
                : $source->follow($entry->details->fields(), $imported->fields, $imported->knownShelf);
            if ($fields === null) {
                ++$alreadyThere; // nothing the source owns differs
                continue;
            }
            $details = EntryDetails::from($fields);
            if (!$details instanceof EntryDetails) {
                ++$skipped;
                if (count($problems) < self::PROBLEMS) {
                    $problems[] = $imported->sourceIds[0] . ': ' . $details->asText();
                }
                continue;
            }
            if ($entry === null) {
                $entry = $this->entries->add($details, $imported->sourceIds, $at);
                ++$added;
            } else {
                $entry = $this->entries->update($entry->id, $details, $at) ?? $entry;
                ++$updated;
            }
            foreach ($entry->sourceIds as $sourceId) {
                $known[$sourceId] = $entry;
            }
        }

        if ($source === Source::Goodreads) {
            foreach ($known as $id => $entry) {
                if (count($problems) >= self::PROBLEMS) {
                    break;
                }
                if (
                    $entry->deletedAt === null && str_starts_with($id, $source->sourceIdPrefix())
                    && !array_any($entry->sourceIds, static fn (string $key): bool => isset($listed[$key]))
                ) {
                    $problems[] = $id . ': missing from library, check for a different edition';
                }
            }
        }

        return new ImportResult(
            $source,
            count($export->entries),
            $added,
            $updated,
            $alreadyThere,
            $skipped,
            self::gone($source, $known, $listed),
            $problems,
        );
    }

    /**
     * How many entries the hub has from the source, not deleted, that the export does not list
     * though the source would (none of their source ids is in it).
     *
     * @param array<string, Entry> $known
     * @param array<string, true> $listed
     */
    private static function gone(Source $source, array $known, array $listed): int
    {
        $gone = [];
        foreach ($known as $entry) {
            $inExport = array_any($entry->sourceIds, static fn (string $sourceId): bool => isset($listed[$sourceId]));
            if ($entry->deletedAt === null && !$inExport && $source->lists($entry->details)) {
                $gone[$entry->id] = true;
            }
        }

        return count($gone);
    }
}
