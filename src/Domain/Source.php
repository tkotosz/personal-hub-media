<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * Where an export comes from: the owner's MyAnimeList lists, Goodreads library, IMDb ratings, IMDb
 * watchlist, Steam games page. The hub can follow a source (the import's follow mode): what an
 * export of it owns in an entry the hub has, and which entries it lists (one it no longer lists is
 * gone from the source), are the source's.
 */
enum Source: string
{
    case MyAnimeList = 'myanimelist';
    case Goodreads = 'goodreads';
    case ImdbRatings = 'imdb';
    case ImdbWatchlist = 'imdb-watchlist';
    case SteamGamesPage = 'steam';

    /**
     * What the source ids of its entries start with. Both IMDb exports name a title by its IMDb id
     * (`imdb:tt9000001`), so a title rated after it was on the watchlist is one entry.
     */
    #[NoThrow]
    public function sourceIdPrefix(): string
    {
        return match ($this) {
            self::MyAnimeList => 'myanimelist-',
            self::Goodreads => 'goodreads:',
            self::ImdbRatings, self::ImdbWatchlist => 'imdb:',
            self::SteamGamesPage => 'steam:',
        };
    }

    /**
     * An entry the hub has, as following this source changes it; null when it changes nothing.
     * IMDb's ratings own the score and the day rated, nothing else (the owner's status, titles,
     * notes and links stay), except that a title still wanted becomes finished, once: a rating
     * means it was watched. A row with no score is no rating and changes nothing. The other
     * sources own nothing: what the hub has of them stays the owner's.
     */
    #[NoThrow]
    public function follow(EntryFields $kept, EntryFields $imported): ?EntryFields
    {
        if ($this !== self::ImdbRatings || $imported->ratingScore === null) {
            return null;
        }
        $followed = $kept->overlay($imported, ['rating', 'ratedOn']);
        if ($kept->status === Status::WantTo->value) {
            $followed = $followed->overlay(
                new EntryFields(status: Status::Finished->value, times: max(1, $kept->times ?? 0)),
                ['status', 'times'],
            );
        }
        return self::followed($followed) === self::followed($kept) ? null : $followed;
    }

    /**
     * Whether this source's export lists an entry like this one, so that one missing from it is
     * gone from the source: IMDb's ratings list the rated titles, its watchlist the wanted ones.
     * The hub follows only IMDb: nothing of the others is counted gone.
     */
    #[NoThrow]
    public function lists(EntryDetails $details): bool
    {
        return match ($this) {
            self::ImdbRatings => $details->rating !== null,
            self::ImdbWatchlist => $details->status === Status::WantTo,
            self::MyAnimeList, self::Goodreads, self::SteamGamesPage => false,
        };
    }

    /**
     * What following a source can change.
     *
     * @return list<string|int|null>
     */
    #[NoThrow]
    private static function followed(EntryFields $fields): array
    {
        return [$fields->ratingScore, $fields->ratingScale, $fields->ratedOn, $fields->status, $fields->times];
    }
}
