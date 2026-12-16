<?php

declare(strict_types=1);

namespace App\Application\ApplyMyAnimeListEntry\Component;

use App\Application\ApplyMyAnimeListEntry\Data\ListEntryToApply;
use App\Domain\InvalidEntry;
use App\Domain\MyAnimeListEntry;
use Tkotosz\NoThrow\NoThrow;

/** The list entry checked: a MyAnimeList entry, or every problem with its values. */
final readonly class CheckListEntry
{
    #[NoThrow]
    public function __invoke(ListEntryToApply $given): MyAnimeListEntry|InvalidEntry
    {
        return MyAnimeListEntry::from(
            kind: $given->kind,
            malId: $given->malId,
            title: $given->title,
            englishTitle: $given->englishTitle,
            mediaType: $given->mediaType,
            status: $given->status,
            score: $given->score,
            progress: $given->progress,
            total: $given->total,
            startDate: $given->startDate,
            finishDate: $given->finishDate,
            timesAgain: $given->timesAgain,
        );
    }
}
