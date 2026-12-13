<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Domain\Entry;
use App\Domain\EntryFields;
use App\Infrastructure\InMemory\InMemoryEntries;
use LogicException;

/**
 * What several contexts share: the owner's words made into the service's (a status `in progress`
 * is `in_progress`), and an entry found by its title, in the lists or in the bin.
 */
final readonly class Owner
{
    /** a status in the steps' words, as a pattern's group */
    public const string STATUS = '(finished|in progress|paused|dropped|want to)';

    public static function status(string $words): string
    {
        return str_replace(' ', '_', $words);
    }

    /** the fields of an entry as the steps describe it: kind, original title, status, rating and note */
    public static function fields(
        string $kind,
        ?string $title,
        string $status,
        string $score = '',
        string $scale = '',
        string $note = '',
    ): EntryFields {
        return new EntryFields(
            kind: $kind,
            originalTitle: $title,
            status: self::status($status),
            ratingScore: $score === '' ? null : (int) $score,
            ratingScale: $scale === '' ? null : (int) $scale,
            note: $note === '' ? null : $note,
        );
    }

    public static function entry(InMemoryEntries $entries, string $title): Entry
    {
        foreach ([new EntryFilter(), new EntryFilter(deleted: true)] as $filter) {
            foreach ($entries->all($filter) as $entry) {
                if ($entry->details->titles->shown() === $title) {
                    return $entry;
                }
            }
        }
        throw new LogicException("No entry \"$title\"");
    }

    public static function inLists(InMemoryEntries $entries, string $title): bool
    {
        foreach ($entries->all(new EntryFilter()) as $entry) {
            if ($entry->details->titles->shown() === $title) {
                return true;
            }
        }

        return false;
    }
}
