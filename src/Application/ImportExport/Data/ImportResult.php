<?php

declare(strict_types=1);

namespace App\Application\ImportExport\Data;

use App\Domain\Source;

/**
 * What an import did, each entry read from the export counted once: added, updated to follow the
 * source (only when following it), already there and left as they are (by their source ids: an
 * import adds nothing twice, and never brings back a deleted entry), and left out because their
 * fields were not an entry's (the first problems, as text). Following a source also counts the
 * entries the hub has from it that its export no longer lists (gone from the source: kept).
 */
final readonly class ImportResult
{
    /** @param list<string> $problems at most 20 */
    public function __construct(
        public Source $source,
        public int $read,
        public int $added,
        public int $updated,
        public int $alreadyThere,
        public int $skipped,
        public int $goneFromSource,
        public array $problems,
    ) {
    }
}
