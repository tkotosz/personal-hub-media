<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No file at the path (or not in the service's folder of files). */
final readonly class NoSuchExport implements DomainError
{
    #[NoThrow]
    public function __construct(public string $path)
    {
    }
}
