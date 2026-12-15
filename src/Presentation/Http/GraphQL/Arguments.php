<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Application\ListEntries\ReadModel\EntryOrder;
use App\Domain\EntryFields;
use App\Domain\Kind;
use App\Domain\Status;

/**
 * GraphQL's arguments made into the use cases' commands: enums (`IN_PROGRESS`) into the domain's
 * values (`in_progress`), an entry's input into its fields, and which fields an update names
 * (a field given as null is named: it is cleared).
 */
final readonly class Arguments
{
    /** the input's field names that are an entry's fields by the same name (`rating` stands for both of its parts) */
    private const array FIELDS = EntryFields::NAMES;

    /** @param array<string, mixed> $args */
    public static function string(array $args, string $name): string
    {
        $value = $args[$name] ?? null;

        return is_string($value) || is_int($value) ? (string) $value : '';
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public static function input(array $args): array
    {
        $input = $args['input'] ?? null;
        if (!is_array($input)) {
            return [];
        }
        $named = [];
        foreach ($input as $name => $value) {
            $named[(string) $name] = $value;
        }

        return $named;
    }

    /** @param array<string, mixed> $args */
    public static function filter(array $args): EntryFilter
    {
        return new EntryFilter(
            array_values(array_filter(array_map(
                static fn (string $kind): ?Kind => Kind::tryFrom(strtolower($kind)),
                self::strings($args['kinds'] ?? null),
            ))),
            array_values(array_filter(array_map(
                static fn (string $status): ?Status => Status::tryFrom(strtolower($status)),
                self::strings($args['statuses'] ?? null),
            ))),
            is_int($args['minOutOfTen'] ?? null) || is_float($args['minOutOfTen'] ?? null)
                ? (float) $args['minOutOfTen']
                : null,
            ($args['deleted'] ?? false) === true,
            is_string($args['text'] ?? null) && trim($args['text']) !== '' ? trim($args['text']) : null,
        );
    }

    /** @param array<string, mixed> $args the day `finishedFrom` names, as given (the use case reads it) */
    public static function finishedFrom(array $args): ?string
    {
        return self::text($args['finishedFrom'] ?? null);
    }

    /** @param array<string, mixed> $args */
    public static function order(array $args): EntryOrder
    {
        return match (self::string($args, 'order')) {
            'TITLE' => EntryOrder::Title,
            'RATING' => EntryOrder::Rating,
            'FINISHED' => EntryOrder::Finished,
            default => EntryOrder::Added,
        };
    }

    /** @param array<string, mixed> $input */
    public static function fields(array $input): EntryFields
    {
        $rating = is_array($input['rating'] ?? null) ? $input['rating'] : null;

        return new EntryFields(
            self::enum($input['kind'] ?? null),
            self::text($input['hungarianTitle'] ?? null),
            self::text($input['englishTitle'] ?? null),
            self::text($input['originalTitle'] ?? null),
            self::text($input['format'] ?? null),
            is_int($input['year'] ?? null) ? $input['year'] : null,
            self::strings($input['creators'] ?? null),
            self::links($input['links'] ?? null),
            self::enum($input['status'] ?? null),
            is_int($rating['score'] ?? null) ? $rating['score'] : null,
            is_int($rating['scale'] ?? null) ? $rating['scale'] : ($rating === null ? null : 10),
            self::text($input['note'] ?? null),
            self::text($input['progress'] ?? null),
            self::text($input['startedOn'] ?? null),
            self::text($input['finishedOn'] ?? null),
            self::text($input['ratedOn'] ?? null),
            is_int($input['times'] ?? null) ? $input['times'] : null,
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return list<string> the entry's fields the input names
     */
    public static function given(array $input): array
    {
        return array_values(array_filter(
            self::FIELDS,
            static fn (string $name): bool => array_key_exists($name, $input),
        ));
    }

    private static function enum(mixed $value): ?string
    {
        return is_string($value) ? strtolower($value) : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    /** @return list<array{site: string, url: string}> */
    private static function links(mixed $value): array
    {
        $links = [];
        foreach (is_array($value) ? $value : [] as $link) {
            if (is_array($link) && is_string($link['site'] ?? null) && is_string($link['url'] ?? null)) {
                $links[] = ['site' => $link['site'], 'url' => $link['url']];
            }
        }

        return $links;
    }
}
