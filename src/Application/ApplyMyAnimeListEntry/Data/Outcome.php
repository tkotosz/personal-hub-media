<?php

declare(strict_types=1);

namespace App\Application\ApplyMyAnimeListEntry\Data;

/** What applying a MyAnimeList entry did to the hub. */
enum Outcome
{
    /** the hub lacked it: added */
    case Added;

    /** the hub had it: what MyAnimeList owns changed */
    case Updated;

    /** the hub had it as MyAnimeList has it */
    case Unchanged;

    /** the hub has it in the bin: left there, untouched */
    case InBin;
}
