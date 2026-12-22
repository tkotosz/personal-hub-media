<?php

declare(strict_types=1);

use App\Application\ListEntries\ReadModel\ListedEntries;
use App\Domain\Entries;
use App\Domain\Exports;
use App\Infrastructure\Events\CorrelationIdExtension;
use App\Infrastructure\Imports\FilesExports;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresEntries;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use App\Presentation\Http\Middleware;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Actor\Actor;
use PersonalHub\Sdk\Actor\ActorExtension;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use PersonalHub\Sdk\Purge\PurgeRunner;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpUrl;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Tkotosz\CloudEventsOutbox\SystemClock;
use Tkotosz\CloudEventsOutbox\TraceContext;
use Tkotosz\Container\Container;
use Tkotosz\PersonalHubFlysystem\FilesServiceAdapter;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables (personal-hub's bin/add-service writes DATABASE_URL,
// MESSAGE_BROKER_URL and SERVICE_TOKEN into .env.docker; compose.yaml passes them on, and FILES_URL).

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (personal-hub's bin/add-service writes it; make setup)");

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database and the message broker (the broker only for the worker and the migrations)
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
    AMQPChannel::class => static fn (Container $c): AMQPChannel => AmqpUrl::channel(
        $required($c, 'MESSAGE_BROKER_URL'),
    ),

    // the entries, kept and read in PostgreSQL; purged daily when deleted 30 days ago
    Entries::class => PostgresEntries::class,
    ListedEntries::class => PostgresEntries::class,
    ClockInterface::class => SystemClock::class,
    PurgeRunner::class => static fn (Container $c): PurgeRunner => new PurgeRunner(
        [$c->get(PostgresEntries::class)],
        $c->get(ClockInterface::class),
        $c->get(LoggerInterface::class),
    ),

    // the exports the owner uploads: the service's own folder of the hub's files (media/)
    Exports::class => FilesExports::class,
    FilesystemOperator::class => static fn (Container $c): FilesystemOperator => new Filesystem(new FilesServiceAdapter(
        HttpClient::create(),
        $required($c, 'FILES_URL'),
        $required($c, 'SERVICE_TOKEN'),
        FilesExports::FOLDER,
    )),

    // events: recorded in the outbox table in the change's transaction, with the trace and the
    // request's correlation id; handled once per event (Deduplication)
    EventRecorder::class => static fn (Container $c): EventRecorder => new EventRecorder(
        new PdoOutbox($c->get(PDO::class)),
        'media',
        [new TraceContext(), $c->get(CorrelationIdExtension::class), $c->get(ActorExtension::class)],
    ),
    // who does what is being done (personal-hub contract/events.md): the request's client, or
    // `system` outside a request
    Actor::class => static fn (): Actor => new Actor(),
    Deduplication::class => static fn (Container $c): Deduplication => new Deduplication($c->get(PDO::class)),

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'media',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'media'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values (they may hold personal data), at most 200 a pipeline, the oldest removed
    // first, in var/traces (a volume in compose.yaml). The tests keep none (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (OTEL_* in compose.yaml): a run's span
    // is a child of the span current when it starts (the request's, an event's consumer span)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
