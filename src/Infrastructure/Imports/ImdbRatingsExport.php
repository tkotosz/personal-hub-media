<?php

declare(strict_types=1);

namespace App\Infrastructure\Imports;

use App\Domain\EntryFields;
use App\Domain\ImportedEntry;

use function Safe\preg_match;

/**
 * IMDb's ratings export (Your Ratings → Export: a CSV): one rated title a row, with its IMDb id
 * (`Const`, the source id `imdb:<id>`), the owner's rating (1–10) and the day it was given
 * (`ratedOn`, not `finishedOn`: ratings made in bulk would look like watching), `Title` in the
 * owner's IMDb language (the Hungarian title when it differs from `Original Title`), the type
 * (`Movie`, `TV Series`, …: movie or series), the year and the directors. A rated title counts
 * as finished once (a rated series says nothing of how far it was watched).
 */
final readonly class ImdbRatingsExport
{
    private const array REQUIRED = ['Const', 'Your Rating', 'Title', 'Title Type'];

    private const array SERIES = ['tv series', 'tv mini series', 'tv episode', 'tvseries', 'tvminiseries', 'tvepisode'];

    /** @return list<ImportedEntry>|string the entries, or why the bytes are no IMDb ratings export */
    public static function entries(string $bytes): array|string
    {
        $rows = Csv::rows($bytes, self::REQUIRED);
        if ($rows === null) {
            return 'not an IMDb ratings export (no ' . implode(', ', self::REQUIRED) . ' columns)';
        }
        $entries = [];
        foreach ($rows as $row) {
            $id = $row['Const'];
            if (preg_match('/^tt\d+$/', $id) !== 1) {
                continue;
            }
            $title = $row['Title'];
            $original = ($row['Original Title'] ?? '') !== '' ? $row['Original Title'] : $title;
            $type = mb_strtolower($row['Title Type']);
            $rating = (int) $row['Your Rating'];
            $entries[] = new ImportedEntry(["imdb:$id"], new EntryFields(
                kind: in_array($type, self::SERIES, true) ? 'series' : ($type === 'video game' ? 'game' : 'movie'),
                hungarianTitle: $title !== '' && $title !== $original ? $title : null,
                originalTitle: $original,
                format: $row['Title Type'] === '' ? null : $row['Title Type'],
                year: preg_match('/^\d{4}$/', $row['Year'] ?? '') === 1 ? (int) $row['Year'] : null,
                creators: array_values(array_filter(
                    array_map(trim(...), explode(',', $row['Directors'] ?? '')),
                    static fn (string $name): bool => $name !== '',
                )),
                links: [['site' => 'imdb', 'url' => "https://www.imdb.com/title/$id/"]],
                status: 'finished',
                ratingScore: $rating > 0 ? $rating : null,
                ratingScale: 10,
                ratedOn: preg_match('/^\d{4}-\d{2}-\d{2}$/', $row['Date Rated'] ?? '') === 1
                    ? $row['Date Rated']
                    : null,
                times: 1,
            ));
        }

        return $entries;
    }
}
