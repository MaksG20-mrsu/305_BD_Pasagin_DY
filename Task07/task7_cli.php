<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

function promptForMaster(array $masters): ?int
{
    fwrite(STDOUT, "Мастера СТО\n");

    foreach ($masters as $id => $fullName) {
        fwrite(STDOUT, "  $id. $fullName\n");
    }

    while (true) {
        fwrite(STDOUT, 'Введите номер мастера или нажмите Enter для вывода всех услуг: ');
        $line = fgets(STDIN);

        if ($line === false) {
            throw new RuntimeException('Ввод завершён до выбора мастера.');
        }

        try {
            return validateMasterId($line, $masters);
        } catch (InvalidArgumentException $exception) {
            fwrite(STDOUT, $exception->getMessage() . PHP_EOL);
        }
    }
}

function printServicesTable(array $services): void
{
    $headings = ['№ мастера', 'ФИО', 'Дата работы', 'Услуга', 'Стоимость, руб.'];
    $widths = array_map(static fn(string $text): int => mb_strwidth($text, 'UTF-8'), $headings);
    $rows = [];

    foreach ($services as $service) {
        $row = [
            (string) $service['master_id'],
            $service['full_name'],
            $service['work_date'],
            $service['service_name'],
            formatCost($service['cost']),
        ];

        foreach ($row as $column => $text) {
            $widths[$column] = max($widths[$column], mb_strwidth($text, 'UTF-8'));
        }

        $rows[] = $row;
    }

    $segments = array_map(static fn(int $width): string => str_repeat('─', $width + 2), $widths);

    $printRow = static function (array $row) use ($widths): void {
        $cells = [];

        foreach ($row as $column => $text) {
            $padding = str_repeat(' ', $widths[$column] - mb_strwidth($text, 'UTF-8'));
            $cells[] = $column === 4 ? $padding . $text : $text . $padding;
        }

        fwrite(STDOUT, '│ ' . implode(' │ ', $cells) . " │\n");
    };

    fwrite(STDOUT, '┌' . implode('┬', $segments) . "┐\n");
    $printRow($headings);

    if ($rows !== []) {
        fwrite(STDOUT, '├' . implode('┼', $segments) . "┤\n");
        foreach ($rows as $row) {
            $printRow($row);
        }
    }

    fwrite(STDOUT, '└' . implode('┴', $segments) . "┘\n");

    if ($rows === []) {
        fwrite(STDOUT, "Выполненных услуг нет.\n");
    }
}

try {
    $database = connectDatabase();
    $masterId = promptForMaster(loadMasters($database));
    $services = loadCompletedServices($database, $masterId);
    fwrite(STDOUT, PHP_EOL);
    printServicesTable($services);
} catch (RuntimeException $exception) {
    fwrite(STDERR, PHP_EOL . $exception->getMessage() . PHP_EOL);
    exit(1);
}
