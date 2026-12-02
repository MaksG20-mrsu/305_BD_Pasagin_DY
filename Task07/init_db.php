<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

$schemaPath = __DIR__ . '/../Task06/db_init.sql';

try {
    if (!is_readable($schemaPath) || ($schema = file_get_contents($schemaPath)) === false) {
        throw new RuntimeException('Не удалось прочитать Task06/db_init.sql.');
    }

    $database = connectDatabase(false);
    $database->exec('PRAGMA foreign_keys = ON');
    $database->exec('BEGIN IMMEDIATE');

    try {
        $hasTables = $database->query(
            "SELECT EXISTS (SELECT 1 FROM sqlite_schema WHERE type = 'table' AND name NOT GLOB 'sqlite_*')"
        )->fetchColumn();

        if (!$hasTables) {
            $database->exec($schema);
        }

        $database->exec('COMMIT');
    } catch (Throwable $exception) {
        $database->exec('ROLLBACK');
        throw $exception;
    }

    $message = $hasTables
        ? 'База Task07/data/sto.sqlite уже инициализирована.'
        : 'База создана в Task07/data/sto.sqlite.';
    fwrite(STDOUT, $message . PHP_EOL);
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
