<?php

declare(strict_types=1);

namespace App\Application\ListEntries\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A filter given that is no filter: which argument, and what it should be (`finishedFrom` => 'a day is YYYY-MM-DD'). */
final readonly class InvalidFilter implements DomainError
{
    #[NoThrow]
    public function __construct(public string $argument, public string $problem)
    {
    }
}
