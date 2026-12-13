<?php

declare(strict_types=1);

namespace App\Domain;

/** What an entry is: something watched (a movie, a series, an anime), read (a manga, a book) or played (a game). */
enum Kind: string
{
    case Movie = 'movie';
    case Series = 'series';
    case Anime = 'anime';
    case Manga = 'manga';
    case Book = 'book';
    case Game = 'game';
}
