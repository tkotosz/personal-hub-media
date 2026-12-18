<?php

declare(strict_types=1);

namespace App\Infrastructure\Imports;

use App\Domain\EntryFields;
use App\Domain\ImportedEntry;

use function Safe\preg_match;
use function Safe\preg_replace;

/**
 * Goodreads' library export (My Books → Import and export → Export Library:
 * `goodreads_library_export.csv`): one book a row, with its Goodreads id (the link, and the source
 * id `goodreads:<id>`), authors, binding, years, the owner's stars (1–5; 0: not rated), the date
 * read, the exclusive shelf (the status), the review (the note, made one line) and the read count.
 *
 * Which title slot: the title is the owner's edition, in any language; one with a Hungarian
 * accented letter goes to the Hungarian title, any other to the original (a guess the owner can
 * correct).
 */
final readonly class GoodreadsExport
{
    private const array REQUIRED = ['Book Id', 'Title', 'Author', 'My Rating', 'Exclusive Shelf'];

    /** @return list<ImportedEntry>|string the entries, or why the bytes are no Goodreads export */
    public static function entries(string $bytes): array|string
    {
        $rows = Csv::rows($bytes, self::REQUIRED);
        if ($rows === null) {
            return 'not a Goodreads library export (no ' . implode(', ', self::REQUIRED) . ' columns)';
        }
        $entries = [];
        foreach ($rows as $row) {
            if (preg_match('/^\d+$/', $row['Book Id']) !== 1 || $row['Title'] === '') {
                continue;
            }
            $id = $row['Book Id'];
            $title = $row['Title'];
            $hungarian = preg_match('/[áéíóöőúüűÁÉÍÓÖŐÚÜŰ]/u', $title) === 1;
            $status = self::status($row['Exclusive Shelf']);
            $stars = (int) $row['My Rating'];
            $readCount = (int) ($row['Read Count'] ?? '0');
            $entries[] = new ImportedEntry(["goodreads:$id"], new EntryFields(
                kind: 'book',
                hungarianTitle: $hungarian ? $title : null,
                originalTitle: $hungarian ? null : $title,
                format: self::blank($row['Binding'] ?? ''),
                year: self::year($row['Original Publication Year'] ?? '') ?? self::year($row['Year Published'] ?? ''),
                creators: array_values(array_filter(
                    array_map(trim(...), [$row['Author'], ...explode(',', $row['Additional Authors'] ?? '')]),
                    static fn (string $name): bool => trim($name) !== '',
                )),
                links: [['site' => 'goodreads', 'url' => "https://www.goodreads.com/book/show/$id"]],
                status: $status,
                ratingScore: $stars > 0 ? $stars : null,
                ratingScale: 5,
                note: self::line($row['My Review'] ?? ''),
                finishedOn: self::date($row['Date Read'] ?? ''),
                times: $status === 'finished' ? max(1, $readCount) : max(0, $readCount),
            ), $status !== 'want_to' || mb_strtolower($row['Exclusive Shelf']) === 'to-read');
        }

        return $entries;
    }

    /** read, currently-reading, to-read; a custom shelf by what its name says */
    private static function status(string $shelf): string
    {
        $shelf = mb_strtolower($shelf);

        return match (true) {
            $shelf === 'read' => 'finished',
            $shelf === 'currently-reading' => 'in_progress',
            preg_match('/not-finish|dnf|abandon|dropped/', $shelf) === 1 => 'dropped',
            preg_match('/on-hold|paused/', $shelf) === 1 => 'paused',
            default => 'want_to',
        };
    }

    private static function year(string $year): ?int
    {
        return preg_match('/^\d{4}$/', $year) === 1 ? (int) $year : null;
    }

    /** `2024/03/15` → `2024-03-15` */
    private static function date(string $date): ?string
    {
        return preg_match('#^(\d{4})/(\d{2})/(\d{2})$#', $date, $parts) === 1 && isset($parts[1], $parts[2], $parts[3])
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            ? "$parts[1]-$parts[2]-$parts[3]"
            : null;
    }

    /** the review as one line of at most 500 characters (its HTML line breaks made spaces) */
    private static function line(string $text): ?string
    {
        $line = trim(preg_replace('/\s+/u', ' ', strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], ' ', $text))));
        if ($line === '') {
            return null;
        }

        return mb_strlen($line) > 500 ? mb_substr($line, 0, 499) . '…' : $line;
    }

    private static function blank(string $text): ?string
    {
        return $text === '' ? null : $text;
    }
}
