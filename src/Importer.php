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

    /** Calls $onRow for every data row, in file order. Writes nothing. */
    public function preview(string $path, callable $onRow): void
    {
          $this->db->beginTransaction();
        try {
            // Also works on an empty database: the rollback removes the table again.
            $this->db->exec(file_get_contents(__DIR__ . '/../db/schema.sql'));
            $this->stage($path);

            // A cursor fetches the result in small parts, so memory stays low.
            $this->db->exec('DECLARE result CURSOR FOR '
                . file_get_contents(__DIR__ . '/../db/classify.sql'));
            do {
                $rows = $this->db->query('FETCH ' . self::BATCH . ' FROM result')
                    ->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    $onRow($row);
                }
            } while ($rows !== []);
        } finally {
            $this->db->rollBack();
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
