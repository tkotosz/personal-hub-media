<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Infrastructure\Imports\GoodreadsExport;
use App\Infrastructure\InMemory\InMemoryEntries;
use App\Infrastructure\InMemory\InMemoryExports;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores; the contract's endpoints answered, and an entry added
 * and read back through GraphQL. The rules are the features', the answers the port tests'.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = $kernel->handle(Requests::get('/metrics'));
        $tools = $kernel->handle(Requests::get('/mcp-tools/admin.graphql'));

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertStringContainsString("media_outbox_pending 0\n", (string) $metrics->getBody());
        self::assertStringContainsString("media_entries_total 0\n", (string) $metrics->getBody());
        self::assertSame('application/graphql; charset=utf-8', $tools->getHeaderLine('content-type'));
        self::assertStringContainsString('@mcpTool(name: "media_history"', (string) $tools->getBody());
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    public function testGoodreadsFollowIsOptInAndNeverRestoresOrRemovesBooks(): void
    {
        $kernel = TestContainer::kernel();
        $exports = $kernel->container()->get(InMemoryExports::class);
        $entries = $kernel->container()->get(InMemoryEntries::class);
        $path = 'media/imports/fixture.csv';
        $header = "Book Id,Title,Author,My Rating,Exclusive Shelf,Date Read,Read Count\n";
        $before = GoodreadsExport::entries($header . "1,A,B,3,read,2024/03/15,2\n2,C,D,0,to-read,,0\n3,E,F,0,read,,1");
        self::assertIsArray($before);
        $exports->files[$path] = $before;
        $import = static fn (string $operation): mixed => Responses::json($kernel->handle(
            Requests::json('/graphql/admin', [
                'query' => 'mutation { ' . $operation . '(input: {path: "' . $path . '"}) {'
                    . ' import { added updated goneFromSource problems } } }',
            ]),
        ));
        $manual = 'importGoodreadsExport';
        $follow = 'followGoodreadsExport';
        $import($manual);
        $binned = $entries->withSourceId('goodreads:2');
        self::assertNotNull($binned);
        $entries->delete($binned->id, new DateTimeImmutable());
        $after = GoodreadsExport::entries($header . "1,X,Y,5,read,2025/03/15,1\n2,C,D,4,read,,1\n4,E,F,0,read,,1");
        self::assertIsArray($after);
        $exports->files[$path] = $after;
        $import($manual);
        self::assertSame(3, $entries->withSourceId('goodreads:1')?->details->rating?->score);
        $summary = ['added' => 0, 'updated' => 1, 'goneFromSource' => 1,
            'problems' => [
                'goodreads:1: kept a different finish date',
                'goodreads:3: missing from library, check for a different edition',
            ]];
        self::assertSame(['data' => [$follow => ['import' => $summary]]], $import($follow));
        $details = $entries->withSourceId('goodreads:1')->details;
        self::assertSame(5, $details->rating?->score);
        self::assertSame('2024-03-15', $details->finishedOn?->asString());
        self::assertSame(2, $details->times);
        self::assertNotNull($entries->get($binned->id)?->deletedAt);
        $summary['updated'] = 0;
        self::assertSame(['data' => [$follow => ['import' => $summary]]], $import($follow));
    }

    public function testAnEntryAddedIsInTheHistory(): void
    {
        $kernel = TestContainer::kernel();

        $kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation { createMediaEntry(input: {kind: ANIME, originalTitle: "Hoshi no Umi", '
                . 'status: FINISHED, rating: {score: 9}}) { entry { id } } }',
        ]));
        $history = $kernel->handle(Requests::json('/graphql/admin', ['query' => '{ mediaHistory }']));

        self::assertSame(['data' => ['mediaHistory' => "1 entries "
            . "(kind | titles | year | status | rating out of 10 | progress | note)\n"
            . "anime | Hoshi no Umi | finished | 9/10\n"]], Responses::json($history));
    }
}
