<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * One entry of the owner's MyAnimeList anime or manga list, as MyAnimeList's API gives it (the
 * sync service reads it), checked. It maps to an entry as the list export's import does: the
 * source id `myanimelist-anime:<id>` or `myanimelist-manga:<id>`, the romanized title as the
 * original, MyAnimeList's statuses as the hub's, the score out of 10 (0: not rated), the
 * progress as `12/24 episodes`, and a completed title finished once plus its re-watches.
 *
 * The hub follows MyAnimeList: of an entry the hub has, MyAnimeList owns the status, the score,
 * the progress, the start and finish dates and the times finished (`follow()`); everything else
 * is the owner's.
 */
final readonly class MyAnimeListEntry
{
    private const array STATUSES = [
        'completed' => Status::Finished,
        'watching' => Status::InProgress,
        'reading' => Status::InProgress,
        'on_hold' => Status::Paused,
        'dropped' => Status::Dropped,
        'plan_to_watch' => Status::WantTo,
        'plan_to_read' => Status::WantTo,
    ];

    /** MyAnimeList's media types as its pages (and the anime export) write them */
    private const array FORMATS = [
        'tv' => 'TV',
        'ova' => 'OVA',
        'ona' => 'ONA',
        'movie' => 'Movie',
        'special' => 'Special',
        'tv_special' => 'TV Special',
        'music' => 'Music',
        'cm' => 'CM',
        'pv' => 'PV',
        'manga' => 'Manga',
        'novel' => 'Novel',
        'light_novel' => 'Light Novel',
        'one_shot' => 'One-shot',
        'manhwa' => 'Manhwa',
        'manhua' => 'Manhua',
        'doujinshi' => 'Doujinshi',
        'oel' => 'OEL',
    ];

    /** the most episodes or chapters a count may say */
    private const int MAX_COUNT = 100000;

    /** the most re-watches or re-reads (an entry is finished at most 1000 times) */
    private const int MAX_AGAIN = 999;

    /**
     * @param positive-int $malId
     * @param int<1, 10>|null $score
     * @param int<0, 1000> $times
     */
    #[NoThrow]
    private function __construct(
        public Kind $kind,
        public int $malId,
        public Titles $titles,
        public ?string $format,
        public Status $status,
        public ?int $score,
        public ?string $progress,
        public ?PartialDate $startedOn,
        public ?PartialDate $finishedOn,
        public int $times,
    ) {
    }

    /**
     * The entry, or every problem with it, by the name of the value given. Every value comes as
     * text (as the sync service's events carry it); an empty one is none, an empty count 0.
     *
     * @param string $kind `anime` or `manga`
     * @param string $malId MyAnimeList's id of the title, digits
     * @param string $title the romanized title
     * @param string $mediaType `tv`, `movie`, `manga`, `light_novel`, …
     * @param string $status `watching`, `reading`, `completed`, `on_hold`, `dropped`, `plan_to_watch`, `plan_to_read`
     * @param string $score 0 to 10; 0: not rated
     * @param string $progress episodes watched or chapters read
     * @param string $total episodes or chapters the title has; 0: not known
     * @param string $startDate `YYYY-MM-DD` (or `YYYY`, `YYYY-MM`), or nothing
     * @param string $finishDate as the start date
     * @param string $timesAgain re-watches or re-reads
     */
    #[NoThrow]
    public static function from(
        string $kind,
        string $malId,
        string $title,
        string $englishTitle,
        string $mediaType,
        string $status,
        string $score,
        string $progress,
        string $total,
        string $startDate,
        string $finishDate,
        string $timesAgain,
    ): self|InvalidEntry {
        $problems = [];
        $listKind = match (trim($kind)) {
            'anime' => Kind::Anime,
            'manga' => Kind::Manga,
            default => null,
        };
        if ($listKind === null) {
            $problems['kind'] = 'a MyAnimeList entry is anime or manga';
        }
        $id = self::count($malId);
        if ($id === null || $id < 1) {
            $problems['malId'] = 'a MyAnimeList id is a positive whole number';
        }
        $titles = Titles::from(null, $englishTitle, $title);
        if (is_array($titles)) {
            foreach ($titles as $field => $problem) {
                $problems[$field === 'englishTitle' ? 'englishTitle' : 'title'] = $problem;
            }
        }
        $type = trim($mediaType);
        // PHP's own preg_match: a fixed pattern, never false (the safe one throws, which the domain does not)
        // @phpstan-ignore theCodingMachineSafe.function
        if (preg_match('/^[a-z_]{0,30}$/', $type) !== 1) {
            $problems['mediaType'] = 'a media type is MyAnimeList\'s: tv, movie, manga, light_novel, …';
        }
        $listStatus = self::STATUSES[trim($status)] ?? null;
        if ($listStatus === null) {
            $problems['status'] = 'a status is watching, reading, completed, on_hold, dropped, plan_to_watch '
                . 'or plan_to_read';
        }
        $rating = self::count($score);
        if ($rating === null || $rating > 10) {
            $problems['score'] = 'a score is 0 to 10 (0: not rated)';
        }
        $done = self::count($progress);
        if ($done === null || $done > self::MAX_COUNT) {
            $problems['progress'] = 'progress is a whole number of episodes or chapters';
        }
        $of = self::count($total);
        if ($of === null || $of > self::MAX_COUNT) {
            $problems['total'] = 'total is a whole number of episodes or chapters (0: not known)';
        }
        $dates = [];
        foreach (['startDate' => $startDate, 'finishDate' => $finishDate] as $name => $text) {
            $text = trim($text);
            $dates[$name] = $text === '' ? null : PartialDate::from($text);
            if ($text !== '' && $dates[$name] === null) {
                $problems[$name] = 'a date is YYYY-MM-DD (or YYYY, YYYY-MM), or empty';
            }
        }
        $again = self::count($timesAgain);
        if ($again === null || $again > self::MAX_AGAIN) {
            $problems['timesAgain'] = 'times again is 0 to ' . self::MAX_AGAIN;
        }
        if ($problems !== []) {
            return new InvalidEntry($problems);
        }
        if (
            $id === null || $id < 1 || !$titles instanceof Titles || $listStatus === null
            || $rating === null || $rating > 10 || $done === null || $of === null
            || $again === null || $again > self::MAX_AGAIN
        ) {
            return new InvalidEntry(['entry' => 'not a MyAnimeList entry']);
        }

        return new self(
            $listKind,
            $id,
            $titles,
            $type === '' || $type === 'unknown'
                ? null
                : self::FORMATS[$type] ?? ucfirst(str_replace('_', ' ', $type)),
            $listStatus,
            $rating === 0 ? null : $rating,
            self::progressText($listKind, $done, $of),
            $dates['startDate'],
            $dates['finishDate'],
            $again + ($listStatus === Status::Finished ? 1 : 0),
        );
    }

    /** The id the hub knows the entry by, as the list export's import gives it: `myanimelist-anime:52991`. */
    #[NoThrow]
    public function sourceId(): string
    {
        return "myanimelist-{$this->kind->value}:$this->malId";
    }

    /** The fields of the entry the hub lacks: everything MyAnimeList gives, with its MyAnimeList link. */
    #[NoThrow]
    public function fields(): EntryFields
    {
        return new EntryFields(
            kind: $this->kind->value,
            englishTitle: $this->titles->english,
            originalTitle: $this->titles->original,
            format: $this->format,
            links: [['site' => 'myanimelist', 'url' => "https://myanimelist.net/{$this->kind->value}/$this->malId"]],
            status: $this->status->value,
            ratingScore: $this->score,
            ratingScale: $this->score === null ? null : 10,
            progress: $this->progress,
            startedOn: $this->startedOn?->asString(),
            finishedOn: $this->finishedOn?->asString(),
            times: $this->times,
        );
    }

    /**
     * An entry the hub has, as following MyAnimeList changes it; null when it changes nothing.
     * MyAnimeList owns the status, the score, the progress, the start and finish dates and the
     * times finished; a score of 0 (not rated) leaves the hub's rating as it is.
     */
    #[NoThrow]
    public function follow(EntryFields $kept): ?EntryFields
    {
        $owned = ['status', 'progress', 'startedOn', 'finishedOn', 'times'];
        if ($this->score !== null) {
            $owned[] = 'rating';
        }
        $followed = $kept->overlay($this->fields(), $owned);

        return self::owned($followed) === self::owned($kept) ? null : $followed;
    }

    /**
     * What MyAnimeList owns of an entry.
     *
     * @return list<string|int|null>
     */
    #[NoThrow]
    private static function owned(EntryFields $fields): array
    {
        return [
            $fields->status,
            $fields->ratingScore,
            $fields->ratingScale,
            $fields->progress,
            $fields->startedOn,
            $fields->finishedOn,
            $fields->times,
        ];
    }

    /** `12/24 episodes`, `12 episodes` when the total is not known, nothing before the first */
    #[NoThrow]
    private static function progressText(Kind $kind, int $done, int $total): ?string
    {
        $unit = $kind === Kind::Anime ? 'episodes' : 'chapters';
        if ($done === 0) {
            return null;
        }

        return $total > 0 ? "$done/$total $unit" : "$done $unit";
    }

    /**
     * A count given as digits; nothing or blank is 0.
     *
     * @return int<0, max>|null null when it is no count
     */
    #[NoThrow]
    private static function count(string $text): ?int
    {
        $text = trim($text);
        if ($text === '') {
            return 0;
        }
        // @phpstan-ignore theCodingMachineSafe.function
        if (preg_match('/^\d{1,9}$/', $text) !== 1) {
            return null;
        }

        return max(0, (int) $text);
    }
}
