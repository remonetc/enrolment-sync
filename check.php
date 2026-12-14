<?php

declare(strict_types=1);

require __DIR__ . '/src/CsvReader.php';
require __DIR__ . '/src/RowValidator.php';

$validator = new RowValidator();
$counts = [];

$csvReader = new CsvReader();
$rows = $csvReader->read($argv[1]);

foreach ($rows as $line => $row) {
    // The brief has no code for a broken row. Our assumption:
    $reason = $row === null ? 'missing_field' : $validator->validate($row);
    $counts[$reason] = ($counts[$reason] ?? 0) + 1;
    if ($reason !== 'ok') {
        echo "row $line: $reason\n";
    }
}

print_r($counts);
echo 'peak memory MB: ', round(memory_get_peak_usage(true) / 1048576, 1), "\n";
