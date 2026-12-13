<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Domain\Entry;

/**
 * The history as plain text for Claude: a count, then one line per entry, by kind and title:
 * `anime | An Anime Title | 2013 | finished | 9/10 | 25/25 episodes | note`, the titles joined
 * with ` / `, empty parts left out. Compact enough to hand the whole history over at once.
 */
final readonly class HistoryText
{
    /** @param list<Entry> $entries */
    public static function of(array $entries): string
    {
        $lines = [count($entries) . ' entries (kind | titles | year | status | rating out of 10 | progress | note)'];
        foreach ($entries as $entry) {
            $details = $entry->details;
            $rating = $details->rating === null ? null : self::number($details->rating->outOfTen()) . '/10';
            $lines[] = implode(' | ', array_filter([
                $details->kind->value,
                implode(' / ', $details->titles->all()),
                $details->year === null ? null : (string) $details->year,
                str_replace('_', ' ', $details->status->value) . ($details->times > 1 ? " ×$details->times" : ''),
                $rating,
                $details->progress,
                $details->note,
            ], static fn (?string $part): bool => $part !== null && $part !== ''));
        }

        return implode("\n", $lines) . "\n";
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }
}
