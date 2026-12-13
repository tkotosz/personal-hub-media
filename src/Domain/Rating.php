<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * How the owner rated an entry, on the scale it was rated on: 1–10 (IMDb, MyAnimeList, the hub)
 * or 1–5 stars (Goodreads). Kept as given; `outOfTen()` compares across scales.
 */
final readonly class Rating
{
    /**
     * @param int<1, 10> $score
     * @param 5|10 $scale
     */
    #[NoThrow]
    private function __construct(public int $score, public int $scale)
    {
    }

    /** The rating, or what is wrong with it. */
    #[NoThrow]
    public static function from(int $score, int $scale): self|string
    {
        if ($scale !== 5 && $scale !== 10) {
            return 'a rating is out of 5 or out of 10';
        }
        if ($score < 1 || $score > $scale) {
            return "a rating out of $scale is 1 to $scale";
        }

        return new self($score, $scale);
    }

    #[NoThrow]
    public function outOfTen(): float
    {
        return $this->score * 10 / $this->scale;
    }
}
