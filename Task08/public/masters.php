<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

openFormSession();
$database = openDatabase();
$services = activeServices($database);
$posted = $_SERVER['REQUEST_METHOD'] === 'POST';
$fullName = field($_POST, 'full_name');
$phone = field($_POST, 'phone');
$position = $posted ? field($_POST, 'position') : 'Автомеханик';
$commission = $posted ? field($_POST, 'commission_rate') : '35';
$hireDate = $posted ? field($_POST, 'hire_date') : date('Y-m-d');
$submittedServices = $_POST['services'] ?? [];
$selectedServices = [];

if ($posted) {
    try {
        verifyFormToken($_POST);

        if (!is_array($submittedServices) || $submittedServices === []) {
            throw new DomainException('Выберите хотя бы одну услугу.');
        }
        foreach ($submittedServices as $value) {
            $id = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;
            if ($id === false || !isset($services[$id])) {
                throw new DomainException('Выберите услуги из действующего справочника.');
            }
            $selectedServices[$id] = $id;
        }

        if (!preg_match('/\A.{1,120}\z/u', $fullName) || !preg_match('/\A.{1,80}\z/u', $position)) {
            throw new DomainException('Укажите ФИО и должность в пределах указанной длины.');
        }
        $phoneDigits = preg_replace('/[^0-9]/', '', $phone);
        if (!preg_match('/\A\+?[0-9 ()-]{7,25}\z/', $phone) || strlen($phoneDigits) < 7 || strlen($phoneDigits) > 15) {
            throw new DomainException('Укажите корректный телефон (от 7 до 15 цифр).');
        }
        $rate = filter_var(str_replace(',', '.', $commission), FILTER_VALIDATE_FLOAT);
        if ($rate === false || $rate < 0 || $rate > 100) {
            throw new DomainException('Процент комиссии должен быть от 0 до 100.');
        }
        if (calendarDate($hireDate) === null || $hireDate > date('Y-m-d')) {
            throw new DomainException('Укажите корректную дату приёма на работу.');
        }

        writeTransaction($database, static function () use ($database, $fullName, $phone, $position, $rate, $hireDate, $selectedServices): void {
            $duplicate = $database->prepare('SELECT 1 FROM employees WHERE phone = :phone');
            $duplicate->execute(['phone' => $phone]);
            if ($duplicate->fetchColumn() !== false) {
                throw new DomainException('Мастер с таким телефоном уже есть в базе.');
            }

            $statement = $database->prepare(<<<'SQL'
                INSERT INTO employees (full_name, phone, position, commission_rate, hire_date)
                VALUES (:full_name, :phone, :position, :commission_rate, :hire_date)
                SQL);
            $statement->execute([
                'full_name' => $fullName,
                'phone' => $phone,
                'position' => $position,
                'commission_rate' => $rate,
                'hire_date' => $hireDate,
            ]);

            $masterId = $database->lastInsertId();
            $link = $database->prepare('INSERT INTO employee_services (employee_id, service_id) VALUES (:master_id, :service_id)');
            foreach ($selectedServices as $serviceId) {
                $link->execute(['master_id' => $masterId, 'service_id' => $serviceId]);
            }
        });

        redirectAfterSave('masters.php', 'Добавлен мастер ' . $fullName . '.');
    } catch (DomainException $exception) {
        http_response_code(422);
        $error = $exception->getMessage();
    }
}

$title = 'Добавить мастера';
require dirname(__DIR__) . '/views/header.php';
?>
<form class="panel fields" method="post">
    <input type="hidden" name="csrf_token" value="<?= escapeHtml($_SESSION['csrf_token']) ?>">

    <label class="wide">ФИО
        <input name="full_name" autocomplete="name" maxlength="120" value="<?= escapeHtml($fullName) ?>" required>
    </label>
    <label>Телефон
        <input type="tel" name="phone" autocomplete="tel" maxlength="25" value="<?= escapeHtml($phone) ?>" required>
    </label>
    <label>Должность
        <input name="position" maxlength="80" value="<?= escapeHtml($position) ?>" required>
    </label>
    <label>Комиссия, %
        <input type="number" name="commission_rate" min="0" max="100" step="0.01" value="<?= escapeHtml(str_replace(',', '.', $commission)) ?>" required>
    </label>
    <label>Дата приёма на работу
        <input type="date" name="hire_date" max="<?= date('Y-m-d') ?>" value="<?= escapeHtml($hireDate) ?>" required>
    </label>

    <fieldset class="wide">
        <legend>Услуги мастера</legend>
        <?php foreach ($services as $id => $service): ?>
            <label class="checkbox">
                <input type="checkbox" name="services[]" value="<?= escapeHtml($id) ?>"<?= isset($selectedServices[$id]) ? ' checked' : '' ?>>
                <?= escapeHtml($service) ?>
            </label>
        <?php endforeach; ?>
    </fieldset>
    <div class="wide"><button type="submit">Добавить мастера</button></div>
</form>
<?php require dirname(__DIR__) . '/views/footer.php'; ?>
