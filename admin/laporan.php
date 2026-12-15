<?php
// ============================================================
//  PREVO - Laporan Pelanggaran & Riwayat Penolakan Admin
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/AdminService.php';

$user = auth_guard('admin');
$adminService = new AdminService();

$activeTab = ($_GET['tab'] ?? 'aduan') === 'ditolak' ? 'ditolak' : 'aduan';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $reportId = (int)($_POST['report_id'] ?? 0);
    $itemId = (int)($_POST['item_id'] ?? 0);
    $adminNote = trim($_POST['admin_note'] ?? '');

    if ($reportId > 0) {
        if ($action === 'takedown') {
            $res = $adminService->handleReport($reportId, (int)$user['id'], 'ditangani', $adminNote, true);
            if ($res['success']) {
                set_flash('success', 'Laporan berhasil ditindaklanjuti dan barang telah di-takedown dari katalog.');
            } else {
                set_flash('error', $res['error'] ?? 'Gagal memproses laporan.');
            }
        } elseif ($action === 'dismiss') {
            $res = $adminService->handleReport($reportId, (int)$user['id'], 'ditolak', $adminNote, false);
            if ($res['success']) {
                set_flash('info', 'Laporan ditolak / diabaikan karena tidak terbukti melanggar ketentuan.');
            } else {
                set_flash('error', $res['error'] ?? 'Gagal memproses laporan.');
            }
        }
        redirect(BASE_URL . '/admin/laporan.php?tab=aduan');
    } elseif ($itemId > 0 && $action === 'reapprove') {
        $res = $adminService->approveItem($itemId, (int)$user['id']);
        if ($res['success']) {
            set_flash('success', 'Barang berhasil disetujui ulang dan ditayangkan kembali di katalog.');
        } else {
            set_flash('error', $res['error'] ?? 'Gagal menyetujui ulang barang.');
        }
        redirect(BASE_URL . '/admin/laporan.php?tab=ditolak');
    }

    redirect(BASE_URL . '/admin/laporan.php?tab=' . urlencode($activeTab));
}

$statusFilter = in_array($_GET['status'] ?? '', ['pending', 'ditangani', 'ditolak'], true) ? $_GET['status'] : null;
$subFilter = in_array($_GET['sub'] ?? '', ['ditolak', 'dihapus'], true) ? $_GET['sub'] : null;

$reports = $adminService->getReports($statusFilter);
$allReportsCount = count($adminService->getReports());
$rejectedItems = $adminService->getRejectedAndTakedownItems($subFilter);
$allRejectedCount = count($adminService->getRejectedAndTakedownItems());

$pageTitle = 'Laporan Pelanggaran & Penolakan - PREVO';
include __DIR__ . '/../views/partials/header.php';
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <a href="<?= BASE_URL ?>/admin/dashboard.php" class="text-xs text-blue-900 font-semibold hover:underline">&larr; Kembali ke Dashboard</a>
            </div>
            <h1 class="text-2xl font-black text-slate-900 tracking-tight">Laporan Pelanggaran & Riwayat Penolakan</h1>
            <p class="text-sm text-slate-500 mt-1">Tindak lanjuti aduan mahasiswa sekaligus pantau riwayat seluruh barang yang ditolak atau di-takedown oleh admin.</p>
        </div>
        <div>
            <a href="<?= BASE_URL ?>/admin/moderasi.php?tab=tayang"
               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800 transition-colors shadow-xs">
                <?= render_ui_icon('shield-check', 'w-4 h-4 shrink-0') ?> Tindak Barang Tayang
            </a>
        </div>
    </div>

    <!-- Top-level View Tabs (Opsi 1) -->
    <div class="border-b border-slate-200 mb-6 flex items-center gap-6">
        <a href="<?= BASE_URL ?>/admin/laporan.php?tab=aduan"
           class="pb-3 text-sm font-bold border-b-2 transition-colors flex items-center gap-2 <?= $activeTab === 'aduan' ? 'border-blue-950 text-blue-950' : 'border-transparent text-slate-500 hover:text-slate-800' ?>">
            <span>Aduan Pengguna</span>
            <span class="px-2 py-0.5 rounded-full text-[11px] <?= $activeTab === 'aduan' ? 'bg-blue-950 text-white' : 'bg-slate-100 text-slate-600' ?>">
                <?= $allReportsCount ?>
            </span>
        </a>
        <a href="<?= BASE_URL ?>/admin/laporan.php?tab=ditolak"
           class="pb-3 text-sm font-bold border-b-2 transition-colors flex items-center gap-2 <?= $activeTab === 'ditolak' ? 'border-rose-600 text-rose-700' : 'border-transparent text-slate-500 hover:text-slate-800' ?>">
            <span>Barang Ditolak & Takedown Admin</span>
            <span class="px-2 py-0.5 rounded-full text-[11px] <?= $activeTab === 'ditolak' ? 'bg-rose-600 text-white' : 'bg-rose-100 text-rose-700' ?>">
                <?= $allRejectedCount ?>
            </span>
        </a>
    </div>

    <?php if ($activeTab === 'aduan'): ?>
        <!-- Filter Pills: Aduan Pengguna -->
        <div class="flex flex-wrap items-center gap-2 mb-6">
            <a href="<?= BASE_URL ?>/admin/laporan.php?tab=aduan" 
               class="px-4 py-2 rounded-xl text-xs font-semibold transition-colors <?= !$statusFilter ? 'bg-blue-950 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                Semua Laporan
            </a>
            <a href="<?= BASE_URL ?>/admin/laporan.php?tab=aduan&status=pending" 
               class="px-4 py-2 rounded-xl text-xs font-semibold transition-colors <?= $statusFilter === 'pending' ? 'bg-amber-500 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                Menunggu Tindakan
            </a>
            <a href="<?= BASE_URL ?>/admin/laporan.php?tab=aduan&status=ditangani" 
               class="px-4 py-2 rounded-xl text-xs font-semibold transition-colors <?= $statusFilter === 'ditangani' ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                Telah Ditangani
            </a>
            <a href="<?= BASE_URL ?>/admin/laporan.php?tab=aduan&status=ditolak" 
               class="px-4 py-2 rounded-xl text-xs font-semibold transition-colors <?= $statusFilter === 'ditolak' ? 'bg-slate-700 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                Ditolak / Diabaikan
            </a>
        </div>

        <?php if (empty($reports)): ?>
            <div class="bg-white rounded-2xl border border-dashed border-slate-200 p-12 text-center max-w-lg mx-auto">
                <div class="w-16 h-16 bg-blue-50 text-blue-900 rounded-full flex items-center justify-center mx-auto mb-4">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                </div>
                <h3 class="text-base font-bold text-slate-800">Tidak Ada Laporan Pelanggaran</h3>
                <p class="text-sm text-slate-500 mt-1 mb-6">Lingkungan jual beli kampus Polinema aman dan tertib.</p>
                <a href="<?= BASE_URL ?>/admin/dashboard.php" class="inline-flex items-center px-5 py-2.5 rounded-xl bg-blue-950 text-white text-sm font-semibold hover:bg-blue-900 transition-colors shadow-xs">
                    Ke Dashboard SIM
                </a>
            </div>
        <?php else: ?>
            <div class="space-y-4">
                <?php foreach ($reports as $rep): ?>
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden transition-all hover:border-slate-300">
                        <div class="p-5 sm:p-6 flex flex-col md:flex-row gap-5">
                            <!-- Foto Barang yang Dilaporkan -->
                            <div class="w-full md:w-32 h-32 shrink-0 rounded-xl overflow-hidden bg-slate-100 border border-slate-200">
                                <?php $imgUrl = item_image_url($rep['item_image']); ?>
                                <img src="<?= $imgUrl ?>" 
                                     alt="<?= e($rep['item_title']) ?>" 
                                     class="w-full h-full object-cover">
                            </div>

                            <!-- Info Laporan -->
                            <div class="flex-1 flex flex-col justify-between">
                                <div>
                                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                                        <div class="flex items-center gap-2">
                                            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                                <?= e($rep['reason']) ?>
                                            </span>
                                            <span class="text-xs text-slate-400">
                                                Dilaporkan: <?= format_tanggal($rep['created_at']) ?>
                                            </span>
                                        </div>

                                        <!-- Status Laporan -->
                                        <div>
                                            <?php if ($rep['status'] === 'pending'): ?>
                                                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                                    Menunggu Tindakan
                                                </span>
                                            <?php elseif ($rep['status'] === 'ditangani'): ?>
                                                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                                    Telah Ditangani
                                                </span>
                                            <?php else: ?>
                                                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                                    Ditolak / Diabaikan
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <h3 class="text-base font-bold text-slate-900 mb-1">
                                        <a href="<?= BASE_URL ?>/barang/detail.php?id=<?= $rep['item_id'] ?>" target="_blank" class="hover:text-blue-900 hover:underline">
                                            <?= e($rep['item_title']) ?> &nearr;
                                        </a>
                                        <?php if ($rep['item_status'] === 'dihapus'): ?>
                                            <span class="ml-2 text-xs font-semibold px-2 py-0.5 rounded bg-rose-100 text-rose-700">Telah Di-takedown</span>
                                        <?php elseif ($rep['item_status'] === 'ditolak'): ?>
                                            <span class="ml-2 text-xs font-semibold px-2 py-0.5 rounded bg-amber-100 text-amber-800">Ditarik untuk Revisi</span>
                                        <?php endif; ?>
                                    </h3>

                                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs text-slate-700 mb-3">
                                        <div class="font-semibold text-slate-500 mb-1">Detail Aduan Pelapor:</div>
                                        <p class="italic">"<?= e($rep['description'] ?: 'Tidak ada keterangan tambahan.') ?>"</p>
                                    </div>

                                    <?php if (!empty($rep['admin_note'])): ?>
                                        <div class="p-3 bg-blue-50 rounded-xl border border-blue-200 text-xs text-blue-900 mb-3">
                                            <div class="font-semibold text-blue-700 mb-0.5">Catatan Tindakan Admin:</div>
                                            <p><?= e($rep['admin_note']) ?></p>
                                        </div>
                                    <?php endif; ?>

                                    <div class="flex flex-wrap items-center gap-y-1 gap-x-6 text-xs text-slate-500">
                                        <div>
                                            <span class="text-slate-400">Pelapor:</span> 
                                            <span class="font-semibold text-slate-800"><?= e($rep['reporter_name']) ?></span> (NIM <?= e($rep['reporter_nim']) ?>)
                                        </div>
                                        <div>
                                            <span class="text-slate-400">Penjual Terlapor:</span> 
                                            <span class="font-semibold text-slate-800"><?= e($rep['seller_name']) ?></span> (NIM <?= e($rep['seller_nim']) ?>)
                                        </div>
                                        <?php if (!empty($rep['handler_name'])): ?>
                                            <div>
                                                <span class="text-slate-400">Ditangani oleh:</span> 
                                                <span class="font-semibold text-slate-700"><?= e($rep['handler_name']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Actions Admin -->
                                <?php if ($rep['status'] === 'pending'): ?>
                                    <div class="mt-4 pt-4 border-t border-slate-100 flex flex-wrap items-center justify-end gap-2">
                                        <button type="button" onclick="openReportActionModal(<?= (int)$rep['id'] ?>, 'dismiss', '<?= e(addslashes($rep['item_title'])) ?>')"
                                                class="px-3.5 py-2 rounded-xl border border-slate-200 text-slate-600 text-xs font-semibold hover:bg-slate-50 transition-colors">
                                            Tolak Laporan (Abaikan)
                                        </button>

                                        <button type="button" onclick="openReportActionModal(<?= (int)$rep['id'] ?>, 'takedown', '<?= e(addslashes($rep['item_title'])) ?>')"
                                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 text-white text-xs font-bold hover:bg-rose-500 transition-colors shadow-xs">
                                            <?= render_ui_icon('shield-exclamation', 'w-4 h-4 shrink-0') ?> Takedown Barang & Selesaikan
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <!-- Tab 2: Barang Ditolak & Takedown Admin -->
        <div class="flex flex-wrap items-center gap-2 mb-6">
            <a href="<?= BASE_URL ?>/admin/laporan.php?tab=ditolak"
               class="px-4 py-2 rounded-xl text-xs font-semibold transition-colors <?= !$subFilter ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                Semua (<?= $allRejectedCount ?>)
            </a>
            <a href="<?= BASE_URL ?>/admin/laporan.php?tab=ditolak&sub=ditolak"
               class="px-4 py-2 rounded-xl text-xs font-semibold transition-colors <?= $subFilter === 'ditolak' ? 'bg-rose-600 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                Ditolak / Minta Revisi
            </a>
            <a href="<?= BASE_URL ?>/admin/laporan.php?tab=ditolak&sub=dihapus"
               class="px-4 py-2 rounded-xl text-xs font-semibold transition-colors <?= $subFilter === 'dihapus' ? 'bg-slate-700 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                Di-takedown Permanen
            </a>
        </div>

        <?php if (empty($rejectedItems)): ?>
            <div class="bg-white rounded-2xl border border-dashed border-slate-200 p-12 text-center max-w-lg mx-auto">
                <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                    <?= render_ui_icon('clipboard', 'w-6 h-6') ?>
                </div>
                <h3 class="text-base font-bold text-slate-800">Belum Ada Riwayat Penolakan atau Takedown</h3>
                <p class="text-sm text-slate-500 mt-1">Barang yang ditolak pada proses moderasi atau di-takedown oleh admin akan tercatat otomatis di sini.</p>
            </div>
        <?php else: ?>
            <div class="space-y-4">
                <?php foreach ($rejectedItems as $item): ?>
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden hover:border-slate-300 transition-all">
                        <div class="p-5 sm:p-6 flex flex-col md:flex-row gap-5">
                            <div class="w-full md:w-32 h-32 shrink-0 rounded-xl overflow-hidden bg-slate-100 border border-slate-200">
                                <img src="<?= item_image_url($item['image_url']) ?>" alt="<?= e($item['title']) ?>" class="w-full h-full object-cover">
                            </div>

                            <div class="flex-1 flex flex-col justify-between">
                                <div>
                                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <?php if ($item['status'] === 'ditolak'): ?>
                                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                                    Ditolak (Menunggu Revisi Penjual)
                                                </span>
                                            <?php else: ?>
                                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-800 text-white">
                                                    Di-takedown / Dihapus
                                                </span>
                                            <?php endif; ?>
                                            <span class="text-xs px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-semibold">
                                                <?= e($item['category_name']) ?>
                                            </span>
                                            <span class="text-xs text-slate-400">
                                                Diproses: <?= format_tanggal($item['approved_at'] ?: $item['updated_at']) ?>
                                            </span>
                                        </div>
                                        <div class="text-sm font-extrabold text-slate-900">
                                            <?= format_rupiah((float)$item['price']) ?>
                                        </div>
                                    </div>

                                    <h3 class="text-base font-bold text-slate-900 mb-2">
                                        <a href="<?= BASE_URL ?>/barang/detail.php?id=<?= (int)$item['id'] ?>" target="_blank" class="hover:text-blue-900 hover:underline">
                                            <?= e($item['title']) ?> &nearr;
                                        </a>
                                    </h3>

                                    <div class="p-3 rounded-xl border text-xs mb-3 <?= $item['status'] === 'ditolak' ? 'bg-rose-50 border-rose-200 text-rose-900' : 'bg-slate-50 border-slate-200 text-slate-700' ?>">
                                        <div class="font-bold mb-0.5">
                                            <?= $item['status'] === 'ditolak' ? 'Alasan Penolakan Admin:' : 'Alasan Takedown / Penghapusan:' ?>
                                        </div>
                                        <p class="italic">"<?= e($item['rejection_reason'] ?: 'Tidak ada catatan alasan.') ?>"</p>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-y-1 gap-x-6 text-xs text-slate-500">
                                        <div>
                                            <span class="text-slate-400">Penjual:</span>
                                            <span class="font-semibold text-slate-800"><?= e($item['seller_name']) ?></span> (NIM <?= e($item['seller_nim']) ?>)
                                        </div>
                                        <div>
                                            <span class="text-slate-400">Prodi:</span> <?= e($item['seller_prodi'] ?? '-') ?>
                                        </div>
                                        <?php if (!empty($item['moderator_name'])): ?>
                                            <div>
                                                <span class="text-slate-400">Moderator:</span>
                                                <span class="font-semibold text-slate-700"><?= e($item['moderator_name']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <?php if ($item['status'] === 'ditolak'): ?>
                                    <div class="mt-4 pt-3 border-t border-slate-100 flex justify-end">
                                        <form action="<?= BASE_URL ?>/admin/laporan.php" method="POST" onsubmit="return confirm('Setujui ulang barang ini agar tayang di katalog publik?')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="reapprove">
                                            <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
                                            <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-500 transition-colors">
                                                <?= render_ui_icon('check', 'w-4 h-4 shrink-0') ?> Setujui & Tayangkan Ulang
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Modal Tindakan Laporan (dengan Catatan Admin) -->
<div id="modalReportAction" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-150">
        <div id="reportModalHeader" class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
            <h4 id="reportModalTitle" class="font-bold text-sm">Tindak Lanjuti Laporan</h4>
            <button type="button" onclick="closeReportActionModal()" class="text-slate-300 hover:text-white text-xl leading-none">&times;</button>
        </div>
        <form action="<?= BASE_URL ?>/admin/laporan.php" method="POST" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="report_id" id="reportActionId" value="">
            <input type="hidden" name="action" id="reportActionType" value="">

            <p id="reportModalDesc" class="text-xs text-slate-600 leading-relaxed"></p>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">
                    Catatan Admin <span id="reportNoteReq" class="text-red-500">*</span>
                </label>
                <textarea name="admin_note" id="reportAdminNote" rows="3"
                          class="w-full px-3 py-2 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-900"
                          placeholder="Tuliskan catatan atau dasar keputusan admin..."></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2">
                <button type="button" onclick="closeReportActionModal()" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-50">
                    Batal
                </button>
                <button type="submit" id="reportModalSubmit" class="px-4 py-2 rounded-xl bg-rose-600 text-white text-xs font-bold hover:bg-rose-500">
                    Konfirmasi
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openReportActionModal(reportId, actionType, itemTitle) {
    document.getElementById('reportActionId').value = reportId;
    document.getElementById('reportActionType').value = actionType;
    const header = document.getElementById('reportModalHeader');
    const title = document.getElementById('reportModalTitle');
    const desc = document.getElementById('reportModalDesc');
    const noteInput = document.getElementById('reportAdminNote');
    const noteReq = document.getElementById('reportNoteReq');
    const submitBtn = document.getElementById('reportModalSubmit');

    noteInput.value = '';
    if (actionType === 'takedown') {
        header.className = 'px-6 py-4 bg-rose-700 text-white flex items-center justify-between';
        title.textContent = 'Takedown Barang & Selesaikan Laporan';
        desc.innerHTML = `Barang <strong>${itemTitle}</strong> akan dicabut dari katalog publik (booking aktif ikut dibatalkan) dan laporan ditandai selesai.`;
        noteInput.required = true;
        noteReq.classList.remove('hidden');
        submitBtn.className = 'px-4 py-2 rounded-xl bg-rose-600 text-white text-xs font-bold hover:bg-rose-500';
        submitBtn.textContent = 'Takedown & Selesaikan';
    } else {
        header.className = 'px-6 py-4 bg-slate-900 text-white flex items-center justify-between';
        title.textContent = 'Tolak / Abaikan Laporan';
        desc.innerHTML = `Laporan terhadap barang <strong>${itemTitle}</strong> akan ditandai tidak terbukti melanggar dan barang tetap tayang di katalog.`;
        noteInput.required = false;
        noteReq.classList.add('hidden');
        submitBtn.className = 'px-4 py-2 rounded-xl bg-slate-800 text-white text-xs font-bold hover:bg-slate-700';
        submitBtn.textContent = 'Abaikan Laporan';
    }

    document.getElementById('modalReportAction').classList.remove('hidden');
}

function closeReportActionModal() {
    document.getElementById('modalReportAction').classList.add('hidden');
}
</script>

<?php include __DIR__ . '/../views/partials/footer.php'; ?>
