<?php

declare(strict_types=1);

namespace App\Application\ApplySteamGame;

use App\Application\ApplySteamGame\Component\CheckSteamGame;
use App\Application\ApplySteamGame\Component\FollowSteamGame;
use App\Application\ApplySteamGame\Data\AppliedGame;
use App\Application\ApplySteamGame\Data\SteamGameToApply;
use App\Domain\InvalidEntry;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: one game the owner has on Steam (new there, or its playtime changed; read by the
 * sync service) applied to the hub, which follows Steam. A game the hub lacks is added; one it has
 * gets Steam's playtime when it differs; one in the bin is left there. Applying the same game
 * again changes nothing.
 */
final readonly class ApplySteamGame
{
    /** @return Pipeline<SteamGameToApply, AppliedGame, InvalidEntry|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SteamGameToApply::class, 'Apply Steam game')
            ->pipe(CheckSteamGame::class)
            ->pipe(FollowSteamGame::class);
    }
}
