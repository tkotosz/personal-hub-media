<?php

declare(strict_types=1);

namespace App\Domain;

/** Where an export comes from: the owner's MyAnimeList lists, Goodreads library, IMDb ratings, Steam games page. */
enum Source: string
{
    case MyAnimeList = 'myanimelist';
    case Goodreads = 'goodreads';
    case ImdbRatings = 'imdb';
    case SteamGamesPage = 'steam';
}
