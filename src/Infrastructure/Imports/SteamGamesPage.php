<?php

declare(strict_types=1);

namespace App\Infrastructure\Imports;

use App\Domain\EntryFields;
use App\Domain\ImportedEntry;

use function Safe\preg_match;
use function Safe\preg_match_all;
use function Safe\preg_split;

/**
 * The owner's Steam games, from the profile's "Games" page saved by Chrome as one file (Save as
 * → "Webpage, Single File": MHTML; Steam has no export, and a plain HTML save is empty because
 * scripts draw the list). One game per store link with its name: the Steam app id (the link, and
 * the source id `steam:<id>`), the name (the original title), and, when shown, the total playtime
 * and the day last played. No ratings and no "finished" there: a game never played is `want_to`,
 * a played one `paused`, its playtime in the progress line (`plan/media-plan.md`, decision 6).
 * The page's class names change with Steam's builds, so only the links and the labels are read.
 */
final readonly class SteamGamesPage
{
    /** @return list<ImportedEntry>|string the entries, or why the bytes are no saved Steam games page */
    public static function entries(string $bytes): array|string
    {
        $html = self::html($bytes);
        if (
            $html === null
            || (!str_contains($html, 'steamcommunity.com') && !str_contains($html, 'store.steampowered.com'))
        ) {
            return 'not a saved Steam games page (save the profile\'s Games page as "Webpage, Single File")';
        }
        preg_match_all(
            '#<a href="https://store\.steampowered\.com/app/(\d+)/?"[^>]*>([^<]+)</a>(?=(.{0,600}))#s',
            $html,
            $games,
            PREG_SET_ORDER,
        );
        $entries = [];
        $seen = [];
        foreach ($games as [, $id, $name, $after]) {
            $name = trim(html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($name === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            // what follows the name, up to the next game's link
            $after = explode('store.steampowered.com/app/', $after)[0];
            $played = self::label($after, 'TOTAL PLAYED');
            $last = self::label($after, 'LAST PLAYED');
            $entries[] = new ImportedEntry(["steam:$id"], new EntryFields(
                kind: 'game',
                originalTitle: $name,
                links: [['site' => 'steam', 'url' => "https://store.steampowered.com/app/$id"]],
                status: $played === null ? 'want_to' : 'paused',
                progress: $played === null ? null : str_replace(',', '.', $played) . ' played'
                    . ($last === null ? '' : ", last played $last"),
                times: 0,
            ));
        }

        return $entries === [] ? 'no games found on the page' : $entries;
    }

    /** The page's HTML: the MHTML file's HTML part, decoded; a plain HTML file as it is. */
    private static function html(string $bytes): ?string
    {
        if (preg_match('/boundary="?([^"\r\n;]+)"?/i', $bytes, $boundary) !== 1 || !isset($boundary[1])) {
            return str_contains($bytes, '<html') ? $bytes : null;
        }
        foreach (explode('--' . $boundary[1], $bytes) as $part) {
            $split = preg_split('/\r?\n\r?\n/', $part, 2);
            if (count($split) < 2 || preg_match('#content-type:\s*text/html#i', $split[0]) !== 1) {
                continue;
            }

            return preg_match('/content-transfer-encoding:\s*quoted-printable/i', $split[0]) === 1
                ? quoted_printable_decode($split[1])
                : $split[1];
        }

        return null;
    }

    /** The text after a label (`TOTAL PLAYED</span>778,7 hours<`), if the game shows it. */
    private static function label(string $html, string $label): ?string
    {
        return preg_match('#' . $label . '</span>\s*([^<]+)<#', $html, $value) === 1
            && isset($value[1]) && trim($value[1]) !== ''
            ? trim(html_entity_decode($value[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            : null;
    }
}
