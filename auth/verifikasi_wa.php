<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../services/WhatsAppService.php';

auth_guard();

$user = current_user();
$isAdmin = is_admin();
$defaultDashboard = $isAdmin ? '/admin/dashboard.php' : '/barang/index.php';
$from = sanitize_input($_GET['from'] ?? '');
$pageTitle = 'Verifikasi Nomor WhatsApp';
$authService = new AuthService();
$otpState = $authService->getWhatsAppOtpState((int)$user['id']);

if (!$otpState || !$otpState['needs_verification']) {
    redirect($defaultDashboard);
}

// Generate OTP awal secara otomatis HANYA jika OTP belum pernah ada, tidak sedang lockout, & tidak dalam cooldown
// Auto-regenerate saat OTP belum ada ATAU sudah kedaluwarsa (contoh: habis "simpan perubahan" di profil),
// lalu langsung kirim ke WhatsApp. bypassCooldown karena ini bukan spam — OTP-nya memang tidak valid lagi.
if (($otpState['is_expired'] || empty($otpState['otp'])) && !$otpState['is_locked'] && $otpState['resend_in'] <= 0) {
    $initRes = $authService->resendWhatsAppOtp((int)$user['id'], true);
    if ($initRes['success']) {
        $otpState = $authService->getWhatsAppOtpState((int)$user['id']);
        if (!empty($otpState['otp'])) {
            $waSvc = new WhatsAppService();
            $waSend = $waSvc->sendOtp((string)$otpState['target_wa'], (string)$otpState['otp'], (int)ceil(AuthService::OTP_TTL_SECONDS / 60));
            if (!$waSend['success']) {
                error_log('[verifikasi_wa] kirim OTP via WA gagal: ' . ($waSend['error'] ?? '?'));
            }
        }
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'verify';
    $redirectSelf = '/auth/verifikasi_wa.php' . (!empty($from) ? '?from=' . urlencode($from) : '');

    if ($action === 'resend') {
        $resend = $authService->resendWhatsAppOtp((int)$user['id']);
        if ($resend['success']) {
            $fresh = $authService->getWhatsAppOtpState((int)$user['id']);
            if (!empty($fresh['otp'])) {
                $waSvc = new WhatsAppService();
                $waSend = $waSvc->sendOtp((string)$fresh['target_wa'], (string)$fresh['otp'], (int)ceil(AuthService::OTP_TTL_SECONDS / 60));
                if (!$waSend['success']) {
                    error_log('[verifikasi_wa] kirim ulang OTP via WA gagal: ' . ($waSend['error'] ?? '?'));
                    set_flash('warning', 'Kode OTP baru dibuat, tetapi gagal terkirim ke WhatsApp. Coba beberapa saat lagi.');
                    redirect($redirectSelf);
                }
            }
            set_flash('info', 'Kode OTP baru telah dikirim ke WhatsApp Anda (berlaku ' . (int)(AuthService::OTP_TTL_SECONDS / 60) . ' menit).');
        } else {
            set_flash('error', $resend['error'] ?? 'Gagal membuat kode OTP baru.');
        }
        redirect($redirectSelf);
    } elseif ($action === 'cancel_change') {
        $cancel = $authService->cancelPendingWhatsAppChange((int)$user['id']);
        if ($cancel['success']) {
            set_flash('info', 'Perubahan nomor WhatsApp dibatalkan. Nomor lama (+' . $cancel['whatsapp'] . ') tetap aktif.');
            redirect('/auth/profil.php');
        } else {
            $errors[] = $cancel['error'] ?? 'Gagal membatalkan perubahan nomor.';
        }
    } else {
        $otp = sanitize_input($_POST['otp'] ?? '');
        $res = $authService->verifyWhatsAppOtp((int)$user['id'], $otp);

        if ($res['success']) {
            if ($from === 'profile' || !empty($res['wa_updated'])) {
                set_flash('success', 'Nomor WhatsApp baru (+' . ($res['whatsapp'] ?? '') . ') berhasil diverifikasi dan kini aktif!');
                redirect('/auth/profil.php');
            } else {
                $okMsg = $isAdmin
                    ? 'Nomor WhatsApp akun Administrator berhasil diverifikasi!'
                    : 'Nomor WhatsApp Anda berhasil diverifikasi! Sekarang Anda dapat menjual dan mem-booking barang.';
                set_flash('success', $okMsg);
                redirect($defaultDashboard);
            }
        } elseif (!empty($res['rolled_back'])) {
            set_flash('error', $res['error']);
            redirect('/auth/profil.php');
        } else {
            $errors[] = $res['error'];
            $otpState = $authService->getWhatsAppOtpState((int)$user['id']);
        }
    }
}

$isPendingChange = $otpState['is_pending_change'];
$targetWa = $otpState['target_wa'];
$currentOtp = $otpState['otp'] ?? '';
$expiresIn = (int)$otpState['expires_in'];
$resendIn = (int)$otpState['resend_in'];
$lockedIn = (int)$otpState['locked_in'];
$isLocked = $otpState['is_locked'];
$isExpired = $otpState['is_expired'];
$remainingAttempts = (int)$otpState['remaining_attempts'];
$maxAttempts = (int)$otpState['max_attempts'];

require_once __DIR__ . '/../views/partials/header.php';
?>

<div class="max-w-md mx-auto px-4 py-12">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 text-center">

        <div class="w-14 h-14 bg-emerald-100 text-emerald-700 rounded-full flex items-center justify-center mx-auto mb-4">
            <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 1.5H8.25A2.25 2.25 0 006 3.75v16.5a2.25 2.25 0 002.25 2.25h7.5A2.25 2.25 0 0018 20.25V3.75a2.25 2.25 0 00-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3" />
            </svg>
        </div>

        <h1 class="text-xl font-bold text-slate-900 tracking-tight">
            <?= $isPendingChange ? 'Verifikasi Perubahan Nomor WhatsApp' : 'Verifikasi Nomor WhatsApp' ?>
        </h1>

        <?php if ($isPendingChange): ?>
            <p class="text-xs sm:text-sm text-slate-600 mt-2 leading-relaxed">
                Masukkan kode OTP untuk mengaktifkan nomor baru <strong class="text-slate-900 font-mono">+<?= e($targetWa) ?></strong>.
                Nomor lama (<span class="font-mono">+<?= e($otpState['whatsapp']) ?></span>) tetap aktif apabila proses dibatalkan atau gagal <?= $maxAttempts ?> kali.
            </p>
        <?php else: ?>
            <p class="text-xs sm:text-sm text-slate-600 mt-2 leading-relaxed">
                <?php if ($isAdmin): ?>
                    Nomor WhatsApp Anda (<strong class="text-slate-900 font-mono">+<?= e($targetWa) ?></strong>) digunakan sebagai kontak resmi pengelola platform PREVO. Masukkan kode OTP untuk menyelesaikan verifikasi.
                <?php else: ?>
                    Nomor WhatsApp Anda (<strong class="text-slate-900 font-mono">+<?= e($targetWa) ?></strong>) digunakan untuk menghubungkan penjual dan pembeli saat COD kampus. Silakan masukkan kode OTP untuk mengaktifkan fitur transaksi.
                <?php endif; ?>
            </p>
        <?php endif; ?>

        <!-- Indikator Batas Percobaan & Masa Berlaku -->
        <div class="mt-4 flex flex-wrap items-center justify-center gap-2 text-[11px]">
            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full border font-semibold <?= $remainingAttempts <= 1 ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-slate-50 border-slate-200 text-slate-700' ?>">
                Sisa percobaan: <strong><?= $remainingAttempts ?>/<?= $maxAttempts ?></strong>
            </span>
            <?php if (!$isLocked): ?>
                <span id="otpExpiryBadge" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full border font-semibold <?= $isExpired ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-emerald-50 border-emerald-200 text-emerald-800' ?>">
                    <?php if ($isExpired): ?>
                        Kode OTP kedaluwarsa
                    <?php else: ?>
                        Berlaku: <strong id="otpExpiryTimer" class="font-mono"><?= sprintf('%02d:%02d', intdiv($expiresIn, 60), $expiresIn % 60) ?></strong>
                    <?php endif; ?>
                </span>
            <?php endif; ?>
        </div>

        <?php if ($isLocked): ?>
            <!-- Status Lockout Akibat Gagal Berulang -->
            <div class="my-5 p-4 bg-rose-50 border border-rose-200 rounded-xl text-left text-xs text-rose-900 space-y-1.5">
                <div class="font-bold text-rose-800">Verifikasi Dikunci Sementara</div>
                <p class="leading-relaxed">
                    Anda telah mencapai batas maksimal percobaan gagal. Silakan tunggu
                    <strong id="otpLockTimer" class="font-mono"><?= sprintf('%02d:%02d', intdiv($lockedIn, 60), $lockedIn % 60) ?></strong>
                    sebelum dapat meminta kode OTP baru.
                </p>
            </div>
        <?php elseif (!$isExpired && !empty($currentOtp) && !(new WhatsAppService())->isEnabled()): ?>
            <!-- Banner Simulasi OTP -->
            <div id="otpSimCard" class="my-5 p-3.5 bg-emerald-50 border border-emerald-200 rounded-xl text-left text-xs text-emerald-950">
                <div class="font-bold mb-1 flex items-center gap-1.5">
                    <span>Kode OTP Pengujian Lokal / Sidang:</span>
                </div>
                <div class="flex items-center justify-between mt-2">
                    <span class="text-lg font-mono font-extrabold tracking-widest text-emerald-800 bg-white px-3 py-1 rounded border border-emerald-300">
                        <?= e($currentOtp) ?>
                    </span>
                    <button type="button" id="btnAutoFillOtp" onclick="document.getElementById('inputOtp').value = '<?= e($currentOtp) ?>'"
                            class="text-xs bg-emerald-700 text-white font-semibold px-2.5 py-1.5 rounded-lg hover:bg-emerald-800 shadow-xs transition-colors">
                        Salin Otomatis
                    </button>
                </div>
            </div>
        <?php elseif ((new WhatsAppService())->isEnabled() && !$isExpired && !empty($currentOtp)): ?>
            <!-- OTP dikirim via WhatsApp (mode asli) -->
            <div class="my-5 p-3.5 bg-emerald-50 border border-emerald-200 rounded-xl text-left text-xs text-emerald-950">
                <div class="font-bold mb-1">📲 Kode OTP telah dikirim ke WhatsApp kamu</div>
                <p class="text-[11px] leading-relaxed">Cek pesan WhatsApp di nomor +<?= e($targetWa) ?>, lalu masukkan 6 digit kodenya di bawah. Belum masuk? Gunakan tombol <strong>Kirim Ulang OTP</strong>.</p>
            </div>
        <?php elseif ($isExpired): ?>
            <!-- Banner OTP Kedaluwarsa -->
            <div class="my-5 p-3.5 bg-amber-50 border border-amber-200 rounded-xl text-left text-xs text-amber-950">
                <div class="font-bold mb-1">Kode OTP Kedaluwarsa</div>
                <p class="text-[11px] leading-relaxed">Masa berlaku kode OTP telah habis. Silakan klik tombol <strong>Kirim Ulang OTP</strong> di bawah untuk membuat kode baru.</p>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="mb-4 p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs font-semibold text-rose-800 text-left">
                <?php foreach ($errors as $err): ?>
                    <p><?= e($err) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form action="<?= BASE_URL ?>/auth/verifikasi_wa.php<?= !empty($from) ? '?from=' . urlencode($from) : '' ?>" method="POST" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="verify">

            <div>
                <input type="text" name="otp" id="inputOtp" required maxlength="6" inputmode="numeric" pattern="[0-9]{6}"
                       placeholder="Masukkan 6 Digit OTP"
                       <?= ($isLocked || $isExpired) ? 'disabled' : '' ?>
                       class="w-full text-center tracking-widest font-mono text-lg font-bold py-2.5 px-4 rounded-xl border border-slate-300 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed">
            </div>

            <button type="submit" id="btnSubmitOtp"
                    <?= ($isLocked || $isExpired) ? 'disabled' : '' ?>
                    class="w-full py-3 bg-emerald-600 hover:bg-emerald-500 disabled:bg-slate-300 disabled:cursor-not-allowed text-white font-bold text-sm rounded-xl shadow-md transition-all">
                Verifikasi WhatsApp
            </button>
        </form>

        <!-- Aksi Kirim Ulang OTP & Batalkan / Kembali -->
        <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
            <form action="<?= BASE_URL ?>/auth/verifikasi_wa.php<?= !empty($from) ? '?from=' . urlencode($from) : '' ?>" method="POST" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="resend">
                <button type="submit" id="btnResendOtp"
                        <?= ($isLocked || $resendIn > 0) ? 'disabled' : '' ?>
                        class="inline-flex items-center gap-1 text-xs font-semibold transition-colors <?= ($isLocked || $resendIn > 0) ? 'text-slate-400 cursor-not-allowed' : 'text-emerald-700 hover:text-emerald-800 hover:underline' ?>">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                    </svg>
                    <span id="resendBtnLabel">
                        <?php if ($isLocked): ?>
                            Kirim Ulang (Terkunci)
                        <?php elseif ($resendIn > 0): ?>
                            Kirim Ulang (<?= $resendIn ?> dtk)
                        <?php else: ?>
                            Kirim Ulang OTP
                        <?php endif; ?>
                    </span>
                </button>
            </form>

            <?php if ($isPendingChange): ?>
                <form action="<?= BASE_URL ?>/auth/verifikasi_wa.php<?= !empty($from) ? '?from=' . urlencode($from) : '' ?>" method="POST"
                      onsubmit="return confirm('Batalkan perubahan nomor WhatsApp dan kembali menggunakan nomor awal (+<?= e($otpState['whatsapp']) ?>)?');"
                      class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel_change">
                    <button type="submit" class="text-xs text-rose-600 hover:text-rose-700 font-semibold hover:underline">
                        Batalkan &amp; Kembali ke Nomor Awal
                    </button>
                </form>
            <?php else: ?>
                <a href="<?= BASE_URL ?>/auth/profil.php" class="text-slate-500 hover:text-slate-800 font-semibold hover:underline">
                    Kembali ke Profil &rarr;
                </a>
            <?php endif; ?>
        </div>

    </div>
</div>

<script>
(function () {
    const fmt = (s) => {
        const m = String(Math.floor(s / 60)).padStart(2, '0');
        const sec = String(s % 60).padStart(2, '0');
        return `${m}:${sec}`;
    };

    // 1. Countdown Lockout
    let lockedLeft = <?= $lockedIn ?>;
    if (lockedLeft > 0) {
        const lockEl = document.getElementById('otpLockTimer');
        const lockInterval = setInterval(() => {
            lockedLeft--;
            if (lockedLeft <= 0) {
                clearInterval(lockInterval);
                window.location.reload();
            } else if (lockEl) {
                lockEl.textContent = fmt(lockedLeft);
            }
        }, 1000);
        return;
    }

    // 2. Countdown Masa Berlaku OTP (TTL)
    let expiryLeft = <?= $expiresIn ?>;
    const expiryTimer = document.getElementById('otpExpiryTimer');
    const expiryBadge = document.getElementById('otpExpiryBadge');
    const inputOtp = document.getElementById('inputOtp');
    const btnSubmit = document.getElementById('btnSubmitOtp');
    const simCard = document.getElementById('otpSimCard');

    if (expiryLeft > 0 && expiryTimer) {
        const expInterval = setInterval(() => {
            expiryLeft--;
            if (expiryLeft <= 0) {
                clearInterval(expInterval);
                if (expiryBadge) {
                    expiryBadge.className = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-full border font-semibold bg-rose-50 border-rose-200 text-rose-700';
                    expiryBadge.textContent = 'Kode OTP kedaluwarsa';
                }
                if (inputOtp) inputOtp.disabled = true;
                if (btnSubmit) btnSubmit.disabled = true;
                if (simCard) simCard.classList.add('opacity-50');
            } else {
                expiryTimer.textContent = fmt(expiryLeft);
            }
        }, 1000);
    }

    // 3. Countdown Cooldown Kirim Ulang OTP (30 detik)
    let resendLeft = <?= $resendIn ?>;
    const btnResend = document.getElementById('btnResendOtp');
    const resendLabel = document.getElementById('resendBtnLabel');
    if (resendLeft > 0 && btnResend && resendLabel) {
        const resendInterval = setInterval(() => {
            resendLeft--;
            if (resendLeft <= 0) {
                clearInterval(resendInterval);
                btnResend.disabled = false;
                btnResend.className = 'inline-flex items-center gap-1 text-xs font-semibold transition-colors text-emerald-700 hover:text-emerald-800 hover:underline';
                resendLabel.textContent = 'Kirim Ulang OTP';
            } else {
                resendLabel.textContent = `Kirim Ulang (${resendLeft} dtk)`;
            }
        }, 1000);
    }
})();
</script>

<?php require_once __DIR__ . '/../views/partials/footer.php'; ?>
