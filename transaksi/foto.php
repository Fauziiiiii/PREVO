<?php
// ============================================================
//  PREVO - Foto bukti serah terima (private)
//  Hanya pembeli, penjual, atau admin pada transaksi tersebut yang boleh melihat.
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/TransactionService.php';

$user = auth_guard();
$photo = (new TransactionService())->getPhoto((int)($_GET['id'] ?? 0));

$allowed = $photo && (
    $user['role'] === 'admin'
    || (int)$user['id'] === (int)$photo['buyer_id']
    || (int)$user['id'] === (int)$photo['seller_id']
);

// Nama file hanya berisi hex + ekstensi; tolak yang lain agar tidak bisa keluar folder
$file = $photo ? HANDOVER_UPLOAD_PATH . '/' . basename($photo['path']) : '';

if (!$allowed || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', basename($photo['path'])) || !is_file($file)) {
    http_response_code(404);
    exit('Foto tidak ditemukan.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($file));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($file);
