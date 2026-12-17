<?php

declare(strict_types=1);

namespace App\Application\AddEntry\Component;

use App\Domain\Entries;
use App\Domain\Entry;
use App\Domain\EntryDetails;
use App\Domain\Kind;
use App\Domain\Status;
use Psr\Clock\ClockInterface;

use function Safe\preg_match;

/** The entry kept (and announced), using IMDb identity for a planned movie. The store can be down: that throws. */
final readonly class SaveNewEntry
{
    public function __construct(private Entries $entries, private ClockInterface $clock)
    {
    }

    public function __invoke(EntryDetails $details): Entry
    {
        if ($details->kind === Kind::Movie && $details->status === Status::WantTo) {
            foreach ($details->links as $link) {
                if (
                    $link->site === 'imdb'
                    && preg_match('~^https://www\.imdb\.com/title/(tt[0-9]+)/?$~D', $link->url, $match) === 1
                ) {
                    $key = 'imdb:' . ($match[1] ?? $link->url);
                    return $this->entries->withSourceId($key)
                        ?? $this->entries->add($details, [$key], $this->clock->now());
                }
            }
        }

        return $this->entries->add($details, [], $this->clock->now());
    }
}
