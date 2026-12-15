<div id="bookingModal" role="dialog" aria-modal="true" aria-labelledby="bookingModalTitle" onclick="if(event.target===this) closeBookingModal()" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-100 transform transition-all">
        
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2">
                <?= render_ui_icon('lock-closed', 'w-5 h-5 text-emerald-600 shrink-0') ?>
                <h3 id="bookingModalTitle" class="font-bold text-slate-950 text-base">Konfirmasi Booking 1-Klik</h3>
            </div>
            <button type="button" onclick="closeBookingModal()" aria-label="Tutup modal booking" class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 text-xl leading-none">&times;</button>
        </div>

        <div class="py-4">
            <p class="text-sm text-slate-600 leading-relaxed">
                Anda akan mengunci barang <strong id="modalItemTitle" class="text-slate-900">-</strong> seharga <strong id="modalItemPrice" class="text-emerald-700 tabular-nums">-</strong>.
            </p>

            <div class="mt-4 pt-3.5 border-t border-slate-100 text-xs text-slate-600 leading-relaxed">
                <div class="font-bold text-emerald-800 mb-1 flex items-center gap-1.5">
                    <?= render_ui_icon('clock', 'w-4 h-4 text-emerald-700 shrink-0') ?> Masa Booking Aktif 24 Jam
                </div>
                Barang akan diamankan di database dari pembeli lain. Setelah booking dikonfirmasi, <strong>kontak WhatsApp penjual akan langsung dibuka</strong> agar Anda dapat janjian titik temu COD di kampus.
            </div>
        </div>

        <form id="modalBookingForm" action="<?= BASE_URL ?>/transaksi/proses_booking.php" method="POST" class="mt-2 flex gap-2">
            <?= csrf_field() ?>
            <input type="hidden" name="item_id" id="modalItemId" value="">

            <button type="button" onclick="closeBookingModal()" 
                    class="flex-1 py-2.5 px-4 rounded-xl border border-slate-200 text-slate-700 font-semibold text-sm hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 transition-colors">
                Batal
            </button>
            <button type="submit" 
                    class="flex-1 py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 transition-all">
                Kunci & Buka WA
            </button>
        </form>

    </div>
</div>

<script>
function openBookingModal(itemId, title, priceFormatted) {
    document.getElementById('modalItemId').value = itemId;
    document.getElementById('modalItemTitle').textContent = title;
    document.getElementById('modalItemPrice').textContent = priceFormatted;
    document.getElementById('bookingModal').classList.remove('hidden');
}

function closeBookingModal() {
    document.getElementById('bookingModal').classList.add('hidden');
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeBookingModal();
});
</script>
