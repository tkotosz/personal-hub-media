<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** What the owner keeps about an entry, checked: everything but its id, source ids and times. */
final readonly class EntryDetails
{
    public const int MAX_LINE = 500;
    public const int MAX_NAMES = 30;

    /**
     * @param list<string> $creators
     * @param list<Link> $links
     * @param int<0, 1000> $times
     */
    #[NoThrow]
    private function __construct(
        public Kind $kind,
        public Titles $titles,
        public ?string $format,
        public ?int $year,
        public array $creators,
        public array $links,
        public Status $status,
        public ?Rating $rating,
        public ?string $note,
        public ?string $progress,
        public ?PartialDate $startedOn,
        public ?PartialDate $finishedOn,
        public ?PartialDate $ratedOn,
        public int $times,
    ) {
    }

    /** The details, or every problem with the fields. */
    #[NoThrow]
    public static function from(EntryFields $fields): self|InvalidEntry
    {
        $problems = [];
        $kind = Kind::tryFrom($fields->kind ?? '');
        if ($kind === null) {
            $problems['kind'] = 'a kind is movie, series, anime, manga, book or game';
        }
        $status = Status::tryFrom($fields->status ?? '');
        if ($status === null) {
            $problems['status'] = 'a status is finished, in_progress, paused, dropped or want_to';
        }
        $titles = Titles::from($fields->hungarianTitle, $fields->englishTitle, $fields->originalTitle);
        if (is_array($titles)) {
            $problems += $titles;
        }
        if ($fields->year !== null && ($fields->year < 1800 || $fields->year > 2200)) {
            $problems['year'] = 'a year is between 1800 and 2200';
        }
        $creators = self::names($fields->creators);
        if ($creators === null) {
            $problems['creators'] = 'at most ' . self::MAX_NAMES . ' creators, each 1 to 200 characters';
        }
        $links = [];
        foreach ($fields->links as $link) {
            $checked = Link::from(trim($link['site']), trim($link['url']));
            if (is_string($checked)) {
                $problems['links'] = $checked;
            } else {
                $links["$checked->site $checked->url"] = $checked;
            }
        }
        $links = array_values($links);
        if (count($links) > self::MAX_NAMES) {
            $problems['links'] = 'at most ' . self::MAX_NAMES . ' links';
        }
        $rating = null;
        if ($fields->ratingScore !== null) {
            $rating = Rating::from($fields->ratingScore, $fields->ratingScale ?? 10);
            if (is_string($rating)) {
                $problems['rating'] = $rating;
            }
        }
        $lines = ['format' => $fields->format, 'note' => $fields->note, 'progress' => $fields->progress];
        foreach ($lines as $name => $line) {
            if ($line !== null && (mb_strlen($line) > self::MAX_LINE || str_contains($line, "\n"))) {
                $problems[$name] = 'one line of at most ' . self::MAX_LINE . ' characters';
            }
        }
        $dates = [];
        $texts = [
            'startedOn' => $fields->startedOn,
            'finishedOn' => $fields->finishedOn,
            'ratedOn' => $fields->ratedOn,
        ];
        foreach ($texts as $name => $text) {
            $dates[$name] = $text === null || trim($text) === '' ? null : PartialDate::from(trim($text));
            if ($text !== null && trim($text) !== '' && $dates[$name] === null) {
                $problems[$name] = 'a date is YYYY, YYYY-MM or YYYY-MM-DD';
            }
        }
        $times = $fields->times ?? ($status === Status::Finished ? 1 : 0);
        if ($times < 0 || $times > 1000) {
            $problems['times'] = 'times is 0 to 1000';
        }
        if ($problems !== []) {
            return new InvalidEntry($problems);
        }
        if (
            $status === null || !$titles instanceof Titles || $creators === null
            || is_string($rating) || $times < 0 || $times > 1000
        ) {
            return new InvalidEntry(['entry' => 'not an entry']);
        }

        return new self(
            $kind,
            $titles,
            self::line($fields->format),
            $fields->year,
            $creators,
            $links,
            $status,
            $rating,
            self::line($fields->note),
            self::line($fields->progress),
            $dates['startedOn'],
            $dates['finishedOn'],
            $dates['ratedOn'],
            $times,
        );
    }

    /** The fields these details were made from (as `from()` reads them). */
    #[NoThrow]
    public function fields(): EntryFields
    {
        return new EntryFields(
            $this->kind->value,
            $this->titles->hungarian,
            $this->titles->english,
            $this->titles->original,
            $this->format,
            $this->year,
            $this->creators,
            array_map(static fn (Link $link): array => ['site' => $link->site, 'url' => $link->url], $this->links),
            $this->status->value,
            $this->rating?->score,
            $this->rating?->scale,
            $this->note,
            $this->progress,
            $this->startedOn?->asString(),
            $this->finishedOn?->asString(),
            $this->ratedOn?->asString(),
            $this->times,
        );
    }

    /**
     * @param list<string> $names
     * @return list<string>|null the names trimmed, blank ones left out; null when too many or too long
     */
    #[NoThrow]
    private static function names(array $names): ?array
    {
        $kept = [];
        foreach ($names as $name) {
            $name = trim($name);
            if ($name === '' || in_array($name, $kept, true)) {
                continue;
            }
            if (mb_strlen($name) > 200) {
                return null;
            }
            $kept[] = $name;
        }

        return count($kept) > self::MAX_NAMES ? null : $kept;
    }

    #[NoThrow]
    private static function line(?string $line): ?string
    {
        return $line === null || trim($line) === '' ? null : trim($line);
    }
}
