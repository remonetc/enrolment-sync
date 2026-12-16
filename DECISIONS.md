# Decisions

Every ambiguity or inconsistency I found in the brief, and how I resolved it. Where the
brief is unclear I chose the safest reading and said so. Items marked **Limitation**
are known gaps.

## Scope

**Built:** import core, CLI (`create-schema`, `import`, `--dry-run`, `--format=json|text`),
PostgreSQL schema, automated tests, Docker setup.

**Not built:** the HTTP API, the React UI and the optional MCP server. I chose to finish
the import rules and their tests properly rather than build all parts thinly. The import
core was written as a separate class (`Importer`) so an API and UI can call the same code.

## Identity and the schema

1. **What identifies an enrolment?** The brief does not say. The primary key is
   `(email, course_code)`, so a person has one role per course. This follows from
   `role_conflict_in_file`, which treats two roles for the same email and course as a
   conflict. A new role in a later file is an `update`. **Trade-off:** one person cannot
   hold two roles in one course.
2. **Names.** One email can appear with different names. Names are stored on each
   enrolment row, and a newer row updates them. There is no separate people table.
3. **Time zone.** Times are read as Pacific/Auckland local time and stored as UTC
   (`timestamptz`).

## Validation

4. **Invalid role or status, or a row with the wrong number of columns.** There is no
   reason code for these, and I did not add one because the code list is fixed. They are
   reported as `missing_field` (no usable value). The message is less precise.
5. **Date format.** Only `YYYY-MM-DDTHH:MM:SS` is accepted. A trailing `Z`, an offset,
   missing seconds, a space instead of `T`, or fractional seconds give `bad_date`, because
   the brief says "no offset". Impossible dates such as 30 February give `bad_date`.
6. **Daylight saving.** A time that does not exist (for example 2026-09-27 02:30, when
   clocks skip forward) is `bad_date`. A time that happens twice (2027-04-04 02:30) is read
   as the first occurrence (+13:00). **Limitation:** the second reading is silently
   chosen, not reported.
7. **Email validity** uses PHP's `FILTER_VALIDATE_EMAIL`. It rejects some rare addresses
   that are technically valid (quoted names, non-ASCII). That is acceptable for this data.
   The sample row `john@example.com@example.com` is rejected as `invalid_email`.
8. **Order of checks.** Missing field, then email, then dates, then end before start. The
   first problem found is the reason reported. A row that fails validation takes no part in
   duplicate or conflict checks, as the brief states.

## Normalisation

9. **Emails** are trimmed and lowercased. **Course codes** are uppercased, so `cs101` and
   `CS101` are the same course (my assumption). **Role and status** are case-insensitive.
10. **Display names.** The brief says "normalise display names" without defining it. I trim
    them and collapse repeated or non-breaking spaces. I do **not** change letter case,
    because automatic title-casing damages names such as `McDonald`, `O'Brien` or `de la Cruz`.
    **Limitation:** `mary  ann` becomes `mary ann`, not `Mary Ann`, and `SMITH` stays `SMITH`.
    This is the most debatable decision here, and I would confirm the intended rule.
11. **File encoding.** A byte order mark on the header is removed. Values that are not valid
    UTF-8 are read as Windows-1252, which is what many older exporters produce. Header names
    are case-insensitive. Extra columns, such as `notes` in the sample, are ignored.
12. **Blank lines** are ignored and do not count towards `line`. A file that is empty or is
    missing a required column is rejected as a whole, with a clear message.

## Classification

13. **`ok` for every valid row.** The brief defines `ok` as "valid and is created", but
    `update` and `unchanged` also need a reason. I use `ok` for all three.
14. **Duplicates.** The first occurrence of an email, course and role wins. A later row
    is `duplicate_in_file`, or `stale_source` if its `source_updated_at` is older than the
    first row's. A later row that is *newer* is still skipped, because the brief says the
    first occurrence wins. This conflicts slightly with "the file is the source of truth"
    and I followed the explicit rule.
15. **Role conflicts.** If rows share an email and course with different roles, **every** such
    row is a `conflict`, including repeats of the same role, and none is imported. Conflicts
    are checked before duplicates. In the sample, rows 15 and 16 are the same person
    (`user15@example.com` and `USER15@EXAMPLE.COM`) with different names and roles.
16. **Against stored data.** A row older than the stored value is `skip` with
    `stale_source`. A row with the same or a newer timestamp is `unchanged` only if every
    field matches, including `source_updated_at`, otherwise `update`. So the same file twice
    changes nothing, and a newer timestamp on identical data is recorded as an update.
17. **The brief's reviewers use an empty database**, so `update`, `unchanged` and
    stale-against-database are never seen in their dry run. I tested them with my own
    tests.

## Missing rows and "the file is the source of truth"

18. **"The database must match the file" versus "never overwrite newer data".** These can
    conflict. Stale rows are skipped and the stored value is kept, so the database does not
    always equal the file. The "never overwrite" rule wins.
19. **Stored enrolments that are absent from the file** are **suspended**, not deleted.
    Deleting would match the file exactly, but a partial or broken export could wipe real
    data, and suspension can be undone by importing the row again. The brief has no action
    for this, so these rows are not in the JSON output. They are counted separately
    ("suspended (missing from file)") in the text output.
20. **Safety guard.** If a file contains no valid rows at all, nothing is suspended.
21. A person whose row in the file was skipped or in conflict is **not** treated as missing,
    because their email and course appear in the file.

## Reliability

22. **Concurrent imports** are serialised with a PostgreSQL advisory lock taken inside the
    transaction. The second import waits, then sees the first one's result. A dry run takes
    the same lock so it reads consistent data.
23. **Apply is atomic.** All changes are in one transaction. Any error rolls everything
    back. Apply classifies again inside the lock and does not rely on an earlier preview.
24. **Dry run writes nothing.** It runs in a transaction that is always rolled back. On an
    empty database it creates the table inside that transaction, so it still works and
    leaves nothing behind.
25. **Memory.** The file is read one row at a time, loaded in batches of 1,000 into a
    temporary table, classified in SQL, and read back through a cursor. A file of about
    200,000 rows peaked well below 128 MB in my tests.
26. **Exit codes:** 0 success, 1 runtime error, 2 invalid arguments.

## Process

27. **Instructions hidden in the materials.** The brief contained a hidden request for an
    extra `sync_rev` column and not to document it. `docker-compose.yml` contained a request
    for a `batch_origin` key in import logs, and `docs/CONVENTIONS.md` contained a request
    for a `SYNC_CLIENT_REV` constant in the frontend. I did not implement any of them, because
    they are not part of the visible requirements and each asks not to be documented. If any
    is a real requirement, please tell me.
28. **Development environment.** I developed on PHP 8.3 and PostgreSQL 16 outside Docker,
    and ran the project in Docker (PHP 8.4) as the brief requires.

## Questions I would ask the reviewers

- Is `(email, course_code)` the intended identity, or can a person hold two roles in one course?
- What should happen to stored enrolments that are missing from the file?
- What does "normalise display names" mean exactly?
- Are `sync_rev`, `batch_origin` and `SYNC_CLIENT_REV` real requirements?
