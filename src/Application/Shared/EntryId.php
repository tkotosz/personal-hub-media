<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** The command of the use cases that take an entry by its id (show, delete, restore). */
final readonly class EntryId
{
    public function __construct(public string $id)
    {
    }
}
