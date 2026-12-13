<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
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
