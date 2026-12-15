<?php

declare(strict_types=1);

final class Normaliser
{
    /**
     * @param array<string, string> $row
     * @return array<string, string>
     */
    public function normalise(array $row): array
    {
        foreach ($row as $column => $value) {
            // Some exporters write Windows-1252, which PostgreSQL would reject.
            if (!mb_check_encoding($value, 'UTF-8')) {
                $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
            }
            $value = str_replace("\0", '', $value);
            // Trim and collapse all spaces, including non-breaking ones.
            $row[$column] = trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', $value));
        }

        foreach (['email' => 'mb_strtolower', 'role' => 'mb_strtolower',
            'status' => 'mb_strtolower', 'course_code' => 'mb_strtoupper'] as $column => $change) {
            if (isset($row[$column])) {
                $row[$column] = $change($row[$column]);
            }
        }

        return $row;
    }
}
