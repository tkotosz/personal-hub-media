<?php

declare(strict_types=1);

namespace App\Application\ApplyMyAnimeListEntry\Data;

/**
 * The command: a MyAnimeList list entry as the sync service's event carries it, every value as
 * text (an empty one: none), not checked yet (`MyAnimeListEntry::from()` checks it; what each value is is said there).
 */
final readonly class ListEntryToApply
{
    public function __construct(
        public string $kind,
        public string $malId,
        public string $title,
        public string $englishTitle,
        public string $mediaType,
        public string $status,
        public string $score,
        public string $progress,
        public string $total,
        public string $startDate,
        public string $finishDate,
        public string $timesAgain,
    ) {
    }
}
