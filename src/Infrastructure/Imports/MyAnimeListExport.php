<?php

declare(strict_types=1);

namespace App\Infrastructure\Imports;

use App\Domain\EntryFields;
use App\Domain\ImportedEntry;
use Safe\Exceptions\SimplexmlException;
use SimpleXMLElement;

use function Safe\preg_match;
use function Safe\preg_replace;
use function Safe\simplexml_load_string;

/**
 * MyAnimeList's list export (Profile → Export: `animelist_….xml.gz`, `mangalist_….xml.gz`), gzipped
 * or not: one entry per `<anime>` or `<manga>`, with its MyAnimeList id (the link, and the source
 * id `myanimelist-anime:<id>`), the romanized title (the original), the type (`TV`, `Movie`, …),
 * the status, the score (0: not rated), start and finish dates (`0000-00-00`: none) and how far
 * the owner got. A completed title was finished `1 + my_times_watched` times (MyAnimeList counts
 * the re-watches).
 */
final readonly class MyAnimeListExport
{
    private const array STATUSES = [
        'completed' => 'finished', '2' => 'finished',
        'watching' => 'in_progress', 'reading' => 'in_progress', '1' => 'in_progress',
        'on-hold' => 'paused', '3' => 'paused',
        'dropped' => 'dropped', '4' => 'dropped',
        'plan to watch' => 'want_to', 'plan to read' => 'want_to', '6' => 'want_to',
    ];

    /** @return list<ImportedEntry>|string the entries, or why the bytes are no MyAnimeList export */
    public static function entries(string $bytes): array|string
    {
        if (str_starts_with($bytes, "\x1f\x8b")) {
            // PHP's own gzdecode, quiet: false is the answer for a damaged file
            $bytes = @\gzdecode($bytes); // @phpstan-ignore theCodingMachineSafe.function
            if ($bytes === false) {
                return 'the gzip file is damaged';
            }
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($bytes, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        } catch (SimplexmlException) {
            $xml = null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (!$xml instanceof SimpleXMLElement || $xml->getName() !== 'myanimelist') {
            return 'not a MyAnimeList export (no <myanimelist> list)';
        }
        $entries = [];
        foreach ($xml->anime as $anime) {
            $entry = self::anime($anime);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }
        foreach ($xml->manga as $manga) {
            $entry = self::manga($manga);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    private static function anime(SimpleXMLElement $anime): ?ImportedEntry
    {
        $id = self::text($anime->series_animedb_id);
        if ($id === null || preg_match('/^\d+$/', $id) !== 1) {
            return null;
        }
        $status = self::status($anime->my_status);
        $watched = (int) self::text($anime->my_watched_episodes);
        $episodes = (int) self::text($anime->series_episodes);

        return new ImportedEntry(["myanimelist-anime:$id"], new EntryFields(
            kind: 'anime',
            originalTitle: self::text($anime->series_title),
            format: self::text($anime->series_type),
            links: [['site' => 'myanimelist', 'url' => "https://myanimelist.net/anime/$id"]],
            status: $status,
            ratingScore: self::score($anime->my_score),
            ratingScale: 10,
            note: self::text($anime->my_comments),
            progress: $watched > 0 ? ($episodes > 0 ? "$watched/$episodes episodes" : "$watched episodes") : null,
            startedOn: self::date($anime->my_start_date),
            finishedOn: self::date($anime->my_finish_date),
            times: self::times($status, (int) self::text($anime->my_times_watched)),
        ));
    }

    private static function manga(SimpleXMLElement $manga): ?ImportedEntry
    {
        $id = self::text($manga->manga_mangadb_id);
        if ($id === null || preg_match('/^\d+$/', $id) !== 1) {
            return null;
        }
        $status = self::status($manga->my_status);
        $read = (int) self::text($manga->my_read_chapters);
        $chapters = (int) self::text($manga->manga_chapters);

        return new ImportedEntry(["myanimelist-manga:$id"], new EntryFields(
            kind: 'manga',
            originalTitle: self::text($manga->manga_title),
            links: [['site' => 'myanimelist', 'url' => "https://myanimelist.net/manga/$id"]],
            status: $status,
            ratingScore: self::score($manga->my_score),
            ratingScale: 10,
            note: self::text($manga->my_comments),
            progress: $read > 0 ? ($chapters > 0 ? "$read/$chapters chapters" : "$read chapters") : null,
            startedOn: self::date($manga->my_start_date),
            finishedOn: self::date($manga->my_finish_date),
            times: self::times($status, (int) self::text($manga->my_times_read)),
        ));
    }

    private static function text(?SimpleXMLElement $element): ?string
    {
        $text = $element === null ? '' : trim((string) $element);

        return $text === '' ? null : preg_replace('/\s+/u', ' ', $text);
    }

    private static function status(?SimpleXMLElement $status): ?string
    {
        return self::STATUSES[mb_strtolower(self::text($status) ?? '')] ?? null;
    }

    private static function score(?SimpleXMLElement $score): ?int
    {
        $value = (int) self::text($score);

        return $value > 0 ? $value : null;
    }

    /** `2025-03-16`, `2025-03-00` (a month), `2025-00-00` (a year); `0000-00-00`: none */
    private static function date(?SimpleXMLElement $date): ?string
    {
        if (
            preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', self::text($date) ?? '', $parts) !== 1
            || !isset($parts[0], $parts[1], $parts[2], $parts[3]) || $parts[1] === '0000'
        ) {
            return null;
        }

        return $parts[2] === '00' ? $parts[1] : ($parts[3] === '00' ? "$parts[1]-$parts[2]" : $parts[0]);
    }

    private static function times(?string $status, int $again): int
    {
        return max(0, $again) + ($status === 'finished' ? 1 : 0);
    }
}
