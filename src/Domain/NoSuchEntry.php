<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No entry has the id (or, for a restore, none deleted has it). */
final readonly class NoSuchEntry implements DomainError
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
