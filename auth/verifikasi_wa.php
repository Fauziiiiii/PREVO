<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/AuthService.php';

auth_guard('mahasiswa');

$user = current_user();
if (!empty($user['whatsapp_verified_at'])) {
    redirect('/barang/index.php');
}

$from = sanitize_input($_GET['from'] ?? '');
$pageTitle = 'Verifikasi Nomor WhatsApp';
$authService = new AuthService();
$userData = $authService->getUserById($user['id']);
$currentOtp = $userData['whatsapp_otp'] ?? '';

// Jika OTP belum dibuat (misal null), buatkan otomatis
if (empty($currentOtp)) {
    $resendInit = $authService->resendWhatsAppOtp($user['id']);
    if ($resendInit['success']) {
        $currentOtp = $resendInit['otp'];
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'verify';

    if ($action === 'resend') {
        $resend = $authService->resendWhatsAppOtp($user['id']);
        if ($resend['success']) {
            set_flash('info', 'Kode OTP baru telah berhasil dibuat dan dikirimkan (Simulasi WhatsApp).');
        } else {
            set_flash('error', $resend['error'] ?? 'Gagal membuat kode OTP baru.');
        }
        $redirectUrl = '/auth/verifikasi_wa.php' . (!empty($from) ? '?from=' . urlencode($from) : '');
        redirect($redirectUrl);
    } else {
        $otp = sanitize_input($_POST['otp'] ?? '');
        $res = $authService->verifyWhatsAppOtp($user['id'], $otp);

        if ($res['success']) {
            if ($from === 'profile') {
                set_flash('success', 'Nomor WhatsApp baru Anda berhasil diverifikasi ulang! Informasi kontak profil Anda telah aktif.');
                redirect('/auth/profil.php');
            } else {
                set_flash('success', 'Nomor WhatsApp Anda berhasil diverifikasi! Sekarang Anda dapat menjual dan mem-booking barang.');
                redirect('/barang/index.php');
            }
        } else {
            $errors[] = $res['error'];
        }
    }
}

require_once __DIR__ . '/../views/partials/header.php';
?>

<div class="max-w-md mx-auto px-4 py-12">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 text-center">
        
        <div class="w-14 h-14 bg-emerald-100 text-emerald-700 rounded-full flex items-center justify-center mx-auto mb-4">
            <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 1.5H8.25A2.25 2.25 0 006 3.75v16.5a2.25 2.25 0 002.25 2.25h7.5A2.25 2.25 0 0018 20.25V3.75a2.25 2.25 0 00-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3" />
            </svg>
        </div>

        <h1 class="text-xl font-bold text-slate-900 tracking-tight">Verifikasi Nomor WhatsApp</h1>
        <p class="text-xs sm:text-sm text-slate-600 mt-2 leading-relaxed">
            Nomor WhatsApp Anda (<strong class="text-slate-900 font-mono">+<?= e($userData['whatsapp'] ?? '') ?></strong>) digunakan untuk menghubungkan penjual dan pembeli saat COD kampus. Silakan masukkan kode OTP untuk mengaktifkan fitur transaksi.
        </p>

        <!-- Banner Simulasi OTP -->
        <div class="my-5 p-3.5 bg-emerald-50 border border-emerald-200 rounded-xl text-left text-xs text-emerald-950">
            <div class="font-bold mb-1 flex items-center gap-1.5">
                <span>🔐</span> Kode OTP Pengujian Lokal / Sidang:
            </div>
            <div class="flex items-center justify-between mt-2">
                <span class="text-lg font-mono font-extrabold tracking-widest text-emerald-800 bg-white px-3 py-1 rounded border border-emerald-300">
                    <?= e($currentOtp ?: 'Membuat kode...') ?>
                </span>
                <button type="button" onclick="document.getElementById('inputOtp').value = '<?= e($currentOtp) ?>'"
                        class="text-xs bg-emerald-700 text-white font-semibold px-2.5 py-1.5 rounded-lg hover:bg-emerald-800 shadow-xs transition-colors">
                    Salin Otomatis
                </button>
            </div>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="mb-4 p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs font-semibold text-rose-800 text-left">
                <?php foreach ($errors as $err): ?>
                    <p>⚠️ <?= e($err) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form action="<?= BASE_URL ?>/auth/verifikasi_wa.php<?= !empty($from) ? '?from=' . urlencode($from) : '' ?>" method="POST" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="verify">

            <div>
                <input type="text" name="otp" id="inputOtp" required maxlength="6" placeholder="Masukkan 6 Digit OTP"
                       class="w-full text-center tracking-widest font-mono text-lg font-bold py-2.5 px-4 rounded-xl border border-slate-300 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
            </div>

            <button type="submit" 
                    class="w-full py-3 bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm rounded-xl shadow-md transition-all">
                Verifikasi WhatsApp
            </button>
        </form>

        <!-- Aksi Kirim Ulang OTP & Ganti Nomor -->
        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2 text-xs text-slate-500">
            <form action="<?= BASE_URL ?>/auth/verifikasi_wa.php<?= !empty($from) ? '?from=' . urlencode($from) : '' ?>" method="POST" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="resend">
                <button type="submit" class="inline-flex items-center gap-1 text-xs text-emerald-700 hover:text-emerald-800 font-semibold hover:underline">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                    </svg>
                    <span>Kirim Ulang OTP</span>
                </button>
            </form>
            <a href="<?= BASE_URL ?>/auth/profil.php" class="text-slate-500 hover:text-slate-800 font-semibold hover:underline">
                Salah nomor? Ganti di Profil &rarr;
            </a>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/../views/partials/footer.php'; ?>
