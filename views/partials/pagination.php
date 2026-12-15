<?php
// ============================================================
//  PREVO - Komponen Reusable Pagination
//  Membutuhkan array $pagination:
//    - current_page (int)
//    - total_pages  (int)
//    - total_items  (int)
//    - per_page     (int)
//    - base_url     (string)
//    - query_params (array, opsional)
//    - item_label   (string, opsional, default: 'data')
// ============================================================

if (empty($pagination) || ($pagination['total_items'] ?? 0) <= 0) {
    return;
}

$pCurrent    = max(1, (int)($pagination['current_page'] ?? 1));
$pTotalPages = max(1, (int)($pagination['total_pages'] ?? 1));
$pTotalItems = (int)($pagination['total_items'] ?? 0);
$pPerPage    = max(1, (int)($pagination['per_page'] ?? 12));
$pBaseUrl    = (string)($pagination['base_url'] ?? '');
$pParams     = array_filter($pagination['query_params'] ?? [], fn($v) => $v !== null && $v !== '');
$pLabel      = (string)($pagination['item_label'] ?? 'data');

$pStart = (($pCurrent - 1) * $pPerPage) + 1;
$pEnd   = min($pTotalItems, $pCurrent * $pPerPage);

$buildPageUrl = static function (int $page) use ($pBaseUrl, $pParams): string {
    $params = $pParams;
    if ($page > 1) {
        $params['page'] = $page;
    } else {
        unset($params['page']);
    }
    $qs = http_build_query($params);
    return $pBaseUrl . ($qs !== '' ? '?' . $qs : '');
};

// Bangun daftar nomor halaman dengan elipsis jika halaman banyak
$pageWindow = [];
if ($pTotalPages <= 7) {
    for ($i = 1; $i <= $pTotalPages; $i++) {
        $pageWindow[] = $i;
    }
} else {
    $pageWindow[] = 1;
    if ($pCurrent > 3) {
        $pageWindow[] = '...';
    }
    $rangeStart = max(2, $pCurrent - 1);
    $rangeEnd   = min($pTotalPages - 1, $pCurrent + 1);
    for ($i = $rangeStart; $i <= $rangeEnd; $i++) {
        $pageWindow[] = $i;
    }
    if ($pCurrent < $pTotalPages - 2) {
        $pageWindow[] = '...';
    }
    $pageWindow[] = $pTotalPages;
}
?>

<div class="mt-8 pt-5 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-4">
    <p class="text-xs text-slate-600 tabular-nums">
        Menampilkan <strong class="text-slate-900"><?= number_format($pStart) ?>–<?= number_format($pEnd) ?></strong>
        dari <strong class="text-slate-900"><?= number_format($pTotalItems) ?></strong> <?= e($pLabel) ?>
        <?php if ($pTotalPages > 1): ?>
            <span class="text-slate-500">· Halaman <?= $pCurrent ?> / <?= $pTotalPages ?></span>
        <?php endif; ?>
    </p>

    <?php if ($pTotalPages > 1): ?>
        <nav class="inline-flex items-center gap-1" aria-label="Navigasi halaman">
            <?php if ($pCurrent > 1): ?>
                <a href="<?= e($buildPageUrl($pCurrent - 1)) ?>"
                   class="inline-flex items-center justify-center gap-1 min-h-10 px-3 py-2 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 hover:border-slate-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 transition-colors">
                    &larr; <span class="hidden sm:inline">Sebelumnya</span>
                </a>
            <?php else: ?>
                <span aria-disabled="true" class="inline-flex items-center justify-center gap-1 min-h-10 px-3 py-2 rounded-lg border border-slate-100 bg-slate-50 text-xs font-semibold text-slate-400 cursor-not-allowed">
                    &larr; <span class="hidden sm:inline">Sebelumnya</span>
                </span>
            <?php endif; ?>

            <div class="inline-flex items-center gap-1">
                <?php foreach ($pageWindow as $entry): ?>
                    <?php if ($entry === '...'): ?>
                        <span class="px-2 py-2 text-xs text-slate-500 select-none">&hellip;</span>
                    <?php elseif ((int)$entry === $pCurrent): ?>
                        <span aria-current="page"
                              class="min-w-10 min-h-10 inline-flex items-center justify-center px-2.5 rounded-lg bg-slate-900 text-white text-xs font-bold tabular-nums shadow-xs">
                            <?= (int)$entry ?>
                        </span>
                    <?php else: ?>
                        <a href="<?= e($buildPageUrl((int)$entry)) ?>"
                           class="min-w-10 min-h-10 inline-flex items-center justify-center px-2.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 hover:border-slate-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 tabular-nums transition-colors">
                            <?= (int)$entry ?>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <?php if ($pCurrent < $pTotalPages): ?>
                <a href="<?= e($buildPageUrl($pCurrent + 1)) ?>"
                   class="inline-flex items-center justify-center gap-1 min-h-10 px-3 py-2 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 hover:border-slate-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 transition-colors">
                    <span class="hidden sm:inline">Berikutnya</span> &rarr;
                </a>
            <?php else: ?>
                <span aria-disabled="true" class="inline-flex items-center justify-center gap-1 min-h-10 px-3 py-2 rounded-lg border border-slate-100 bg-slate-50 text-xs font-semibold text-slate-400 cursor-not-allowed">
                    <span class="hidden sm:inline">Berikutnya</span> &rarr;
                </span>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
