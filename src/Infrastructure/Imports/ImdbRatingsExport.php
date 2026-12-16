<?php

declare(strict_types=1);

namespace App\Infrastructure\Imports;

use App\Domain\ImportedEntry;

use function Safe\preg_match;

/**
 * IMDb's ratings export (Your Ratings → Export: a CSV): one rated title a row, read as
 * `ImdbTitle` reads it, with the owner's rating (1–10) and the day it was given (`ratedOn`, not
 * `finishedOn`: ratings made in bulk would look like watching). A rated title counts as finished
 * once (a rated series says nothing of how far it was watched). A watchlist export has these
 * columns too: one with a `Position` column is refused.
 */
final readonly class ImdbRatingsExport
{
    private const array REQUIRED = ['Const', 'Your Rating', 'Title', 'Title Type'];

    /** @return list<ImportedEntry>|string the entries, or why the bytes are no IMDb ratings export */
    public static function entries(string $bytes): array|string
    {
        $rows = Csv::rows($bytes, self::REQUIRED);
        if ($rows === null) {
            return 'not an IMDb ratings export (no ' . implode(', ', self::REQUIRED) . ' columns)';
        }
        if ($rows !== [] && array_key_exists('Position', $rows[0])) {
            return 'an IMDb watchlist export, not the ratings (import it as the watchlist)';
        }
        $entries = [];
        foreach ($rows as $row) {
            $id = ImdbTitle::id($row);
            if ($id === null) {
                continue;
            }
            $rating = (int) $row['Your Rating'];
            $entries[] = new ImportedEntry(["imdb:$id"], ImdbTitle::fields(
                $id,
                $row,
                'finished',
                $rating > 0 ? $rating : null,
                preg_match('/^\d{4}-\d{2}-\d{2}$/', $row['Date Rated'] ?? '') === 1 ? $row['Date Rated'] : null,
                1,
            ));
        }

        return $entries;
    }
}
