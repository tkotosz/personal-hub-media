<?php

declare(strict_types=1);

namespace App\Infrastructure\Imports;

use App\Domain\ImportedEntry;

/**
 * IMDb's watchlist export (the watchlist's Export, or the sync service's: a CSV with `Position`,
 * `Const`, `Created`, `Modified`, `Description`, `Title`, …, `Your Rating`, `Date Rated`): one title
 * the owner wants to watch a row, read as `ImdbTitle` reads it, `want_to`, never finished. Its id
 * is the one the ratings give the title, so a title rated later is the same entry. A rating on a
 * watchlist row is left to the ratings export, which owns it.
 */
final readonly class ImdbWatchlistExport
{
    private const array REQUIRED = ['Position', 'Const', 'Title', 'Title Type'];

    /** @return list<ImportedEntry>|string the entries, or why the bytes are no IMDb watchlist export */
    public static function entries(string $bytes): array|string
    {
        $rows = Csv::rows($bytes, self::REQUIRED);
        if ($rows === null) {
            return 'not an IMDb watchlist export (no ' . implode(', ', self::REQUIRED) . ' columns)';
        }
        $entries = [];
        foreach ($rows as $row) {
            $id = ImdbTitle::id($row);
            if ($id === null) {
                continue;
            }
            $entries[] = new ImportedEntry(["imdb:$id"], ImdbTitle::fields($id, $row, 'want_to', null, null, 0));
        }

        return $entries;
    }
}
