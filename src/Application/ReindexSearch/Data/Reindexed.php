<?php

declare(strict_types=1);

namespace App\Application\ReindexSearch\Data;

/** The result: how many entries were announced again; null when the request was not for this service. */
final readonly class Reindexed
{
    public function __construct(public ?int $count)
    {
    }
}
