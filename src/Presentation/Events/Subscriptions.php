<?php

declare(strict_types=1);

namespace App\Presentation\Events;

/**
 * The events the service listens to: its queue on the `events` exchange (named after the service;
 * the platform lets its broker user use only `media` and `media.*`) and the routing key patterns
 * bound to it: the search service's requests to send every search document again
 * (personal-hub `contract/search.md`, "Reindexing"). `db:migrate` declares them; the worker
 * consumes them.
 */
final readonly class Subscriptions
{
    public const string QUEUE = 'media';

    /** @var list<string> */
    public const array PATTERNS = ['search.reindex.requested'];
}
