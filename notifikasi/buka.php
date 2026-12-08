<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/NotificationService.php';

$user = auth_guard();
$link = (new NotificationService())->markRead((int)($_GET['id'] ?? 0), (int)$user['id']);

// Hanya path internal ("/..." tetapi bukan "//host"), supaya tidak jadi open redirect
if ($link !== null && $link !== '' && $link[0] === '/' && !str_starts_with($link, '//')) {
    header('Location: ' . BASE_URL . $link);
    exit;
}
redirect(BASE_URL . '/notifikasi/index.php');
