-- The entries, the source ids they were imported from (what makes imports idempotent), and the
-- tables of the event outbox (tkotosz/cloudevents-outbox, Pdo\): events waiting to be sent, and the
-- events the consumer handled (for deduplication).
CREATE TABLE entries (
    id uuid PRIMARY KEY,
    kind VARCHAR(10) NOT NULL,
    hungarian_title TEXT,
    english_title TEXT,
    original_title TEXT,
    format TEXT,
    year INTEGER,
    creators JSONB NOT NULL DEFAULT '[]',
    links JSONB NOT NULL DEFAULT '[]',
    status VARCHAR(12) NOT NULL,
    rating_score SMALLINT,
    rating_scale SMALLINT,
    note TEXT,
    progress TEXT,
    started_on VARCHAR(10),
    finished_on VARCHAR(10),
    rated_on VARCHAR(10),
    times INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL,
    updated_at TIMESTAMPTZ NOT NULL,
    deleted_at TIMESTAMPTZ
);

CREATE INDEX entries_kind_status ON entries (kind, status) WHERE deleted_at IS NULL;
CREATE INDEX entries_deleted_at ON entries (deleted_at) WHERE deleted_at IS NOT NULL;

CREATE TABLE entry_sources (
    source_id VARCHAR(100) PRIMARY KEY,
    entry_id uuid NOT NULL REFERENCES entries (id) ON DELETE CASCADE
);

CREATE INDEX entry_sources_entry ON entry_sources (entry_id);

CREATE TABLE outbox (
    id VARCHAR(36) PRIMARY KEY,
    type VARCHAR(255) NOT NULL,
    event TEXT NOT NULL,
    recorded_at VARCHAR(32) NOT NULL
);

CREATE TABLE processed_events (
    consumer VARCHAR(255) NOT NULL,
    event_id VARCHAR(255) NOT NULL,
    processed_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (consumer, event_id)
);
