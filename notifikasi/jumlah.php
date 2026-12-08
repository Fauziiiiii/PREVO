<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../services/NotificationService.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['unread' => 0]);
    exit;
}

$uid = (int)current_user()['id'];
session_write_close();   // jangan menahan kunci sesi selama query berjalan

try {
    echo json_encode(['unread' => (new NotificationService())->unreadCount($uid)]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['unread' => 0]);
}
