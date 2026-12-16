# Enrolment Sync

Loads student enrolments from a CSV export into PostgreSQL. A file is read, validated,
compared with the stored data, previewed, and then applied.

## Status

| Part | State |
|---|---|
| Import core (PHP 8.4) | Done |
| CLI: `create-schema`, `import` with `--dry-run` and `--format` | Done |
| Automated tests | Done |
| HTTP API, React web UI, MCP server | Not built (see `DECISIONS.md`, Scope) |

## What it does

For every row the dry run reports one action and one reason:

| Action | Meaning |
|---|---|
| `create` | New enrolment (reason `ok`) |
| `update` | Stored enrolment changes (reason `ok`) |
| `unchanged` | Stored enrolment already matches (reason `ok`) |
| `skip` | Row is not imported: `invalid_email`, `missing_field`, `bad_date`, `ends_before_start`, `duplicate_in_file`, `stale_source` |
| `conflict` | Same email and course with different roles in the file (`role_conflict_in_file`) |

Other behaviour:
- Emails are lowercased, course codes uppercased, whitespace is cleaned.
- Times are read as Pacific/Auckland local time and stored as UTC.
- Older data never overwrites newer stored data.
- Importing the same file twice changes nothing.
- Only one import runs at a time (a PostgreSQL advisory lock).
- Stored enrolments missing from the file are suspended, not deleted.
- The file is read as a stream and loaded in batches, so a 200,000 row file fits in
  PHP `memory_limit=128M`.

See `DECISIONS.md` for the reasoning behind each choice.

## Setup

Requires Docker with Compose. Nothing else needs to be installed.

```
docker compose up -d --build
```

This starts PostgreSQL 16 and a PHP 8.4 container, and creates the table.
To stop: `docker compose stop`. To delete the data as well: `docker compose down -v`.

## Documents

- `DECISIONS.md`: every ambiguity in the brief and how it was resolved, plus known limitations.
- `AI_USAGE.md`: how AI tools were used and where they were wrong.

## Using the CLI

Run commands inside the `api` container:

```
# Preview only. Writes nothing.
docker compose exec api php bin/sync import --file sample/enrolments_sample.csv --dry-run
docker compose exec api php bin/sync import --file sample/enrolments_sample.csv --dry-run --format=json

# Apply
docker compose exec api php bin/sync import --file sample/enrolments_sample.csv

# Create the table (also done on start)
docker compose exec api php bin/sync create-schema
```

`--format=json` prints `{"rows":[{"line":1,"action":"create","reason":"ok"}]}`, where `line`
is the 1-based data row (header excluded). The text format lists every row that is not
`ok` and then a count per action, including how many stored enrolments are or would be
suspended.

Exit codes: `0` success, `1` runtime error (unreadable file, missing column, database
error), `2` wrong arguments.

## Tests

```
docker compose exec api php tests/dry_run_test.php
docker compose exec api php tests/apply_test.php
```

- `dry_run_test.php` checks the classification rules and reads the main database.
- `apply_test.php` checks creating, updating, repeat imports, stale data and suspension.
  It uses a separate database, `sync_test`, so it never touches real data.

## Configuration

Set these environment variables, for example in a `.env` file next to
`docker-compose.yml`. The defaults are shown.

| Variable | Default | Purpose |
|---|---|---|
| `DB_USER` | `sync` | Database user |
| `DB_PASSWORD` | `sync` | Database password |
| `DB_NAME` | `sync` | Database name |
| `DB_HOST` | `db` (set in Compose) | Database host. Required by the CLI. |

The database is also published on `localhost:5432` for tools such as DBeaver. The
database settings only apply the first time the data volume is created.

## Project layout

```
bin/sync              CLI entry point
src/CsvReader.php     streams the file one row at a time
src/Normaliser.php    cleans values
src/RowValidator.php  validates a row and converts times to UTC
src/Importer.php      loads rows into a staging table, classifies, applies
src/Database.php      connection from environment variables
db/*.sql              schema, classification, apply and missing-row queries
tests/                automated tests
sample/               example export
```
