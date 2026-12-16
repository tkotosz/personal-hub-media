<?php

declare(strict_types=1);

namespace App\Application\ApplySteamGame\Data;

/** What applying a Steam game did to the hub. */
enum GameOutcome
{
    /** the hub lacked it: added */
    case Added;

    /** the hub had it: its playtime changed */
    case Updated;

    /** the hub had it with the same playtime */
    case Unchanged;

    /** the hub has it in the bin: left there, untouched */
    case InBin;
}
