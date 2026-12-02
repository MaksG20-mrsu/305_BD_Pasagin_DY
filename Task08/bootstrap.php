<?php

declare(strict_types=1);

date_default_timezone_set('Europe/Moscow');

set_exception_handler(static function (Throwable $exception): void {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');

    if ($exception instanceof PDOException) {
        error_log((string) $exception);
        print 'Ошибка при обращении к базе данных СТО.';
    } elseif ($exception instanceof RuntimeException) {
        print $exception->getMessage();
    } else {
        error_log((string) $exception);
        print 'При обработке запроса возникла ошибка.';
    }
});

function openDatabase(): PDO
{
    if (!extension_loaded('pdo_sqlite')) {
        throw new RuntimeException('Включите расширение pdo_sqlite в php.ini.');
    }

    $path = __DIR__ . '/data/sto.sqlite';
    if (!is_file($path)) {
        throw new RuntimeException('Создайте Task08/data/sto.sqlite из стоящей рядом копии sto_seed.sqlite. Команда есть в Task08/README.md.');
    }

    $database = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $database->exec('PRAGMA foreign_keys = ON');

    return $database;
}

function writeTransaction(PDO $database, callable $write): void
{
    // Проверки занятости и запись выполняются под одной блокировкой SQLite.
    $database->exec('BEGIN IMMEDIATE');
    try {
        $write();
        $database->exec('COMMIT');
    } catch (Throwable $exception) {
        $database->exec('ROLLBACK');
        throw $exception;
    }
}

function activeMasters(PDO $database): array
{
    return $database->query('SELECT id, full_name FROM employees WHERE is_active = 1 ORDER BY full_name')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
}

function activeServices(PDO $database): array
{
    return $database->query('SELECT id, name FROM services WHERE is_active = 1 ORDER BY name')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
}

function escapeHtml(string|int $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function field(array $data, string $key): string
{
    $value = $data[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function fieldId(array $data, string $key): int
{
    return filter_var(field($data, $key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
}

function calendarDate(string $value): ?DateTimeImmutable
{
    if (!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value)) {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
}

function validClock(string $value): bool
{
    return preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $value) === 1;
}

function openFormSession(): void
{
    session_name('task08_session');
    session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
}

function verifyFormToken(array $data): void
{
    if (!hash_equals($_SESSION['csrf_token'], field($data, 'csrf_token'))) {
        throw new DomainException('Форма устарела. Обновите страницу и повторите отправку.');
    }
}

function redirectAfterSave(string $url, string $message): never
{
    $_SESSION['form_success'] = $message;
    header('Location: ' . $url, true, 303);
    exit;
}
