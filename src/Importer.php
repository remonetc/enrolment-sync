<?php

declare(strict_types=1);

/** The import core. The CLI uses it now; the HTTP API will use it too. */
final class Importer
{
    private const COLUMNS = ['line', 'email', 'course_code', 'first_name', 'last_name',
        'role', 'status', 'starts_at', 'ends_at', 'source_updated_at', 'error'];
    private const BATCH = 1000;

    public function __construct(private PDO $db)
    {
    }

    /**
     * Classifies every row and calls $onRow for each, in file order.
     * With $apply = false nothing is written. Returns ['missing' => number of
     * stored enrolments that are absent from the file and get suspended].
     *
     * @return array{missing: int}
     */
    public function run(string $path, callable $onRow, bool $apply): array
    {
        $this->db->beginTransaction();
        try {
            // One import at a time. The lock is released at commit or rollback.
            $this->db->exec('SELECT pg_advisory_xact_lock(727274)');
            // Also works on an empty database: a dry run rolls the table back.
            $this->db->exec(file_get_contents(__DIR__ . '/../db/schema.sql'));
            $this->stage($path);

            $this->db->exec('CREATE TEMPORARY TABLE decisions ON COMMIT DROP AS '
                . file_get_contents(__DIR__ . '/../db/classify.sql'));
            $this->db->exec('CREATE TEMPORARY TABLE missing ON COMMIT DROP AS '
                . file_get_contents(__DIR__ . '/../db/missing.sql'));

            // A cursor fetches the result in small parts, so memory stays low.
            $this->db->exec('DECLARE result CURSOR FOR SELECT line, action, reason FROM decisions ORDER BY line');
            do {
                $rows = $this->db->query('FETCH ' . self::BATCH . ' FROM result')
                    ->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    $onRow($row);
                }
            } while ($rows !== []);

            $missing = (int) $this->db->query('SELECT count(*) FROM missing')->fetchColumn();
            if ($apply) {
                $this->db->exec(file_get_contents(__DIR__ . '/../db/apply.sql'));
                $this->db->commit();
            } else {
                $this->db->rollBack();
            }
            return ['missing' => $missing];
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    /** Loads the file into a temporary table that disappears with the transaction. */
    private function stage(string $path): void
    {
        $this->db->exec('CREATE TEMPORARY TABLE staging (
            line integer PRIMARY KEY, email text, course_code text, first_name text,
            last_name text, role text, status text, starts_at timestamptz,
            ends_at timestamptz, source_updated_at timestamptz, error text
        ) ON COMMIT DROP');

        $normaliser = new Normaliser();
        $validator = new RowValidator();
        $batch = [];

        foreach ((new CsvReader())->read($path) as $line => $row) {
            $record = array_fill_keys(self::COLUMNS, null);
            $record['line'] = $line;

            if ($row === null) {
                $record['error'] = 'missing_field';
            } else {
                $row = $normaliser->normalise($row);
                $reason = $validator->validate($row);
                if ($reason !== 'ok') {
                    $record['error'] = $reason;
                } else {
                    foreach (['email', 'course_code', 'first_name', 'last_name', 'role', 'status'] as $name) {
                        $record[$name] = $row[$name];
                    }
                    foreach (['starts_at', 'ends_at', 'source_updated_at'] as $name) {
                        $record[$name] = $validator->toUtc($row[$name])->format('c');
                    }
                }
            }

            $batch[] = array_values($record);
            if (count($batch) === self::BATCH) {
                $this->insert($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $this->insert($batch);
        }
        $this->db->exec('ANALYZE staging');
    }

    private function insert(array $batch): void
    {
        $one = '(' . implode(',', array_fill(0, count(self::COLUMNS), '?')) . ')';
        $sql = 'INSERT INTO staging (' . implode(',', self::COLUMNS) . ') VALUES '
            . implode(',', array_fill(0, count($batch), $one));
        $this->db->prepare($sql)->execute(array_merge(...$batch));
    }
}
