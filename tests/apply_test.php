<?php

declare(strict_types=1);

foreach (['Database', 'CsvReader', 'Normaliser', 'RowValidator', 'Importer'] as $class) {
    require __DIR__ . "/../src/$class.php";
}

// Use a separate database so the test never touches real data.
$admin = Database::connect();
$exists = $admin->query("SELECT 1 FROM pg_database WHERE datname = 'sync_test'")->fetchColumn();
if (!$exists) {
    $admin->exec('CREATE DATABASE sync_test');
}
putenv('DB_NAME=sync_test');
$db = Database::connect();
$db->exec('DROP TABLE IF EXISTS enrolments');

function csv(array $rows): string
{
    $file = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($file, "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n"
        . implode("\n", $rows) . "\n");
    return $file;
}

function row(string $email, string $first, string $updated, string $role = 'student'): string
{
    return "$email,$first,Lee,CS101,$role,2026-02-01T09:00:00,2026-06-01T17:00:00,active,$updated";
}

/** @return array<string, int> */
function apply(PDO $db, array $rows): array
{
    $file = csv($rows);
    $counts = [];
    (new Importer($db))->run($file, function (array $r) use (&$counts) {
        $counts[$r['action']] = ($counts[$r['action']] ?? 0) + 1;
    }, true);
    unlink($file);
    return $counts;
}

function snapshot(PDO $db): string
{
    return md5(json_encode($db->query('SELECT * FROM enrolments ORDER BY email')->fetchAll(PDO::FETCH_ASSOC)));
}

function check(bool $ok, string $what): void
{
    echo ($ok ? 'PASS: ' : 'FAIL: ') . $what . "\n";
    if (!$ok) {
        exit(1);
    }
}

$first = [row('a@x.com', 'Ana', '2026-01-10T00:00:00'), row('b@x.com', 'Bob', '2026-01-10T00:00:00'),
    row('c@x.com', 'Cy', '2026-01-10T00:00:00')];

$counts = apply($db, $first);
check(($counts['create'] ?? 0) === 3, 'first import creates 3 rows');

$before = snapshot($db);
$counts = apply($db, $first);
check(($counts['unchanged'] ?? 0) === 3 && snapshot($db) === $before, 'importing the same file twice changes nothing');

$counts = apply($db, [
    row('a@x.com', 'Anna', '2026-01-11T00:00:00'),   // newer: update
    row('b@x.com', 'Old', '2026-01-01T00:00:00'),    // older than stored: skip
    // c@x.com is missing from the file: suspended
]);
check(($counts['update'] ?? 0) === 1 && ($counts['skip'] ?? 0) === 1, 'newer row updates, older row is skipped');

$stored = $db->query('SELECT email, first_name, status FROM enrolments ORDER BY email')->fetchAll(PDO::FETCH_NUM);
check($stored === [['a@x.com', 'Anna', 'active'], ['b@x.com', 'Bob', 'active'], ['c@x.com', 'Cy', 'suspended']],
    'stale data is kept and the missing row is suspended');

$before = snapshot($db);
apply($db, [row('a@x.com', 'Anna', '2026-01-11T00:00:00'), row('b@x.com', 'Old', '2026-01-01T00:00:00')]);
check(snapshot($db) === $before, 'repeating the second file changes nothing');

apply($db, [row('d@x.com', 'Di', '2026-01-10T00:00:00', 'student'), row('d@x.com', 'Di', '2026-01-10T00:00:00', 'teacher')]);
$count = (int) $db->query("SELECT count(*) FROM enrolments WHERE email = 'd@x.com'")->fetchColumn();
check($count === 0, 'conflicting rows are not stored');
