<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** What an entry's fields got wrong, by field (`year` => 'a year between 1800 and 2100'). */
final readonly class InvalidEntry implements DomainError
{
    /** @param non-empty-array<string, string> $problems */
    #[NoThrow]
    public function __construct(public array $problems)
    {
    }

    /** The problems as one line: `rating: a rating out of 10 is 1 to 10; year: …`. */
    #[NoThrow]
    public function asText(): string
    {
        return implode('; ', array_map(
            static fn (string $field, string $problem): string => "$field: $problem",
            array_keys($this->problems),
            $this->problems,
        ));
    }
}
