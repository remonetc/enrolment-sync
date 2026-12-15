<?php

declare(strict_types=1);

final class CsvReader
{
    /**
     * Reads one row at a time, so memory stays flat for large files.
     * Keys are data row numbers (header excluded). A row with the wrong
     * number of columns is returned as null.
     *
     * @return Generator<int, array<string, string>|null>
     */
    public function read(string $path): Generator
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("Cannot read file: $path");
        }
        $handle = fopen($path, 'r');

        try {
            $header = fgetcsv($handle, null, ',', '"', '');

            if ($header === false) {
                throw new RuntimeException('File is empty');
            }
            // Some exporters add an invisible byte order mark to the first name.
            // $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            // $header = array_map(fn ($name) => strtolower(trim((string) $name)), $header);

            $required = ['email', 'first_name', 'last_name', 'course_code', 'role',
                'starts_at', 'ends_at', 'status', 'source_updated_at'];
            $missing = array_diff($required, $header);
            if ($missing !== []) {
                throw new RuntimeException('Missing column(s): ' . implode(', ', $missing));
            }

            $line = 0;
            while (($fields = fgetcsv($handle, null, ',', '"', '')) !== false) {
                if ($fields === [null]) {
                    continue; // blank line: not counted (our assumption)
                }
                $line++;
                yield $line => count($fields) === count($header)
                    ? array_combine($header, $fields)
                    : null;
            }
        } finally {
            fclose($handle);
        }
    }
}
