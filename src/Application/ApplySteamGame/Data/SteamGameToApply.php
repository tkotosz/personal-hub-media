<?php

declare(strict_types=1);

namespace App\Application\ApplySteamGame\Data;

/**
 * The command: a Steam game as the sync service's event carries it, every value as text (an
 * empty one: none), not checked yet (`SteamGame::from()` checks it; what each value is is said
 * there).
 */
final readonly class SteamGameToApply
{
    public function __construct(
        public string $appId,
        public string $name,
        public string $playtimeMinutes,
        public string $lastPlayed,
    ) {
    }
}
