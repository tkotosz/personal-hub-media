<?php

declare(strict_types=1);

namespace App\Infrastructure\Events;

use App\Domain\Entry;

/**
 * An entry as a search document (personal-hub `contract/search.md`): of the type of its kind
 * (`movie`, `anime`, …), titled by the title shown, every title, the creators, the format, the
 * year and the note as its text, linked to its admin page, dated by when it was finished or
 * rated, with its kind and status as keywords.
 */
final readonly class SearchDocument
{
    /** @return array<string, mixed> the `data` of `media.searchDocument.updated` */
    public static function of(Entry $entry): array
    {
        $details = $entry->details;
        $text = implode("\n", array_filter([
            implode(' / ', $details->titles->all()),
            implode(', ', $details->creators),
            $details->format,
            $details->year === null ? null : (string) $details->year,
            $details->note,
        ], static fn (?string $line): bool => $line !== null && $line !== ''));
        $date = $details->finishedOn?->asString() ?? $details->ratedOn?->asString();

        return array_filter([
            'type' => $details->kind->value,
            'id' => $entry->id,
            'title' => mb_substr($details->titles->shown(), 0, 300),
            'text' => $text === '' ? null : mb_substr($text, 0, 20000),
            'link' => '/media/' . $entry->id,
            'date' => $date === null ? null : self::day($date),
            'keywords' => [$details->kind->value, str_replace('_', ' ', $details->status->value)],
        ], static fn (mixed $value): bool => $value !== null);
    }

    /** a partial date as the start of its day, month or year, UTC (`2024` → `2024-01-01T00:00:00.000Z`) */
    private static function day(string $date): string
    {
        $parts = explode('-', $date) + [1 => '01', 2 => '01'];

        return sprintf('%s-%s-%sT00:00:00.000Z', $parts[0], $parts[1], $parts[2]);
    }
}
