<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ImportExport\Data\ExportToImport;
use App\Application\ImportExport\Data\ImportResult;
use App\Application\ImportExport\ImportExport;
use App\Domain\EntryFields;
use App\Domain\ImportedEntry;
use App\Domain\NoSuchExport;
use App\Domain\Source;
use App\Domain\UnreadableExport;
use App\Infrastructure\InMemory\InMemoryExports;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * The steps of the ImportExport use case (features/import_export.feature). An export is given as
 * the entries it reads as (the readers of each source's file are unit-tested on their own).
 */
final class ImportExportContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryExports $exports,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('/^the export "([^"]+)" has$/')]
    public function theExportHas(string $path, TableNode $table): void
    {
        $this->exports->files[$path] = array_map(
            static fn (array $row): ImportedEntry => new ImportedEntry([$row['source id']], new EntryFields(
                kind: trim($row['kind']),
                originalTitle: $row['title'],
                status: $row['status'],
                ratingScore: $row['rating'] === '' ? null : (int) $row['rating'],
                ratingScale: 10,
            )),
            $table->getColumnsHash(),
        );
    }

    #[Given('/^the file "([^"]+)" is no export$/')]
    public function theFileIsNoExport(string $path): void
    {
        $this->exports->files[$path] = 'not an IMDb ratings export';
    }

    #[Given('/^the owner imported "([^"]+)"$/')]
    #[When('/^the owner imports "([^"]+)"$/')]
    public function theOwnerImports(string $path): void
    {
        $this->lastResult->value = $this->pipelines->run(
            ImportExport::class,
            new ExportToImport($path, Source::ImdbRatings),
        );
    }

    #[Then('/^(\d+) entries were read, (\d+) added and (\d+) already there$/')]
    public function entriesWereRead(int $read, int $added, int $alreadyThere): void
    {
        $result = $this->lastResult->value;
        Assert::isInstanceOf($result, ImportResult::class);
        Assert::same([$result->read, $result->added, $result->alreadyThere], [$read, $added, $alreadyThere]);
    }

    #[Then('/^(\d+) was left out because of its "([^"]+)"$/')]
    public function wasLeftOut(int $skipped, string $field): void
    {
        $result = $this->lastResult->value;
        Assert::isInstanceOf($result, ImportResult::class);
        Assert::same($result->skipped, $skipped);
        Assert::contains($result->problems[0] ?? '', "$field:");
    }

    #[Then('/^there is no such export$/')]
    public function thereIsNoSuchExport(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NoSuchExport::class);
    }

    #[Then('/^the export is unreadable$/')]
    public function theExportIsUnreadable(): void
    {
        Assert::isInstanceOf($this->lastResult->value, UnreadableExport::class);
    }
}
