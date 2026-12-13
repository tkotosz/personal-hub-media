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
}
