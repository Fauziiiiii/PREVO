<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../services/ItemService.php';

auth_guard('mahasiswa');
$user = current_user();
$itemId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/barang/kelola.php');
}
verify_csrf();

$r = (new ItemService())->deleteImage($itemId, (int)$user['id'], (string)($_POST['path'] ?? ''));
set_flash($r['success'] ? 'success' : 'error',
          $r['success'] ? 'Foto dihapus. Barang menunggu persetujuan ulang.' : $r['error']);
redirect('/barang/edit.php?id=' . $itemId);