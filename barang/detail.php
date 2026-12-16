<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../services/ItemService.php';
require_once __DIR__ . '/../services/AdminService.php';

$itemId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$isAdmin = is_admin();
$itemService = new ItemService();
$item = $itemService->getItemDetail($itemId, $isAdmin);

if (!$item) {
    set_flash('error', 'Barang tidak ditemukan atau telah dihapus.');
    redirect('/barang/index.php');
}

$pageTitle = $item['title'];
$currentUser = current_user();
$isLoggedIn = is_logged_in();
$isSeller = $isLoggedIn && ((int)$currentUser['id'] === (int)$item['seller_id']);
$isFavorited = ($isLoggedIn && !$isAdmin) ? $itemService->isFavorited($currentUser['id'], $item['id']) : false;

// Cek apakah pembeli saat ini yang sedang mem-booking barang ini
$db = get_db();
$activeBooking = null;
if ($isLoggedIn && !$isAdmin && $item['status'] === 'booking') {
    $stmtB = $db->prepare("SELECT id, status, agreed_price FROM transactions 
                           WHERE item_id = :item_id AND buyer_id = :buyer_id AND status = 'pending'");
    $stmtB->execute(['item_id' => $item['id'], 'buyer_id' => $currentUser['id']]);
    $activeBooking = $stmtB->fetch();
}

// Handle Penindakan Langsung oleh Admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin && in_array($_POST['action'] ?? '', ['admin_revise', 'admin_takedown', 'admin_approve'], true)) {
    verify_csrf();
    $adminService = new AdminService();
    $adminAction = $_POST['action'];

    if ($adminAction === 'admin_approve') {
        $resAdmin = $adminService->approveItem((int)$item['id'], (int)$currentUser['id']);
        if ($resAdmin['success']) {
            set_flash('success', 'Barang berhasil disetujui dan kini tayang di katalog publik.');
        } else {
            set_flash('error', $resAdmin['error'] ?? 'Gagal menyetujui barang.');
        }
    } elseif ($adminAction === 'admin_revise') {
        $reason = trim($_POST['moderation_reason'] ?? '');
        $resAdmin = $adminService->adminModerateLiveItem((int)$item['id'], (int)$currentUser['id'], $reason, false);
        if ($resAdmin['success']) {
            set_flash('info', 'Barang berhasil ditarik dari katalog dan dikembalikan ke penjual untuk direvisi.');
        } else {
            set_flash('error', $resAdmin['error'] ?? 'Gagal menarik barang.');
        }
    } elseif ($adminAction === 'admin_takedown') {
        $reason = trim($_POST['moderation_reason'] ?? '');
        $resAdmin = $adminService->adminModerateLiveItem((int)$item['id'], (int)$currentUser['id'], $reason, true);
        if ($resAdmin['success']) {
            set_flash('success', 'Barang telah di-takedown secara permanen dari katalog publik.');
        } else {
            set_flash('error', $resAdmin['error'] ?? 'Gagal melakukan takedown barang.');
        }
    }
    redirect('/barang/detail.php?id=' . (int)$item['id']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'report') {
    auth_guard('mahasiswa');
    verify_csrf();
    $reason = sanitize_input($_POST['reason'] ?? '');
    $description = sanitize_input($_POST['description'] ?? '');
    $resReport = $itemService->reportItem($currentUser['id'], $item['id'], $reason, $description);
    if ($resReport['success']) {
        set_flash('success', 'Laporan Anda telah dikirimkan ke Admin untuk ditinjau. Terima kasih telah menjaga keamanan kampus!');
    } else {
        set_flash('error', $resReport['error'] ?? 'Gagal mengirim laporan barang.');
    }
    redirect('/barang/detail.php?id=' . (int)$item['id']);
}

// Penanganan status dan foto
$conditionLabels = [
    'baru'        => 'Baru',
    'bekas_baik'  => 'Bekas Baik',
    'bekas_rusak' => 'Bekas / Minus'
];
$condition = $conditionLabels[$item['condition']] ?? $item['condition'];

$images = $item['images'] ?? [$item['image_url']];
$images = array_values(array_filter($images));
$mainPhoto = $images[0] ?? null;

require_once __DIR__ . '/../views/partials/header.php';
?>

<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">
    
    <!-- Breadcrumb Bar -->
    <div class="flex flex-wrap items-center justify-between gap-3 text-xs text-slate-500 mb-6 pb-4 border-b border-slate-200">
        <div class="flex items-center gap-1.5 flex-wrap">
            <a href="<?= BASE_URL ?>/barang/index.php" class="text-slate-800 font-semibold hover:text-emerald-700">← Katalog</a>
            <span>/</span>
            <a href="<?= BASE_URL ?>/barang/index.php?kategori=<?= (int)$item['category_id'] ?>" class="hover:text-emerald-700">
                <?= e($item['category_name']) ?>
            </a>
            <span>/</span>
            <span class="text-slate-800 font-medium truncate max-w-xs"><?= e($item['title']) ?></span>
        </div>

        <div class="flex items-center gap-2">
            <?php if ($isAdmin): ?>
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 text-amber-300 text-xs font-bold">
                    <?= render_ui_icon('shield-check', 'w-4 h-4 shrink-0') ?> Mode Moderator Admin
                </span>
            <?php else: ?>
                <?php if ($isLoggedIn && !$isSeller): ?>
                    <form action="<?= BASE_URL ?>/barang/favorit.php" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
                        <input type="hidden" name="redirect" value="<?= e($_SERVER['REQUEST_URI']) ?>">
                        <button type="submit" 
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border text-xs font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 transition-colors <?= $isFavorited ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50' ?>">
                            <?= render_ui_icon($isFavorited ? 'heart-solid' : 'heart', 'w-4 h-4 shrink-0 ' . ($isFavorited ? 'text-rose-500' : 'text-slate-500')) ?>
                            <span><?= $isFavorited ? 'Tersimpan' : 'Favorit' ?></span>
                        </button>
                    </form>
                <?php endif; ?>

                <?php if (!$isSeller): ?>
                    <button type="button" onclick="openReportModal()"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-200 text-slate-600 hover:text-rose-600 hover:border-rose-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 text-xs font-semibold bg-white transition-colors">
                        <?= render_ui_icon('flag', 'w-4 h-4 shrink-0') ?> Laporkan
                    </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Main 2-Column Content -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        
        <!-- Kolom Kiri: Galeri Foto & Deskripsi Lengkap (7 Kolom) -->
        <div class="lg:col-span-7 space-y-6">
            
            <!-- Foto Utama Produk -->
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
                <div class="relative aspect-4/3 flex items-center justify-center bg-slate-100">
                    <?php if ($mainPhoto): ?>
                        <img id="mainImage" src="<?= e(item_image_url($mainPhoto)) ?>"
                            alt="<?= e($item['title']) ?>" class="w-full h-full object-contain">
                    <?php else: ?>
                        <div class="text-center p-8 text-slate-400">
                            <svg class="w-16 h-16 mx-auto mb-2 stroke-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <p class="text-xs font-medium text-slate-500">Foto barang belum diunggah</p>
                        </div>
                    <?php endif; ?>

                    <!-- Badges Status Floating -->
            <div class="absolute top-4 left-4 flex flex-wrap gap-2">
                <?php if ($item['status'] === 'tersedia'): ?>
                    <span class="bg-emerald-600 text-white text-xs font-bold px-3 py-1 rounded-full shadow-md">
                        Tersedia
                    </span>
                <?php elseif ($item['status'] === 'booking'): ?>
                    <span class="bg-amber-600 text-white text-xs font-bold px-3 py-1 rounded-full shadow-md">
                        Sedang Dibooking
                    </span>
                <?php else: ?>
                    <span class="bg-slate-700 text-white text-xs font-bold px-3 py-1 rounded-full shadow-md">
                        <?= e($item['status']) ?>
                    </span>
                <?php endif; ?>

                <span class="bg-slate-900/80 text-white backdrop-blur-xs text-xs font-semibold px-3 py-1 rounded-full shadow-md">
                    <?= $condition ?>
                </span>
            </div>
                </div>

                <?php if (count($images) > 1): ?>
                    <div class="flex gap-2 overflow-x-auto p-3">
                        <?php foreach ($images as $i => $img): ?>
                            <button type="button" data-src="<?= e(item_image_url($img)) ?>"
                                onclick="document.getElementById('mainImage').src=this.dataset.src;
                                 this.parentElement.querySelectorAll('button').forEach(b=>b.classList.replace('border-emerald-600','border-slate-200'));
                                 this.classList.replace('border-slate-200','border-emerald-600');"
                                class="w-20 h-20 shrink-0 rounded-lg overflow-hidden border-2 <?= $i === 0 ? 'border-emerald-600' : 'border-slate-200' ?> hover:border-emerald-500 transition-all">
                                <img src="<?= e(item_image_url($img)) ?>" alt="Foto <?= $i + 1 ?>" loading="lazy" decoding="async" class="w-full h-full object-cover">
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Detail & Lokasi COD -->
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5">
                <div>
                    <h2 class="text-base font-bold text-slate-900 mb-2">Deskripsi Barang</h2>
                    <div class="text-sm text-slate-700 leading-relaxed whitespace-pre-line">
                        <?= e($item['description']) ?>
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-100">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">Titik Temu COD / Lokasi Penjual</h3>
                    <div class="flex items-center gap-2 text-sm text-slate-800 font-semibold">
                        <?= render_ui_icon('map-pin', 'w-4 h-4 text-emerald-700 shrink-0') ?>
                        <span><?= e($item['location_info'] ?: 'Lingkungan Kampus Polinema') ?></span>
                    </div>
                    <p class="text-xs text-slate-600 mt-1">Disarankan bertransaksi di titik ramai kampus (Kantin Graha, Gedung Sipil, atau Perpustakaan).</p>
                </div>
            </div>

        </div>

        <!-- Kolom Kanan: Card Aksi & Seller Profile (5 Kolom) -->
        <div class="lg:col-span-5 space-y-6">
            
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
                <h1 class="text-xl sm:text-2xl font-extrabold text-slate-950 tracking-tight leading-snug mb-3">
                    <?= e($item['title']) ?>
                </h1>

                <div class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Harga Penawaran</div>
                <div class="text-3xl font-extrabold text-slate-900 tracking-tight tabular-nums mb-5">
                    <?= format_rupiah($item['price']) ?>
                </div>

                <?php if ($isAdmin): ?>
                    <div class="pt-4 border-t border-slate-100 text-xs space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-slate-900 flex items-center gap-1.5">
                                <?= render_ui_icon('shield-check', 'w-4 h-4 text-slate-700 shrink-0') ?> Panel Moderasi Langsung
                            </span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-slate-200 text-slate-800">
                                <?= e($item['status']) ?>
                            </span>
                        </div>

                        <?php if (!empty($item['rejection_reason'])): ?>
                            <div class="text-rose-900 bg-rose-50/80 rounded-lg p-3">
                                <strong class="block mb-0.5">Catatan Moderasi Terakhir:</strong>
                                <p class="italic">"<?= e($item['rejection_reason']) ?>"</p>
                                <?php if (!empty($item['moderator_name'])): ?>
                                    <span class="text-[11px] text-rose-700 block mt-1">Oleh: <?= e($item['moderator_name']) ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (in_array($item['status'], ['tersedia', 'booking'], true)): ?>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Admin dapat langsung menarik atau men-takedown barang yang sudah tayang jika ditemukan pelanggaran tanpa menunggu laporan mahasiswa.
                            </p>
                            <div class="space-y-2 pt-1">
                                <button type="button" onclick="openAdminModModal('admin_revise')"
                                        class="w-full py-2.5 px-4 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900 font-bold text-xs transition-colors inline-flex items-center justify-center gap-1.5">
                                    <?= render_ui_icon('arrow-uturn-left', 'w-4 h-4 shrink-0') ?> Tarik dari Katalog & Minta Revisi
                                </button>
                                <button type="button" onclick="openAdminModModal('admin_takedown')"
                                        class="w-full py-2.5 px-4 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-bold text-xs shadow-xs transition-colors inline-flex items-center justify-center gap-1.5">
                                    <?= render_ui_icon('shield-exclamation', 'w-4 h-4 shrink-0') ?> Takedown Permanen Barang Ini
                                </button>
                            </div>
                        <?php elseif (in_array($item['status'], ['menunggu_persetujuan', 'ditolak'], true)): ?>
                            <div class="space-y-2 pt-1">
                                <form action="<?= BASE_URL ?>/barang/detail.php?id=<?= (int)$item['id'] ?>" method="POST" onsubmit="return confirm('Setujui dan tayangkan barang ini di katalog?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="admin_approve">
                                    <button type="submit" class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-xs transition-colors inline-flex items-center justify-center gap-1.5">
                                        <?= render_ui_icon('check', 'w-4 h-4 shrink-0') ?> Setujui & Tayangkan di Katalog
                                    </button>
                                </form>
                                <button type="button" onclick="openAdminModModal('admin_takedown')"
                                        class="w-full py-2.5 px-4 rounded-xl border border-rose-200 text-rose-700 hover:bg-rose-50 font-bold text-xs transition-colors inline-flex items-center justify-center gap-1.5">
                                    <?= render_ui_icon('shield-exclamation', 'w-4 h-4 shrink-0') ?> Takedown Permanen
                                </button>
                            </div>
                        <?php elseif ($item['status'] === 'dihapus'): ?>
                            <p class="text-xs text-slate-600">Barang ini sudah di-takedown dan tidak lagi tampil di katalog publik.</p>
                        <?php endif; ?>

                        <a href="<?= BASE_URL ?>/admin/moderasi.php" class="block text-center text-xs font-semibold text-slate-700 hover:text-emerald-700 hover:underline pt-1">
                            Ke Halaman Moderasi Barang →
                        </a>
                    </div>

                <?php elseif ($isSeller): ?>
                    <div class="pt-4 border-t border-slate-100 text-center text-xs text-slate-600 mb-4">
                        <span class="font-bold text-slate-800 inline-flex items-center justify-center gap-1.5 mb-1">
                            <?= render_ui_icon('cube', 'w-4 h-4 text-slate-600 shrink-0') ?> Ini adalah barang jualan Anda
                        </span>
                        <div class="mt-0.5">Status saat ini: <strong class="text-emerald-700 uppercase"><?= e($item['status']) ?></strong></div>
                    </div>
                    <a href="<?= BASE_URL ?>/barang/kelola.php" 
                       class="block w-full text-center py-3 bg-slate-900 hover:bg-slate-800 text-white font-bold text-sm rounded-xl transition-all">
                        Kelola di Daftar Barang Saya
                    </a>

                <?php elseif ($activeBooking): ?>
                    <div class="pt-4 border-t border-slate-100 text-xs text-emerald-900 mb-4">
                        <div class="font-bold text-sm flex items-center gap-1.5 mb-1 text-emerald-800">
                            <?= render_ui_icon('check-circle', 'w-4 h-4 text-emerald-600 shrink-0') ?> Anda Berhasil Mem-Booking Barang Ini!
                        </div>
                        <p class="leading-relaxed text-slate-600">
                            Barang diamankan selama 24 jam. Segera hubungi penjual via WhatsApp untuk koordinasi waktu dan titik temu COD.
                        </p>
                    </div>

                    <?php 
                    $waMsg = "Halo " . $item['seller_name'] . ", saya sudah mem-booking *" . $item['title'] . "* di PREVO seharga " . format_rupiah($item['price']) . ". Kapan dan di mana bisa janjian COD di kampus?";
                    $waUrl = wa_link($item['seller_whatsapp'], $waMsg);
                    ?>
                    <a href="<?= $waUrl ?>" target="_blank" rel="noopener noreferrer"
                       class="w-full flex items-center justify-center gap-2 py-3.5 bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm rounded-xl shadow-md transition-all">
                        <?= render_ui_icon('chat', 'w-4 h-4 shrink-0') ?> Chat Penjual di WhatsApp
                    </a>

                    <a href="<?= BASE_URL ?>/transaksi/riwayat.php" 
                       class="mt-2 block w-full text-center py-2 text-xs font-semibold text-slate-600 hover:underline">
                        Lihat Status Transaksi Saya →
                    </a>

                <?php elseif ($item['status'] === 'booking'): ?>
                    <div class="pt-4 border-t border-slate-100 text-xs text-amber-900">
                        <span class="font-bold inline-flex items-center gap-1.5 mb-1 text-amber-800">
                            <?= render_ui_icon('clock', 'w-4 h-4 text-amber-600 shrink-0') ?> Barang Sedang Dibooking
                        </span>
                        <p class="text-slate-600 leading-relaxed">Barang ini sedang dalam proses janji temu COD oleh mahasiswa lain. Jika transaksi dibatalkan atau lewat 24 jam, barang akan otomatis tersedia kembali.</p>
                    </div>

                <?php elseif ($item['status'] === 'tersedia'): ?>
                    <button type="button" 
                            onclick="openBookingModal(<?= (int)$item['id'] ?>, '<?= e(addslashes($item['title'])) ?>', '<?= format_rupiah($item['price']) ?>')"
                            class="w-full py-3.5 bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm rounded-xl shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 transition-all flex items-center justify-center gap-2">
                        <?= render_ui_icon('lock-closed', 'w-4 h-4 shrink-0') ?> Booking 1-Klik (Kunci Barang 24 Jam)
                    </button>

                    <div class="mt-4 pt-4 border-t border-slate-100 text-xs text-slate-600 space-y-1.5 leading-relaxed">
                        <div class="font-bold text-slate-800 flex items-center gap-1.5">
                            <?= render_ui_icon('shield-check', 'w-4 h-4 text-emerald-700 shrink-0') ?> Privasi Kontak Penjual
                        </div>
                        <p>
                            Nomor WhatsApp penjual dilindungi dan <strong>akan langsung terbuka otomatis</strong> begitu Anda menekan tombol booking di atas untuk memastikan transaksi aman tanpa spam.
                        </p>
                    </div>

                <?php else: ?>
                    <div class="pt-4 border-t border-slate-100 text-center text-xs text-slate-600">
                        Barang ini tidak lagi tersedia (Status: <?= e($item['status']) ?>).
                    </div>
                <?php endif; ?>

            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3">Informasi Penjual</h2>
                
                <div class="flex items-center gap-3.5 mb-4">
                    <div class="w-12 h-12 rounded-full bg-slate-900 text-white font-bold flex items-center justify-center text-base shrink-0 shadow-xs">
                        <?= strtoupper(substr($item['seller_name'], 0, 1)) ?>
                    </div>
                    <div>
                        <a href="<?= BASE_URL ?>/auth/profil.php?id=<?= (int)$item['seller_id'] ?>" class="font-bold text-slate-900 text-sm hover:text-emerald-700 hover:underline">
                            <?= e($item['seller_name']) ?>
                        </a>
                        <div class="text-xs text-slate-600 tabular-nums">NIM: <?= e($isAdmin ? $item['seller_nim'] : mask_nim($item['seller_nim'])) ?></div>
                        <div class="text-xs text-slate-600 font-medium"><?= e($item['seller_prodi'] ?: 'Teknik Informatika') ?></div>
                    </div>
                </div>

                <div class="pt-3.5 border-t border-slate-100 flex items-center justify-between text-xs">
                    <div class="flex items-center gap-1.5">
                        <?php if ((int)$item['total_reviews'] > 0): ?>
                            <span class="font-bold text-amber-600 text-sm inline-flex items-center gap-1 tabular-nums">
                                <?= render_ui_icon('star-solid', 'w-4 h-4 text-amber-500 shrink-0') ?>
                                <span><?= number_format((float)$item['avg_rating'], 1) ?></span>
                            </span>
                            <span class="text-slate-600">(<?= (int)$item['total_reviews'] ?> Ulasan COD)</span>
                        <?php else: ?>
                            <span class="font-semibold text-slate-700 text-xs inline-flex items-center gap-1">
                                <?= render_ui_icon('star-outline', 'w-4 h-4 text-slate-500 shrink-0') ?>
                                <span>Penjual Baru</span>
                            </span>
                            <span class="text-slate-500 text-[11px]">(Belum ada ulasan)</span>
                        <?php endif; ?>
                    </div>
                    <span class="font-semibold text-emerald-800 bg-emerald-50 px-2 py-0.5 rounded text-[11px]">
                        Mahasiswa Aktif
                    </span>
                </div>
            </div>

            <!-- Petunjuk Keamanan COD -->
            <div class="p-4 bg-slate-900 text-white rounded-2xl text-xs space-y-1.5 shadow-xs">
                <div class="font-bold text-emerald-400 flex items-center gap-1.5">
                    <?= render_ui_icon('light-bulb', 'w-4 h-4 shrink-0') ?> Tips Transaksi Aman PREVO:
                </div>
                <ul class="list-disc list-inside text-slate-300 space-y-1 text-[11px] leading-relaxed">
                    <li>Selalu bertemu di area publik kampus Polinema.</li>
                    <li>Periksa fisik dan kelayakan barang sebelum membayar.</li>
                    <li>Selesaikan transaksi di web setelah menerima barang agar reputasi penjual tercatat.</li>
                </ul>
            </div>

        </div>

    </div>
</div>

<!-- Sertakan Modal Booking 1-Klik -->
<?php require_once __DIR__ . '/../views/partials/modal-booking.php'; ?>

<div id="reportModal" role="dialog" aria-modal="true" aria-labelledby="reportModalTitle" onclick="if(event.target===this) closeReportModal()" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-100">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <h3 id="reportModalTitle" class="font-bold text-slate-900 text-sm flex items-center gap-1.5">
                <?= render_ui_icon('flag', 'w-4 h-4 text-rose-600 shrink-0') ?> Laporkan Listing Barang Ini
            </h3>
            <button type="button" onclick="closeReportModal()" aria-label="Tutup modal laporan" class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 text-xl leading-none">&times;</button>
        </div>

        <form action="<?= BASE_URL ?>/barang/detail.php?id=<?= (int)$item['id'] ?>" method="POST" class="mt-4 space-y-3 text-xs">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="report">

            <div>
                <label for="reportReason" class="block font-bold text-slate-700 mb-1">Alasan Pelaporan</label>
                <select id="reportReason" name="reason" required class="w-full px-3 py-2.5 rounded-lg border border-slate-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus:border-emerald-600">
                    <option value="">Pilih Alasan Pelaporan</option>
                    <option value="Barang Palsu / Menyesatkan">Barang Palsu / Menyesatkan</option>
                    <option value="Foto Tidak Sesuai Kondisi">Foto Tidak Sesuai Kondisi</option>
                    <option value="Harga Tidak Wajar">Harga Tidak Wajar</option>
                    <option value="Barang Terlarang / Melanggar Kebijakan Kampus">Barang Terlarang / Melanggar Kebijakan Kampus</option>
                    <option value="Lainnya">Lainnya</option>
                </select>
            </div>

            <div>
                <label for="reportDescription" class="block font-bold text-slate-700 mb-1">Keterangan Tambahan</label>
                <textarea id="reportDescription" name="description" rows="3" placeholder="Jelaskan temuan Anda agar dapat ditinjau admin..."
                          class="w-full px-3 py-2.5 rounded-lg border border-slate-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus:border-emerald-600"></textarea>
            </div>

            <div class="flex gap-2 pt-2">
                <button type="button" onclick="closeReportModal()"
                        class="flex-1 py-2.5 px-3 rounded-lg border border-slate-300 text-slate-700 font-semibold hover:bg-slate-50">
                    Batal
                </button>
                <button type="submit" 
                        class="flex-1 py-2.5 px-3 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold">
                    Kirim Laporan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openReportModal() {
    document.getElementById('reportModal')?.classList.remove('hidden');
}
function closeReportModal() {
    document.getElementById('reportModal')?.classList.add('hidden');
}
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeReportModal();
        if (typeof closeAdminModModal === 'function') closeAdminModModal();
    }
});
</script>

<?php if ($isAdmin): ?>
<div id="adminModModal" role="dialog" aria-modal="true" aria-labelledby="adminModTitle" onclick="if(event.target===this) closeAdminModModal()" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-150">
        <div id="adminModHeader" class="px-6 py-4 bg-rose-700 text-white flex items-center justify-between">
            <h3 id="adminModTitle" class="font-bold text-sm">Penindakan Barang</h3>
            <button type="button" onclick="closeAdminModModal()" aria-label="Tutup modal moderasi" class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-white/80 hover:text-white hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white text-xl leading-none">&times;</button>
        </div>

        <form action="<?= BASE_URL ?>/barang/detail.php?id=<?= (int)$item['id'] ?>" method="POST" class="p-6 space-y-4 text-xs">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="adminModActionInput" value="">

            <p id="adminModDesc" class="text-slate-600 leading-relaxed"></p>

            <div>
                <label for="adminModReason" class="block font-bold text-slate-700 mb-1">Alasan Penindakan <span class="text-red-500">*</span></label>
                <textarea name="moderation_reason" id="adminModReason" rows="3" required
                          placeholder="Tuliskan alasan pelanggaran atau catatan perbaikan untuk penjual..."
                          class="w-full px-3 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2">
                <button type="button" onclick="closeAdminModModal()"
                        class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 font-semibold hover:bg-slate-50">
                    Batal
                </button>
                <button type="submit" id="adminModSubmitBtn"
                        class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-bold">
                    Konfirmasi
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openAdminModModal(actionType) {
    document.getElementById('adminModActionInput').value = actionType;
    document.getElementById('adminModReason').value = '';
    const header = document.getElementById('adminModHeader');
    const title = document.getElementById('adminModTitle');
    const desc = document.getElementById('adminModDesc');
    const submitBtn = document.getElementById('adminModSubmitBtn');

    if (actionType === 'admin_revise') {
        header.className = 'px-6 py-4 bg-amber-600 text-white flex items-center justify-between';
        title.textContent = 'Tarik dari Katalog & Minta Revisi';
        desc.textContent = 'Barang akan diturunkan dari katalog publik dengan status Ditolak agar penjual dapat memperbaiki data sesuai catatan Anda. Booking aktif (jika ada) akan dibatalkan.';
        submitBtn.className = 'px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-bold';
        submitBtn.textContent = 'Tarik & Minta Revisi';
    } else {
        header.className = 'px-6 py-4 bg-rose-700 text-white flex items-center justify-between';
        title.textContent = 'Takedown Permanen Barang';
        desc.textContent = 'Barang akan dicabut secara permanen dari katalog publik dan tercatat di riwayat Takedown Admin. Booking aktif (jika ada) akan dibatalkan otomatis.';
        submitBtn.className = 'px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-bold';
        submitBtn.textContent = 'Ya, Takedown Permanen';
    }

    document.getElementById('adminModModal').classList.remove('hidden');
}

function closeAdminModModal() {
    document.getElementById('adminModModal').classList.add('hidden');
}
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../views/partials/footer.php'; ?>
