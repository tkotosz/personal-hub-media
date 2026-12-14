<?php

declare(strict_types=1);

namespace App\Application\ListEntries\ReadModel;

/**
 * Text made comparable for finding words in it: lower case, accented letters as their plain ones
 * ("Ő" and "ö" both as "o"). PostgreSQL does the same with `translate(lower(…), FROM, TO)`.
 */
final readonly class Folding
{
    /** the accented letters, both cases… */
    public const string FROM = 'áàâäãåéèêëíìîïóòôöõőøúùûüűýñçÁÀÂÄÃÅÉÈÊËÍÌÎÏÓÒÔÖÕŐØÚÙÛÜŰÝÑÇ';

    /** …and their plain letters, in the same places */
    public const string TO = 'aaaaaaeeeeiiiiooooooouuuuuyncaaaaaaeeeeiiiiooooooouuuuuync';

    public static function fold(string $text): string
    {
        return strtr(mb_strtolower($text), self::pairs());
    }

    /** @return array<string, string> each accented letter and its plain one */
    private static function pairs(): array
    {
        return array_combine(mb_str_split(self::FROM), str_split(self::TO));
    }
}
