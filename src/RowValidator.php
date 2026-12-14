<?php
declare(strict_types=1);

final class RowValidator
{
    private const REQUIRED = ['email', 'first_name', 'last_name', 'course_code',
        'role', 'starts_at', 'ends_at', 'status', 'source_updated_at'];

    /** Returns a reason code: 'ok' or the first problem found. */
    public function validate(array $row): string
    {
        foreach (self::REQUIRED as $column) {
            if (trim($row[$column] ?? '') === '') {
                return 'missing_field';
            }
        }

        // The brief has no code for a bad role or status. Our assumption:
        if (!in_array(strtolower(trim($row['role'])), ['student', 'teacher', 'assistant'], true)
            || !in_array(strtolower(trim($row['status'])), ['active', 'suspended'], true)) {
            return 'missing_field';
        }

        if (filter_var(trim($row['email']), FILTER_VALIDATE_EMAIL) === false) {
            return 'invalid_email';
        }

        $starts = $this->toUtc($row['starts_at']);
        $ends = $this->toUtc($row['ends_at']);
        if ($starts === null || $ends === null || $this->toUtc($row['source_updated_at']) === null) {
            return 'bad_date';
        }

        return $ends < $starts ? 'ends_before_start' : 'ok';
    }

    /** Auckland local time to UTC, or null if the text is not a real time. */
    public function toUtc(string $text): ?DateTimeImmutable
    {
        $text = trim($text);
        $format = 'Y-m-d\TH:i:s';
        $date = DateTimeImmutable::createFromFormat('!' . $format, $text,
            new DateTimeZone('Pacific/Auckland'));

        // PHP silently "fixes" 30 February, so compare the result with the input.
        if ($date === false || $date->format($format) !== $text) {
            return null;
        }

        return $date->setTimezone(new DateTimeZone('UTC'));
    }
}
