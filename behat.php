<?php

declare(strict_types=1);

use App\Tests\Application\AddEntryContext;
use App\Tests\Application\ApplyMyAnimeListEntryContext;
use App\Tests\Application\ApplySteamGameContext;
use App\Tests\Application\ChangeEntryContext;
use App\Tests\Application\DeleteEntryContext;
use App\Tests\Application\EntriesContext;
use App\Tests\Application\ExportsContext;
use App\Tests\Application\FollowExportContext;
use App\Tests\Application\ImportExportContext;
use App\Tests\Application\ListEntriesContext;
use App\Tests\Application\ReadHistoryContext;
use App\Tests\Application\ReindexSearchContext;
use App\Tests\TestContainer;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

// The application tests: the scenarios of features/ (one feature per use case), in the business's
// words, run through the use cases on the application's own container with the in-memory adapters
// (TestContainer, made anew for each scenario). Behat gives each context, and each step, the
// services they name by type (`autowire`). Every context is listed here: the shared ones first,
// then one per use case. The ways in are tested with PHPUnit (tests/Ports/), the export readers
// with unit tests (tests/Unit/Imports/).
return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            EntriesContext::class,
            ExportsContext::class,
            AddEntryContext::class,
            ApplyMyAnimeListEntryContext::class,
            ApplySteamGameContext::class,
            ChangeEntryContext::class,
            DeleteEntryContext::class,
            FollowExportContext::class,
            ImportExportContext::class,
            ListEntriesContext::class,
            ReadHistoryContext::class,
            ReindexSearchContext::class,
        ),
    ),
);
