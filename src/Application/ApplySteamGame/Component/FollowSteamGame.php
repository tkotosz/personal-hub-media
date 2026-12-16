<?php

declare(strict_types=1);

namespace App\Application\ApplySteamGame\Component;

use App\Application\ApplySteamGame\Data\AppliedGame;
use App\Application\ApplySteamGame\Data\GameOutcome;
use App\Domain\Entries;
use App\Domain\EntryDetails;
use App\Domain\InvalidEntry;
use App\Domain\SteamGame;
use Psr\Clock\ClockInterface;

/**
 * The Steam game followed, found by its source id (as the Steam games page's import gives it):
 * - one the hub lacks is added: wanted when never played, else in progress, with its playtime;
 * - one the hub has gets Steam's playtime (`SteamGame::follow()`) when it differs, through the
 *   store, so the change is announced as the owner's are; otherwise it is left as it is;
 * - one in the bin is never touched, nor brought back.
 * The store can be down: that throws.
 */
final readonly class FollowSteamGame
{
    public function __construct(private Entries $entries, private ClockInterface $clock)
    {
    }

    public function __invoke(SteamGame $owned): AppliedGame|InvalidEntry
    {
        $entry = $this->entries->withSourceId($owned->sourceId());
        if ($entry === null) {
            $details = EntryDetails::from($owned->fields());

            return $details instanceof EntryDetails
                ? new AppliedGame(
                    GameOutcome::Added,
                    $this->entries->add($details, [$owned->sourceId()], $this->clock->now()),
                )
                : $details;
        }
        if ($entry->deletedAt !== null) {
            return new AppliedGame(GameOutcome::InBin, $entry);
        }
        $fields = $owned->follow($entry->details->fields());
        if ($fields === null) {
            return new AppliedGame(GameOutcome::Unchanged, $entry);
        }
        $details = EntryDetails::from($fields);
        if (!$details instanceof EntryDetails) {
            return $details;
        }
        $updated = $this->entries->update($entry->id, $details, $this->clock->now());

        // null: moved to the bin since it was read, so left there
        return $updated === null
            ? new AppliedGame(GameOutcome::InBin, $this->entries->get($entry->id) ?? $entry)
            : new AppliedGame(GameOutcome::Updated, $updated);
    }
}
