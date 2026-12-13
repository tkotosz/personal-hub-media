<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * An entry's fields as given (typed by the owner, sent by Claude, read from an export), not
 * checked yet: `EntryDetails::from()` checks them. Kinds and statuses are their values
 * (`anime`, `in_progress`), dates `YYYY`, `YYYY-MM` or `YYYY-MM-DD`.
 */
final readonly class EntryFields
{
    /** the names `overlay()` takes; `rating` stands for the score and the scale together */
    public const array NAMES = [
        'kind', 'hungarianTitle', 'englishTitle', 'originalTitle', 'format', 'year', 'creators', 'links',
        'status', 'rating', 'note', 'progress', 'startedOn', 'finishedOn', 'ratedOn', 'times',
    ];

    /**
     * @param list<string> $creators
     * @param list<array{site: string, url: string}> $links
     */
    #[NoThrow]
    public function __construct(
        public ?string $kind = null,
        public ?string $hungarianTitle = null,
        public ?string $englishTitle = null,
        public ?string $originalTitle = null,
        public ?string $format = null,
        public ?int $year = null,
        public array $creators = [],
        public array $links = [],
        public ?string $status = null,
        public ?int $ratingScore = null,
        public ?int $ratingScale = null,
        public ?string $note = null,
        public ?string $progress = null,
        public ?string $startedOn = null,
        public ?string $finishedOn = null,
        public ?string $ratedOn = null,
        public ?int $times = null,
    ) {
    }

    /**
     * These fields with the given ones of `$changes` in their place (a change to null clears it).
     *
     * @param list<string> $given names from `NAMES`
     */
    #[NoThrow]
    public function overlay(self $changes, array $given): self
    {
        $named = array_flip($given);

        return new self(
            isset($named['kind']) ? $changes->kind : $this->kind,
            isset($named['hungarianTitle']) ? $changes->hungarianTitle : $this->hungarianTitle,
            isset($named['englishTitle']) ? $changes->englishTitle : $this->englishTitle,
            isset($named['originalTitle']) ? $changes->originalTitle : $this->originalTitle,
            isset($named['format']) ? $changes->format : $this->format,
            isset($named['year']) ? $changes->year : $this->year,
            isset($named['creators']) ? $changes->creators : $this->creators,
            isset($named['links']) ? $changes->links : $this->links,
            isset($named['status']) ? $changes->status : $this->status,
            isset($named['rating']) ? $changes->ratingScore : $this->ratingScore,
            isset($named['rating']) ? $changes->ratingScale : $this->ratingScale,
            isset($named['note']) ? $changes->note : $this->note,
            isset($named['progress']) ? $changes->progress : $this->progress,
            isset($named['startedOn']) ? $changes->startedOn : $this->startedOn,
            isset($named['finishedOn']) ? $changes->finishedOn : $this->finishedOn,
            isset($named['ratedOn']) ? $changes->ratedOn : $this->ratedOn,
            isset($named['times']) ? $changes->times : $this->times,
        );
    }
}
