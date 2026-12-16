<?php

declare(strict_types=1);

namespace App\Application\ApplyMyAnimeListEntry\Component;

use App\Application\ApplyMyAnimeListEntry\Data\AppliedEntry;
use App\Application\ApplyMyAnimeListEntry\Data\Outcome;
use App\Domain\Entries;
use App\Domain\EntryDetails;
use App\Domain\InvalidEntry;
use App\Domain\MyAnimeListEntry;
use Psr\Clock\ClockInterface;

/**
 * The MyAnimeList entry followed, found by its source id (as the list export's import gives it):
 * - one the hub lacks is added, with everything MyAnimeList gives;
 * - one the hub has is changed in what MyAnimeList owns (`MyAnimeListEntry::follow()`), when it
 *   differs, through the store, so the change is announced as the owner's are; otherwise it is
 *   left as it is;
 * - one in the bin is never touched, nor brought back.
 * The store can be down: that throws.
 */
final readonly class FollowListEntry
{
    public function __construct(private Entries $entries, private ClockInterface $clock)
    {
    }

    public function __invoke(MyAnimeListEntry $listed): AppliedEntry|InvalidEntry
    {
        $entry = $this->entries->withSourceId($listed->sourceId());
        if ($entry === null) {
            $details = EntryDetails::from($listed->fields());

            return $details instanceof EntryDetails
                ? new AppliedEntry(
                    Outcome::Added,
                    $this->entries->add($details, [$listed->sourceId()], $this->clock->now()),
                )
                : $details;
        }
        if ($entry->deletedAt !== null) {
            return new AppliedEntry(Outcome::InBin, $entry);
        }
        $fields = $listed->follow($entry->details->fields());
        if ($fields === null) {
            return new AppliedEntry(Outcome::Unchanged, $entry);
        }
        $details = EntryDetails::from($fields);
        if (!$details instanceof EntryDetails) {
            return $details;
        }
        $updated = $this->entries->update($entry->id, $details, $this->clock->now());

        // null: moved to the bin since it was read, so left there
        return $updated === null
            ? new AppliedEntry(Outcome::InBin, $this->entries->get($entry->id) ?? $entry)
            : new AppliedEntry(Outcome::Updated, $updated);
    }
}
