<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A page about the entry elsewhere: the site's short id (`imdb`, `myanimelist`) and the address. */
final readonly class Link
{
    #[NoThrow]
    private function __construct(public string $site, public string $url)
    {
    }

    /** The link, or what is wrong with it. */
    #[NoThrow]
    public static function from(string $site, string $url): self|string
    {
        // PHP's own preg_match: a fixed pattern, never false (the safe one throws, which the domain does not)
        // @phpstan-ignore theCodingMachineSafe.function
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,29}$/', $site) !== 1) {
            return 'a link\'s site is a short id: a-z, 0-9 and -, at most 30 characters';
        }
        // @phpstan-ignore theCodingMachineSafe.function
        if (preg_match('#^https?://[^\s/]+\.[^\s/]+(/\S*)?$#', $url) !== 1 || strlen($url) > 2000) {
            return 'a link\'s address is an http or https URL';
        }

        return new self($site, $url);
    }
}
