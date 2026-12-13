<?php

declare(strict_types=1);

namespace App\Tests\Ports\Events;

use App\Application\ReindexSearch\Data\Reindexed;
use App\Application\ReindexSearch\Data\ReindexRequested;
use App\Application\ReindexSearch\ReindexSearch;
use App\Presentation\Events\HandleEvent;
use App\Tests\TestContainer;
use CloudEvents\V1\CloudEvent;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/**
 * A port test of the way in for events: the search service's reindex request made into the use
 * case's command, handled once (a repeat skipped), and a use case that broke thrown, so the message
 * stays on the queue.
 */
final class HandleEventTest extends TestCase
{
    public function testTheRequestIsTheCommandAndARepeatIsSkipped(): void
    {
        $received = [];
        $reindex = Pipeline::for(ReindexRequested::class)->pipe(
            static function (ReindexRequested $request) use (&$received): Reindexed {
                $received[] = $request;

                return new Reindexed(0);
            },
        );
        $handle = self::handler($reindex);
        $event = self::request('e1', ['reindexId' => 'r1', 'services' => ['media']]);
        $everyone = self::request('e2', ['reindexId' => 'r2', 'services' => null]);

        $handle($event);
        $handle($event);
        $handle($everyone);

        self::assertEquals([new ReindexRequested('r1', ['media']), new ReindexRequested('r2', null)], $received);
    }

    public function testAUseCaseThatBrokeThrows(): void
    {
        $broke = new BrokenPipe(new RuntimeException('database down'), 'AnnounceAll');
        $handle = self::handler(StandIn::giving($broke));

        try {
            $handle(self::request('e1', ['reindexId' => 'r1', 'services' => null]));
            self::fail('The failure was swallowed');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('database down', $e->getMessage());
        }
    }

    /** @param array<string, mixed> $data */
    private static function request(string $id, array $data): CloudEvent
    {
        return new CloudEvent($id, 'search', 'search.reindex.requested', $data);
    }

    /** @param StandIn|Pipeline<ReindexRequested, Reindexed, BrokenPipe> $reindex */
    private static function handler(StandIn|Pipeline $reindex): HandleEvent
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec(
            'CREATE TABLE processed_events (consumer TEXT, event_id TEXT, processed_at TEXT, '
            . 'PRIMARY KEY (consumer, event_id))',
        );

        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([ReindexSearch::class => $reindex]),
            Deduplication::class => new Deduplication($pdo),
        ])->get(HandleEvent::class);
    }
}
