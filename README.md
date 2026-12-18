# media

A [personal-hub](https://github.com/tkotosz/personal-hub) app built with the
[Turnout](https://turnout.readthedocs.io/) framework: what the owner watched, read and played
(movies, series, anime, manga, books, games), and what they want to. Claude (the MCP connector)
reads the history to recommend what to watch, read or play next; the admin app's Media screen
lists, edits and imports entries.

- **An entry:** kind; Hungarian, English and original titles (at least one); format, year,
  creators; links (`imdb`, `myanimelist`, `goodreads`, `steam`, any site); status (finished, in
  progress, paused, dropped, want to); a rating on the scale it was given on (out of 10, or 5
  Goodreads stars) with `outOfTen` for comparing; a one-line note and progress; started,
  finished and rated dates (a year, a month or a day); how many times finished; the source ids
  it was imported from.
- **Imports** of the owner's exports, uploaded to the hub's files in the service's own folder
  (`media/imports/…`): MyAnimeList's anime and manga lists (`.xml.gz`), Goodreads' library
  (CSV), IMDb's ratings and watchlist (CSV; a watchlist title is wanted, under the same source
  id as its rating, `imdb:tt…`), and the Steam profile's Games page saved as one file (MHTML;
  Steam has no export). An import adds only what the hub lacks (by source id: deleted entries
  count), so it can run again; it never changes an entry it has.
- **Following IMDb** (`follow: true` on the IMDb imports; the sync service exports IMDb daily and
  an automations rule runs the import): besides adding what the hub lacks, an entry the hub has
  gets what IMDb owns, through the same store as any change (announced, sent to search): a
  rated title's score and day rated, and a wanted title that was rated becomes finished. Everything
  else stays the owner's; a watchlist title the hub has is left as it is; an entry in the bin is
  never touched. What IMDb no longer lists (a rated title for the ratings, a wanted one for the
  watchlist) is only counted (`goneFromSource`), never deleted. The import's result counts what
  was added, updated, already there, skipped and gone.
- **Following MyAnimeList** (`applyMyAnimeListEntry`, tool `media_apply_myanimelist_entry`; the
  sync service reads the owner's MyAnimeList lists daily and an automations rule applies each
  changed entry with the event's fields, every value as text): an entry the hub lacks (by its
  source id `myanimelist-anime:<id>` / `myanimelist-manga:<id>`, as the export's import gives
  it; deleted entries count) is added with what MyAnimeList gives, the English title included;
  one the hub has gets what MyAnimeList owns when it differs, through the same store as any
  change: the status, the score (a 0, MyAnimeList's "not rated", leaves the hub's rating), the
  progress, the start and finish dates and the times finished. Titles, kind, format, notes and
  links stay the owner's; an entry in the bin is never touched. The answer's `outcome` says
  which: `ADDED`, `UPDATED`, `UNCHANGED` or `IN_BIN`.
- **Following Steam** (`applySteamGame`, tool `media_apply_steam_game`; the sync service reads
  the owner's Steam games daily and an automations rule applies each new game, or one whose
  playtime changed, with the event's fields, every value as text: `appId`, `name`,
  `playtimeMinutes`, `lastPlayed`): a game the hub lacks (by its source id `steam:<appid>`, as the
  games page's import gives it; deleted entries count) is added, wanted when never played, in
  progress when played, its playtime and the day last played as its progress, written as the
  import writes it (`778.7 hours played, last played 2 Nov 2026`; `45 minutes played` under an
  hour). Of a game the hub has, Steam owns only the progress, and only when the playtime differs
  from the one the hub's progress line tells (to the tenth of an hour the line keeps; a line that
  tells none counts as never played): the progress follows Steam through the same store as any
  change, and a wanted game played more than the hub knew becomes in progress. Finished, dropped,
  paused and every other field stay the owner's; an entry in the bin is never touched. The
  answer's `outcome`: `ADDED`, `UPDATED`, `UNCHANGED` or `IN_BIN`.
- **Admin GraphQL** at `/graphql/admin` (`schema/admin.graphql`): `mediaEntries` (paged;
  newest added first, or by title, rating or latest finished; filtered by kinds, statuses, least
  rating out of 10, words in the titles or creators with case and accents ignored, finished on or
after a day, or the bin), `mediaEntry`, `mediaHistory`
  (everything as plain text, one line per entry: what Claude reads), create, update (only the
  fields given), delete (to the bin for 30 days, then purged by the worker), restore, one
  import mutation per source, `applyMyAnimeListEntry` and `applySteamGame`. **Tools for Claude** in
  `mcp-tools/admin.graphql`.
- **Events** (CloudEvents on the `events` exchange, through the outbox): `media.entry.created`,
  `.updated`, `.deleted`, `.restored`, `.purged`, and every entry as a search document for the
  search service (`media.searchDocument.updated` / `.deleted`); it answers the search service's
  `search.reindex.requested` by sending every entry again (at most 200 events a second).
- `GET /health`, `GET /metrics` (`media_outbox_pending`, `media_entries_total`); JSON logs,
  traces, migrations in the `-migrate` container, as personal-hub's service contract asks; the
  failed runs kept to replay and a span for every Turnout run and stage (see below).

Plan and decisions: `personal-platform-project/plans/media-plan.md` (outside this repository).

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver or the event
handler) is kept as a file in `var/traces/`, on the volume `media-traces` (`compose.yaml`;
it lasts across deploys, in `/opt/services/media` on the server too). Only the failed runs,
without values (requests and data may be personal): what ran, on which rail, how long, and what
threw where. At most 200 a pipeline, the oldest removed first. The tests keep none. Every run and
stage is also a span in the traces (`tkotosz/turnout-opentelemetry`), inside the request's or the
event's span.

The log line of a step that threw names its run (`runId` beside `traceId`);
so does its span in the monitoring (`turnout.run_id`). The run's file is
`var/traces/<pipeline>/<runId>.json`, its pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from the server (personal-hub's
`bin/run-fetch <service> <run id>` copies them into its `var/runs/<service>/`), then, here, on
the host:

```sh
vendor/bin/turnout view --traces ../personal-hub/var/runs/media   # on boards, in the browser
vendor/bin/turnout run <run id> --traces ../personal-hub/var/runs/media   # as text
```

Locally (`make up`) the runs stay in the local volume: `docker compose --env-file .env.docker exec
media vendor/bin/turnout runs --failed`.

## Running it

personal-hub runs beside it (`../personal-hub`, `make up` there):

```sh
make up        # .env.docker with its database, broker user and service token (bin/add-service), build, start, compose the schemas
make test      # Behat and PHPUnit in a container (the contract tests on the service's own database)
make lint      # PHPStan (level max, the layers) and PHPCS
make down
```

In personal-hub, `make contract-verify` checks it with the other services. To import an export
locally, put it into files (the owner's upload, or `PUT /files/media/imports/<name>` with the
service's `SERVICE_TOKEN`), then run the import mutation with its path.

## Deploying

`make deploy` deploys the latest commit on GitHub's `main` to the server, as activities does: it
waits for that commit's image on Docker Hub (GitHub Actions builds `tkotosz/personal-hub-media:<commit>`
on every push to main, and the deploy starts the build when the commit has none, as after a
Dependabot auto-merge), creates the service's database, broker user and service token on the
first deploy (`bin/add-service`), copies `compose.yaml` to `/opt/services/media/`, starts it on the
platform's network and composes the gateways' schemas. It reads the server's address and the
deploy key from personal-hub's `.env.production` (`PLATFORM_DIR`, default `../personal-hub`) and
needs `gh` logged in. `DRY_RUN=1 bin/deploy` prints what would run on the server instead.
Before anything changes on the server, personal-hub's `bin/schema-check` has the schema registry
check the commit's `schema/` and `mcp-tools/` files against the live APIs, and a refusal (a breaking
change, or one that breaks a tool or a public operation) stops the deploy; `ACCEPT_BREAKING=1 make
deploy` lets breaking changes through on purpose.

The settings are in `/opt/services/media/.env` on the server: `DATABASE_URL`,
`MESSAGE_BROKER_URL` and `SERVICE_TOKEN`, written by the platform's `bin/add-service`.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/`, `src/Application/<UseCase>/`,
`src/Infrastructure/` (PostgreSQL, in memory, and `Imports/`: the readers of each source's
export), and the ways in: `src/Presentation/Http/`, `src/Presentation/Cli/` (`db:migrate`,
`worker:run`) and `src/Presentation/Events/`. The five kinds of tests: `features/` (Behat, the
business rules), `tests/Unit/` (the export readers on made-up files in `tests/Fixtures/`),
`tests/Ports/`, `tests/Contract/` (in memory and PostgreSQL), `tests/EndToEnd/`. Test data is
made up; the owner's real exports never go into this repository.

### Planning an IMDb discovery

Creating a MOVIE in WANT_TO with an imdb link of the form https://www.imdb.com/title/tt1234567/
uses the same imdb:tt1234567 identity as the export readers. It returns an existing entry unchanged
or adds the planned movie once. Later ratings follow the normal import rules. Nothing is sent to IMDb.

### Following Goodreads

Manual `importGoodreadsExport` and `media_import_goodreads` still add only missing books.
Use `followGoodreadsExport` or `media_follow_goodreads` for a full library CSV in Files
under `media/`. The operation matches Goodreads Book Id, adds new editions separately and
updates recognized reading statuses, nonzero ratings on a five-star scale, higher read
counts and missing finish dates. It preserves conflicting dates and owner edits.
Check the returned problems for date conflicts and missing editions. Missing books remain
in Media, and books in the bin stay there. Repeating the same import is safe.
