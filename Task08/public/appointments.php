<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/booking.php';

openFormSession();
$database = openDatabase();
$services = activeServices($database);
$posted = $_SERVER['REQUEST_METHOD'] === 'POST';
$data = $posted ? $_POST : $_GET;
$serviceId = fieldId($data, 'service_id');
$masterId = fieldId($data, 'master_id');
$requestedDate = field($data, 'date');
$date = calendarDate($requestedDate);
$today = new DateTimeImmutable('today');
$dateIsAvailable = $date !== null && $date >= $today;
$masters = isset($services[$serviceId]) ? serviceMasters($database, $serviceId) : [];
$clientId = fieldId($_POST, 'client_id');
$start = field($_POST, 'start_time');
$notes = field($_POST, 'notes');
$clients = [];

if (isset($masters[$masterId]) && $dateIsAvailable) {
    $clients = $database->query(<<<'SQL'
        SELECT id, full_name || ' · ' || car_brand || ' · ' || car_plate
        FROM clients
        ORDER BY full_name
        SQL)->fetchAll(PDO::FETCH_KEY_PAIR);
}

if ($posted) {
    try {
        verifyFormToken($_POST);
        if (!isset($masters[$masterId]) || !$dateIsAvailable) {
            throw new DomainException('Выберите услугу, подходящего мастера и дату, начиная с сегодняшнего дня.');
        }
        if (!isset($clients[$clientId]) || !validClock($start)) {
            throw new DomainException('Выберите клиента и время записи.');
        }
        if (!preg_match('/\A.{0,500}\z/us', $notes)) {
            throw new DomainException('Комментарий должен содержать не более 500 символов.');
        }

        bookAppointment($database, $serviceId, $masterId, $date, $start, $clientId, $notes);

        $selection = http_build_query(['service_id' => $serviceId, 'master_id' => $masterId, 'date' => $requestedDate]);
        redirectAfterSave('appointments.php?' . $selection, 'Запись сохранена на ' . $date->format('d.m.Y') . ', ' . $start . '.');
    } catch (DomainException $exception) {
        http_response_code(422);
        $error = $exception->getMessage();
    }
} elseif (field($_GET, 'service_id') !== '' && !isset($services[$serviceId])) {
    $error = 'Выберите услугу из действующего справочника.';
} elseif (field($_GET, 'master_id') !== '' && !isset($masters[$masterId])) {
    $error = 'Выберите мастера, который оказывает выбранную услугу.';
} elseif ($requestedDate !== '' && !$dateIsAvailable) {
    $error = 'Выберите дату, начиная с сегодняшнего дня.';
}

$slots = isset($masters[$masterId]) && $dateIsAvailable ? availableSlots($database, $serviceId, $masterId, $date) : [];
$title = 'Предварительная запись';
require dirname(__DIR__) . '/views/header.php';
?>
<form class="panel fields" method="get" action="appointments.php">
    <label class="wide">Услуга
        <select name="service_id" required>
            <option value="">Выберите услугу</option>
            <?php foreach ($services as $id => $service): ?>
                <option value="<?= escapeHtml($id) ?>"<?= $id === $serviceId ? ' selected' : '' ?>><?= escapeHtml($service) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <div class="wide"><button type="submit">Выбрать услугу</button></div>
</form>

<?php if (isset($services[$serviceId]) && $masters === []): ?>
    <p class="panel">Для этой услуги пока нет действующих мастеров.</p>
<?php elseif ($masters !== []): ?>
    <form class="panel fields" method="get" action="appointments.php">
        <input type="hidden" name="service_id" value="<?= $serviceId ?>">
        <label>Мастер
            <select name="master_id" required>
                <option value="">Выберите мастера</option>
                <?php foreach ($masters as $id => $master): ?>
                    <option value="<?= escapeHtml($id) ?>"<?= $id === $masterId ? ' selected' : '' ?>><?= escapeHtml($master) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Дата
            <input type="date" name="date" min="<?= $today->format('Y-m-d') ?>"
                value="<?= escapeHtml($requestedDate !== '' ? $requestedDate : $today->modify('+1 day')->format('Y-m-d')) ?>" required>
        </label>
        <div class="wide"><button type="submit">Показать время</button></div>
    </form>
<?php endif; ?>

<?php if (isset($masters[$masterId]) && $dateIsAvailable && $slots === []): ?>
    <p class="panel">На выбранную дату свободного времени нет. Выберите другую дату или мастера.</p>
<?php elseif ($slots !== [] && $clients === []): ?>
    <p class="panel">В справочнике пока нет клиентов для записи.</p>
<?php elseif ($slots !== []): ?>
    <form class="panel fields" method="post" action="appointments.php">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="service_id" value="<?= $serviceId ?>">
        <input type="hidden" name="master_id" value="<?= $masterId ?>">
        <input type="hidden" name="date" value="<?= escapeHtml($requestedDate) ?>">
        <label>Свободное время (МСК)
            <select name="start_time" required>
                <option value="">Выберите время</option>
                <?php foreach ($slots as $startTime => $endTime): ?>
                    <option value="<?= escapeHtml($startTime) ?>"<?= $startTime === $start ? ' selected' : '' ?>><?= escapeHtml($startTime . ' - ' . $endTime) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Клиент
            <select name="client_id" required>
                <option value="">Выберите клиента</option>
                <?php foreach ($clients as $id => $client): ?>
                    <option value="<?= escapeHtml($id) ?>"<?= $id === $clientId ? ' selected' : '' ?>><?= escapeHtml($client) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="wide">Комментарий
            <textarea name="notes" maxlength="500" rows="3"><?= escapeHtml($notes) ?></textarea>
        </label>
        <div class="wide"><button type="submit">Записать клиента</button></div>
    </form>
<?php endif; ?>
<?php require dirname(__DIR__) . '/views/footer.php'; ?>
