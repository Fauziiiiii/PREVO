<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../services/TransactionService.php';

// auth_guard() mengembalikan data user sesi yang sudah disinkronkan role-nya dari DB
$currentUser = auth_guard();
$isAdmin = is_admin();
$targetId = isset($_GET['id']) ? (int)$_GET['id'] : (int)$currentUser['id'];
$isOwnProfile = ($targetId === (int)$currentUser['id']);

// Pembedaan hak akses (Authorization) antara Admin dan User biasa
$canEditProfile = $isOwnProfile;
$canViewPrivateContact = ($isOwnProfile || $isAdmin);
$canViewTransactionHistory = $isAdmin;

$authService = new AuthService();
$userProfile = $authService->getUserById($targetId);

if (!$userProfile) {
    set_flash('error', 'Pengguna tidak ditemukan.');
    redirect('/barang/index.php');
}

$pageTitle = 'Profil · ' . $userProfile['name'];
$errors = [];

// Tolak tegas request POST jika bukan pemilik profil (termasuk admin yang melihat profil orang lain)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$canEditProfile) {
    http_response_code(403);
    set_flash('error', 'Akses ditolak: Anda tidak memiliki izin mengubah profil pengguna ini.');
    redirect('/auth/profil.php?id=' . $targetId);
}

// Handle update profil / pembatalan ganti nomor WA jika profil sendiri
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEditProfile) {
    verify_csrf();
    $postAction = $_POST['action'] ?? 'update_profile';

    if ($postAction === 'cancel_wa_change') {
        $cancelRes = $authService->cancelPendingWhatsAppChange((int)$currentUser['id']);
        if ($cancelRes['success']) {
            set_flash('info', 'Permintaan perubahan nomor WhatsApp dibatalkan. Nomor lama (+' . $cancelRes['whatsapp'] . ') tetap aktif.');
        } else {
            set_flash('error', $cancelRes['error'] ?? 'Gagal membatalkan perubahan nomor WhatsApp.');
        }
        redirect('/auth/profil.php');
    }

    $updateData = [
        'whatsapp'  => sanitize_input($_POST['whatsapp'] ?? ''),
        'instagram' => sanitize_input($_POST['instagram'] ?? ''),
        'telegram'  => sanitize_input($_POST['telegram'] ?? ''),
    ];

    $res = $authService->updateProfile($currentUser['id'], $updateData);
    if ($res['success']) {
        if (!empty($res['needs_wa_verification'])) {
            set_flash('info', 'Kode OTP telah dikirim ke nomor baru (+' . $res['new_wa'] . '). Masukkan OTP dalam 3 menit untuk menyelesaikan pergantian nomor.');
            redirect('/auth/verifikasi_wa.php?from=profile');
        } else {
            set_flash('success', 'Profil dan informasi kontak berhasil diperbarui!');
            redirect('/auth/profil.php');
        }
    } else {
        $errors[] = $res['error'];
    }
}

$otpState = ($canEditProfile && !$isAdmin) ? $authService->getWhatsAppOtpState((int)$currentUser['id']) : null;
$isWaLocked = !empty($otpState) && ($otpState['needs_verification'] || $otpState['is_locked']);

// Ambil listing barang milik user ini (Admin melihat semua status, user biasa hanya aktif)
$db = get_db();
$itemStatusClause = $isAdmin ? '' : "AND i.status IN ('tersedia', 'booking')";
$stmt = $db->prepare("SELECT i.*, c.name as category_name 
                      FROM items i 
                      JOIN categories c ON c.id = i.category_id 
                      WHERE i.seller_id = :seller_id {$itemStatusClause}
                      ORDER BY i.created_at DESC");
$stmt->execute(['seller_id' => $targetId]);
$userItems = $stmt->fetchAll();

// Ambil ulasan yang diterima user ini
$stmtReview = $db->prepare("SELECT r.*, u.name as reviewer_name, t.completed_at 
                            FROM reviews r 
                            JOIN users u ON u.id = r.reviewer_id 
                            JOIN transactions t ON t.id = r.transaction_id
                            WHERE r.seller_id = :seller_id 
                            ORDER BY r.created_at DESC LIMIT 5");
$stmtReview->execute(['seller_id' => $targetId]);
$userReviews = $stmtReview->fetchAll();

// Ambil riwayat transaksi HANYA jika pengunjung memiliki otorisasi Admin
$txTab = in_array($_GET['tx_tab'] ?? '', ['buying', 'selling'], true) ? $_GET['tx_tab'] : null;
$buyingTransactions = [];
$sellingTransactions = [];
if ($canViewTransactionHistory) {
    $txService = new TransactionService();
    $txData = $txService->getUserTransactionsAuthorized($targetId, $currentUser);
    if ($txData['authorized']) {
        $buyingTransactions = $txData['buying'];
        $sellingTransactions = $txData['selling'];
    }
}
if ($txTab === null) {
    $txTab = (empty($buyingTransactions) && !empty($sellingTransactions)) ? 'selling' : 'buying';
}

require_once __DIR__ . '/../views/partials/header.php';
?>

<div class="max-w-6xl mx-auto px-4 py-8">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        
        <!-- Kolom Kiri: Kartu Profil & Identitas Kampus -->
        <div class="space-y-6">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 text-center">
                <div class="w-20 h-20 rounded-full bg-slate-900 text-white font-extrabold text-2xl flex items-center justify-center mx-auto shadow-md ring-4 ring-slate-100">
                    <?= strtoupper(substr($userProfile['name'], 0, 1)) ?>
                </div>

                <h1 class="text-lg font-bold text-slate-950 mt-4 leading-tight"><?= e($userProfile['name']) ?></h1>
                <p class="text-xs text-slate-500 mt-0.5">NIM: <?= e($userProfile['nim']) ?></p>

                <div class="mt-3 flex flex-wrap items-center justify-center gap-1.5">
                    <span class="inline-flex items-center gap-1 text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200 px-2.5 py-0.5 rounded-full">
                        <span>✓</span> Mahasiswa Terverifikasi
                    </span>
                    <?php if (!empty($userProfile['whatsapp_verified_at'])): ?>
                        <span class="inline-flex items-center gap-1 text-[11px] font-semibold bg-blue-50 text-blue-800 border border-blue-200 px-2.5 py-0.5 rounded-full">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                            </svg>
                            WA Terverifikasi
                        </span>
                        <?php if ($isOwnProfile && !$isAdmin && !empty($otpState['is_pending_change'])): ?>
                            <a href="<?= BASE_URL ?>/auth/verifikasi_wa.php?from=profile"
                               class="inline-flex items-center gap-1 text-[11px] font-semibold bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 px-2.5 py-0.5 rounded-full transition-colors">
                                Ganti WA Menunggu OTP · Verifikasi
                            </a>
                        <?php endif; ?>
                    <?php elseif ($isOwnProfile && !$isAdmin): ?>
                        <a href="<?= BASE_URL ?>/auth/verifikasi_wa.php?from=profile"
                           class="inline-flex items-center gap-1 text-[11px] font-semibold bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 px-2.5 py-0.5 rounded-full transition-colors">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                            </svg>
                            WA Belum Terverifikasi · Verifikasi
                        </a>
                    <?php else: ?>
                        <span class="inline-flex items-center gap-1 text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 px-2.5 py-0.5 rounded-full">
                            WA Belum Terverifikasi
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Akademik Info -->
                <div class="mt-5 pt-4 border-t border-slate-100 text-left text-xs space-y-2 text-slate-600">
                    <div>
                        <span class="text-slate-400 block text-[10px] uppercase font-bold">Jurusan</span>
                        <span class="font-semibold text-slate-800"><?= e($userProfile['jurusan'] ?? 'Politeknik Negeri Malang') ?></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[10px] uppercase font-bold">Program Studi</span>
                        <span class="font-semibold text-slate-800"><?= e($userProfile['prodi'] ?? '-') ?></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[10px] uppercase font-bold">Reputasi Penjual</span>
                        <?php if ((int)($userProfile['total_reviews'] ?? 0) > 0): ?>
                            <span class="font-bold text-amber-600">
                                ★ <?= number_format((float)$userProfile['avg_rating'], 1) ?>
                            </span>
                            <span class="text-slate-500">(<?= (int)$userProfile['total_reviews'] ?> Ulasan Sukses COD)</span>
                        <?php else: ?>
                            <span class="font-semibold text-slate-700 text-xs">⭐ Penjual Baru</span>
                            <span class="text-slate-400 text-xs">(Belum ada ulasan)</span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Kontak Pribadi (Tampil Jika Profil Sendiri atau Mode Audit Admin) -->
                <?php if ($canViewPrivateContact): ?>
                    <div class="mt-5 pt-4 border-t border-slate-100 text-left text-xs space-y-2 text-slate-600">
                        <div class="flex items-center justify-between">
                            <span class="text-slate-400 block text-[10px] uppercase font-bold">Kontak Transaksi (Privat)</span>
                            <?php if ($isAdmin && !$isOwnProfile): ?>
                                <span class="px-1.5 py-0.5 rounded bg-blue-950 text-amber-300 text-[10px] font-bold">Akses Admin</span>
                            <?php endif; ?>
                        </div>
                        <div><strong>Email Kampus:</strong> <?= e($userProfile['email']) ?></div>
                        <div><strong>WhatsApp:</strong> +<?= e($userProfile['whatsapp']) ?></div>
                        <?php if (!empty($userProfile['instagram'])): ?>
                            <div><strong>Instagram:</strong> @<?= e($userProfile['instagram']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($userProfile['telegram'])): ?>
                            <div><strong>Telegram:</strong> @<?= e($userProfile['telegram']) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Form Edit Profil Sendiri -->
            <?php if ($canEditProfile): ?>
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                    <h3 class="text-sm font-bold text-slate-900 mb-3 flex items-center gap-1.5">
                        <span>⚙️</span> Perbarui Kontak & Profil
                    </h3>

                    <?php if (!empty($errors)): ?>
                        <div class="mb-3 p-3 bg-rose-50 border border-rose-200 rounded-lg text-xs font-semibold text-rose-800">
                            <?php foreach ($errors as $err): ?>
                                <p>⚠️ <?= e($err) ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form action="<?= BASE_URL ?>/auth/profil.php" method="POST" class="space-y-3.5 text-xs">
                        <?= csrf_field() ?>

                        <!-- Nama Mahasiswa (Terkunci - Data Resmi Polinema) -->
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block font-semibold text-slate-700">Nama Lengkap Mahasiswa</label>
                                <span class="text-[10px] text-slate-400 font-normal flex items-center gap-1">
                                    <span>🔒</span> Terkunci (Identitas Resmi)
                                </span>
                            </div>
                            <input type="text" value="<?= e($userProfile['name']) ?>" disabled readonly
                                   class="w-full px-3 py-2 rounded-lg border border-slate-200 bg-slate-100 text-slate-500 font-medium cursor-not-allowed select-none">
                            <p class="text-[10px] text-slate-400 mt-1">Nama terikat pada NIM resmi mahasiswa Polinema dan tidak dapat diubah.</p>
                        </div>

                        <!-- Nomor WhatsApp -->
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block font-semibold text-slate-700">Nomor WhatsApp</label>
                                <?php if (!empty($otpState['is_pending_change'])): ?>
                                    <span class="text-[10px] text-amber-700 font-bold">Menunggu OTP Nomor Baru</span>
                                <?php elseif (!empty($otpState['is_locked'])): ?>
                                    <span class="text-[10px] text-rose-700 font-bold">Dikunci Sementara</span>
                                <?php elseif (!empty($userProfile['whatsapp_verified_at'])): ?>
                                    <span class="text-[10px] text-emerald-700 font-bold flex items-center gap-0.5">
                                        <span>✓</span> Terverifikasi
                                    </span>
                                <?php else: ?>
                                    <span class="text-[10px] text-amber-700 font-bold flex items-center gap-0.5">
                                        <span>⚠️</span> Belum Terverifikasi
                                    </span>
                                <?php endif; ?>
                            </div>

                            <?php if ($isWaLocked): ?>
                                <input type="text" value="<?= e($userProfile['whatsapp']) ?>" disabled readonly
                                       class="w-full px-3 py-2 rounded-lg border border-slate-200 bg-slate-100 text-slate-500 font-mono cursor-not-allowed select-none">
                            <?php else: ?>
                                <input type="text" name="whatsapp" required value="<?= e($userProfile['whatsapp']) ?>" placeholder="08xxxxxxxxxx"
                                       class="w-full px-3 py-2 rounded-lg border border-slate-300 focus:outline-none focus:border-emerald-600 font-mono">
                                <p class="text-[10px] text-slate-400 mt-1">Mengganti nomor WhatsApp memerlukan verifikasi OTP (batas 3x percobaan, berlaku 3 menit).</p>
                            <?php endif; ?>

                            <?php if (!$isAdmin && !empty($otpState)): ?>
                                <?php if ($otpState['is_pending_change']): ?>
                                    <div class="mt-2.5 p-3 bg-amber-50 border border-amber-200 rounded-xl space-y-2">
                                        <p class="text-[11px] text-amber-900 leading-relaxed">
                                            Perubahan ke <strong class="font-mono">+<?= e($otpState['pending_whatsapp']) ?></strong> menunggu verifikasi OTP. Nomor lama (<strong class="font-mono">+<?= e($userProfile['whatsapp']) ?></strong>) tetap aktif hingga selesai.
                                        </p>
                                        <div class="flex flex-col gap-1.5">
                                            <a href="<?= BASE_URL ?>/auth/verifikasi_wa.php?from=profile"
                                               class="inline-flex items-center justify-center gap-1.5 w-full py-2 px-3 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-[11px] transition-colors shadow-2xs">
                                                <span>Lanjutkan Verifikasi OTP</span>
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                                </svg>
                                            </a>
                                            <button type="button" onclick="if(confirm('Batalkan perubahan nomor WhatsApp ke +<?= e($otpState['pending_whatsapp']) ?> dan tetap gunakan nomor lama?')) document.getElementById('cancelWaChangeForm').submit();"
                                                    class="w-full py-1.5 px-3 rounded-lg border border-amber-300 bg-white hover:bg-amber-100/60 text-amber-900 font-semibold text-[11px] transition-colors">
                                                Batalkan Perubahan Nomor
                                            </button>
                                        </div>
                                    </div>
                                <?php elseif (!$otpState['is_verified']): ?>
                                    <div class="mt-2.5 p-3 bg-amber-50 border border-amber-200 rounded-xl space-y-2">
                                        <p class="text-[11px] text-amber-900 leading-relaxed">
                                            Nomor <strong class="font-mono">+<?= e($userProfile['whatsapp']) ?></strong> belum terverifikasi dan tidak dapat diganti sebelum verifikasi OTP selesai.
                                        </p>
                                        <a href="<?= BASE_URL ?>/auth/verifikasi_wa.php?from=profile"
                                           class="inline-flex items-center justify-center gap-1.5 w-full py-2 px-3 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-[11px] transition-colors shadow-2xs">
                                            <span>Lanjutkan Verifikasi OTP</span>
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                            </svg>
                                        </a>
                                    </div>
                                <?php elseif ($otpState['is_locked']): ?>
                                    <div class="mt-2.5 p-3 bg-rose-50 border border-rose-200 rounded-xl text-[11px] text-rose-900 leading-relaxed">
                                        Pengubahan nomor WhatsApp dikunci sementara akibat gagal verifikasi OTP. Silakan coba lagi dalam <strong id="profileLockCountdown" class="font-mono"><?= (int)$otpState['locked_in'] ?></strong> detik.
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>

                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Akun Instagram (Opsional)</label>
                            <input type="text" name="instagram" value="<?= e($userProfile['instagram'] ?? '') ?>" placeholder="username_tanpa_@"
                                   class="w-full px-3 py-2 rounded-lg border border-slate-300 focus:outline-none focus:border-emerald-600">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Telegram (Opsional)</label>
                            <input type="text" name="telegram" value="<?= e($userProfile['telegram'] ?? '') ?>" placeholder="username_telegram"
                                   class="w-full px-3 py-2 rounded-lg border border-slate-300 focus:outline-none focus:border-emerald-600">
                        </div>
                        <button type="submit" class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-lg shadow-sm transition-all mt-2">
                            Simpan Perubahan
                        </button>
                    </form>

                    <?php if (!$isAdmin && !empty($otpState['is_pending_change'])): ?>
                        <form id="cancelWaChangeForm" action="<?= BASE_URL ?>/auth/profil.php" method="POST" class="hidden">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="cancel_wa_change">
                        </form>
                    <?php endif; ?>

                    <?php if (!$isAdmin && !empty($otpState['is_locked'])): ?>
                        <script>
                        (function () {
                            let left = <?= (int)$otpState['locked_in'] ?>;
                            const el = document.getElementById('profileLockCountdown');
                            if (!el || left <= 0) return;
                            const timer = setInterval(() => {
                                left--;
                                if (left <= 0) {
                                    clearInterval(timer);
                                    window.location.reload();
                                } else {
                                    el.textContent = left;
                                }
                            }, 1000);
                        })();
                        </script>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Kolom Kanan: Barang yang Dijual & Ulasan Pembeli -->
        <div class="lg:col-span-2 space-y-8">
            
            <!-- Daftar Barang Dijual -->
            <div>
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-2">
                        <h2 class="text-base font-bold text-slate-900">
                            Barang Dijual Oleh <?= e(explode(' ', $userProfile['name'])[0]) ?>
                            <span class="text-xs font-normal text-slate-500">
                                (<?= count($userItems) ?> <?= $isAdmin ? 'total' : 'aktif' ?>)
                            </span>
                        </h2>
                        <?php if ($isAdmin): ?>
                            <span class="px-2 py-0.5 rounded-full bg-blue-950 text-amber-300 text-[10px] font-bold">
                                Mode Tabel Admin
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php if ($isOwnProfile): ?>
                        <a href="<?= BASE_URL ?>/barang/kelola.php" class="text-xs font-semibold text-emerald-700 hover:underline">
                            Kelola Semua Barang →
                        </a>
                    <?php endif; ?>
                </div>

                <?php if (empty($userItems)): ?>
                    <div class="bg-white rounded-xl border border-slate-200 p-8 text-center text-xs text-slate-500">
                        <?= $isAdmin ? 'Pengguna ini belum pernah mengunggah barang.' : 'Belum ada barang aktif yang dijual saat ini.' ?>
                    </div>
                <?php elseif ($isAdmin): ?>
                    <!-- Tampilan Tabel Khusus Admin -->
                    <?php
                        $itemStatusBadges = [
                            'tersedia'             => ['Tersedia', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                            'booking'              => ['Booking', 'bg-amber-50 text-amber-700 border-amber-200'],
                            'terjual'              => ['Terjual', 'bg-blue-50 text-blue-700 border-blue-200'],
                            'menunggu_persetujuan' => ['Menunggu Moderasi', 'bg-slate-100 text-slate-700 border-slate-200'],
                            'ditolak'              => ['Ditolak', 'bg-rose-50 text-rose-700 border-rose-200'],
                            'dihapus'              => ['Dihapus', 'bg-slate-100 text-slate-400 border-slate-200'],
                        ];
                    ?>
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider font-semibold border-b border-slate-200">
                                    <tr>
                                        <th class="px-4 py-3">Barang</th>
                                        <th class="px-4 py-3">Harga</th>
                                        <th class="px-4 py-3">Status</th>
                                        <th class="px-4 py-3">Tanggal</th>
                                        <th class="px-4 py-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-slate-700">
                                    <?php foreach ($userItems as $item): ?>
                                        <?php [$statusLabel, $statusClass] = $itemStatusBadges[$item['status']] ?? [ucfirst($item['status']), 'bg-slate-100 text-slate-600 border-slate-200']; ?>
                                        <tr class="hover:bg-slate-50/80 transition-colors">
                                            <td class="px-4 py-3">
                                                <div class="flex items-center gap-3">
                                                    <img src="<?= item_image_url($item['image_url']) ?>"
                                                         alt="<?= e($item['title']) ?>"
                                                         class="w-10 h-10 rounded-lg object-cover border border-slate-200 shrink-0 bg-slate-100">
                                                    <div class="min-w-0">
                                                        <div class="font-bold text-slate-900 truncate max-w-[200px]">
                                                            <?= e($item['title']) ?>
                                                        </div>
                                                        <div class="text-[11px] text-slate-400">
                                                            <?= e($item['category_name']) ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3 font-semibold text-slate-900 whitespace-nowrap">
                                                <?= format_rupiah($item['price']) ?>
                                            </td>
                                            <td class="px-4 py-3 whitespace-nowrap">
                                                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold border <?= $statusClass ?>">
                                                    <?= e($statusLabel) ?>
                                                </span>
                                            </td>
                                            <td class="px-4 py-3 text-[11px] text-slate-500 whitespace-nowrap">
                                                <?= format_tanggal($item['created_at']) ?>
                                            </td>
                                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                                <a href="<?= BASE_URL ?>/barang/detail.php?id=<?= (int)$item['id'] ?>"
                                                   class="px-2.5 py-1 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 font-semibold transition-colors">
                                                    Detail
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Tampilan Kartu untuk Mahasiswa / User Biasa -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <?php foreach ($userItems as $item): 
                            $item['seller_name'] = $userProfile['name'];
                            $item['avg_rating'] = $userProfile['avg_rating'];
                            require __DIR__ . '/../views/partials/card-item.php';
                        endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Riwayat Ulasan & Rating -->
            <div>
                <h2 class="text-base font-bold text-slate-900 mb-4">Ulasan Pembeli Pasca-COD</h2>

                <?php if (empty($userReviews)): ?>
                    <div class="bg-white rounded-xl border border-slate-200 p-6 text-center text-xs text-slate-500">
                        Belum ada ulasan dari pembeli. Ulasan akan muncul setelah transaksi COD diselesaikan.
                    </div>
                <?php else: ?>
                    <div class="bg-white rounded-xl border border-slate-200 divide-y divide-slate-100 overflow-hidden shadow-xs">
                        <?php foreach ($userReviews as $rev): ?>
                            <div class="p-4 text-xs">
                                <div class="flex items-center justify-between mb-1.5">
                                    <div class="font-bold text-slate-800 flex items-center gap-1.5">
                                        <span><?= e($rev['reviewer_name']) ?></span>
                                        <span class="text-amber-500 font-bold">★ <?= (int)$rev['rating'] ?></span>
                                    </div>
                                    <span class="text-[11px] text-slate-400"><?= format_tanggal($rev['created_at']) ?></span>
                                </div>
                                <p class="text-slate-600 leading-relaxed"><?= e($rev['comment'] ?: 'Penjual ramah dan COD tepat waktu.') ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Riwayat Transaksi COD (Khusus Otorisasi Admin - Read-Only Audit) -->
            <?php if ($canViewTransactionHistory): ?>
                <?php $activeTxList = ($txTab === 'selling') ? $sellingTransactions : $buyingTransactions; ?>
                <div id="riwayat-transaksi">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                        <div class="flex items-center gap-2">
                            <h2 class="text-base font-bold text-slate-900">Riwayat Transaksi COD</h2>
                            <span class="px-2 py-0.5 rounded-full bg-blue-950 text-amber-300 text-[10px] font-bold">
                                🛡️ Khusus Admin
                            </span>
                        </div>
                        <span class="text-xs text-slate-500">
                            Total: <?= count($buyingTransactions) + count($sellingTransactions) ?> transaksi
                        </span>
                    </div>

                    <!-- Tab Pembelian & Penjualan -->
                    <div class="flex border-b border-slate-200 mb-4 text-xs">
                        <a href="<?= BASE_URL ?>/auth/profil.php?id=<?= $targetId ?>&tx_tab=buying#riwayat-transaksi"
                           class="py-2.5 px-4 font-semibold border-b-2 transition-colors flex items-center gap-1.5 <?= $txTab === 'buying' ? 'border-blue-950 text-blue-950' : 'border-transparent text-slate-500 hover:text-slate-700' ?>">
                            <span>Sebagai Pembeli</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[10px] <?= $txTab === 'buying' ? 'bg-blue-100 text-blue-950' : 'bg-slate-100 text-slate-600' ?>">
                                <?= count($buyingTransactions) ?>
                            </span>
                        </a>
                        <a href="<?= BASE_URL ?>/auth/profil.php?id=<?= $targetId ?>&tx_tab=selling#riwayat-transaksi"
                           class="py-2.5 px-4 font-semibold border-b-2 transition-colors flex items-center gap-1.5 <?= $txTab === 'selling' ? 'border-blue-950 text-blue-950' : 'border-transparent text-slate-500 hover:text-slate-700' ?>">
                            <span>Sebagai Penjual</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[10px] <?= $txTab === 'selling' ? 'bg-blue-100 text-blue-950' : 'bg-slate-100 text-slate-600' ?>">
                                <?= count($sellingTransactions) ?>
                            </span>
                        </a>
                    </div>

                    <?php if (empty($activeTxList)): ?>
                        <div class="bg-white rounded-xl border border-slate-200 p-6 text-center text-xs text-slate-500">
                            Pengguna ini belum memiliki riwayat transaksi <?= $txTab === 'selling' ? 'penjualan' : 'pembelian' ?>.
                        </div>
                    <?php else: ?>
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider font-semibold border-b border-slate-200">
                                        <tr>
                                            <th class="px-4 py-3">Transaksi & Barang</th>
                                            <th class="px-4 py-3"><?= $txTab === 'selling' ? 'Pembeli' : 'Penjual' ?></th>
                                            <th class="px-4 py-3">Harga & COD</th>
                                            <th class="px-4 py-3">Status</th>
                                            <th class="px-4 py-3 text-right">Bukti Foto</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 text-slate-700">
                                        <?php foreach ($activeTxList as $tx): ?>
                                            <?php
                                                $counterpartyId   = ($txTab === 'selling') ? (int)$tx['buyer_id'] : (int)$tx['seller_id'];
                                                $counterpartyName = ($txTab === 'selling') ? $tx['buyer_name'] : $tx['seller_name'];
                                                $counterpartyNim  = ($txTab === 'selling') ? $tx['buyer_nim'] : $tx['seller_nim'];
                                                $finalPrice       = $tx['agreed_price'] ?? $tx['original_price'];
                                                $hp               = (int)($tx['handover_photo_id'] ?? 0);
                                                $rp               = (int)($tx['receipt_photo_id'] ?? 0);
                                            ?>
                                            <tr class="hover:bg-slate-50/80 transition-colors">
                                                <!-- Transaksi & Barang -->
                                                <td class="px-4 py-3">
                                                    <div class="flex items-center gap-3">
                                                        <img src="<?= item_image_url($tx['item_image']) ?>"
                                                             alt="<?= e($tx['item_title']) ?>"
                                                             class="w-10 h-10 rounded-lg object-cover border border-slate-200 shrink-0 bg-slate-100">
                                                        <div class="min-w-0">
                                                            <a href="<?= BASE_URL ?>/barang/detail.php?id=<?= (int)$tx['item_id'] ?>"
                                                               class="font-bold text-slate-900 hover:text-emerald-700 block truncate max-w-[180px]">
                                                                <?= e($tx['item_title']) ?>
                                                            </a>
                                                            <div class="text-[11px] text-slate-400">
                                                                #TX-<?= (int)$tx['id'] ?> &bull; <?= format_tanggal($tx['created_at']) ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>

                                                <!-- Lawan Transaksi -->
                                                <td class="px-4 py-3 whitespace-nowrap">
                                                    <a href="<?= BASE_URL ?>/auth/profil.php?id=<?= $counterpartyId ?>"
                                                       class="font-semibold text-blue-900 hover:underline block">
                                                        <?= e($counterpartyName) ?>
                                                    </a>
                                                    <span class="text-[11px] text-slate-400 font-mono"><?= e($counterpartyNim) ?></span>
                                                </td>

                                                <!-- Harga & Info COD -->
                                                <td class="px-4 py-3">
                                                    <div class="font-bold text-slate-900 whitespace-nowrap">
                                                        <?= format_rupiah($finalPrice) ?>
                                                    </div>
                                                    <?php if (!empty($tx['meetup_location'])): ?>
                                                        <div class="text-[11px] text-slate-500 truncate max-w-[170px]" title="<?= e($tx['meetup_location']) ?>">
                                                            📍 <?= e($tx['meetup_location']) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if (!empty($tx['meetup_time'])): ?>
                                                        <div class="text-[10px] text-slate-400">
                                                            <?= format_tanggal($tx['meetup_time'], true) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>

                                                <!-- Status -->
                                                <td class="px-4 py-3 whitespace-nowrap">
                                                    <?php if ($tx['status'] === 'pending'): ?>
                                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                                            COD Pending
                                                        </span>
                                                    <?php elseif ($tx['status'] === 'selesai'): ?>
                                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                            COD Selesai
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                                            Dibatalkan
                                                        </span>
                                                    <?php endif; ?>
                                                </td>

                                                <!-- Bukti Foto (diizinkan untuk Admin di transaksi/foto.php) -->
                                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                                    <?php if ($hp || $rp): ?>
                                                        <div class="inline-flex flex-wrap justify-end gap-1.5">
                                                            <?php if ($hp): ?>
                                                                <a href="<?= BASE_URL ?>/transaksi/foto.php?id=<?= $hp ?>" target="_blank" rel="noopener"
                                                                   class="px-2 py-1 rounded-lg border border-slate-200 bg-white text-[11px] font-semibold text-slate-700 hover:bg-slate-100">
                                                                    📷 Serah Terima
                                                                </a>
                                                            <?php endif; ?>
                                                            <?php if ($rp): ?>
                                                                <a href="<?= BASE_URL ?>/transaksi/foto.php?id=<?= $rp ?>" target="_blank" rel="noopener"
                                                                   class="px-2 py-1 rounded-lg border border-slate-200 bg-white text-[11px] font-semibold text-slate-700 hover:bg-slate-100">
                                                                    📷 Penerimaan
                                                                </a>
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="text-[11px] text-slate-400">-</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($isOwnProfile && !$isAdmin): ?>
                <!-- Shortcut untuk mahasiswa agar tetap mengakses riwayat transaksinya di halaman khusus -->
                <div class="bg-slate-50 rounded-xl border border-slate-200 p-4 flex items-center justify-between gap-3 text-xs">
                    <span class="text-slate-600">Ingin memantau status booking atau riwayat transaksi COD Anda?</span>
                    <a href="<?= BASE_URL ?>/transaksi/riwayat.php" class="font-bold text-emerald-700 hover:underline shrink-0">
                        Buka Riwayat Transaksi →
                    </a>
                </div>
            <?php endif; ?>

        </div>

    </div>
</div>

<?php require_once __DIR__ . '/../views/partials/footer.php'; ?>
