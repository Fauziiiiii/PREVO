<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../services/NotificationService.php';

$user = auth_guard();
$notifService = new NotificationService();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $notifService->markAllRead((int)$user['id']);
    set_flash('success', 'Semua notifikasi ditandai sudah dibaca.');
    redirect(BASE_URL . '/notifikasi/index.php');
}

$data = $notifService->paginate((int)$user['id'], (int)($_GET['page'] ?? 1));
$pageTitle = 'Notifikasi';
require_once __DIR__ . '/../views/partials/header.php';

$icons = [
    'booking_baru' => '🔒', 'jadwal_cod' => '📅', 'serah_terima' => '🤝', 'transaksi_selesai' => '✅',
    'transaksi_batal' => '❌', 'barang_disetujui' => '👍', 'barang_ditolak' => '⚠️', 'moderasi_baru' => '🛡️',
];
?>

<div class="max-w-2xl mx-auto px-4 py-8">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-xl font-extrabold text-slate-900">Notifikasi</h1>
        <?php if ($data['total'] > 0): ?>
            <form method="POST">
                <?= csrf_field() ?>
                <button type="submit" class="text-xs font-semibold text-emerald-700 hover:underline">Tandai semua dibaca</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (!$data['items']): ?>
        <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-sm text-slate-500">
            Belum ada notifikasi.
        </div>
    <?php else: ?>
        <ul class="space-y-2">
            <?php foreach ($data['items'] as $n): ?>
                <li>
                    <a href="<?= BASE_URL ?>/notifikasi/buka.php?id=<?= (int)$n['id'] ?>"
                       class="flex gap-3 p-3.5 rounded-xl border transition-colors <?= $n['is_read'] ? 'bg-white border-slate-200 hover:bg-slate-50' : 'bg-emerald-50/60 border-emerald-200 hover:bg-emerald-50' ?>">
                        <span class="text-lg leading-none mt-0.5"><?= $icons[$n['type']] ?? '🔔' ?></span>
                        <span class="flex-1 min-w-0">
                            <span class="block text-sm <?= $n['is_read'] ? 'font-semibold text-slate-800' : 'font-bold text-slate-900' ?>"><?= e($n['title']) ?></span>
                            <span class="block text-xs text-slate-600 mt-0.5"><?= e($n['body']) ?></span>
                            <span class="block text-[11px] text-slate-400 mt-1"><?= format_tanggal($n['created_at'], true) ?></span>
                        </span>
                        <?php if (!$n['is_read']): ?><span class="w-2 h-2 rounded-full bg-emerald-500 mt-2 shrink-0"></span><?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($data['pages'] > 1): ?>
            <div class="flex justify-between mt-4 text-xs font-semibold">
                <?php if ($data['page'] > 1): ?>
                    <a href="?page=<?= $data['page'] - 1 ?>" class="text-slate-700 hover:underline">← Lebih baru</a>
                <?php else: ?><span></span><?php endif; ?>
                <?php if ($data['page'] < $data['pages']): ?>
                    <a href="?page=<?= $data['page'] + 1 ?>" class="text-slate-700 hover:underline">Lebih lama →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../views/partials/footer.php'; ?>