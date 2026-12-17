<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ListEntries\ReadModel\EntryFilter;
use App\Application\ListEntries\ReadModel\EntryOrder;
use App\Application\ListEntries\ReadModel\EntryPage;
use App\Application\ListEntries\ReadModel\Folding;
use App\Application\ListEntries\ReadModel\ListedEntries;
use App\Domain\Entries;
use App\Domain\Entry;
use App\Domain\EntryDetails;
use App\Domain\EntryFields;
use App\Domain\Kind;
use App\Domain\Status;
use App\Infrastructure\Events\SearchDocument;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use PDO;
use PDOException;
use PDOStatement;
use PersonalHub\Sdk\Purge\Purger;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

use function Safe\preg_match;

/**
 * The entries in the service's PostgreSQL database (`migrations/001-entries.sql`). Every change
 * and its events (the entry's own and its search document, into the outbox table through the
 * same connection) are saved in one transaction. It also purges, daily, the entries deleted
 * more than 30 days ago (`media.entry.purged` each).
 */
final readonly class PostgresEntries implements Entries, ListedEntries, Purger
{
    /** how a time is written to the database: UTC, microseconds */
    private const string TIME = 'Y-m-d H:i:s.uP';

    /** how a time is read back: PostgreSQL's to_char() pattern, and PHP's for it */
    private const string TEXT = "'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"'";
    private const string READ = 'Y-m-d\TH:i:s.u\Z';

    private const string COLUMNS = 'e.id, e.kind, e.hungarian_title, e.english_title, e.original_title, e.format, '
        . 'e.year, e.creators, e.links, e.status, e.rating_score, e.rating_scale, e.note, e.progress, e.started_on, '
        . 'e.finished_on, e.rated_on, e.times, '
        . "to_char(e.created_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS created_at, '
        . "to_char(e.updated_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS updated_at, '
        . "to_char(e.deleted_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS deleted_at, '
        . 'COALESCE((SELECT json_agg(s.source_id ORDER BY s.source_id) FROM entry_sources s '
        . "WHERE s.entry_id = e.id), '[]') "
        . 'AS source_ids';

    /** the title shown, for ordering by it */
    private const string SHOWN = 'lower(COALESCE(e.hungarian_title, e.english_title, e.original_title))';

    /** the title shown with its accents folded (`Folding`), for the title order */
    private const string FOLDED_SHOWN = 'translate(' . self::SHOWN
        . ", '" . Folding::FROM . "', '" . Folding::TO . "')";

    /** where a list's text is looked for: every title and the creators */
    private const string SEARCHED = "concat_ws(' ', e.hungarian_title, e.english_title, e.original_title, "
        . "(SELECT string_agg(c, ' ') FROM jsonb_array_elements_text(e.creators) c))";

    /** a page announced to the search service at a time, while reindexing */
    private const int REINDEX_PAGE = 500;

    public function __construct(private PDO $pdo, private EventRecorder $events)
    {
    }

    public function add(EntryDetails $details, array $sourceIds, DateTimeImmutable $at): Entry
    {
        $entry = new Entry(Uuid7::at($at), $details, $sourceIds, $at, $at);

        return $this->inTransaction(function () use ($entry, $at): Entry {
            // Serialize planning and imports of the same movie, including two simultaneous taps.
            foreach ($entry->sourceIds as $key) {
                if (str_starts_with($key, 'imdb:')) {
                    $this->pdo->prepare('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))')->execute([$key]);
                    $existing = $this->withSourceId($key);
                    if ($existing !== null) {
                        return $existing;
                    }
                }
            }
            $values = self::values($entry->details);
            $this->pdo->prepare(
                'INSERT INTO entries (id, ' . implode(', ', array_keys($values)) . ', created_at, updated_at) '
                . 'VALUES (?, '
                . implode(', ', array_fill(0, count($values), '?')) . ', ?, ?)',
            )->execute([$entry->id, ...array_values($values), $at->format(self::TIME), $at->format(self::TIME)]);
            $source = $this->pdo->prepare('INSERT INTO entry_sources (source_id, entry_id) VALUES (?, ?)');
            foreach ($entry->sourceIds as $sourceId) {
                $source->execute([$sourceId, $entry->id]);
            }
            $this->events->record('media.entry.created', $entry->id, ['id' => $entry->id]);
            $this->events->record('media.searchDocument.updated', $entry->id, SearchDocument::of($entry));

            return $entry;
        });
    }

    public function get(string $id): ?Entry
    {
        if (!self::isUuid($id)) {
            return null;
        }

        return $this->read(function () use ($id): ?Entry {
            $row = $this->query('SELECT ' . self::COLUMNS . ' FROM entries e WHERE e.id = ?', [$id])
                ->fetch(PDO::FETCH_ASSOC);

            return is_array($row) ? self::entry($row) : null;
        });
    }

    public function update(string $id, EntryDetails $details, DateTimeImmutable $at): ?Entry
    {
        if (!self::isUuid($id)) {
            return null;
        }

        return $this->inTransaction(function () use ($id, $details, $at): ?Entry {
            $values = self::values($details);
            $update = $this->pdo->prepare(
                'UPDATE entries SET '
                . implode(', ', array_map(static fn (string $column): string => "$column = ?", array_keys($values)))
                . ', updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            );
            $update->execute([...array_values($values), $at->format(self::TIME), $id]);
            if ($update->rowCount() === 0) {
                return null;
            }
            $entry = $this->get($id) ?? throw new RuntimeException("The entry $id went missing");
            $this->events->record('media.entry.updated', $id, ['id' => $id]);
            $this->events->record('media.searchDocument.updated', $id, SearchDocument::of($entry));

            return $entry;
        });
    }

    public function delete(string $id, DateTimeImmutable $at): ?Entry
    {
        if (!self::isUuid($id)) {
            return null;
        }

        return $this->inTransaction(function () use ($id, $at): ?Entry {
            $delete = $this->pdo->prepare(
                'UPDATE entries SET deleted_at = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            );
            $delete->execute([$at->format(self::TIME), $at->format(self::TIME), $id]);
            if ($delete->rowCount() === 0) {
                return null;
            }
            $entry = $this->get($id) ?? throw new RuntimeException("The entry $id went missing");
            $this->events->record('media.entry.deleted', $id, ['id' => $id]);
            $this->events->record(
                'media.searchDocument.deleted',
                $id,
                ['type' => $entry->details->kind->value, 'id' => $id],
            );

            return $entry;
        });
    }

    public function restore(string $id, DateTimeImmutable $at): ?Entry
    {
        if (!self::isUuid($id)) {
            return null;
        }

        return $this->inTransaction(function () use ($id, $at): ?Entry {
            $restore = $this->pdo->prepare(
                'UPDATE entries SET deleted_at = NULL, updated_at = ? WHERE id = ? AND deleted_at IS NOT NULL',
            );
            $restore->execute([$at->format(self::TIME), $id]);
            if ($restore->rowCount() === 0) {
                return null;
            }
            $entry = $this->get($id) ?? throw new RuntimeException("The entry $id went missing");
            $this->events->record('media.entry.restored', $id, ['id' => $id]);
            $this->events->record('media.searchDocument.updated', $id, SearchDocument::of($entry));

            return $entry;
        });
    }

    public function knownSourceIds(array $sourceIds): array
    {
        if ($sourceIds === []) {
            return [];
        }

        return $this->read(fn (): array => array_values(array_map(
            static fn (mixed $sourceId): string => is_string($sourceId) ? $sourceId : '',
            $this->query(
                'SELECT source_id FROM entry_sources WHERE source_id IN ('
                . implode(', ', array_fill(0, count($sourceIds), '?')) . ')',
                $sourceIds,
            )->fetchAll(PDO::FETCH_COLUMN),
        )));
    }

    public function withSourceId(string $sourceId): ?Entry
    {
        return $this->read(function () use ($sourceId): ?Entry {
            $row = $this->query(
                'SELECT ' . self::COLUMNS . ' FROM entries e JOIN entry_sources known ON known.entry_id = e.id '
                . 'WHERE known.source_id = ?',
                [$sourceId],
            )->fetch(PDO::FETCH_ASSOC);

            return is_array($row) ? self::entry($row) : null;
        });
    }

    public function fromSource(string $sourceIdPrefix): array
    {
        return $this->read(fn (): array => array_values(array_map(
            static fn (mixed $row): Entry => self::entry(is_array($row) ? $row : []),
            $this->query(
                'SELECT ' . self::COLUMNS . ' FROM entries e WHERE EXISTS (SELECT 1 FROM entry_sources s '
                . "WHERE s.entry_id = e.id AND s.source_id LIKE ? ESCAPE '\\') ORDER BY e.id",
                [addcslashes($sourceIdPrefix, '%_\\') . '%'],
            )->fetchAll(PDO::FETCH_ASSOC),
        )));
    }

    public function announceAllForSearch(string $reindexId): int
    {
        return $this->inTransaction(function () use ($reindexId): int {
            $count = 0;
            $after = '00000000-0000-0000-0000-000000000000';
            do {
                $rows = $this->query(
                    'SELECT ' . self::COLUMNS . ' FROM entries e WHERE e.deleted_at IS NULL AND e.id > CAST(? AS uuid) '
                    . 'ORDER BY e.id LIMIT ' . self::REINDEX_PAGE,
                    [$after],
                )->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    $entry = self::entry(is_array($row) ? $row : []);
                    $this->events->record('media.searchDocument.updated', $entry->id, SearchDocument::of($entry));
                    $after = $entry->id;
                    ++$count;
                }
            } while (count($rows) === self::REINDEX_PAGE);
            $this->events->record(
                'media.searchReindex.completed',
                $reindexId,
                ['reindexId' => $reindexId, 'count' => $count],
            );

            return $count;
        });
    }

    public function page(EntryFilter $filter, EntryOrder $order, int $first, ?string $afterId): EntryPage
    {
        [$where, $parameters] = self::where($filter);
        [$key, $direction] = self::sortKey($order);
        // after the cursor's entry: past its sort key, then its id, in the order's direction
        $after = $afterId !== null && self::isUuid($afterId)
            ? " AND ($key, e.id) " . ($direction === 'ASC' ? '>' : '<')
                . " (SELECT $key, e.id FROM entries e WHERE e.id = CAST(? AS uuid))"
            : '';

        $sql = 'SELECT ' . self::COLUMNS . " FROM entries e WHERE $where$after "
            . "ORDER BY $key $direction, e.id $direction LIMIT " . ($first + 1);

        return $this->read(function () use ($sql, $where, $parameters, $after, $afterId, $first): EntryPage {
            $rows = $this->query($sql, $after === '' ? $parameters : [...$parameters, $afterId])
                ->fetchAll(PDO::FETCH_ASSOC);
            $entries = array_values(array_map(
                static fn (mixed $row): Entry => self::entry(is_array($row) ? $row : []),
                $rows,
            ));
            $total = (int) $this->query("SELECT COUNT(*) FROM entries e WHERE $where", $parameters)->fetchColumn();

            return new EntryPage(array_slice($entries, 0, $first), count($entries) > $first, $total);
        });
    }

    public function all(EntryFilter $filter): array
    {
        [$where, $parameters] = self::where($filter);

        return $this->read(fn (): array => array_values(array_map(
            static fn (mixed $row): Entry => self::entry(is_array($row) ? $row : []),
            $this->query(
                'SELECT ' . self::COLUMNS . " FROM entries e WHERE $where ORDER BY e.kind, " . self::SHOWN . ', e.id',
                $parameters,
            )->fetchAll(PDO::FETCH_ASSOC),
        )));
    }

    public function purge(DateTimeImmutable $deletedBefore): int
    {
        return $this->inTransaction(function () use ($deletedBefore): int {
            $ids = $this->query(
                'DELETE FROM entries WHERE deleted_at IS NOT NULL AND deleted_at < ? RETURNING id',
                [$deletedBefore->format(self::TIME)],
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($ids as $id) {
                $id = is_string($id) ? $id : '';
                $this->events->record('media.entry.purged', $id, ['id' => $id]);
            }

            return count($ids);
        });
    }

    public function name(): string
    {
        return 'media entries';
    }

    /**
     * What the order sorts by, and which way (ties go by the id, the same way).
     *
     * @return array{string, 'ASC'|'DESC'}
     */
    private static function sortKey(EntryOrder $order): array
    {
        return match ($order) {
            EntryOrder::Added => ['e.id', 'DESC'],
            EntryOrder::Title => [self::FOLDED_SHOWN, 'ASC'],
            EntryOrder::Rating => ['COALESCE(e.rating_score * 10.0 / e.rating_scale, -1)', 'DESC'],
            EntryOrder::Finished => ["COALESCE(e.finished_on, e.rated_on, '')", 'DESC'],
        };
    }

    /**
     * The filter as a WHERE clause and its parameters.
     *
     * @return array{string, list<string|float>}
     */
    private static function where(EntryFilter $filter): array
    {
        $where = [$filter->deleted ? 'e.deleted_at IS NOT NULL' : 'e.deleted_at IS NULL'];
        $parameters = [];
        if ($filter->kinds !== []) {
            $where[] = 'e.kind IN (' . implode(', ', array_fill(0, count($filter->kinds), '?')) . ')';
            $parameters = [
                ...$parameters,
                ...array_map(static fn (Kind $kind): string => $kind->value, $filter->kinds),
            ];
        }
        if ($filter->statuses !== []) {
            $where[] = 'e.status IN (' . implode(', ', array_fill(0, count($filter->statuses), '?')) . ')';
            $parameters = [
                ...$parameters,
                ...array_map(static fn (Status $status): string => $status->value, $filter->statuses),
            ];
        }
        if ($filter->minOutOfTen !== null) {
            $where[] = 'e.rating_score IS NOT NULL AND e.rating_score * 10.0 / e.rating_scale >= CAST(? AS numeric)';
            $parameters[] = $filter->minOutOfTen;
        }
        if ($filter->finishedFrom !== null) {
            // a year or a month finished counts from its first day (PartialDate::firstDay())
            $where[] = "e.finished_on IS NOT NULL AND rpad(e.finished_on, 10, '-01-01') >= ?";
            $parameters[] = $filter->finishedFrom->firstDay();
        }
        foreach ($filter->words() as $word) {
            $where[] = 'translate(lower(' . self::SEARCHED . '), ?, ?) LIKE ?';
            $parameters = [...$parameters, Folding::FROM, Folding::TO, '%' . addcslashes($word, '%_\\') . '%'];
        }

        return [implode(' AND ', $where), $parameters];
    }

    /** @return array<string, string|int|null> the details by column */
    private static function values(EntryDetails $details): array
    {
        $fields = $details->fields();
        try {
            return [
                'kind' => $fields->kind,
                'hungarian_title' => $fields->hungarianTitle,
                'english_title' => $fields->englishTitle,
                'original_title' => $fields->originalTitle,
                'format' => $fields->format,
                'year' => $fields->year,
                'creators' => json_encode($fields->creators, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'links' => json_encode($fields->links, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'status' => $fields->status,
                'rating_score' => $fields->ratingScore,
                'rating_scale' => $fields->ratingScale,
                'note' => $fields->note,
                'progress' => $fields->progress,
                'started_on' => $fields->startedOn,
                'finished_on' => $fields->finishedOn,
                'rated_on' => $fields->ratedOn,
                'times' => $fields->times,
            ];
        } catch (JsonException $exception) {
            throw new RuntimeException('An entry could not be written: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /** @param array<array-key, mixed> $row */
    private static function entry(array $row): Entry
    {
        $details = EntryDetails::from(new EntryFields(
            self::string($row['kind'] ?? null),
            self::string($row['hungarian_title'] ?? null),
            self::string($row['english_title'] ?? null),
            self::string($row['original_title'] ?? null),
            self::string($row['format'] ?? null),
            self::int($row['year'] ?? null),
            self::strings($row['creators'] ?? null),
            self::links($row['links'] ?? null),
            self::string($row['status'] ?? null),
            self::int($row['rating_score'] ?? null),
            self::int($row['rating_scale'] ?? null),
            self::string($row['note'] ?? null),
            self::string($row['progress'] ?? null),
            self::string($row['started_on'] ?? null),
            self::string($row['finished_on'] ?? null),
            self::string($row['rated_on'] ?? null),
            self::int($row['times'] ?? null),
        ));
        $id = $row['id'] ?? null;
        if (!$details instanceof EntryDetails || !is_string($id) || $id === '') {
            throw new RuntimeException('A stored entry is not an entry');
        }

        return new Entry(
            $id,
            $details,
            self::strings($row['source_ids'] ?? null),
            self::time($row['created_at'] ?? null) ?? throw new RuntimeException('A stored entry has no time'),
            self::time($row['updated_at'] ?? null) ?? throw new RuntimeException('A stored entry has no time'),
            self::time($row['deleted_at'] ?? null),
        );
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function int(mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) ? (int) $value : null;
    }

    /** @return list<string> a JSON list of strings */
    private static function strings(mixed $json): array
    {
        $list = self::json($json);

        return array_values(array_filter($list, is_string(...)));
    }

    /** @return list<array{site: string, url: string}> */
    private static function links(mixed $json): array
    {
        $links = [];
        foreach (self::json($json) as $link) {
            if (is_array($link) && is_string($link['site'] ?? null) && is_string($link['url'] ?? null)) {
                $links[] = ['site' => $link['site'], 'url' => $link['url']];
            }
        }

        return $links;
    }

    /** @return list<mixed> */
    private static function json(mixed $json): array
    {
        if (!is_string($json)) {
            return [];
        }
        try {
            $decoded = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($decoded) ? array_values($decoded) : [];
    }

    private static function time(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat(self::READ, $value, new DateTimeZone('UTC'));

        return $time === false ? null : $time;
    }

    private static function isUuid(string $id): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id) === 1;
    }

    /** @param list<string|int|float|null> $parameters */
    private function query(string $sql, array $parameters): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement;
    }

    /**
     * @template T
     * @param callable(): T $read
     * @return T
     */
    private function read(callable $read): mixed
    {
        try {
            return $read();
        } catch (PDOException $exception) {
            throw new RuntimeException('The entries could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @template T
     * @param callable(): T $change
     * @return T
     */
    private function inTransaction(callable $change): mixed
    {
        $own = !$this->pdo->inTransaction();
        try {
            if ($own) {
                $this->pdo->beginTransaction();
            }
            $result = $change();
            if ($own) {
                $this->pdo->commit();
            }

            return $result;
        } catch (Throwable $exception) {
            if ($own) {
                try {
                    $this->pdo->rollBack();
                } catch (PDOException) {
                    // no transaction left to roll back (it failed while starting)
                }
            }
            throw new RuntimeException('The entries could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
