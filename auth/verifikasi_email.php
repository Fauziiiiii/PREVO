<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/AuthService.php';

$pageTitle = 'Verifikasi Email Kampus';
$token = $_GET['token'] ?? '';
$authService = new AuthService();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $tokenToVerify = $_POST['token'] ?? '';
    $res = $authService->verifyEmailToken($tokenToVerify);

    if ($res['success']) {
        set_flash('success', 'Email kampus berhasil diverifikasi! Akun Anda kini aktif, silakan login.');
        redirect('/auth/login.php');
    } else {
        set_flash('error', $res['error']);
        redirect('/auth/verifikasi_email.php?token=' . urlencode($tokenToVerify));
    }
}

require_once __DIR__ . '/../views/partials/header.php';
?>

<div class="max-w-md mx-auto px-4 py-12">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 text-center">
        
        <div class="w-14 h-14 bg-emerald-100 text-emerald-700 rounded-full flex items-center justify-center mx-auto mb-4">
            <?= render_ui_icon('mail', 'w-7 h-7') ?>
        </div>

        <h1 class="text-xl font-bold text-slate-900 tracking-tight">Verifikasi Email Kampus</h1>
        <p class="text-xs sm:text-sm text-slate-600 mt-2 leading-relaxed">
            Untuk memastikan keamanan ekosistem civitas akademika Polinema, tautan aktivasi telah dikirimkan ke email kampus Anda.
        </p>

        <?php $email = trim($_GET['email'] ?? ''); ?>
        <?php if (!empty($token)): ?>
            <!-- Link dari email: tampilkan tombol aktivasi sekali klik -->
            <p class="text-xs text-slate-500 mt-1 mb-2">Klik tombol di bawah untuk mengaktifkan akun Anda.</p>
            <form action="<?= BASE_URL ?>/auth/verifikasi_email.php" method="POST" class="mt-2">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <button type="submit"
                        class="w-full py-3 bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm rounded-xl shadow-md transition-all">
                    Aktivasi Akun Sekarang
                </button>
            </form>
        <?php elseif (!empty($email)): ?>
            <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4 text-left text-sm text-emerald-900">
                ✅ Email aktivasi telah dikirim ke <strong><?= e($email) ?></strong>.<br>
                <span class="text-xs text-emerald-700">Belum muncul? Cek folder spam/promosi, atau klik kirim ulang di bawah.</span>
            </div>
            <form action="<?= BASE_URL ?>/auth/resend_verification.php" method="POST" class="mt-4">
                <?= csrf_field() ?>
                <input type="hidden" name="email" value="<?= e($email) ?>">
                <button type="submit"
                        class="w-full py-3 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-sm rounded-xl border border-slate-200 transition-all">
                    Kirim ulang email aktivasi
                </button>
            </form>
        <?php else: ?>
            <a href="<?= BASE_URL ?>/auth/login.php" class="inline-block py-2.5 px-5 bg-slate-900 text-white text-xs font-bold rounded-xl">
                Kembali ke Login
            </a>
        <?php endif; ?>

    </div>
</div>

<?php require_once __DIR__ . '/../views/partials/footer.php'; ?>
