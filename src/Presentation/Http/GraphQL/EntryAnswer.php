<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Domain\Entry;
use App\Domain\Link;
use DateTimeImmutable;
use DateTimeZone;

/** An entry as the schema's `MediaEntry`. */
final readonly class EntryAnswer
{
    /** @return array<string, mixed> */
    public static function of(Entry $entry): array
    {
        $details = $entry->details;

        return [
            'id' => $entry->id,
            'kind' => strtoupper($details->kind->value),
            'title' => $details->titles->shown(),
            'titles' => [
                'hungarian' => $details->titles->hungarian,
                'english' => $details->titles->english,
                'original' => $details->titles->original,
            ],
            'format' => $details->format,
            'year' => $details->year,
            'creators' => $details->creators,
            'links' => array_map(
                static fn (Link $link): array => ['site' => $link->site, 'url' => $link->url],
                $details->links,
            ),
            'status' => strtoupper($details->status->value),
            'rating' => $details->rating === null ? null : [
                'score' => $details->rating->score,
                'scale' => $details->rating->scale,
                'outOfTen' => round($details->rating->outOfTen(), 1),
            ],
            'note' => $details->note,
            'progress' => $details->progress,
            'startedOn' => $details->startedOn?->asString(),
            'finishedOn' => $details->finishedOn?->asString(),
            'ratedOn' => $details->ratedOn?->asString(),
            'times' => $details->times,
            'sourceIds' => $entry->sourceIds,
            'createdAt' => self::time($entry->createdAt),
            'updatedAt' => self::time($entry->updatedAt),
            'deletedAt' => $entry->deletedAt === null ? null : self::time($entry->deletedAt),
        ];
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
