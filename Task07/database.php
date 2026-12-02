<?php

declare(strict_types=1);

const DATABASE_PATH = __DIR__ . '/data/sto.sqlite';

function connectDatabase(bool $readOnly = true): PDO
{
    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('Включите расширение pdo_sqlite в php.ini.');
    }

    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5];

    if ($readOnly) {
        if (!is_file(DATABASE_PATH)) {
            throw new RuntimeException('Создайте базу командой php Task07/init_db.php из корня репозитория.');
        }

        if (class_exists(Pdo\Sqlite::class)) {
            $options[Pdo\Sqlite::ATTR_OPEN_FLAGS] = Pdo\Sqlite::OPEN_READONLY;
        } else {
            $options[PDO::SQLITE_ATTR_OPEN_FLAGS] = PDO::SQLITE_OPEN_READONLY;
        }
    }

    $dsn = 'sqlite:' . DATABASE_PATH;

    return method_exists(PDO::class, 'connect')
        ? PDO::connect($dsn, null, null, $options)
        : new PDO($dsn, null, null, $options);
}

function loadMasters(PDO $database): array
{
    $statement = $database->prepare('SELECT id, full_name FROM employees ORDER BY id');
    $statement->execute();

    return $statement->fetchAll(PDO::FETCH_KEY_PAIR);
}

function validateMasterId(mixed $value, array $masters): ?int
{
    if (is_string($value)) {
        $value = trim($value, " \t\r\n");

        if ($value === '') {
            return null;
        }

        if (array_key_exists($value, $masters)) {
            return (int) $value;
        }
    }

    throw new InvalidArgumentException('Укажите номер мастера из списка.');
}

function loadCompletedServices(PDO $database, ?int $masterId): array
{
    if (!extension_loaded('mbstring')) {
        throw new RuntimeException('Включите расширение mbstring в php.ini.');
    }

    $compareSurnames = static function (string $left, string $right): int {
        // В Unicode «ё» находится вне алфавита. При сравнении ставим её перед «ж».
        $alphabetOrder = ['ё' => 'ж0', 'ж' => 'ж1'];

        return strcmp(
            strtr(mb_strtolower($left, 'UTF-8'), $alphabetOrder),
            strtr(mb_strtolower($right, 'UTF-8'), $alphabetOrder)
        );
    };

    if ($database instanceof Pdo\Sqlite) {
        $database->createCollation('RUSSIAN', $compareSurnames);
    } else {
        $database->sqliteCreateCollation('RUSSIAN', $compareSurnames);
    }

    $statement = $database->prepare(<<<'SQL'
        SELECT e.id AS master_id,
               e.full_name,
               w.work_date,
               s.name AS service_name,
               i.quantity * i.actual_price AS cost
        FROM completed_work_items AS i
        JOIN completed_works AS w ON w.id = i.work_id
        JOIN employees AS e ON e.id = w.employee_id
        JOIN services AS s ON s.id = i.service_id
        WHERE :master_id IS NULL OR w.employee_id = :master_id
        ORDER BY substr(trim(e.full_name), 1, instr(trim(e.full_name) || ' ', ' ') - 1) COLLATE RUSSIAN,
                 w.work_date,
                 w.id,
                 i.service_id
        SQL);

    $statement->bindValue(':master_id', $masterId, $masterId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $statement->execute();

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function formatCost(float $cost): string
{
    return number_format($cost, 2, ',', ' ');
}
