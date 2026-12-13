<?php

declare(strict_types=1);

namespace App\Application\AddEntry\Data;

use App\Domain\EntryFields;

/** The command: an entry to add, its fields as given. */
final readonly class NewEntry
{
    public function __construct(public EntryFields $fields)
    {
    }
}
