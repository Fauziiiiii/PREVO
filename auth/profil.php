<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../services/WhatsAppService.php';
require_once __DIR__ . '/../services/TransactionService.php';

// auth_guard() mengembalikan data user sesi yang sudah disinkronkan role-nya dari DB
$currentUser = auth_guard();
$isAdmin = is_admin();
$targetId = isset($_GET['id']) ? (int)$_GET['id'] : (int)$currentUser['id'];
$isOwnProfile = ($targetId === (int)$currentUser['id']);

// Pembedaan hak akses (Authorization) antara Admin dan User biasa
$canEditProfile = $isOwnProfile;
$canViewPrivateContact = ($isOwnProfile || $isAdmin);

$authService = new AuthService();
$userProfile = $authService->getUserById($targetId);

if (!$userProfile) {
    set_flash('error', 'Pengguna tidak ditemukan.');
    redirect('/barang/index.php');
}

$profileIsAdmin = (($userProfile['role'] ?? 'mahasiswa') === 'admin');
$canViewTransactionHistory = ($isAdmin && !$profileIsAdmin);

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
        redirect($profileIsAdmin ? '/auth/profil.php' : '/auth/profil.php?tab=pengaturan');
    }

    $updateData = [
        'whatsapp'  => sanitize_input($_POST['whatsapp'] ?? ''),
        'instagram' => sanitize_input($_POST['instagram'] ?? ''),
        'telegram'  => sanitize_input($_POST['telegram'] ?? ''),
    ];

    $res = $authService->updateProfile($currentUser['id'], $updateData);
    if ($res['success']) {
        if (!empty($res['needs_wa_verification'])) {
            // Kirim OTP ke nomor BARU via Fonnte (OTP sudah dibuat di updateProfile)
            $waSvc = new WhatsAppService();
            $waSend = $waSvc->sendOtp((string)$res['new_wa'], (string)$res['otp'], (int)ceil(AuthService::OTP_TTL_SECONDS / 60));
            if ($waSend['success']) {
                set_flash('info', 'Kode OTP telah dikirim ke nomor baru (+' . $res['new_wa'] . '). Masukkan OTP untuk menyelesaikan pergantian nomor.');
            } else {
                error_log('[profil] kirim OTP WA gagal: ' . ($waSend['error'] ?? '?'));
                set_flash('warning', 'Perubahan nomor tersimpan, tetapi OTP gagal terkirim ke WhatsApp. Gunakan tombol "Kirim ulang OTP" pada halaman verifikasi.');
            }
            redirect('/auth/verifikasi_wa.php?from=profile');
        } else {
            set_flash('success', 'Profil dan informasi kontak berhasil diperbarui!');
            redirect($profileIsAdmin ? '/auth/profil.php' : '/auth/profil.php?tab=pengaturan');
        }
    } else {
        $errors[] = $res['error'];
    }
}

$otpState = $canEditProfile ? $authService->getWhatsAppOtpState((int)$currentUser['id']) : null;
$isWaLocked = !empty($otpState) && ($otpState['needs_verification'] || $otpState['is_locked']);

$db = get_db();
$userItems = [];
$userReviews = [];
$adminStats = [
    'moderated_items' => 0,
    'handled_reports' => 0,
];

if ($profileIsAdmin) {
    // Statistik moderator khusus akun Administrator
    $stmtMod = $db->prepare("SELECT COUNT(*) FROM items WHERE approved_by = :admin_id");
    $stmtMod->execute(['admin_id' => $targetId]);
    $adminStats['moderated_items'] = (int)$stmtMod->fetchColumn();

    $stmtRep = $db->prepare("SELECT COUNT(*) FROM reports WHERE handled_by = :admin_id");
    $stmtRep->execute(['admin_id' => $targetId]);
    $adminStats['handled_reports'] = (int)$stmtRep->fetchColumn();
} else {
    // Ambil listing barang milik mahasiswa (Admin melihat semua status, user biasa hanya aktif)
    $itemStatusClause = $isAdmin ? '' : "AND i.status IN ('tersedia', 'booking')";
    $stmt = $db->prepare("SELECT i.*, c.name as category_name 
                          FROM items i 
                          JOIN categories c ON c.id = i.category_id 
                          WHERE i.seller_id = :seller_id {$itemStatusClause}
                          ORDER BY i.created_at DESC");
    $stmt->execute(['seller_id' => $targetId]);
    $userItems = $stmt->fetchAll();

    // Ambil ulasan yang diterima mahasiswa ini
    $stmtReview = $db->prepare("SELECT r.*, u.name as reviewer_name, t.completed_at 
                                FROM reviews r 
                                JOIN users u ON u.id = r.reviewer_id 
                                JOIN transactions t ON t.id = r.transaction_id
                                WHERE r.seller_id = :seller_id 
                                ORDER BY r.created_at DESC LIMIT 10");
    $stmtReview->execute(['seller_id' => $targetId]);
    $userReviews = $stmtReview->fetchAll();
}

// Ambil riwayat transaksi HANYA jika pengunjung Admin mengaudit profil Mahasiswa
$txTabParam = $_GET['tx_tab'] ?? '';
$txTab = in_array($txTabParam, ['buying', 'selling'], true) ? $txTabParam : null;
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

// Penentuan tab aktif profil (Admin tidak memakai tab jual-beli mahasiswa)
if ($profileIsAdmin) {
    $allowedTabs = $canEditProfile ? ['pengaturan'] : [];
    $activeTab = $canEditProfile ? 'pengaturan' : 'ringkasan_admin';
} else {
    $allowedTabs = ['barang', 'ulasan'];
    if ($canEditProfile) {
        $allowedTabs[] = 'pengaturan';
    }
    if ($canViewTransactionHistory) {
        $allowedTabs[] = 'transaksi';
    }

    $requestedTab = $_GET['tab'] ?? '';
    if (!empty($errors) && $canEditProfile) {
        $activeTab = 'pengaturan';
    } elseif (in_array($requestedTab, $allowedTabs, true)) {
        $activeTab = $requestedTab;
    } elseif ($txTabParam !== '' && $canViewTransactionHistory) {
        $activeTab = 'transaksi';
    } else {
        $activeTab = 'barang';
    }
}

$profileUrl = function (string $tab, ?string $subTxTab = null) use ($isOwnProfile, $targetId): string {
    $params = [];
    if (!$isOwnProfile) {
        $params['id'] = $targetId;
    }
    $params['tab'] = $tab;
    if ($subTxTab !== null) {
        $params['tx_tab'] = $subTxTab;
    }
    return BASE_URL . '/auth/profil.php?' . http_build_query($params);
};

$profileEmailVerified = !empty($userProfile['email_verified_at']);
$profileWaVerified = !empty($userProfile['whatsapp_verified_at']);
$totalReviews = (int)($userProfile['total_reviews'] ?? 0);
$avgRating = (float)($userProfile['avg_rating'] ?? 0);
$totalAdminTx = count($buyingTransactions) + count($sellingTransactions);

require_once __DIR__ . '/../views/partials/header.php';
?>

<div class="max-w-6xl mx-auto px-4 sm:px-6 py-8 space-y-6">

    <!-- Profile Header Card (Full-Width, Ringkas & Proporsional) -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
            <!-- Identitas Kiri -->
            <div class="flex items-start sm:items-center gap-4 min-w-0">
                <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl shrink-0 font-extrabold text-2xl flex items-center justify-center shadow-sm <?= $profileIsAdmin ? 'bg-blue-950 text-amber-300' : 'bg-slate-900 text-white' ?>">
                    <?= strtoupper(substr($userProfile['name'], 0, 1)) ?>
                </div>

                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-xl sm:text-2xl font-extrabold text-slate-950 tracking-tight truncate">
                            <?= e($userProfile['name']) ?>
                        </h1>

                        <?php if ($profileIsAdmin): ?>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-950 text-amber-300">
                                <?= render_ui_icon('shield-check', 'w-3.5 h-3.5 shrink-0') ?>
                                <span>Administrator</span>
                            </span>
                        <?php elseif ($profileEmailVerified): ?>
                            <span class="inline-flex items-center text-emerald-600" title="Email kampus Polinema terverifikasi" aria-label="Email kampus Polinema terverifikasi">
                                <?= render_ui_icon('check-badge-solid', 'w-5 h-5 shrink-0') ?>
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                Email Belum Terverifikasi
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                        <span class="font-mono font-semibold text-slate-700">
                            <?= $profileIsAdmin ? 'ID: ' : 'NIM ' ?><?= e($canViewPrivateContact ? $userProfile['nim'] : mask_nim($userProfile['nim'])) ?>
                        </span>
                        <?php if ($profileIsAdmin): ?>
                            <span class="text-slate-300">&bull;</span>
                            <span>Pengelola Platform PREVO</span>
                        <?php else: ?>
                            <?php if (!empty($userProfile['prodi'])): ?>
                                <span class="text-slate-300">&bull;</span>
                                <span class="font-medium text-slate-700"><?= e($userProfile['prodi']) ?></span>
                            <?php endif; ?>
                            <span class="text-slate-300">&bull;</span>
                            <span><?= e($userProfile['jurusan'] ?: 'Politeknik Negeri Malang') ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2.5 sm:gap-3 shrink-0 lg:min-w-[330px]">
                <?php if ($profileIsAdmin): ?>
                    <div class="px-3.5 py-2.5 rounded-xl bg-slate-50 text-center">
                        <div class="text-base sm:text-lg font-extrabold text-slate-900 leading-tight tabular-nums">
                            <?= $adminStats['moderated_items'] ?>
                        </div>
                        <div class="text-[11px] text-slate-600 mt-0.5">
                            Listing Dimoderasi
                        </div>
                    </div>

                    <div class="px-3.5 py-2.5 rounded-xl bg-slate-50 text-center">
                        <div class="text-base sm:text-lg font-extrabold text-slate-900 leading-tight tabular-nums">
                            <?= $adminStats['handled_reports'] ?>
                        </div>
                        <div class="text-[11px] text-slate-600 mt-0.5">
                            Laporan Ditangani
                        </div>
                    </div>
                <?php else: ?>
                    <div class="px-3.5 py-2.5 rounded-xl bg-slate-50 text-center">
                        <div class="text-base sm:text-lg font-extrabold text-slate-900 leading-tight tabular-nums">
                            <?= count($userItems) ?>
                        </div>
                        <div class="text-[11px] text-slate-600 mt-0.5">
                            <?= $isAdmin ? 'Total Listing' : 'Barang Aktif' ?>
                        </div>
                    </div>

                    <div class="px-3.5 py-2.5 rounded-xl bg-slate-50 text-center">
                        <div class="text-base sm:text-lg font-extrabold leading-tight inline-flex items-center justify-center gap-1 tabular-nums <?= $totalReviews > 0 ? 'text-amber-600' : 'text-slate-700' ?>">
                            <?php if ($totalReviews > 0): ?>
                                <?= render_ui_icon('star-solid', 'w-4 h-4 text-amber-500 shrink-0') ?>
                                <span><?= number_format($avgRating, 1) ?></span>
                            <?php else: ?>
                                <?= render_ui_icon('star-outline', 'w-4 h-4 text-slate-500 shrink-0') ?>
                                <span class="text-sm font-bold">Baru</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-[11px] text-slate-600 mt-0.5">
                            <?= $totalReviews > 0 ? $totalReviews . ' Ulasan' : 'Belum Diulas' ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="px-3.5 py-2.5 rounded-xl bg-slate-50 text-center">
                    <div class="text-xs sm:text-sm font-bold text-slate-900 leading-tight pt-0.5 tabular-nums">
                        <?= format_tanggal($userProfile['created_at'] ?? null) ?>
                    </div>
                    <div class="text-[11px] text-slate-600 mt-1">
                        Bergabung
                    </div>
                </div>
            </div>
        </div>

        <!-- Strip Kontak Privat (Hanya Pemilik Profil atau Mode Audit Admin) -->
        <?php if ($canViewPrivateContact): ?>
            <div class="px-6 py-3.5 bg-slate-50/80 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3 text-xs text-slate-600">
                <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                    <div class="inline-flex items-center gap-1.5">
                        <?= render_ui_icon('mail', 'w-4 h-4 text-slate-400 shrink-0') ?>
                        <span class="text-slate-700 font-medium"><?= e($userProfile['email']) ?></span>
                    </div>

                    <div class="inline-flex items-center gap-1.5">
                        <?= render_ui_icon('phone', 'w-4 h-4 text-slate-400 shrink-0') ?>
                        <span class="font-mono font-semibold text-slate-800">+<?= e($userProfile['whatsapp']) ?></span>
                        <?php if ($isOwnProfile && !empty($otpState['is_pending_change'])): ?>
                            <a href="<?= BASE_URL ?>/auth/verifikasi_wa.php?from=profile"
                               class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-100 hover:bg-amber-200 text-amber-900 text-[11px] font-bold transition-colors">
                                Menunggu OTP (+<?= e($otpState['pending_whatsapp']) ?>)
                            </a>
                        <?php elseif ($profileWaVerified): ?>
                            <span class="inline-flex items-center text-emerald-600" title="Nomor WhatsApp terverifikasi" aria-label="Nomor WhatsApp terverifikasi">
                                <?= render_ui_icon('check-circle', 'w-4 h-4 shrink-0') ?>
                            </span>
                        <?php elseif ($isOwnProfile): ?>
                            <a href="<?= BASE_URL ?>/auth/verifikasi_wa.php?from=profile"
                               class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-100 hover:bg-amber-200 text-amber-900 text-[11px] font-bold transition-colors">
                                Verifikasi OTP
                            </a>
                        <?php else: ?>
                            <span class="text-[11px] font-semibold text-amber-700">(Belum verifikasi)</span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($userProfile['instagram'])): ?>
                        <div class="inline-flex items-center gap-1 text-slate-600">
                            <span class="text-slate-400 font-semibold">IG:</span>
                            <span class="font-medium text-slate-800">@<?= e($userProfile['instagram']) ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($userProfile['telegram'])): ?>
                        <div class="inline-flex items-center gap-1 text-slate-600">
                            <span class="text-slate-400 font-semibold">TG:</span>
                            <span class="font-medium text-slate-800">@<?= e($userProfile['telegram']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($isAdmin && !$isOwnProfile): ?>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-blue-950 text-amber-300 text-[10px] font-bold shrink-0">
                        <?= render_ui_icon('shield-check', 'w-3.5 h-3.5 shrink-0') ?> Mode Audit Admin
                    </span>
                <?php elseif ($isOwnProfile && $isAdmin): ?>
                    <a href="<?= BASE_URL ?>/admin/dashboard.php" class="inline-flex items-center gap-1 text-xs font-bold text-blue-900 hover:text-blue-950 hover:underline shrink-0">
                        <span>Ke Dashboard SIM</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                <?php elseif ($isOwnProfile && !$isAdmin): ?>
                    <a href="<?= BASE_URL ?>/transaksi/riwayat.php" class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 hover:text-emerald-800 hover:underline shrink-0">
                        <span>Riwayat Transaksi COD</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$profileIsAdmin): ?>
    <!-- Navigation Tab Bar (Full-Width, Bebas Scrollbar Vertikal) -->
    <div class="border-b border-slate-200 flex items-center justify-between gap-4">
        <nav class="flex items-center gap-1 sm:gap-2 overflow-x-auto overflow-y-hidden [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" aria-label="Navigasi Profil">
            <a href="<?= e($profileUrl('barang')) ?>"
               class="inline-flex items-center gap-2 px-4 py-3 text-xs sm:text-sm font-bold border-b-2 transition-colors whitespace-nowrap <?= $activeTab === 'barang' ? 'border-emerald-600 text-emerald-700' : 'border-transparent text-slate-500 hover:text-slate-800 hover:border-slate-300' ?>">
                <?= render_ui_icon('cube', 'w-4 h-4 shrink-0') ?>
                <span>Barang Dijual</span>
                <span class="px-1.5 py-0.5 rounded-full text-[11px] <?= $activeTab === 'barang' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' ?>">
                    <?= count($userItems) ?>
                </span>
            </a>

            <a href="<?= e($profileUrl('ulasan')) ?>"
               class="inline-flex items-center gap-2 px-4 py-3 text-xs sm:text-sm font-bold border-b-2 transition-colors whitespace-nowrap <?= $activeTab === 'ulasan' ? 'border-emerald-600 text-emerald-700' : 'border-transparent text-slate-500 hover:text-slate-800 hover:border-slate-300' ?>">
                <?= render_ui_icon('star-outline', 'w-4 h-4 shrink-0') ?>
                <span>Ulasan Pembeli</span>
                <span class="px-1.5 py-0.5 rounded-full text-[11px] <?= $activeTab === 'ulasan' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' ?>">
                    <?= $totalReviews ?>
                </span>
            </a>

            <?php if ($canEditProfile): ?>
                <a href="<?= e($profileUrl('pengaturan')) ?>"
                   class="inline-flex items-center gap-2 px-4 py-3 text-xs sm:text-sm font-bold border-b-2 transition-colors whitespace-nowrap <?= $activeTab === 'pengaturan' ? 'border-emerald-600 text-emerald-700' : 'border-transparent text-slate-500 hover:text-slate-800 hover:border-slate-300' ?>">
                    <?= render_ui_icon('cog', 'w-4 h-4 shrink-0') ?>
                    <span>Pengaturan Kontak</span>
                    <?php if (!$isAdmin && !empty($otpState['needs_verification'])): ?>
                        <span class="w-2 h-2 rounded-full bg-amber-500" title="Verifikasi OTP WhatsApp diperlukan"></span>
                    <?php endif; ?>
                </a>
            <?php endif; ?>

            <?php if ($canViewTransactionHistory): ?>
                <a href="<?= e($profileUrl('transaksi', $txTab)) ?>#riwayat-transaksi"
                   class="inline-flex items-center gap-2 px-4 py-3 text-xs sm:text-sm font-bold border-b-2 transition-colors whitespace-nowrap <?= $activeTab === 'transaksi' ? 'border-blue-950 text-blue-950' : 'border-transparent text-slate-500 hover:text-slate-800 hover:border-slate-300' ?>">
                    <?= render_ui_icon('shield-check', 'w-4 h-4 shrink-0') ?>
                    <span>Riwayat Transaksi COD</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[11px] <?= $activeTab === 'transaksi' ? 'bg-blue-100 text-blue-950' : 'bg-slate-100 text-slate-600' ?>">
                        <?= $totalAdminTx ?>
                    </span>
                </a>
            <?php endif; ?>
        </nav>

        <?php if ($isOwnProfile && !$isAdmin && $activeTab === 'barang'): ?>
            <a href="<?= BASE_URL ?>/barang/kelola.php" class="hidden sm:inline-flex items-center gap-1 text-xs font-bold text-emerald-700 hover:underline shrink-0 pb-1">
                <span>Kelola Semua Barang</span>
                <span aria-hidden="true">&rarr;</span>
            </a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($profileIsAdmin && !$canEditProfile): ?>
        <!-- Tampilan Read-Only Ketika Melihat Profil Akun Administrator Lain -->
        <section class="bg-white rounded-2xl border border-slate-200 shadow-xs p-6 space-y-4">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                    <?= render_ui_icon('shield-check', 'w-4 h-4 text-blue-900 shrink-0') ?>
                    <span>Profil Pengelola Platform PREVO</span>
                </h2>
                <span class="text-[11px] font-semibold text-slate-500">Akun Administrator</span>
            </div>
            <p class="text-xs text-slate-600 leading-relaxed">
                Akun ini berperan sebagai moderator dan administrator platform PREVO Polinema untuk menjaga keamanan kurasi listing barang, titik COD kampus, dan penanganan laporan pelanggaran.
            </p>
        </section>

    <!-- TAB 1: BARANG DIJUAL (Khusus Profil Mahasiswa) -->
    <?php elseif ($activeTab === 'barang' && !$profileIsAdmin): ?>
        <section class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <h2 class="text-base font-bold text-slate-900">
                        Barang Dijual Oleh <?= e(explode(' ', $userProfile['name'])[0]) ?>
                    </h2>
                    <?php if ($isAdmin): ?>
                        <span class="px-2 py-0.5 rounded-full bg-blue-950 text-amber-300 text-[10px] font-bold">
                            Mode Tabel Admin
                        </span>
                    <?php endif; ?>
                </div>
                <?php if ($isOwnProfile && !$isAdmin): ?>
                    <a href="<?= BASE_URL ?>/barang/kelola.php" class="sm:hidden text-xs font-semibold text-emerald-700 hover:underline">
                        Kelola Semua Barang &rarr;
                    </a>
                <?php endif; ?>
            </div>

            <?php if (empty($userItems)): ?>
                <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center">
                    <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                        <?= render_ui_icon('cube', 'w-6 h-6') ?>
                    </div>
                    <h3 class="text-sm font-bold text-slate-900">
                        <?= $isAdmin ? 'Belum Ada Barang Diunggah' : 'Belum Ada Barang Aktif' ?>
                    </h3>
                    <p class="text-xs text-slate-500 mt-1 max-w-sm mx-auto">
                        <?= $isAdmin ? 'Pengguna ini belum pernah mengunggah barang di platform PREVO.' : 'Belum ada barang aktif yang sedang dijual saat ini.' ?>
                    </p>
                    <?php if ($isOwnProfile && !$isAdmin): ?>
                        <a href="<?= BASE_URL ?>/barang/tambah.php"
                           class="mt-4 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition-colors">
                            <?= render_ui_icon('plus', 'w-4 h-4') ?>
                            <span>Pasang Iklan Barang</span>
                        </a>
                    <?php endif; ?>
                </div>
            <?php elseif ($isAdmin): ?>
                <!-- Tampilan Tabel Khusus Admin (Full Width) -->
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
                                    <th class="px-5 py-3.5">Barang</th>
                                    <th class="px-4 py-3.5">Harga</th>
                                    <th class="px-4 py-3.5">Status</th>
                                    <th class="px-4 py-3.5">Tanggal</th>
                                    <th class="px-5 py-3.5 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                <?php foreach ($userItems as $item): ?>
                                    <?php [$statusLabel, $statusClass] = $itemStatusBadges[$item['status']] ?? [ucfirst($item['status']), 'bg-slate-100 text-slate-600 border-slate-200']; ?>
                                    <tr class="hover:bg-slate-50/80 transition-colors">
                                        <td class="px-5 py-3.5">
                                            <div class="flex items-center gap-3">
                                                <img src="<?= item_image_url($item['image_url']) ?>"
                                                     alt="<?= e($item['title']) ?>"
                                                     loading="lazy" decoding="async"
                                                     class="w-11 h-11 rounded-lg object-cover border border-slate-200 shrink-0 bg-slate-100">
                                                <div class="min-w-0">
                                                    <div class="font-bold text-slate-900 truncate max-w-[280px]">
                                                        <?= e($item['title']) ?>
                                                    </div>
                                                    <div class="text-[11px] text-slate-400">
                                                        <?= e($item['category_name']) ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3.5 font-semibold text-slate-900 whitespace-nowrap">
                                            <?= format_rupiah($item['price']) ?>
                                        </td>
                                        <td class="px-4 py-3.5 whitespace-nowrap">
                                            <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-semibold border <?= $statusClass ?>">
                                                <?= e($statusLabel) ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3.5 text-[11px] text-slate-500 whitespace-nowrap">
                                            <?= format_tanggal($item['created_at']) ?>
                                        </td>
                                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                            <a href="<?= BASE_URL ?>/barang/detail.php?id=<?= (int)$item['id'] ?>"
                                               class="px-3 py-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 font-semibold transition-colors">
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
                <!-- Grid 3 Kolom Penuh untuk Mahasiswa / Pengunjung -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                    <?php foreach ($userItems as $item):
                        $item['seller_name'] = $userProfile['name'];
                        $item['avg_rating'] = $userProfile['avg_rating'];
                        require __DIR__ . '/../views/partials/card-item.php';
                    endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    <!-- TAB 2: ULASAN PEMBELI (Khusus Profil Mahasiswa) -->
    <?php elseif ($activeTab === 'ulasan' && !$profileIsAdmin): ?>
        <section class="space-y-4">
            <?php if (empty($userReviews)): ?>
                <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center">
                    <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                        <?= render_ui_icon('star-outline', 'w-6 h-6') ?>
                    </div>
                    <h3 class="text-sm font-bold text-slate-900">Belum Ada Ulasan Pembeli</h3>
                    <p class="text-xs text-slate-500 mt-1 max-w-md mx-auto">
                        Ulasan dan rating akan tampil otomatis setelah transaksi COD selesai dikonfirmasi oleh kedua belah pihak.
                    </p>
                </div>
            <?php else: ?>
                <!-- Ringkasan Rating -->
                <div class="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-xs">
                    <div class="flex items-center gap-4">
                        <div class="text-3xl font-black text-slate-950 tracking-tight">
                            <?= number_format($avgRating, 1) ?>
                        </div>
                        <div>
                            <div class="flex items-center gap-0.5">
                                <?php for ($s = 1; $s <= 5; $s++): ?>
                                    <?= render_ui_icon($s <= round($avgRating) ? 'star-solid' : 'star-outline', 'w-4 h-4 ' . ($s <= round($avgRating) ? 'text-amber-500' : 'text-slate-300')) ?>
                                <?php endfor; ?>
                            </div>
                            <p class="text-xs text-slate-500 mt-1">
                                Berdasarkan <strong><?= $totalReviews ?></strong> ulasan transaksi COD selesai
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Daftar Ulasan -->
                <div class="bg-white rounded-2xl border border-slate-200 divide-y divide-slate-100 overflow-hidden shadow-xs">
                    <?php foreach ($userReviews as $rev): ?>
                        <div class="p-5 text-xs sm:text-sm">
                            <div class="flex items-center justify-between gap-3 mb-2">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-8 h-8 rounded-full bg-slate-100 text-slate-700 font-bold text-xs flex items-center justify-center shrink-0">
                                        <?= strtoupper(substr($rev['reviewer_name'], 0, 1)) ?>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-bold text-slate-900 text-xs sm:text-sm truncate">
                                            <?= e($rev['reviewer_name']) ?>
                                        </div>
                                        <div class="inline-flex items-center gap-0.5 mt-0.5">
                                            <?php for ($s = 1; $s <= 5; $s++): ?>
                                                <?= render_ui_icon($s <= (int)$rev['rating'] ? 'star-solid' : 'star-outline', 'w-3.5 h-3.5 ' . ($s <= (int)$rev['rating'] ? 'text-amber-500' : 'text-slate-300')) ?>
                                            <?php endfor; ?>
                                            <span class="ml-1 text-[11px] font-bold text-amber-700"><?= (int)$rev['rating'] ?>.0</span>
                                        </div>
                                    </div>
                                </div>
                                <span class="text-[11px] text-slate-400 shrink-0"><?= format_tanggal($rev['created_at']) ?></span>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed pl-10">
                                <?= e($rev['comment'] ?: 'Penjual ramah dan COD tepat waktu.') ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    <!-- TAB 3: PENGATURAN KONTAK & PROFIL (Khusus Pemilik Profil) -->
    <?php elseif ($activeTab === 'pengaturan' && $canEditProfile): ?>
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

            <!-- Kolom Kiri (5 Kolom): Identitas Resmi (Read-Only) -->
            <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 shadow-xs p-6 space-y-4">
                <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-slate-900">
                        <?= $profileIsAdmin ? 'Identitas Resmi Administrator' : 'Identitas Resmi Kampus' ?>
                    </h2>
                    <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-slate-500 bg-slate-100 px-2 py-0.5 rounded-md">
                        <?= render_ui_icon('lock-closed', 'w-3 h-3 shrink-0') ?> Terkunci
                    </span>
                </div>

                <p class="text-xs text-slate-500 leading-relaxed">
                    <?= $profileIsAdmin
                        ? 'Data identitas administrator terikat pada akun pengelola resmi PREVO Polinema dan tidak dapat diubah secara mandiri.'
                        : 'Data identitas berikut terikat pada akun resmi civitas akademika Polinema dan tidak dapat diubah secara mandiri untuk menjaga keaslian pengguna.' ?>
                </p>

                <dl class="space-y-3 text-xs pt-1">
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Nama Lengkap</dt>
                        <dd class="mt-0.5 font-semibold text-slate-800 px-3 py-2 rounded-lg bg-slate-50">
                            <?= e($userProfile['name']) ?>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500"><?= $profileIsAdmin ? 'ID / NIP' : 'NIM' ?></dt>
                        <dd class="mt-0.5 font-mono font-semibold text-slate-800 px-3 py-2 rounded-lg bg-slate-50">
                            <?= e($userProfile['nim']) ?>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Email Kampus</dt>
                        <dd class="mt-0.5 font-medium text-slate-800 px-3 py-2 rounded-lg bg-slate-50 flex items-center justify-between gap-2">
                            <span class="truncate"><?= e($userProfile['email']) ?></span>
                            <?php if ($profileEmailVerified): ?>
                                <span class="text-emerald-600 shrink-0" title="Terverifikasi"><?= render_ui_icon('check-circle', 'w-4 h-4') ?></span>
                            <?php endif; ?>
                        </dd>
                    </div>
                    <?php if (!$profileIsAdmin): ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Jurusan</dt>
                                <dd class="mt-0.5 font-medium text-slate-800 px-3 py-2 rounded-lg bg-slate-50">
                                    <?= e($userProfile['jurusan'] ?: '-') ?>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Program Studi</dt>
                                <dd class="mt-0.5 font-medium text-slate-800 px-3 py-2 rounded-lg bg-slate-50">
                                    <?= e($userProfile['prodi'] ?: '-') ?>
                                </dd>
                            </div>
                        </div>
                    <?php endif; ?>
                </dl>
            </div>

            <!-- Kolom Kanan (7 Kolom): Form Kontak & Verifikasi WA OTP -->
            <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 shadow-xs p-6">
                <div class="pb-3 mb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <?= render_ui_icon('cog', 'w-4 h-4 text-emerald-600 shrink-0') ?>
                        <span><?= $profileIsAdmin ? 'Perbarui Kontak Administrator' : 'Perbarui Kontak Transaksi' ?></span>
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        <?= $profileIsAdmin
                            ? 'Perbarui informasi kontak pengelola yang dapat dihubungi untuk koordinasi operasional platform.'
                            : 'Nomor WhatsApp hanya dibuka kepada lawan transaksi setelah booking dikonfirmasi.' ?>
                    </p>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="mb-4 p-3.5 bg-rose-50 border border-rose-200 rounded-xl text-xs font-semibold text-rose-800 space-y-1">
                        <?php foreach ($errors as $err): ?>
                            <p class="flex items-start gap-1.5">
                                <?= render_ui_icon('exclamation-triangle', 'w-4 h-4 text-rose-600 shrink-0 mt-0.5') ?>
                                <span><?= e($err) ?></span>
                            </p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form action="<?= BASE_URL ?>/auth/profil.php<?= $profileIsAdmin ? '' : '?tab=pengaturan' ?>" method="POST" class="space-y-4 text-xs">
                    <?= csrf_field() ?>

                    <!-- Nomor WhatsApp -->
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block font-bold text-slate-700">Nomor WhatsApp</label>
                            <?php if (!empty($otpState['is_pending_change'])): ?>
                                <span class="text-[11px] text-amber-700 font-bold">Menunggu OTP Nomor Baru</span>
                            <?php elseif (!empty($otpState['is_locked'])): ?>
                                <span class="text-[11px] text-rose-700 font-bold">Dikunci Sementara</span>
                            <?php elseif ($profileWaVerified): ?>
                                <span class="text-[11px] text-emerald-700 font-bold inline-flex items-center gap-1">
                                    <?= render_ui_icon('check-circle', 'w-3.5 h-3.5 shrink-0') ?> Terverifikasi
                                </span>
                            <?php else: ?>
                                <span class="text-[11px] text-amber-700 font-bold inline-flex items-center gap-1">
                                    <?= render_ui_icon('exclamation-triangle', 'w-3.5 h-3.5 shrink-0') ?> Belum Terverifikasi
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if ($isWaLocked): ?>
                            <input type="text" value="<?= e($userProfile['whatsapp']) ?>" disabled readonly
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-100 text-slate-500 font-mono text-sm cursor-not-allowed select-none">
                        <?php else: ?>
                            <input type="text" name="whatsapp" required value="<?= e($userProfile['whatsapp']) ?>" placeholder="08xxxxxxxxxx"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 font-mono text-sm">
                            <p class="text-[11px] text-slate-400 mt-1">Mengganti nomor WhatsApp memerlukan verifikasi OTP (batas 3x percobaan, berlaku 3 menit).</p>
                        <?php endif; ?>

                        <?php if (!empty($otpState)): ?>
                            <?php if ($otpState['is_pending_change']): ?>
                                <div class="mt-3 p-3.5 bg-amber-50 border border-amber-200 rounded-xl space-y-2.5">
                                    <p class="text-xs text-amber-900 leading-relaxed">
                                        Perubahan ke <strong class="font-mono">+<?= e($otpState['pending_whatsapp']) ?></strong> menunggu verifikasi OTP. Nomor lama (<strong class="font-mono">+<?= e($userProfile['whatsapp']) ?></strong>) tetap aktif hingga selesai.
                                    </p>
                                    <div class="flex flex-col sm:flex-row gap-2">
                                        <a href="<?= BASE_URL ?>/auth/verifikasi_wa.php?from=profile"
                                           class="inline-flex items-center justify-center gap-1.5 flex-1 py-2 px-3.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs transition-colors shadow-2xs">
                                            <span>Lanjutkan Verifikasi OTP</span>
                                            <span aria-hidden="true">&rarr;</span>
                                        </a>
                                        <button type="button" onclick="if(confirm('Batalkan perubahan nomor WhatsApp ke +<?= e($otpState['pending_whatsapp']) ?> dan tetap gunakan nomor lama?')) document.getElementById('cancelWaChangeForm').submit();"
                                                class="py-2 px-3.5 rounded-lg border border-amber-300 bg-white hover:bg-amber-100/60 text-amber-900 font-semibold text-xs transition-colors">
                                            Batalkan Perubahan
                                        </button>
                                    </div>
                                </div>
                            <?php elseif (!$otpState['is_verified']): ?>
                                <div class="mt-3 p-3.5 bg-amber-50 border border-amber-200 rounded-xl space-y-2.5">
                                    <p class="text-xs text-amber-900 leading-relaxed">
                                        Nomor <strong class="font-mono">+<?= e($userProfile['whatsapp']) ?></strong> belum terverifikasi dan tidak dapat diganti sebelum verifikasi OTP selesai.
                                    </p>
                                    <a href="<?= BASE_URL ?>/auth/verifikasi_wa.php?from=profile"
                                       class="inline-flex items-center justify-center gap-1.5 py-2 px-4 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs transition-colors shadow-2xs">
                                        <span>Lanjutkan Verifikasi OTP</span>
                                        <span aria-hidden="true">&rarr;</span>
                                    </a>
                                </div>
                            <?php elseif ($otpState['is_locked']): ?>
                                <div class="mt-3 p-3.5 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-900 leading-relaxed">
                                    Pengubahan nomor WhatsApp dikunci sementara akibat gagal verifikasi OTP. Silakan coba lagi dalam <strong id="profileLockCountdown" class="font-mono"><?= (int)$otpState['locked_in'] ?></strong> detik.
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Instagram & Telegram -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Instagram <span class="text-slate-400 font-normal">(opsional)</span></label>
                            <input type="text" name="instagram" value="<?= e($userProfile['instagram'] ?? '') ?>" placeholder="username_tanpa_@"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Telegram <span class="text-slate-400 font-normal">(opsional)</span></label>
                            <input type="text" name="telegram" value="<?= e($userProfile['telegram'] ?? '') ?>" placeholder="username_telegram"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                        </div>
                    </div>

                    <div class="pt-2 flex justify-end">
                        <button type="submit" class="w-full sm:w-auto px-6 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm rounded-xl shadow-xs transition-all">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>

                <?php if (!empty($otpState['is_pending_change'])): ?>
                    <form id="cancelWaChangeForm" action="<?= BASE_URL ?>/auth/profil.php<?= $profileIsAdmin ? '' : '?tab=pengaturan' ?>" method="POST" class="hidden">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="cancel_wa_change">
                    </form>
                <?php endif; ?>

                <?php if (!empty($otpState['is_locked'])): ?>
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
        </section>

    <!-- TAB 4: RIWAYAT TRANSAKSI COD (Khusus Otorisasi Admin - Read-Only Audit) -->
    <?php elseif ($activeTab === 'transaksi' && $canViewTransactionHistory): ?>
        <?php $activeTxList = ($txTab === 'selling') ? $sellingTransactions : $buyingTransactions; ?>
        <section id="riwayat-transaksi" class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <h2 class="text-base font-bold text-slate-900">Riwayat Transaksi COD</h2>
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-blue-950 text-amber-300 text-[10px] font-bold">
                        <?= render_ui_icon('shield-check', 'w-3.5 h-3.5 shrink-0') ?> Khusus Admin
                    </span>
                </div>
                <span class="text-xs text-slate-500">
                    Total: <?= $totalAdminTx ?> transaksi
                </span>
            </div>

            <!-- Sub-Tab Pembelian & Penjualan -->
            <div class="flex items-center gap-2 text-xs">
                <a href="<?= e($profileUrl('transaksi', 'buying')) ?>#riwayat-transaksi"
                   class="px-3.5 py-2 rounded-xl font-semibold transition-colors inline-flex items-center gap-1.5 <?= $txTab === 'buying' ? 'bg-blue-950 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                    <span>Sebagai Pembeli</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] <?= $txTab === 'buying' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' ?>">
                        <?= count($buyingTransactions) ?>
                    </span>
                </a>
                <a href="<?= e($profileUrl('transaksi', 'selling')) ?>#riwayat-transaksi"
                   class="px-3.5 py-2 rounded-xl font-semibold transition-colors inline-flex items-center gap-1.5 <?= $txTab === 'selling' ? 'bg-blue-950 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                    <span>Sebagai Penjual</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] <?= $txTab === 'selling' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' ?>">
                        <?= count($sellingTransactions) ?>
                    </span>
                </a>
            </div>

            <?php if (empty($activeTxList)): ?>
                <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center">
                    <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                        <?= render_ui_icon('exchange', 'w-6 h-6') ?>
                    </div>
                    <p class="text-xs text-slate-500">
                        Pengguna ini belum memiliki riwayat transaksi <?= $txTab === 'selling' ? 'penjualan' : 'pembelian' ?>.
                    </p>
                </div>
            <?php else: ?>
                <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider font-semibold border-b border-slate-200">
                                <tr>
                                    <th class="px-5 py-3.5">Transaksi & Barang</th>
                                    <th class="px-4 py-3.5"><?= $txTab === 'selling' ? 'Pembeli' : 'Penjual' ?></th>
                                    <th class="px-4 py-3.5">Harga & COD</th>
                                    <th class="px-4 py-3.5">Status</th>
                                    <th class="px-5 py-3.5 text-right">Bukti Foto</th>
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
                                        <td class="px-5 py-3.5">
                                            <div class="flex items-center gap-3">
                                                <img src="<?= item_image_url($tx['item_image']) ?>"
                                                     alt="<?= e($tx['item_title']) ?>"
                                                     loading="lazy" decoding="async"
                                                     class="w-11 h-11 rounded-lg object-cover border border-slate-200 shrink-0 bg-slate-100">
                                                <div class="min-w-0">
                                                    <a href="<?= BASE_URL ?>/barang/detail.php?id=<?= (int)$tx['item_id'] ?>"
                                                       class="font-bold text-slate-900 hover:text-emerald-700 block truncate max-w-[240px]">
                                                        <?= e($tx['item_title']) ?>
                                                    </a>
                                                    <div class="text-[11px] text-slate-400">
                                                        #TX-<?= (int)$tx['id'] ?> &bull; <?= format_tanggal($tx['created_at']) ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>

                                        <!-- Lawan Transaksi -->
                                        <td class="px-4 py-3.5 whitespace-nowrap">
                                            <a href="<?= BASE_URL ?>/auth/profil.php?id=<?= $counterpartyId ?>"
                                               class="font-semibold text-blue-900 hover:underline block">
                                                <?= e($counterpartyName) ?>
                                            </a>
                                            <span class="text-[11px] text-slate-400 font-mono"><?= e($counterpartyNim) ?></span>
                                        </td>

                                        <!-- Harga & Info COD -->
                                        <td class="px-4 py-3.5">
                                            <div class="font-bold text-slate-900 whitespace-nowrap">
                                                <?= format_rupiah($finalPrice) ?>
                                            </div>
                                            <?php if (!empty($tx['meetup_location'])): ?>
                                                <div class="text-[11px] text-slate-500 inline-flex items-center gap-1 max-w-[220px]" title="<?= e($tx['meetup_location']) ?>">
                                                    <?= render_ui_icon('map-pin', 'w-3.5 h-3.5 text-slate-400 shrink-0') ?>
                                                    <span class="truncate"><?= e($tx['meetup_location']) ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($tx['meetup_time'])): ?>
                                                <div class="text-[10px] text-slate-400">
                                                    <?= format_tanggal($tx['meetup_time'], true) ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>

                                        <!-- Status -->
                                        <td class="px-4 py-3.5 whitespace-nowrap">
                                            <?php if ($tx['status'] === 'pending'): ?>
                                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                                    COD Pending
                                                </span>
                                            <?php elseif ($tx['status'] === 'selesai'): ?>
                                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                    COD Selesai
                                                </span>
                                            <?php else: ?>
                                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                                    Dibatalkan
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <!-- Bukti Foto (diizinkan untuk Admin di transaksi/foto.php) -->
                                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                            <?php if ($hp || $rp): ?>
                                                <div class="inline-flex flex-wrap justify-end gap-1.5">
                                                    <?php if ($hp): ?>
                                                        <a href="<?= BASE_URL ?>/transaksi/foto.php?id=<?= $hp ?>" target="_blank" rel="noopener"
                                                           class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-[11px] font-semibold text-slate-700 hover:bg-slate-100">
                                                            <?= render_ui_icon('camera', 'w-3.5 h-3.5 text-slate-500 shrink-0') ?> Serah Terima
                                                        </a>
                                                    <?php endif; ?>
                                                    <?php if ($rp): ?>
                                                        <a href="<?= BASE_URL ?>/transaksi/foto.php?id=<?= $rp ?>" target="_blank" rel="noopener"
                                                           class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-[11px] font-semibold text-slate-700 hover:bg-slate-100">
                                                            <?= render_ui_icon('camera', 'w-3.5 h-3.5 text-slate-500 shrink-0') ?> Penerimaan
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
        </section>
    <?php endif; ?>

</div>

<?php if ($canViewTransactionHistory && $activeTab !== 'transaksi'): ?>
<script>
if (window.location.hash === '#riwayat-transaksi') {
    window.location.replace(<?= json_encode($profileUrl('transaksi', $txTab) . '#riwayat-transaksi') ?>);
}
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../views/partials/footer.php'; ?>
