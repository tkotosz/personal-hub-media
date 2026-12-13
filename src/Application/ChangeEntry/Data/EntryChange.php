<?php

declare(strict_types=1);

namespace App\Application\ChangeEntry\Data;

use App\Domain\EntryFields;

/**
 * The command: which entry, and the fields to change. Only the fields named in `$given` change
 * (a given field set to null clears it); the others stay as they are.
 */
final readonly class EntryChange
{
    /** @param list<string> $given names from `EntryFields::NAMES` */
    public function __construct(public string $id, public EntryFields $changes, public array $given)
    {
    }
}
