<?php

declare(strict_types=1);

namespace App\Application\ChangeEntry\Data;

use App\Domain\EntryDetails;

/** An entry's new details, checked, to be saved. */
final readonly class ChangedDetails
{
    public function __construct(public string $id, public EntryDetails $details)
    {
    }
}
