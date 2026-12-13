<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The file is there, but it is not an export of that source (another file, a damaged one): why. */
final readonly class UnreadableExport implements DomainError
{
    #[NoThrow]
    public function __construct(public string $path, public string $reason)
    {
    }
}
