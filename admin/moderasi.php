<?php
// ============================================================
//  PREVO - Moderasi & Penindakan Listing Barang (Admin)
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/AdminService.php';

$user = auth_guard('admin');
$adminService = new AdminService();

$allowedTabs = ['menunggu_persetujuan', 'tayang', 'ditolak', 'dihapus'];
$activeTab = in_array($_GET['tab'] ?? '', $allowedTabs, true) ? $_GET['tab'] : 'menunggu_persetujuan';
$searchQuery = trim($_GET['q'] ?? '');

// Handle Form Action (Approve / Reject / Revise Live / Takedown Live)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $itemId = (int)($_POST['item_id'] ?? 0);
    $returnTab = in_array($_POST['return_tab'] ?? '', $allowedTabs, true) ? $_POST['return_tab'] : 'menunggu_persetujuan';

    if ($itemId > 0) {
        if ($action === 'approve') {
            $res = $adminService->approveItem($itemId, (int)$user['id']);
            if ($res['success']) {
                set_flash('success', 'Barang berhasil disetujui dan kini tayang di katalog publik.');
            } else {
                set_flash('error', $res['error'] ?? 'Gagal menyetujui barang.');
            }
        } elseif ($action === 'reject') {
            $reason = trim($_POST['rejection_reason'] ?? '');
            $res = $adminService->rejectItem($itemId, (int)$user['id'], $reason);
            if ($res['success']) {
                set_flash('info', 'Barang telah ditolak dengan catatan edukasi untuk penjual dan tercatat di riwayat penolakan.');
            } else {
                set_flash('error', $res['error'] ?? 'Gagal menolak barang.');
            }
        } elseif ($action === 'revise') {
            $reason = trim($_POST['moderation_reason'] ?? '');
            $res = $adminService->adminModerateLiveItem($itemId, (int)$user['id'], $reason, false);
            if ($res['success']) {
                set_flash('info', 'Barang berhasil ditarik dari katalog publik dan dikembalikan ke penjual untuk direvisi.');
            } else {
                set_flash('error', $res['error'] ?? 'Gagal menarik barang.');
            }
        } elseif ($action === 'takedown') {
            $reason = trim($_POST['moderation_reason'] ?? '');
            $res = $adminService->adminModerateLiveItem($itemId, (int)$user['id'], $reason, true);
            if ($res['success']) {
                set_flash('success', 'Barang telah di-takedown secara permanen dari katalog publik.');
            } else {
                set_flash('error', $res['error'] ?? 'Gagal melakukan takedown barang.');
            }
        }
    }

    redirect(BASE_URL . '/admin/moderasi.php?tab=' . urlencode($returnTab));
}

$counts = $adminService->getModerationCounts();
$itemsList = $adminService->getItemsForModeration($activeTab, $searchQuery);

$pageTitle = 'Moderasi Listing Barang - PREVO';
include __DIR__ . '/../views/partials/header.php';
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <a href="<?= BASE_URL ?>/admin/dashboard.php" class="text-xs text-blue-900 font-semibold hover:underline">&larr; Kembali ke Dashboard</a>
            </div>
            <h1 class="text-2xl font-black text-slate-900 tracking-tight">Moderasi & Penindakan Listing Barang</h1>
            <p class="text-sm text-slate-500 mt-1">Kurasi barang baru, tindak langsung barang tayang yang melanggar, serta pantau arsip penolakan dan takedown.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="<?= BASE_URL ?>/admin/laporan.php?tab=ditolak"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 text-xs font-semibold hover:bg-slate-50 transition-colors shadow-xs">
                <?= render_ui_icon('clipboard', 'w-4 h-4 text-slate-500 shrink-0') ?> Riwayat di Laporan
            </a>
            <span class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-amber-100 text-amber-900 border border-amber-200 tabular-nums">
                <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                <?= $counts['menunggu_persetujuan'] ?> Menunggu Review
            </span>
        </div>
    </div>

    <!-- Tab Navigation & Search -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-6">
        <div class="flex flex-wrap items-center gap-2">
            <a href="<?= BASE_URL ?>/admin/moderasi.php?tab=menunggu_persetujuan"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition-colors <?= $activeTab === 'menunggu_persetujuan' ? 'bg-amber-500 text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                <span>Menunggu Review</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] <?= $activeTab === 'menunggu_persetujuan' ? 'bg-white/20 text-white' : 'bg-amber-100 text-amber-800' ?>">
                    <?= $counts['menunggu_persetujuan'] ?>
                </span>
            </a>

            <a href="<?= BASE_URL ?>/admin/moderasi.php?tab=tayang"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition-colors <?= $activeTab === 'tayang' ? 'bg-emerald-600 text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                <span>Barang Tayang</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] <?= $activeTab === 'tayang' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-800' ?>">
                    <?= $counts['tayang'] ?>
                </span>
            </a>

            <a href="<?= BASE_URL ?>/admin/moderasi.php?tab=ditolak"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition-colors <?= $activeTab === 'ditolak' ? 'bg-rose-600 text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                <span>Ditolak</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] <?= $activeTab === 'ditolak' ? 'bg-white/20 text-white' : 'bg-rose-100 text-rose-800' ?>">
                    <?= $counts['ditolak'] ?>
                </span>
            </a>

            <a href="<?= BASE_URL ?>/admin/moderasi.php?tab=dihapus"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition-colors <?= $activeTab === 'dihapus' ? 'bg-slate-800 text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                <span>Di-takedown</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] <?= $activeTab === 'dihapus' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700' ?>">
                    <?= $counts['dihapus'] ?>
                </span>
            </a>
        </div>

        <form action="<?= BASE_URL ?>/admin/moderasi.php" method="GET" class="flex items-center gap-2 w-full lg:w-80">
            <input type="hidden" name="tab" value="<?= e($activeTab) ?>">
            <input type="text" name="q" value="<?= e($searchQuery) ?>" aria-label="Cari judul, penjual, NIM, atau kategori" placeholder="Cari judul, penjual, NIM, kategori..."
                   class="flex-1 px-3.5 py-2.5 text-xs rounded-xl border border-slate-200 bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-900">
            <button type="submit" class="px-3.5 py-2.5 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800">
                Cari
            </button>
            <?php if ($searchQuery !== ''): ?>
                <a href="<?= BASE_URL ?>/admin/moderasi.php?tab=<?= e($activeTab) ?>" aria-label="Reset pencarian" class="w-9 h-9 inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 text-sm hover:bg-slate-50">&times;</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($itemsList)): ?>
        <div class="bg-white rounded-2xl border border-dashed border-slate-200 p-12 text-center max-w-lg mx-auto">
            <div class="w-16 h-16 bg-emerald-50 text-emerald-600 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
            </div>
            <h2 class="text-base font-bold text-slate-800">
                <?php if ($searchQuery !== ''): ?>
                    Tidak Ada Barang yang Cocok
                <?php elseif ($activeTab === 'menunggu_persetujuan'): ?>
                    Antrean Moderasi Bersih
                <?php elseif ($activeTab === 'tayang'): ?>
                    Belum Ada Barang Tayang
                <?php elseif ($activeTab === 'ditolak'): ?>
                    Tidak Ada Barang Ditolak
                <?php else: ?>
                    Belum Ada Barang Di-takedown
                <?php endif; ?>
            </h2>
            <p class="text-sm text-slate-500 mt-1 mb-6">
                <?= $searchQuery !== '' ? 'Coba kata kunci pencarian lain atau reset filter.' : 'Tidak ada listing barang pada kategori status ini saat ini.' ?>
            </p>
            <a href="<?= BASE_URL ?>/admin/dashboard.php" class="inline-flex items-center px-5 py-2.5 rounded-xl bg-blue-950 text-white text-sm font-semibold hover:bg-blue-900 transition-colors shadow-xs">
                Ke Dashboard SIM
            </a>
        </div>
    <?php else: ?>
        <div class="space-y-5">
            <?php foreach ($itemsList as $item): ?>
                <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden transition-all hover:border-slate-300">
                    <div class="p-5 sm:p-6 flex flex-col lg:flex-row gap-6">
                        <div class="w-full lg:w-52 h-52 shrink-0 rounded-xl overflow-hidden bg-slate-100 border border-slate-200">
                            <?php $imgUrl = item_image_url($item['image_url']); ?>
                            <img src="<?= $imgUrl ?>" 
                                 alt="<?= e($item['title']) ?>" 
                                 loading="lazy" decoding="async"
                                 class="w-full h-full object-cover">
                        </div>

                        <div class="flex-1 flex flex-col justify-between">
                            <div>
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <?php if ($item['status'] === 'tersedia'): ?>
                                            <span class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800">Tayang · Tersedia</span>
                                        <?php elseif ($item['status'] === 'booking'): ?>
                                            <span class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800">Tayang · Dibooking</span>
                                        <?php elseif ($item['status'] === 'ditolak'): ?>
                                            <span class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-800">Ditolak</span>
                                        <?php elseif ($item['status'] === 'dihapus'): ?>
                                            <span class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-slate-200 text-slate-700">Di-takedown</span>
                                        <?php else: ?>
                                            <span class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200">Menunggu Review</span>
                                        <?php endif; ?>

                                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700">
                                            <?= e($item['category_name']) ?>
                                        </span>
                                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-blue-50 text-blue-800">
                                            Kondisi: <?= e(str_replace('_', ' ', ucfirst($item['condition']))) ?>
                                        </span>
                                        <span class="text-xs text-slate-500">
                                            Diunggah: <?= format_tanggal($item['created_at']) ?>
                                        </span>
                                    </div>
                                    <div class="text-lg font-black text-emerald-700 tabular-nums">
                                        <?= format_rupiah((float)$item['price']) ?>
                                    </div>
                                </div>

                                <h2 class="text-lg font-bold text-slate-900 mb-2">
                                    <a href="<?= BASE_URL ?>/barang/detail.php?id=<?= (int)$item['id'] ?>" target="_blank" class="hover:text-blue-900 hover:underline">
                                        <?= e($item['title']) ?> &nearr;
                                    </a>
                                </h2>

                                <p class="text-xs text-slate-600 line-clamp-3 leading-relaxed mb-4">
                                    <?= nl2br(e($item['description'])) ?>
                                </p>

                                <?php if (in_array($item['status'], ['ditolak', 'dihapus'], true) && !empty($item['rejection_reason'])): ?>
                                    <div class="mb-4 p-3 rounded-xl text-xs <?= $item['status'] === 'ditolak' ? 'bg-rose-50/80 text-rose-900' : 'bg-slate-100 text-slate-800' ?>">
                                        <div class="font-bold mb-0.5 flex items-center gap-1.5">
                                            <?php if ($item['status'] === 'ditolak'): ?>
                                                <?= render_ui_icon('document-text', 'w-4 h-4 shrink-0') ?> Alasan Penolakan:
                                            <?php else: ?>
                                                <?= render_ui_icon('shield-exclamation', 'w-4 h-4 shrink-0') ?> Alasan Takedown:
                                            <?php endif; ?>
                                        </div>
                                        <p class="italic">"<?= e($item['rejection_reason']) ?>"</p>
                                        <?php if (!empty($item['moderator_name'])): ?>
                                            <div class="text-[11px] opacity-80 mt-1">
                                                Diproses oleh <strong><?= e($item['moderator_name']) ?></strong>
                                                <?php if (!empty($item['approved_at'])): ?>
                                                    pada <?= format_tanggal($item['approved_at']) ?>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <div class="pt-3 border-t border-slate-100 text-xs text-slate-600 flex flex-wrap items-center gap-y-1 gap-x-6">
                                    <div>
                                        <span class="text-slate-500">Penjual:</span> 
                                        <span class="font-bold text-slate-800"><?= e($item['seller_name']) ?></span> (NIM <?= e($item['seller_nim']) ?>)
                                    </div>
                                    <div>
                                        <span class="text-slate-500">Jurusan:</span> <?= e($item['seller_jurusan'] ?? '-') ?> &bull; <?= e($item['seller_prodi'] ?? '-') ?>
                                    </div>
                                    <div>
                                        <span class="text-slate-500">WhatsApp:</span> <span class="font-mono"><?= e($item['seller_whatsapp'] ?? '-') ?></span>
                                    </div>
                                </div>
                            </div>

                            <!-- Action Buttons sesuai Tab -->
                            <div class="mt-5 pt-4 border-t border-slate-100 flex flex-wrap items-center justify-end gap-2.5">
                                <?php if ($item['status'] === 'menunggu_persetujuan'): ?>
                                    <button type="button" onclick="document.getElementById('modal-reject-<?= $item['id'] ?>').classList.remove('hidden')" 
                                            class="px-4 py-2 rounded-xl border border-red-200 text-red-600 text-xs font-bold hover:bg-red-50 transition-colors">
                                        Tolak Listing
                                    </button>
                                    <form action="<?= BASE_URL ?>/admin/moderasi.php" method="POST" onsubmit="return confirm('Setujui barang ini agar tayang di katalog umum?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                                        <input type="hidden" name="return_tab" value="<?= e($activeTab) ?>">
                                        <button type="submit" class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-500 shadow-xs transition-colors">
                                            <?= render_ui_icon('check', 'w-4 h-4 shrink-0') ?> Setujui & Tayangkan
                                        </button>
                                    </form>

                                <?php elseif (in_array($item['status'], ['tersedia', 'booking'], true)): ?>
                                    <a href="<?= BASE_URL ?>/barang/detail.php?id=<?= (int)$item['id'] ?>" target="_blank"
                                       class="px-3.5 py-2 rounded-xl border border-slate-200 text-slate-600 text-xs font-semibold hover:bg-slate-50 transition-colors">
                                        Lihat Detail &nearr;
                                    </a>
                                    <button type="button" onclick="document.getElementById('modal-revise-<?= $item['id'] ?>').classList.remove('hidden')"
                                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-amber-300 bg-amber-50 text-amber-800 text-xs font-bold hover:bg-amber-100 transition-colors">
                                        <?= render_ui_icon('arrow-uturn-left', 'w-4 h-4 shrink-0') ?> Tarik & Minta Revisi
                                    </button>
                                    <button type="button" onclick="document.getElementById('modal-takedown-<?= $item['id'] ?>').classList.remove('hidden')"
                                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 text-white text-xs font-bold hover:bg-rose-500 shadow-xs transition-colors">
                                        <?= render_ui_icon('shield-exclamation', 'w-4 h-4 shrink-0') ?> Takedown Permanen
                                    </button>

                                <?php elseif ($item['status'] === 'ditolak'): ?>
                                    <form action="<?= BASE_URL ?>/admin/moderasi.php" method="POST" onsubmit="return confirm('Setujui kembali barang yang sebelumnya ditolak ini agar tayang di katalog?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                                        <input type="hidden" name="return_tab" value="<?= e($activeTab) ?>">
                                        <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-500 shadow-xs transition-colors">
                                            <?= render_ui_icon('check', 'w-4 h-4 shrink-0') ?> Setujui & Tayangkan Kembali
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($item['status'] === 'menunggu_persetujuan'): ?>
                        <div id="modal-reject-<?= $item['id'] ?>" data-mod-modal role="dialog" aria-modal="true" aria-labelledby="modal-reject-title-<?= $item['id'] ?>" onclick="if(event.target===this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
                            <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-150">
                                <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                                    <h3 id="modal-reject-title-<?= $item['id'] ?>" class="font-bold text-sm">Alasan Penolakan Listing</h3>
                                    <button type="button" onclick="document.getElementById('modal-reject-<?= $item['id'] ?>').classList.add('hidden')" aria-label="Tutup modal penolakan" class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-slate-300 hover:text-white hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white text-xl leading-none">&times;</button>
                                </div>
                                <form action="<?= BASE_URL ?>/admin/moderasi.php" method="POST" class="p-6 space-y-4">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                                    <input type="hidden" name="return_tab" value="<?= e($activeTab) ?>">

                                    <div>
                                        <label for="reject-reason-<?= $item['id'] ?>" class="block text-xs font-semibold text-slate-700 mb-1">
                                            Catatan / Alasan Penolakan <span class="text-red-500">*</span>
                                        </label>
                                        <textarea id="reject-reason-<?= $item['id'] ?>" name="rejection_reason" rows="3" required
                                                  class="w-full px-3 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500"
                                                  placeholder="Misal: Foto barang tidak jelas/buram, barang melanggar ketentuan kampus, dll..."></textarea>
                                        <p class="text-[11px] text-slate-500 mt-1">Alasan ini akan ditampilkan ke mahasiswa di menu 'Kelola Barang' dan tercatat di Laporan Admin.</p>
                                    </div>

                                    <div class="flex items-center justify-end gap-2 pt-2">
                                        <button type="button" onclick="document.getElementById('modal-reject-<?= $item['id'] ?>').classList.add('hidden')" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                            Batal
                                        </button>
                                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-red-600 text-white text-xs font-semibold hover:bg-red-500">
                                            Kirim Penolakan
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    <?php elseif (in_array($item['status'], ['tersedia', 'booking'], true)): ?>
                        <div id="modal-revise-<?= $item['id'] ?>" data-mod-modal role="dialog" aria-modal="true" aria-labelledby="modal-revise-title-<?= $item['id'] ?>" onclick="if(event.target===this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
                            <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-150">
                                <div class="px-6 py-4 bg-amber-600 text-white flex items-center justify-between">
                                    <h3 id="modal-revise-title-<?= $item['id'] ?>" class="font-bold text-sm flex items-center gap-1.5">
                                        <?= render_ui_icon('arrow-uturn-left', 'w-4 h-4 shrink-0') ?> Tarik Barang & Minta Revisi
                                    </h3>
                                    <button type="button" onclick="document.getElementById('modal-revise-<?= $item['id'] ?>').classList.add('hidden')" aria-label="Tutup modal revisi" class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-amber-100 hover:text-white hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white text-xl leading-none">&times;</button>
                                </div>
                                <form action="<?= BASE_URL ?>/admin/moderasi.php" method="POST" class="p-6 space-y-4">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="revise">
                                    <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                                    <input type="hidden" name="return_tab" value="<?= e($activeTab) ?>">

                                    <?php if ($item['status'] === 'booking'): ?>
                                        <div class="p-3 bg-amber-50/80 rounded-xl text-xs text-amber-900 flex items-start gap-2">
                                            <?= render_ui_icon('exclamation-triangle', 'w-4 h-4 text-amber-600 shrink-0 mt-0.5') ?>
                                            <span>Barang ini sedang berstatus <strong>Booking</strong>. Menarik barang ini akan otomatis membatalkan transaksi booking yang sedang berlangsung.</span>
                                        </div>
                                    <?php endif; ?>

                                    <div>
                                        <label for="revise-reason-<?= $item['id'] ?>" class="block text-xs font-semibold text-slate-700 mb-1">
                                            Alasan Penarikan / Catatan Revisi <span class="text-red-500">*</span>
                                        </label>
                                        <textarea id="revise-reason-<?= $item['id'] ?>" name="moderation_reason" rows="3" required
                                                  class="w-full px-3 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500"
                                                  placeholder="Jelaskan apa yang perlu diperbaiki penjual sebelum barang bisa ditayangkan kembali..."></textarea>
                                    </div>

                                    <div class="flex items-center justify-end gap-2 pt-2">
                                        <button type="button" onclick="document.getElementById('modal-revise-<?= $item['id'] ?>').classList.add('hidden')" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                            Batal
                                        </button>
                                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-amber-600 text-white text-xs font-bold hover:bg-amber-500">
                                            Tarik & Minta Revisi
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <div id="modal-takedown-<?= $item['id'] ?>" data-mod-modal role="dialog" aria-modal="true" aria-labelledby="modal-takedown-title-<?= $item['id'] ?>" onclick="if(event.target===this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
                            <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-150">
                                <div class="px-6 py-4 bg-rose-700 text-white flex items-center justify-between">
                                    <h3 id="modal-takedown-title-<?= $item['id'] ?>" class="font-bold text-sm flex items-center gap-1.5">
                                        <?= render_ui_icon('shield-exclamation', 'w-4 h-4 shrink-0') ?> Takedown Permanen Barang
                                    </h3>
                                    <button type="button" onclick="document.getElementById('modal-takedown-<?= $item['id'] ?>').classList.add('hidden')" aria-label="Tutup modal takedown" class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-rose-100 hover:text-white hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white text-xl leading-none">&times;</button>
                                </div>
                                <form action="<?= BASE_URL ?>/admin/moderasi.php" method="POST" class="p-6 space-y-4">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="takedown">
                                    <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                                    <input type="hidden" name="return_tab" value="<?= e($activeTab) ?>">

                                    <div class="p-3 bg-rose-50/80 rounded-xl text-xs text-rose-900">
                                        Barang akan langsung dicabut permanen dari katalog publik<?= $item['status'] === 'booking' ? ' dan booking aktif akan dibatalkan otomatis' : '' ?>.
                                    </div>

                                    <div>
                                        <label for="takedown-reason-<?= $item['id'] ?>" class="block text-xs font-semibold text-slate-700 mb-1">
                                            Alasan Takedown <span class="text-red-500">*</span>
                                        </label>
                                        <textarea id="takedown-reason-<?= $item['id'] ?>" name="moderation_reason" rows="3" required
                                                  class="w-full px-3 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                                                  placeholder="Misal: Terindikasi penipuan/scam, barang terlarang di lingkungan kampus, dll..."></textarea>
                                    </div>

                                    <div class="flex items-center justify-end gap-2 pt-2">
                                        <button type="button" onclick="document.getElementById('modal-takedown-<?= $item['id'] ?>').classList.add('hidden')" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                            Batal
                                        </button>
                                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-rose-600 text-white text-xs font-bold hover:bg-rose-500">
                                            Ya, Takedown Permanen
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('[data-mod-modal]').forEach(m => m.classList.add('hidden'));
    }
});
</script>

<?php include __DIR__ . '/../views/partials/footer.php'; ?>
