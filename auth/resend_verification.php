<?php
// Kirim ulang email aktivasi (anti-abuse: cooldown 60 detik per email)
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/EmailService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/auth/login.php');
}
verify_csrf();

$email = strtolower(trim($_POST['email'] ?? ''));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    set_flash('error', 'Email tidak valid.');
    redirect('/auth/login.php');
}

$db = get_db();
$stmt = $db->prepare("SELECT id, name, is_active, verification_token FROM users WHERE lower(email) = ?");
$stmt->execute([$email]);
$user = $stmt->fetch();

$generic = 'Jika email terdaftar & belum aktif, tautan aktivasi baru telah dikirim.';

if (!$user || (int)$user['is_active'] === 1 || empty($user['verification_token'])) {
    set_flash('info', $generic);
    redirect('/auth/verifikasi_email.php?email=' . urlencode($email));
}

// Cooldown 60 detik (pakai updated_at user)
$stmt = $db->prepare("SELECT EXTRACT(EPOCH FROM (NOW() - updated_at)) FROM users WHERE id = ?");
$stmt->execute([$user['id']]);
$age = (float)($stmt->fetchColumn() ?: 999);
if ($age < 60) {
    set_flash('warning', 'Harus menunggu ' . (60 - (int)floor($age)) . ' detik sebelum mengirim ulang.');
    redirect('/auth/verifikasi_email.php?email=' . urlencode($email));
}

// Token baru (plain, konsisten dengan register) + timestamp
$newToken = bin2hex(random_bytes(32));
$stmt = $db->prepare("UPDATE users SET verification_token = ?, updated_at = NOW() WHERE id = ?");
$stmt->execute([$newToken, $user['id']]);

$emailSvc = new EmailService();
$verifyUrl = BASE_URL . '/auth/verifikasi_email.php?token=' . urlencode($newToken);
$sent = $emailSvc->sendVerificationEmail($email, $user['name'], $verifyUrl);

if ($sent['success']) {
    set_flash('success', $generic);
} else {
    error_log('[resend_verification] gagal kirim ke ' . $email . ': ' . ($sent['error'] ?? '?'));
    set_flash('warning', 'Pengiriman gagal. Coba lagi beberapa menit lagi.');
}
redirect('/auth/verifikasi_email.php?email=' . urlencode($email));
