<?php

declare(strict_types=1);

namespace App\Application\AddEntry\Component;

use App\Application\AddEntry\Data\NewEntry;
use App\Domain\EntryDetails;
use App\Domain\InvalidEntry;
use Tkotosz\NoThrow\NoThrow;

/** The fields checked: an entry's details, or every problem with them. */
final readonly class CheckNewEntry
{
    #[NoThrow]
    public function __invoke(NewEntry $entry): EntryDetails|InvalidEntry
    {
        return EntryDetails::from($entry->fields);
    }
}
