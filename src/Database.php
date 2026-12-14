<?php

declare(strict_types=1);

final class Database
{
    /** Settings come from environment variables, never from the code. */
    public static function connect(): PDO
    {
        $settings = [];
        foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $name) {
            $value = getenv($name);
            if ($value === false || $value === '') {
                throw new RuntimeException("Missing environment variable: $name");
            }
            $settings[$name] = $value;
        }

        return new PDO(
            "pgsql:host={$settings['DB_HOST']};dbname={$settings['DB_NAME']}",
            $settings['DB_USER'],
            $settings['DB_PASSWORD'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }
}
