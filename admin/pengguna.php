<?php
// ============================================================
//  PREVO - Manajemen Pengguna Mahasiswa & Administrator (Admin)
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/AdminService.php';

$user = auth_guard('admin');
$adminService = new AdminService();

// Handle POST Actions (Create Admin / Manual Activate / Suspend / Reactivate)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $targetId = (int)($_POST['user_id'] ?? 0);

    if ($action === 'create_admin') {
        $res = $adminService->createAdminAccount([
            'nim'              => $_POST['nim'] ?? '',
            'name'             => $_POST['name'] ?? '',
            'email'            => $_POST['email'] ?? '',
            'whatsapp'         => $_POST['whatsapp'] ?? '',
            'password'         => $_POST['password'] ?? '',
            'confirm_password' => $_POST['confirm_password'] ?? '',
        ]);
        if ($res['success']) {
            set_flash('success', 'Akun Administrator baru berhasil dibuat dan langsung aktif.');
        } else {
            set_flash('error', $res['error'] ?? 'Gagal menambahkan akun administrator.');
        }
    } elseif ($action === 'manual_activate' && $targetId > 0) {
        $res = $adminService->activateUserManually($targetId, (int)$user['id']);
        if ($res['success']) {
            set_flash('success', "Akun '{$res['user_name']}' berhasil diaktivasi & diverifikasi secara manual (Email & WhatsApp aktif).");
        } else {
            set_flash('error', $res['error'] ?? 'Gagal mengaktivasi pengguna.');
        }
    } elseif ($action === 'suspend' && $targetId > 0) {
        $res = $adminService->toggleUserActive($targetId, (int)$user['id'], false);
        if ($res['success']) {
            set_flash('warning', "Akun '{$res['user_name']}' telah dinonaktifkan (suspend) dan akses loginnya dihentikan.");
        } else {
            set_flash('error', $res['error'] ?? 'Gagal menonaktifkan pengguna.');
        }
    } elseif ($action === 'reactivate' && $targetId > 0) {
        $res = $adminService->toggleUserActive($targetId, (int)$user['id'], true);
        if ($res['success']) {
            set_flash('success', "Akun '{$res['user_name']}' berhasil diaktifkan kembali.");
        } else {
            set_flash('error', $res['error'] ?? 'Gagal mengaktifkan kembali pengguna.');
        }
    }

    redirect(BASE_URL . '/admin/pengguna.php');
}

$searchQuery = trim($_GET['q'] ?? '');
$roleFilter = in_array($_GET['role'] ?? '', ['mahasiswa', 'admin'], true) ? $_GET['role'] : '';
$statusFilter = in_array($_GET['status'] ?? '', ['aktif', 'suspended', 'belum_verifikasi'], true) ? $_GET['status'] : '';
$jurusanFilter = trim($_GET['jurusan'] ?? '');
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;

$filters = [
    'q'       => $searchQuery,
    'role'    => $roleFilter,
    'status'  => $statusFilter,
    'jurusan' => $jurusanFilter,
];

$stats = $adminService->getUserStatsSummary();
$result = $adminService->getUsersPaginated($filters, $currentPage, $perPage);
$usersList = $result['users'];

$pagination = [
    'current_page' => $result['current_page'],
    'total_pages'  => $result['total_pages'],
    'total_items'  => $result['total_items'],
    'per_page'     => $result['per_page'],
    'base_url'     => BASE_URL . '/admin/pengguna.php',
    'query_params' => array_filter($filters),
    'item_label'   => 'pengguna',
];

$pageTitle = 'Manajemen Pengguna - PREVO';
include __DIR__ . '/../views/partials/header.php';
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <a href="<?= BASE_URL ?>/admin/dashboard.php" class="text-xs text-blue-900 font-semibold hover:underline">&larr; Kembali ke Dashboard</a>
            </div>
            <h1 class="text-2xl font-black text-slate-900 tracking-tight">Manajemen Pengguna Platform</h1>
            <p class="text-sm text-slate-500 mt-1">Pantau akun mahasiswa Polinema, lakukan aktivasi manual, kelola suspend, serta tambahkan akun administrator.</p>
        </div>
        <div>
            <button type="button" onclick="document.getElementById('modal-add-admin').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-blue-950 text-white text-xs font-bold hover:bg-blue-900 transition-colors shadow-xs">
                <span>+</span> Tambah Akun Admin
            </button>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
            <div class="text-xs font-semibold text-slate-500">Mahasiswa Aktif</div>
            <div class="text-2xl font-black text-emerald-700 mt-1"><?= number_format($stats['active_students']) ?></div>
            <div class="text-[11px] text-slate-400 mt-0.5">Total terdaftar: <?= number_format($stats['total_users']) ?> akun</div>
        </div>
        <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
            <div class="text-xs font-semibold text-slate-500">Belum Verifikasi</div>
            <div class="text-2xl font-black <?= $stats['unverified_students'] > 0 ? 'text-amber-600' : 'text-slate-900' ?> mt-1">
                <?= number_format($stats['unverified_students']) ?>
            </div>
            <div class="text-[11px] text-slate-400 mt-0.5">Email / WA belum terverifikasi</div>
        </div>
        <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
            <div class="text-xs font-semibold text-slate-500">Akun Disuspend</div>
            <div class="text-2xl font-black <?= $stats['suspended_users'] > 0 ? 'text-rose-600' : 'text-slate-900' ?> mt-1">
                <?= number_format($stats['suspended_users']) ?>
            </div>
            <div class="text-[11px] text-slate-400 mt-0.5">Akses dinonaktifkan admin</div>
        </div>
        <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
            <div class="text-xs font-semibold text-slate-500">Administrator</div>
            <div class="text-2xl font-black text-blue-950 mt-1"><?= number_format($stats['total_admins']) ?></div>
            <div class="text-[11px] text-slate-400 mt-0.5">Moderator platform PREVO</div>
        </div>
    </div>

    <!-- Filter & Search Bar -->
    <form action="<?= BASE_URL ?>/admin/pengguna.php" method="GET"
          class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
        <div class="lg:col-span-4">
            <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Cari Pengguna</label>
            <input type="text" name="q" value="<?= e($searchQuery) ?>" placeholder="Nama, NIM, email, atau nomor WA..."
                   class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-900">
        </div>
        <div class="lg:col-span-2">
            <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Role</label>
            <select name="role" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-blue-900">
                <option value="">Semua Role</option>
                <option value="mahasiswa" <?= $roleFilter === 'mahasiswa' ? 'selected' : '' ?>>Mahasiswa</option>
                <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Administrator</option>
            </select>
        </div>
        <div class="lg:col-span-2">
            <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Status</label>
            <select name="status" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-blue-900">
                <option value="">Semua Status</option>
                <option value="aktif" <?= $statusFilter === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                <option value="belum_verifikasi" <?= $statusFilter === 'belum_verifikasi' ? 'selected' : '' ?>>Belum Verifikasi</option>
                <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Disuspend</option>
            </select>
        </div>
        <div class="lg:col-span-2">
            <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Jurusan</label>
            <select name="jurusan" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-blue-900">
                <option value="">Semua Jurusan</option>
                <?php foreach (array_keys(JURUSAN_POLINEMA) as $jur): ?>
                    <option value="<?= e($jur) ?>" <?= $jurusanFilter === $jur ? 'selected' : '' ?>><?= e($jur) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="lg:col-span-2 flex items-center gap-2">
            <button type="submit" class="flex-1 py-2 px-3 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800 transition-colors">
                Terapkan
            </button>
            <?php if (!empty(array_filter($filters))): ?>
                <a href="<?= BASE_URL ?>/admin/pengguna.php" class="py-2 px-3 rounded-xl border border-slate-200 text-slate-600 text-xs font-semibold hover:bg-slate-50">
                    Reset
                </a>
            <?php endif; ?>
        </div>
    </form>

    <!-- Users Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <?php if (empty($usersList)): ?>
            <div class="p-12 text-center">
                <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                    <?= render_ui_icon('users', 'w-6 h-6') ?>
                </div>
                <h3 class="text-base font-bold text-slate-800">Pengguna Tidak Ditemukan</h3>
                <p class="text-xs text-slate-500 mt-1">Coba ubah filter atau kata kunci pencarian.</p>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider font-semibold border-b border-slate-200">
                        <tr>
                            <th class="px-5 py-3.5">Pengguna & Identitas</th>
                            <th class="px-4 py-3.5">Role & Prodi</th>
                            <th class="px-4 py-3.5">Status & Verifikasi</th>
                            <th class="px-4 py-3.5">Aktivitas</th>
                            <th class="px-5 py-3.5 text-right">Aksi Admin</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        <?php foreach ($usersList as $u): 
                            $isSelf = ((int)$u['id'] === (int)$user['id']);
                            $isEmailVerified = !empty($u['email_verified_at']);
                            $isWaVerified = !empty($u['whatsapp_verified_at']);
                            $isSuspended = (!$u['is_active'] && $isEmailVerified);
                            $needsManualActivation = (!$u['is_active'] && !$isEmailVerified) || (!$isEmailVerified || !$isWaVerified);
                        ?>
                            <tr class="hover:bg-slate-50/80 transition-colors">
                                <!-- Identitas -->
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full shrink-0 flex items-center justify-center font-bold text-xs <?= $u['role'] === 'admin' ? 'bg-blue-950 text-amber-300' : 'bg-emerald-700 text-white' ?>">
                                            <?= strtoupper(substr($u['name'], 0, 1)) ?>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 flex items-center gap-1.5">
                                                <span class="truncate max-w-[180px]"><?= e($u['name']) ?></span>
                                                <?php if ($isSelf): ?>
                                                    <span class="px-1.5 py-0.5 rounded text-[10px] bg-blue-100 text-blue-800 font-bold">Anda</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-[11px] text-slate-500 font-mono"><?= e($u['nim']) ?> · <?= e($u['email']) ?></div>
                                            <div class="text-[11px] text-slate-400">WA: +<?= e($u['whatsapp'] ?: '-') ?></div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Role & Prodi -->
                                <td class="px-4 py-4">
                                    <?php if ($u['role'] === 'admin'): ?>
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-950 text-amber-300">
                                            <?= render_ui_icon('shield-check', 'w-3.5 h-3.5 shrink-0') ?> Administrator
                                        </span>
                                        <div class="text-[11px] text-slate-400 mt-1">Pengelola Platform</div>
                                    <?php else: ?>
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700">
                                            <?= render_ui_icon('academic-cap', 'w-3.5 h-3.5 text-slate-500 shrink-0') ?> Mahasiswa
                                        </span>
                                        <div class="text-[11px] text-slate-600 font-medium mt-1"><?= e($u['jurusan'] ?: '-') ?></div>
                                        <div class="text-[10px] text-slate-400 truncate max-w-[180px]"><?= e($u['prodi'] ?: '-') ?></div>
                                    <?php endif; ?>
                                </td>

                                <!-- Status & Verifikasi -->
                                <td class="px-4 py-4">
                                    <div class="mb-1.5">
                                        <?php if ($u['is_active']): ?>
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Aktif
                                            </span>
                                        <?php elseif ($isSuspended): ?>
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800">
                                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Disuspend
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> Belum Aktif
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex flex-wrap gap-1 text-[10px]">
                                        <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded border <?= $isEmailVerified ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-amber-50 border-amber-200 text-amber-700' ?>">
                                            Email <?= render_ui_icon($isEmailVerified ? 'check' : 'x-mark', 'w-3 h-3 shrink-0') ?>
                                        </span>
                                        <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded border <?= $isWaVerified ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-amber-50 border-amber-200 text-amber-700' ?>">
                                            WA <?= render_ui_icon($isWaVerified ? 'check' : 'x-mark', 'w-3 h-3 shrink-0') ?>
                                        </span>
                                    </div>
                                </td>

                                <!-- Aktivitas -->
                                <td class="px-4 py-4">
                                    <div class="space-y-0.5 text-[11px]">
                                        <div><span class="text-slate-400">Listing:</span> <strong class="text-slate-800"><?= (int)$u['total_items'] ?></strong> · <span class="text-slate-400">COD:</span> <strong class="text-slate-800"><?= (int)$u['completed_tx'] ?></strong></div>
                                        <div>
                                            <?php if ((int)$u['total_reviews'] > 0): ?>
                                                <span class="text-amber-600 font-bold inline-flex items-center gap-0.5">
                                                    <?= render_ui_icon('star-solid', 'w-3.5 h-3.5 text-amber-500 shrink-0') ?>
                                                    <span><?= number_format((float)$u['avg_rating'], 1) ?></span>
                                                </span>
                                                <span class="text-slate-400">(<?= (int)$u['total_reviews'] ?> ulasan)</span>
                                            <?php else: ?>
                                                <span class="text-slate-400">Belum ada ulasan</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ((int)$u['total_reports'] > 0): ?>
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 font-semibold text-[10px]">
                                                <?= render_ui_icon('exclamation-triangle', 'w-3 h-3 shrink-0') ?> <?= (int)$u['total_reports'] ?> laporan diterima
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <!-- Aksi -->
                                <td class="px-5 py-4 text-right">
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        <a href="<?= BASE_URL ?>/auth/profil.php?id=<?= (int)$u['id'] ?>" target="_blank"
                                           class="px-2.5 py-1 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 font-semibold transition-colors">
                                            Profil & Transaksi
                                        </a>

                                        <?php if ($needsManualActivation && !$isSuspended): ?>
                                            <form action="<?= BASE_URL ?>/admin/pengguna.php" method="POST" onsubmit="return confirm('Aktivasi & verifikasi manual akun <?= e(addslashes($u['name'])) ?> (Email + WA)?')">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="manual_activate">
                                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 text-white hover:bg-emerald-500 font-semibold transition-colors">
                                                    <?= render_ui_icon('check', 'w-3.5 h-3.5 shrink-0') ?> Aktivasi Manual
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if (!$isSelf): ?>
                                            <?php if ($u['is_active']): ?>
                                                <form action="<?= BASE_URL ?>/admin/pengguna.php" method="POST" onsubmit="return confirm('Nonaktifkan (suspend) akun <?= e(addslashes($u['name'])) ?>? Pengguna tidak akan bisa login hingga diaktifkan kembali.')">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="suspend">
                                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                    <button type="submit" class="px-2.5 py-1 rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50 font-semibold transition-colors">
                                                        Suspend
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <form action="<?= BASE_URL ?>/admin/pengguna.php" method="POST" onsubmit="return confirm('Aktifkan kembali akun <?= e(addslashes($u['name'])) ?>?')">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="reactivate">
                                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-blue-950 text-white hover:bg-blue-900 font-semibold transition-colors">
                                                        Aktifkan
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../views/partials/pagination.php'; ?>
</div>

<!-- Modal Tambah Akun Admin Baru -->
<div id="modal-add-admin" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-150 my-8">
        <div class="px-6 py-4 bg-blue-950 text-white flex items-center justify-between">
            <h4 class="font-bold text-sm flex items-center gap-2">
                <?= render_ui_icon('shield-check', 'w-4 h-4 text-amber-300 shrink-0') ?> Tambah Akun Administrator Baru
            </h4>
            <button type="button" onclick="document.getElementById('modal-add-admin').classList.add('hidden')" class="text-slate-300 hover:text-white text-xl leading-none">&times;</button>
        </div>

        <form action="<?= BASE_URL ?>/admin/pengguna.php" method="POST" class="p-6 space-y-3.5 text-xs">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_admin">

            <div class="p-3 bg-blue-50 border border-blue-200 rounded-xl text-[11px] text-blue-900 leading-relaxed">
                Akun admin baru langsung berstatus <strong>Aktif & Terverifikasi</strong> dan memiliki akses penuh ke panel moderasi, laporan, dan manajemen platform PREVO.
            </div>

            <div>
                <label class="block font-semibold text-slate-700 mb-1">ID / NIP Admin <span class="text-red-500">*</span></label>
                <input type="text" name="nim" required placeholder="Contoh: ADMIN002"
                       class="w-full px-3 py-2 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-900 uppercase">
            </div>

            <div>
                <label class="block font-semibold text-slate-700 mb-1">Nama Lengkap <span class="text-red-500">*</span></label>
                <input type="text" name="name" required placeholder="Nama Moderator / Staf Admin"
                       class="w-full px-3 py-2 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-900">
            </div>

            <div>
                <label class="block font-semibold text-slate-700 mb-1">Email Resmi <span class="text-red-500">*</span></label>
                <input type="email" name="email" required placeholder="admin2@prevo.polinema.ac.id"
                       class="w-full px-3 py-2 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-900">
            </div>

            <div>
                <label class="block font-semibold text-slate-700 mb-1">Nomor WhatsApp Aktif <span class="text-red-500">*</span></label>
                <input type="text" name="whatsapp" required placeholder="081234567890"
                       class="w-full px-3 py-2 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-900 font-mono">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Kata Sandi <span class="text-red-500">*</span></label>
                    <input type="password" name="password" required minlength="8" placeholder="Minimal 8 karakter"
                           class="w-full px-3 py-2 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-900">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Konfirmasi Sandi <span class="text-red-500">*</span></label>
                    <input type="password" name="confirm_password" required minlength="8" placeholder="Ulangi kata sandi"
                           class="w-full px-3 py-2 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-900">
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-add-admin').classList.add('hidden')"
                        class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-50">
                    Batal
                </button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-950 text-white text-xs font-bold hover:bg-blue-900">
                    Buat Akun Admin
                </button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../views/partials/footer.php'; ?>
