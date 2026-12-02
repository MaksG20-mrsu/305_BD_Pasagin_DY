<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/database.php';

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$masters = [];
$masterId = null;
$services = [];
$error = null;

try {
    $database = connectDatabase();
    $masters = loadMasters($database);
    $masterId = validateMasterId($_GET['master'] ?? '', $masters);
    $services = loadCompletedServices($database, $masterId);
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    $error = $exception->getMessage();
} catch (PDOException $exception) {
    http_response_code(500);
    error_log($exception->getMessage());
    $error = 'Не удалось прочитать данные СТО.';
} catch (RuntimeException $exception) {
    http_response_code(500);
    $error = $exception->getMessage();
}

header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Выполненные услуги СТО</title>
    <style>
        body { margin: 0; background: #f4f6f9; color: #172437; font: 16px/1.5 system-ui, sans-serif; }
        main { max-width: 70rem; margin: 0 auto; padding: 2rem 1rem; }
        h1 { margin: 0 0 1.25rem; line-height: 1.2; }
        form { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-bottom: 1.25rem; }
        select, button { font: inherit; padding: .5rem .75rem; border: 1px solid #6b8095; border-radius: .35rem; }
        select { max-width: 100%; background: #fff; color: inherit; }
        button { background: #174979; border-color: #174979; color: #fff; cursor: pointer; }
        button:hover { background: #123b62; }
        .table-container { overflow-x: auto; border: 1px solid #d5dfe9; border-radius: .5rem; }
        table { width: 100%; border-collapse: collapse; background: #fff; }
        th, td { padding: .7rem .85rem; border-bottom: 1px solid #d5dfe9; text-align: left; }
        th { background: #e8eff7; }
        tbody tr:nth-child(even) { background: #f8fafc; }
        tbody tr:last-child td { border-bottom: 0; }
        time, .cost { white-space: nowrap; }
        .cost { text-align: right; font-variant-numeric: tabular-nums; }
        .error { color: #922b24; }
    </style>
</head>
<body>
<main>
    <h1>Выполненные услуги СТО</h1>

    <form method="get">
        <label for="master">Мастер</label>
        <select id="master" name="master">
            <option value=""<?= $masterId === null ? ' selected' : '' ?>>Все мастера</option>
            <?php foreach ($masters as $id => $fullName): ?>
                <option value="<?= (int) $id ?>"<?= $masterId === (int) $id ? ' selected' : '' ?>>
                    <?= (int) $id ?>. <?= escapeHtml($fullName) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Показать</button>
    </form>

    <?php if ($error !== null): ?>
        <p class="error" role="alert"><?= escapeHtml($error) ?></p>
    <?php elseif ($services === []): ?>
        <p>Выполненных услуг нет.</p>
    <?php else: ?>
        <div class="table-container">
            <table aria-label="Выполненные услуги СТО">
                <thead>
                    <tr>
                        <th scope="col">№ мастера</th>
                        <th scope="col">ФИО</th>
                        <th scope="col">Дата работы</th>
                        <th scope="col">Услуга</th>
                        <th scope="col" class="cost">Стоимость, руб.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($services as $service): ?>
                        <tr>
                            <td><?= (int) $service['master_id'] ?></td>
                            <td><?= escapeHtml($service['full_name']) ?></td>
                            <td><time datetime="<?= escapeHtml($service['work_date']) ?>"><?= escapeHtml($service['work_date']) ?></time></td>
                            <td><?= escapeHtml($service['service_name']) ?></td>
                            <td class="cost"><?= escapeHtml(formatCost($service['cost'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
