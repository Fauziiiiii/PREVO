<?php

/**
 * Tautan foto bukti serah terima pada kartu transaksi.
 * Variabel: $tx (memuat handover_photo_id dan receipt_photo_id)
 */
$hp = (int)($tx['handover_photo_id'] ?? 0);
$rp = (int)($tx['receipt_photo_id'] ?? 0);
if ($hp || $rp):
?>
    <div class="mt-2.5 flex flex-wrap gap-2">
        <?php if ($hp): ?>
            <a href="<?= BASE_URL ?>/transaksi/foto.php?id=<?= $hp ?>" target="_blank" rel="noopener"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-[11px] font-semibold text-slate-700 hover:bg-slate-50">
                <img src="<?= BASE_URL ?>/transaksi/foto.php?id=<?= $hp ?>" alt="" class="w-8 h-8 rounded object-cover"> Foto serah terima (penjual)
            </a>
        <?php endif; ?>
        <?php if ($rp): ?>
            <a href="<?= BASE_URL ?>/transaksi/foto.php?id=<?= $rp ?>" target="_blank" rel="noopener"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-[11px] font-semibold text-slate-700 hover:bg-slate-50">
                <img src="<?= BASE_URL ?>/transaksi/foto.php?id=<?= $rp ?>" alt="" class="w-8 h-8 rounded object-cover"> Foto penerimaan (pembeli)
            </a>
        <?php endif; ?>
    </div>
<?php endif; ?>