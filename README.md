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
  (CSV), IMDb's ratings (CSV), and the Steam profile's Games page saved as one file (MHTML;
  Steam has no export). An import adds only what the hub lacks (by source id: deleted entries
  count), so it can run again; it never changes an entry it has.
- **Admin GraphQL** at `/graphql/admin` (`schema/admin.graphql`): `mediaEntries` (paged;
  newest added first, or by title, rating or latest finished; filtered by kinds, statuses, least
  rating out of 10, words in the titles or creators with case and accents ignored, finished on or
after a day, or the bin), `mediaEntry`, `mediaHistory`
  (everything as plain text, one line per entry: what Claude reads), create, update (only the
  fields given), delete (to the bin for 30 days, then purged by the worker), restore, and one
  import mutation per source. **Tools for Claude** in `mcp-tools/admin.graphql`.
- **Events** (CloudEvents on the `events` exchange, through the outbox): `media.entry.created`,
  `.updated`, `.deleted`, `.restored`, `.purged`, and every entry as a search document for the
  search service (`media.searchDocument.updated` / `.deleted`); it answers the search service's
  `search.reindex.requested` by sending every entry again (at most 200 events a second).
- `GET /health`, `GET /metrics` (`media_outbox_pending`, `media_entries_total`); JSON logs,
  traces, migrations in the `-migrate` container, as personal-hub's service contract asks.

Plan and decisions: `personal-platform-project/plans/media-plan.md` (outside this repository).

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
