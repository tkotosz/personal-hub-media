<?php

declare(strict_types=1);

namespace App\Application\ImportExport\Component;

use App\Application\ImportExport\Data\ExportRead;
use App\Application\ImportExport\Data\ImportResult;
use App\Domain\Entries;
use App\Domain\EntryDetails;
use Psr\Clock\ClockInterface;

/**
 * The export's entries the service does not have yet (by their source ids, deleted ones
 * included) checked and added, each announced; the others counted. An entry whose fields are not
 * an entry's is left out and its problem noted. The store can be down: that throws (what was
 * added before stays: running the import again adds the rest).
 */
final readonly class AddNewEntries
{
    private const int PROBLEMS = 20;

    public function __construct(private Entries $entries, private ClockInterface $clock)
    {
    }

    public function __invoke(ExportRead $export): ImportResult
    {
        $added = 0;
        $alreadyThere = 0;
        $skipped = 0;
        $problems = [];
        $at = $this->clock->now();
        foreach ($export->entries as $imported) {
            if ($this->entries->knownSourceIds($imported->sourceIds) !== []) {
                ++$alreadyThere;
                continue;
            }
            $details = EntryDetails::from($imported->fields);
            if (!$details instanceof EntryDetails) {
                ++$skipped;
                if (count($problems) < self::PROBLEMS) {
                    $problems[] = $imported->sourceIds[0] . ': ' . implode('; ', array_map(
                        static fn (string $field, string $problem): string => "$field: $problem",
                        array_keys($details->problems),
                        $details->problems,
                    ));
                }
                continue;
            }
            $this->entries->add($details, $imported->sourceIds, $at);
            ++$added;
        }

        return new ImportResult($export->source, count($export->entries), $added, $alreadyThere, $skipped, $problems);
    }
}
