<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** An entry's titles: Hungarian, English and in its original language; any may be missing, not all. */
final readonly class Titles
{
    public const int MAX = 300;

    #[NoThrow]
    private function __construct(public ?string $hungarian, public ?string $english, public ?string $original)
    {
    }

    /**
     * The titles (blank ones left out, spaces trimmed), or what is wrong with them.
     *
     * @return self|non-empty-array<string, string>
     */
    #[NoThrow]
    public static function from(?string $hungarian, ?string $english, ?string $original): self|array
    {
        $titles = ['hungarianTitle' => $hungarian, 'englishTitle' => $english, 'originalTitle' => $original];
        $problems = [];
        foreach ($titles as $field => $title) {
            $titles[$field] = $title === null || trim($title) === '' ? null : trim($title);
            if ($titles[$field] !== null && mb_strlen($titles[$field]) > self::MAX) {
                $problems[$field] = 'a title is at most ' . self::MAX . ' characters';
            }
        }
        if (array_filter($titles, static fn (?string $title): bool => $title !== null) === []) {
            $problems['titles'] = 'an entry has a Hungarian, an English or an original title';
        }

        return $problems !== []
            ? $problems
            : new self($titles['hungarianTitle'], $titles['englishTitle'], $titles['originalTitle']);
    }

    /** The title to show: Hungarian, else English, else the original. */
    #[NoThrow]
    public function shown(): string
    {
        return $this->hungarian ?? $this->english ?? $this->original ?? '';
    }

    /** @return list<string> every title, each once, in that order */
    #[NoThrow]
    public function all(): array
    {
        return array_values(array_unique(array_filter(
            [$this->hungarian, $this->english, $this->original],
            static fn (?string $title): bool => $title !== null,
        )));
    }
}
