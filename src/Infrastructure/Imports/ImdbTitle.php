<?php

declare(strict_types=1);

namespace App\Infrastructure\Imports;

use App\Domain\EntryFields;

use function Safe\preg_match;

/**
 * A title in one of IMDb's CSV exports (ratings, watchlist): the columns both have read the same
 * way. Its IMDb id (`Const`, the source id `imdb:<id>`), `Title` in the owner's IMDb language (the
 * Hungarian title when it differs from `Original Title`), the type (`Movie`, `TV Series`, …: movie,
 * series or game), the year, the directors and the link.
 */
final readonly class ImdbTitle
{
    private const array SERIES = ['tv series', 'tv mini series', 'tv episode', 'tvseries', 'tvminiseries', 'tvepisode'];

    /**
     * The row's IMDb id (`tt9000001`), or null when it has none.
     *
     * @param array<string, string> $row
     */
    public static function id(array $row): ?string
    {
        $id = $row['Const'] ?? '';

        return preg_match('/^tt\d+$/', $id) === 1 ? $id : null;
    }

    /**
     * The title's fields, with the owner's status, rating, day rated and times finished.
     *
     * @param array<string, string> $row
     */
    public static function fields(
        string $id,
        array $row,
        string $status,
        ?int $ratingScore,
        ?string $ratedOn,
        int $times,
    ): EntryFields {
        $title = $row['Title'] ?? '';
        $original = ($row['Original Title'] ?? '') !== '' ? $row['Original Title'] : $title;
        $type = mb_strtolower($row['Title Type'] ?? '');

        return new EntryFields(
            kind: in_array($type, self::SERIES, true) ? 'series' : ($type === 'video game' ? 'game' : 'movie'),
            hungarianTitle: $title !== '' && $title !== $original ? $title : null,
            originalTitle: $original,
            format: ($row['Title Type'] ?? '') === '' ? null : $row['Title Type'],
            year: preg_match('/^\d{4}$/', $row['Year'] ?? '') === 1 ? (int) $row['Year'] : null,
            creators: array_values(array_filter(
                array_map(trim(...), explode(',', $row['Directors'] ?? '')),
                static fn (string $name): bool => $name !== '',
            )),
            links: [['site' => 'imdb', 'url' => "https://www.imdb.com/title/$id/"]],
            status: $status,
            ratingScore: $ratingScore,
            ratingScale: 10,
            ratedOn: $ratedOn,
            times: $times,
        );
    }
}
