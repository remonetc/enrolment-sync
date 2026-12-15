<?php

declare(strict_types=1);

foreach (['Database', 'CsvReader', 'Normaliser', 'RowValidator', 'Importer'] as $class) {
    require __DIR__ . "/../src/$class.php";
}

$header = 'email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at';
$row = fn (string $email, string $role, string $updated) =>
    "$email,Ana,Lee,CS101,$role,2026-02-01T09:00:00,2026-06-01T17:00:00,active,$updated";

$file = tempnam(sys_get_temp_dir(), 'csv');
file_put_contents($file, implode("\n", [
    $header,
    $row('a@example.com', 'student', '2026-01-10T00:00:00'),
    $row(' A@Example.com ', 'student', '2026-01-10T00:00:00'),
    $row('a@example.com', 'student', '2026-01-09T00:00:00'),
    $row('b@example.com', 'student', '2026-01-10T00:00:00'),
    $row('b@example.com', 'teacher', '2026-01-10T00:00:00'),
    $row('bad-email', 'student', '2026-01-10T00:00:00'),
]) . "\n");

$actual = [];
(new Importer(Database::connect()))->run($file, function (array $r) use (&$actual) {
    $actual[] = "{$r['action']} {$r['reason']}";
}, false);
unlink($file);

$expected = [
    'create ok',
    'skip duplicate_in_file',
    'skip stale_source',
    'conflict role_conflict_in_file',
    'conflict role_conflict_in_file',
    'skip invalid_email',
];

// These results assume no stored rows for these three addresses.
if ($actual !== $expected) {
    echo "FAIL\n";
    print_r($actual);
    exit(1);
}
echo "PASS: file rules\n";
