<?php

declare(strict_types=1);

namespace App\Domain;

/** Where the owner is with an entry. */
enum Status: string
{
    case Finished = 'finished';
    case InProgress = 'in_progress';
    case Paused = 'paused';
    case Dropped = 'dropped';
    case WantTo = 'want_to';
}
