<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ImportExport\Data\ExportToImport;
use App\Application\ImportExport\ImportExport;
use App\Domain\EntryFields;
use App\Domain\ImportedEntry;
use App\Domain\Source;
use App\Infrastructure\InMemory\InMemoryExports;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Turnout\Pipelines;

/**
 * Steps more than one feature uses: what an export has, and an export imported before the
 * scenario's use case. An export is given as the entries it reads as (the readers of each
 * source's file are unit-tested on their own).
 */
final class ExportsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryExports $exports,
        private readonly LastResult $lastResult,
    ) {
    }

    /** Columns: source id, kind, title, status (`want to`), rating (blank: none) and, if given, rated on. */
    #[Given('/^the export "([^"]+)" has$/')]
    public function theExportHas(string $path, TableNode $table): void
    {
        $this->exports->files[$path] = array_map(
            static fn (array $row): ImportedEntry => new ImportedEntry([$row['source id']], new EntryFields(
                kind: trim($row['kind']),
                originalTitle: $row['title'],
                status: Owner::status($row['status']),
                ratingScore: $row['rating'] === '' ? null : (int) $row['rating'],
                ratingScale: 10,
                ratedOn: ($row['rated on'] ?? '') === '' ? null : $row['rated on'],
            )),
            $table->getColumnsHash(),
        );
    }

    #[Given('/^the owner imported "([^"]+)"$/')]
    public function theOwnerImported(string $path): void
    {
        $this->lastResult->value = $this->pipelines->run(
            ImportExport::class,
            new ExportToImport($path, Source::ImdbRatings),
        );
    }
}
