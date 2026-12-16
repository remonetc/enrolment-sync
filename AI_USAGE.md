# AI usage

I used **Claude (Anthropic)** throughout this task, in a chat session. I had no PHP or React
experience, so I used it to guide me and to draft most of the code. I am responsible for the
code in this repository and have gone through each file so that I can explain it.

## Where AI helped

- **Reading the brief and starter files.** It pointed out the instructions hidden in the
  PDF, `docker-compose.yml` and `docs/CONVENTIONS.md` (see `DECISIONS.md`, item 27), and the
  places where the brief is unclear or inconsistent.
- **Design.** It proposed the approach used here: stream the CSV, load batches into a
  temporary table, and classify with SQL window functions. I knew Oracle's analytic functions,
  so `PARTITION BY` was familiar.
- **Code.** It drafted the CSV reader, validator, normaliser, importer, SQL files, CLI,
  tests, Docker files and documents. It also explained PHP syntax and the differences between
  Oracle and PostgreSQL.
- **Environment help.** Installing Docker and WSL 2, Git setup, and connecting DBeaver.

## One place where AI output was wrong

While building the CLI, the AI's first version of `bin/sync` contained a stray, meaningless
block (an `if` whose condition mixed up `??` and `!==`, so it could never do what was
intended). It was noticed when the whole file was printed and read before it was used, and it
was removed.

I also found that its first version of the API test counted rows in a table that a dry run
had rolled back, so the test crashed. The cause was that the test, not the program, assumed the
table existed. It was fixed by creating the table first.

## How the code was checked

- The sample file gives 32 `create`, 2 `skip` and 2 `conflict`, which I confirmed against the
  file by hand (rows 5 and 10 are invalid, rows 15 and 16 conflict).
- Automated tests in `tests/` cover the file rules, creating, updating, importing the same
  file twice, stale data, missing rows and conflicts.
- A file of about 200,000 rows was imported with `memory_limit=128M`, and two imports were
  started at the same time. The result had no duplicates.

## Limits of my own verification

I did not review every SQL edge case independently. The parts I trust least are time zone
handling around daylight saving and the name normalisation rule, both listed as limitations
in `DECISIONS.md`.
