<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

$title = 'Управление СТО';
require dirname(__DIR__) . '/views/header.php';
?>
<nav class="menu" aria-label="Веб-формы СТО">
    <a class="panel" href="masters.php">Добавить мастера</a>
    <a class="panel" href="schedules.php">Сохранить график работы</a>
    <a class="panel" href="appointments.php">Записать клиента</a>
</nav>
<?php require dirname(__DIR__) . '/views/footer.php'; ?>
