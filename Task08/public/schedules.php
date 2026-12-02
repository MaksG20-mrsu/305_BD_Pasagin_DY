<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

openFormSession();
$database = openDatabase();
$masters = activeMasters($database);
$weekdays = [1 => 'Понедельник', 'Вторник', 'Среда', 'Четверг', 'Пятница', 'Суббота', 'Воскресенье'];
$posted = $_SERVER['REQUEST_METHOD'] === 'POST';
$masterId = fieldId($posted ? $_POST : $_GET, 'master_id');
$weekday = $posted ? fieldId($_POST, 'weekday') : 0;
$start = $posted ? field($_POST, 'start_time') : '09:00';
$end = $posted ? field($_POST, 'end_time') : '18:00';

if ($posted) {
    try {
        verifyFormToken($_POST);
        if (!isset($masters[$masterId], $weekdays[$weekday])) {
            throw new DomainException('Выберите действующего мастера и день недели.');
        }
        if (!validClock($start) || !validClock($end) || $start >= $end) {
            throw new DomainException('Время окончания должно быть позже времени начала.');
        }

        writeTransaction($database, static function () use ($database, $masterId, $weekday, $start, $end): void {
            $now = new DateTimeImmutable();
            $conflict = $database->prepare(<<<'SQL'
                SELECT 1
                FROM appointments
                WHERE employee_id = :master_id AND status = 'scheduled'
                  AND (appointment_date > :today OR (appointment_date = :today AND end_time > :now))
                  AND CAST(strftime('%w', appointment_date) AS INTEGER) = :weekday % 7
                  AND (start_time < :start_time OR end_time > :end_time)
                LIMIT 1
                SQL);
            $schedule = ['master_id' => $masterId, 'weekday' => $weekday, 'start_time' => $start, 'end_time' => $end];
            $conflict->execute($schedule + ['today' => $now->format('Y-m-d'), 'now' => $now->format('H:i')]);
            if ($conflict->fetchColumn() !== false) {
                throw new DomainException('На это время уже есть запись. Смена должна охватывать существующие записи.');
            }

            $statement = $database->prepare(<<<'SQL'
                INSERT INTO work_schedules (employee_id, day_of_week, start_time, end_time)
                VALUES (:master_id, :weekday, :start_time, :end_time)
                ON CONFLICT (employee_id, day_of_week) DO UPDATE
                SET start_time = excluded.start_time, end_time = excluded.end_time
                SQL);
            $statement->execute($schedule);
        });

        redirectAfterSave('schedules.php?master_id=' . $masterId, 'Сохранён график ' . $start . ' - ' . $end . '.');
    } catch (DomainException $exception) {
        http_response_code(422);
        $error = $exception->getMessage();
    }
}

$title = 'График работы мастера';
require dirname(__DIR__) . '/views/header.php';
?>
<form class="panel fields" method="post">
    <input type="hidden" name="csrf_token" value="<?= escapeHtml($_SESSION['csrf_token']) ?>">
    <label>Мастер
        <select name="master_id" required>
            <option value="">Выберите мастера</option>
            <?php foreach ($masters as $id => $master): ?>
                <option value="<?= escapeHtml($id) ?>"<?= $id === $masterId ? ' selected' : '' ?>><?= escapeHtml($master) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>День недели
        <select name="weekday" required>
            <option value="">Выберите день</option>
            <?php foreach ($weekdays as $id => $name): ?>
                <option value="<?= $id ?>"<?= $id === $weekday ? ' selected' : '' ?>><?= escapeHtml($name) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Начало работы
        <input type="time" name="start_time" value="<?= escapeHtml($start) ?>" required>
    </label>
    <label>Конец работы
        <input type="time" name="end_time" value="<?= escapeHtml($end) ?>" required>
    </label>
    <p class="wide hint">Время московское. При повторном сохранении смена на выбранный день обновляется.</p>
    <div class="wide"><button type="submit">Сохранить график</button></div>
</form>
<?php require dirname(__DIR__) . '/views/footer.php'; ?>
