<?php
header('Content-Type: text/html; charset=UTF-8');

$success = $_SESSION['form_success'] ?? null;
unset($_SESSION['form_success']);
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escapeHtml($title) ?> | СТО</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header class="top">
        <div class="container"><a href="index.php">СТО</a></div>
    </header>
    <main class="container">
        <h1><?= escapeHtml($title) ?></h1>
        <?php if ($success !== null): ?>
            <p class="message success" role="status"><?= escapeHtml($success) ?></p>
        <?php endif; ?>
        <?php if (isset($error)): ?>
            <p class="message error" role="alert"><?= escapeHtml($error) ?></p>
        <?php endif; ?>
