<?php

declare(strict_types=1);

namespace App\Application\ImportExport\Data;

use App\Domain\Source;

/**
 * What an import did: entries read from the export, added, already there (by their source ids:
 * an import never changes an entry it has, nor brings back a deleted one), and left out because
 * their fields were not an entry's (the first problems, as text).
 */
final readonly class ImportResult
{
    /** @param list<string> $problems at most 20 */
    public function __construct(
        public Source $source,
        public int $read,
        public int $added,
        public int $alreadyThere,
        public int $skipped,
        public array $problems,
    ) {
    }
}
