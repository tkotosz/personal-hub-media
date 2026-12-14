<?php

declare(strict_types=1);

namespace App\Application\ListEntries\ReadModel;

/**
 * How a page of entries is ordered. Entries the order ranks the same keep the order of their ids
 * (newest added first, or for titles oldest added first).
 */
enum EntryOrder
{
    /** newest added first */
    case Added;

    /** by the title shown, A to Z, whatever its case and accents (Ő with the O's) */
    case Title;

    /** highest rating out of 10 first, unrated ones last */
    case Rating;

    /** latest finished first (the day rated when there is no finish day), the ones with neither last */
    case Finished;
}
