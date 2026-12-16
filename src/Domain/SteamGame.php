<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * One game the owner has on Steam, as Steam's Web API gives it (the sync service reads it),
 * checked. It maps to an entry as the Steam games page's import does: the source id
 * `steam:<app id>`, the name as the original title, the store page as its link, and the playtime
 * in the progress line (`778.7 hours played, last played 2 Nov 2026`; `45 minutes played` under
 * an hour; nothing before the first minute). A game never played is wanted, a played one in
 * progress.
 *
 * The hub follows Steam: of a game the hub has, Steam owns only the progress (`follow()`); when
 * its playtime is above the one the hub knew, a wanted game becomes in progress. Everything else
 * is the owner's.
 */
final readonly class SteamGame
{
    private const array MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    /**
     * @param positive-int $appId
     * @param int<0, max> $minutes
     */
    #[NoThrow]
    private function __construct(
        public int $appId,
        public Titles $titles,
        public int $minutes,
        public ?string $lastPlayed,
    ) {
    }

    /**
     * The game, or every problem with it, by the name of the value given. Every value comes as
     * text (as the sync service's events carry it); an empty playtime is 0, an empty last played
     * none.
     *
     * @param string $appId Steam's id of the game, digits
     * @param string $name the game's name on Steam
     * @param string $playtimeMinutes the minutes played in all, digits
     * @param string $lastPlayed when it was last played, an ISO 8601 time (`2026-11-02T19:30:00Z`), or nothing
     */
    #[NoThrow]
    public static function from(
        string $appId,
        string $name,
        string $playtimeMinutes,
        string $lastPlayed,
    ): self|InvalidEntry {
        $problems = [];
        $id = trim($appId) === '' ? null : self::count($appId);
        if ($id === null || $id < 1) {
            $problems['appId'] = 'a Steam app id is a positive whole number';
        }
        $titles = Titles::from(null, null, $name);
        if (is_array($titles)) {
            $problems['name'] = $titles['originalTitle'] ?? 'a game has a name';
        }
        $minutes = self::count($playtimeMinutes);
        if ($minutes === null) {
            $problems['playtimeMinutes'] = 'a playtime is a whole number of minutes';
        }
        $last = trim($lastPlayed) === '' ? '' : self::day(trim($lastPlayed));
        if ($last === null) {
            $problems['lastPlayed'] = 'last played is an ISO 8601 time (2026-11-02T19:30:00Z), or empty';
        }
        if ($problems !== []) {
            return new InvalidEntry($problems);
        }
        if (!$titles instanceof Titles || $minutes === null || $last === null) {
            return new InvalidEntry(['entry' => 'not a Steam game']);
        }

        return new self($id, $titles, $minutes, $last === '' ? null : $last);
    }

    /** The id the hub knows the game by, as the Steam games page's import gives it: `steam:570`. */
    #[NoThrow]
    public function sourceId(): string
    {
        return "steam:$this->appId";
    }

    /** The fields of the game the hub lacks: wanted when never played, else in progress, with its playtime. */
    #[NoThrow]
    public function fields(): EntryFields
    {
        return new EntryFields(
            kind: Kind::Game->value,
            originalTitle: $this->titles->original,
            links: [['site' => 'steam', 'url' => "https://store.steampowered.com/app/$this->appId"]],
            status: $this->minutes === 0 ? Status::WantTo->value : Status::InProgress->value,
            progress: $this->progress(),
            times: 0,
        );
    }

    /**
     * A game the hub has, as following Steam changes it; null when it changes nothing. Steam owns
     * only the progress, and only when the playtime differs from the one the hub knew (read from
     * its progress line, to the tenth of an hour the line keeps; a line that tells none is 0
     * minutes); when it is above it, a wanted game becomes in progress.
     */
    #[NoThrow]
    public function follow(EntryFields $kept): ?EntryFields
    {
        $known = self::playtime($kept->progress);
        $now = self::playtime($this->progress());
        if ($now === $known) {
            return null;
        }
        $followed = ['progress'];
        if ($now > $known && $kept->status === Status::WantTo->value) {
            $followed[] = 'status';
        }

        return $kept->overlay(
            new EntryFields(status: Status::InProgress->value, progress: $this->progress()),
            $followed,
        );
    }

    /** `778.7 hours played, last played 2 Nov 2026`, `45 minutes played`, nothing before the first minute */
    #[NoThrow]
    private function progress(): ?string
    {
        if ($this->minutes === 0) {
            return null;
        }
        $played = match (true) {
            $this->minutes === 1 => '1 minute',
            $this->minutes < 60 => "$this->minutes minutes",
            default => number_format($this->minutes / 60, 1, '.', '') . ' hours',
        };

        return "$played played" . ($this->lastPlayed === null ? '' : ", last played $this->lastPlayed");
    }

    /**
     * The minutes a progress line says were played (`778.7 hours played`, `45 minutes played`), as
     * the import and `progress()` write it; 0 for a line that tells none.
     *
     * @return int<0, max>
     */
    #[NoThrow]
    private static function playtime(?string $progress): int
    {
        if ($progress === null) {
            return 0;
        }
        // PHP's own preg_match: a fixed pattern, never false (the safe one throws, which the domain does not)
        // @phpstan-ignore theCodingMachineSafe.function
        if (preg_match('/^(\d{1,9}(?:\.\d+)?) (hours?|minutes?) played/', $progress, $played) !== 1) {
            return 0;
        }

        return max(0, (int) round((float) $played[1] * (str_starts_with($played[2], 'hour') ? 60 : 1)));
    }

    /**
     * The day of an ISO 8601 time as Steam's games page writes it (`2 Nov 2026`), in the time's own
     * offset; null when the text is no such time.
     */
    #[NoThrow]
    private static function day(string $time): ?string
    {
        // @phpstan-ignore theCodingMachineSafe.function
        $matched = preg_match(
            '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2})(?:\.\d+)?)?(?:Z|[+-]\d{2}(?::?\d{2})?)$/',
            $time,
            $parts,
        );
        if ($matched !== 1) {
            return null;
        }
        [, $year, $month, $day, $hour, $minute] = $parts;
        $second = $parts[6] ?? '';
        if (
            !checkdate((int) $month, (int) $day, (int) $year)
            || (int) $hour > 23 || (int) $minute > 59 || ($second !== '' && (int) $second > 59)
        ) {
            return null;
        }

        return ((int) $day) . ' ' . self::MONTHS[(int) $month - 1] . " $year";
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
