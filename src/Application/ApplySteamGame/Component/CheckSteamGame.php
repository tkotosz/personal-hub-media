<?php

declare(strict_types=1);

namespace App\Application\ApplySteamGame\Component;

use App\Application\ApplySteamGame\Data\SteamGameToApply;
use App\Domain\InvalidEntry;
use App\Domain\SteamGame;
use Tkotosz\NoThrow\NoThrow;

/** The game checked: a Steam game, or every problem with its values. */
final readonly class CheckSteamGame
{
    #[NoThrow]
    public function __invoke(SteamGameToApply $given): SteamGame|InvalidEntry
    {
        return SteamGame::from(
            appId: $given->appId,
            name: $given->name,
            playtimeMinutes: $given->playtimeMinutes,
            lastPlayed: $given->lastPlayed,
        );
    }
}
