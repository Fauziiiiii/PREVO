<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../services/ItemService.php';

auth_guard('mahasiswa');
$user = current_user();

$itemId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$itemService = new ItemService();
$item = $itemService->getItemDetail($itemId);

if (!$item || (int)$item['seller_id'] !== (int)$user['id']) {
    set_flash('error', 'Barang tidak ditemukan atau Anda tidak memiliki hak akses.');
    redirect('/barang/kelola.php');
}

$pageTitle = 'Edit Barang · ' . $item['title'];
$categories = $itemService->getCategories();
$codLocations = $itemService->getActiveLocations();
$errors = [];

$parsedLoc = parse_lokasi_cod($item['location_info'] ?? '');

$formData = [
    'title'         => $item['title'],
    'category_id'   => $item['category_id'],
    'condition'     => $item['condition'],
    'price'         => (int)$item['price'],
    'cod_location'  => $parsedLoc['location'],
    'cod_note'      => $parsedLoc['note'],
    'location_info' => $item['location_info'],
    'description'   => $item['description']
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $codLoc = sanitize_input($_POST['cod_location'] ?? '');
    $codNote = sanitize_input($_POST['cod_note'] ?? '');
    $formattedLoc = format_lokasi_cod($codLoc, $codNote);

    $formData = [
        'title'         => sanitize_input($_POST['title'] ?? ''),
        'category_id'   => sanitize_input($_POST['category_id'] ?? ''),
        'condition'     => sanitize_input($_POST['condition'] ?? ''),
        'price'         => sanitize_input($_POST['price'] ?? ''),
        'cod_location'  => $codLoc,
        'cod_note'      => $codNote,
        'location_info' => $formattedLoc,
        'description'   => sanitize_input($_POST['description'] ?? '')
    ];

    if (empty($codLoc)) {
        $errors[] = 'Silakan pilih titik lokasi COD di area kampus Polinema.';
    } else {
        $photoFiles = null;
        if (!empty($_FILES['photo']) && !empty($_FILES['photo']['name'])) {
            $photoFiles = $_FILES['photo'];
            // Backward-compat: kalau single upload (name bukan array), bungkus jadi array
            if (!is_array($_FILES['photo']['name'])) {
                $photoFiles = [
                    'name'     => [$_FILES['photo']['name']],
                    'type'     => [$_FILES['photo']['type']],
                    'tmp_name' => [$_FILES['photo']['tmp_name']],
                    'error'    => [$_FILES['photo']['error']],
                    'size'     => [$_FILES['photo']['size']],
                ];
            }
        }
        $res = $itemService->updateItem($itemId, $user['id'], $formData, $photoFiles);

        if ($res['success']) {
            if ($res['new_status'] === 'menunggu_persetujuan') {
                set_flash('success', 'Perubahan disimpan! Barang telah diajukan ulang ke antrean review Admin.');
            } else {
                set_flash('success', 'Informasi barang berhasil diperbarui!');
            }
            redirect('/barang/kelola.php');
        } else {
            $errors[] = $res['error'];
        }
    }
}

$hasPhoto = !empty($item['image_url']) && file_exists(ROOT_PATH . '/' . $item['image_url']);
$photoSrc = $hasPhoto ? BASE_URL . '/' . e($item['image_url']) : null;

require_once __DIR__ . '/../views/partials/header.php';
?>

<div class="max-w-2xl mx-auto px-4 py-8">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">

        <div class="mb-6 pb-4 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Edit Informasi Barang</h1>
                <p class="text-xs text-slate-500 mt-0.5">Perbarui deskripsi, harga penawaran, atau foto produk.</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center shrink-0">
                <?= render_ui_icon('pencil', 'w-5 h-5') ?>
            </div>
        </div>

        <?php if ($item['status'] === 'ditolak'): ?>
            <div class="mb-6 p-4 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900 leading-relaxed">
                <strong class="font-bold block mb-1">Catatan Penolakan Admin:</strong>
                <p class="mb-2 italic">"<?= e($item['rejection_reason'] ?: 'Mohon perbaiki informasi barang.') ?>"</p>
                <span class="text-[11px] text-amber-800 font-semibold flex items-start gap-1.5">
                    <?= render_ui_icon('light-bulb', 'w-4 h-4 text-amber-600 shrink-0 mt-0.5') ?>
                    <span>Menyimpan perubahan formulir ini otomatis mereset status menjadi <strong>Menunggu Persetujuan</strong> untuk ditinjau ulang oleh Admin.</span>
                </span>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="mb-5 p-3.5 bg-rose-50 border border-rose-200 rounded-xl text-xs font-semibold text-rose-800">
                <?php foreach ($errors as $err): ?>
                    <p class="flex items-start gap-1.5"><?= render_ui_icon('exclamation-triangle', 'w-4 h-4 text-rose-600 shrink-0 mt-0.5') ?><span><?= e($err) ?></span></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form id="formEditBarang" action="<?= BASE_URL ?>/barang/edit.php?id=<?= (int)$itemId ?>" method="POST" enctype="multipart/form-data" class="space-y-4">
            <?= csrf_field() ?>

            <!-- Judul Barang -->
            <div>
                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Judul / Nama Barang</label>
                <input type="text" name="title" required value="<?= e($formData['title']) ?>"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:border-emerald-600">
            </div>

            <!-- Kategori & Kondisi -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Kategori Barang</label>
                    <select name="category_id" required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white focus:outline-none focus:border-emerald-600">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" <?= (string)$formData['category_id'] === (string)$cat['id'] ? 'selected' : '' ?>>
                                <?= e($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Kondisi Fisik</label>
                    <select name="condition" required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white focus:outline-none focus:border-emerald-600">
                        <option value="baru" <?= $formData['condition'] === 'baru' ? 'selected' : '' ?>>Baru</option>
                        <option value="bekas_baik" <?= $formData['condition'] === 'bekas_baik' ? 'selected' : '' ?>>Bekas Baik</option>
                        <option value="bekas_rusak" <?= $formData['condition'] === 'bekas_rusak' ? 'selected' : '' ?>>Bekas / Minus</option>
                    </select>
                </div>
            </div>

            <!-- Harga & Titik Temu COD Kampus Polinema -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Harga Penawaran Awal (Rp)</label>
                    <input type="number" name="price" required min="0" step="500" value="<?= e($formData['price']) ?>"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:border-emerald-600">
                </div>
                <div>
                    <label class="inline-flex items-center gap-1 text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                        <?= render_ui_icon('map-pin', 'w-3.5 h-3.5 text-emerald-600 shrink-0') ?>
                        <span>Titik COD (Area Kampus)</span>
                    </label>
                    <select name="cod_location" required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white focus:outline-none focus:border-emerald-600">
                        <option value="">Pilih Titik COD Kampus</option>
                        <?php
                        $matched = false;
                        foreach ($codLocations as $loc):
                            $isSelected = ($formData['cod_location'] === $loc['name']);
                            if ($isSelected) $matched = true;
                        ?>
                            <option value="<?= e($loc['name']) ?>" <?= $isSelected ? 'selected' : '' ?>>
                                <?= e($loc['name']) ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if (!empty($formData['cod_location']) && !$matched): ?>
                            <option value="<?= e($formData['cod_location']) ?>" selected>
                                <?= e($formData['cod_location']) ?> (Sebelumnya)
                            </option>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <!-- Patokan Spesifik Lokasi COD (Opsional) -->
            <div>
                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Catatan Patokan COD <span class="text-slate-400 font-normal lowercase">(opsional)</span></label>
                <input type="text" name="cod_note" value="<?= e($formData['cod_note']) ?>" placeholder="Contoh: Depan pintu masuk utama / Meja gazebo dekat taman"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:border-emerald-600">
                <p class="text-[11px] text-slate-400 mt-1">Titik temu dibatasi di lingkungan kampus Polinema demi kenyamanan dan keamanan transaksi.</p>
            </div>

            <!-- Foto Produk -->
            <div>
                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Foto Produk (Biarkan kosong jika tidak diganti)</label>

                <?php if (!empty($item['images'])): ?>
                    <div class="mb-3 flex flex-wrap gap-3">
                        <?php foreach ($item['images'] as $idx => $imgPath): ?>
                            <div class="relative w-20 h-16 rounded-lg overflow-hidden border border-slate-200">
                                <img src="<?= e(item_image_url($imgPath)) ?>" alt="Foto <?= $idx + 1 ?>" class="w-full h-full object-cover">
                                <?php if ($idx === 0): ?>
                                    <span class="absolute bottom-0 inset-x-0 bg-black/60 text-white text-[9px] text-center">Cover</span>
                                <?php endif; ?>
                                <button type="submit" name="path" value="<?= e($imgPath) ?>" formnovalidate
                                        formaction="<?= BASE_URL ?>/barang/hapus_foto.php?id=<?= (int)$itemId ?>"
                                        onclick="return confirm('Hapus foto ini?')"
                                        class="absolute top-0.5 right-0.5 w-5 h-5 rounded-full bg-rose-600 text-white text-xs leading-5">×</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <input type="file" name="photo[]" id="photoInputEdit" multiple accept="image/jpeg,image/png,image/webp" onchange="previewImageEdit(event)"
                    class="w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200">
                <p class="text-[11px] text-slate-400 mt-1">Foto tambahan akan ditambahkan (total maksimal 5). Foto lama tetap tersimpan.</p>

                <!-- Preview Foto Baru yang Dipilih -->
                <div id="imagePreviewContainerEdit" class="hidden mt-3 w-40 h-32 rounded-xl overflow-hidden border border-slate-200">
                    <img id="imagePreviewEdit" src="#" alt="Preview Foto Baru" class="w-full h-full object-cover">
                </div>
            </div>

            <!-- Deskripsi Lengkap -->
            <div>
                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Deskripsi & Kelengkapan Barang</label>
                <textarea name="description" rows="4" required
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:border-emerald-600"><?= e($formData['description']) ?></textarea>
            </div>

            <div class="pt-3 flex gap-3">
                <a href="<?= BASE_URL ?>/barang/kelola.php"
                    class="flex-1 py-3 border border-slate-300 text-slate-700 font-bold text-center text-sm rounded-xl hover:bg-slate-50 transition-colors">
                    Batal
                </a>
                <button type="button" onclick="openConfirmEditModal()"
                    class="flex-2 py-3 bg-slate-900 hover:bg-slate-800 text-white font-bold text-sm rounded-xl shadow-md transition-all">
                    Simpan Perubahan
                </button>
            </div>
        </form>

    </div>
</div>

<!-- Modal Konfirmasi Edit Barang -->
<div id="confirmEditModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-150">
        <!-- Header Modal -->
        <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
            <div class="flex items-center gap-2">
                <?= render_ui_icon('pencil', 'w-5 h-5 text-emerald-400 shrink-0') ?>
                <h3 class="font-bold text-sm">Konfirmasi Perubahan Iklan Barang</h3>
            </div>
            <button type="button" onclick="closeConfirmEditModal()" class="text-slate-400 hover:text-white text-xl leading-none">&times;</button>
        </div>

        <!-- Isi Modal / Ringkasan Data -->
        <div class="p-6 space-y-4">
            <p class="text-xs text-slate-500 leading-relaxed">
                Pastikan seluruh pembaruan data barang sudah tepat sebelum disimpan.
            </p>

            <!-- Kartu Ringkasan -->
            <div class="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-3">
                <div class="flex items-start gap-3.5">
                    <div id="modalEditPhotoThumb" class="w-16 h-16 rounded-xl bg-slate-200 border border-slate-300 overflow-hidden shrink-0 flex items-center justify-center text-slate-400">
                        <?= render_ui_icon('cube', 'w-7 h-7') ?>
                    </div>
                    <div class="flex-1 min-w-0">
                        <h4 id="modalEditTitle" class="font-bold text-slate-900 text-sm truncate"></h4>
                        <div id="modalEditPrice" class="font-extrabold text-emerald-700 text-base mt-0.5"></div>
                        <div class="flex flex-wrap items-center gap-1.5 mt-1.5 text-[11px]">
                            <span id="modalEditCategory" class="px-2 py-0.5 rounded-md bg-slate-200 text-slate-700 font-medium"></span>
                            <span id="modalEditCondition" class="px-2 py-0.5 rounded-md bg-blue-100 text-blue-800 font-medium"></span>
                        </div>
                    </div>
                </div>

                <div class="pt-2.5 border-t border-slate-200 text-xs space-y-1">
                    <div class="flex items-start gap-1.5 text-slate-600">
                        <span class="text-slate-400 shrink-0 inline-flex items-center gap-1">
                            <?= render_ui_icon('map-pin', 'w-3.5 h-3.5 text-emerald-600 shrink-0') ?> Titik COD:
                        </span>
                        <span id="modalEditLocation" class="font-semibold text-slate-800"></span>
                    </div>
                </div>
            </div>

            <!-- Notice Peninjauan Ulang Moderasi -->
            <div class="p-3.5 bg-amber-50 border border-amber-200 rounded-xl text-amber-950 text-xs leading-relaxed flex items-start gap-2.5">
                <?= render_ui_icon('exclamation-triangle', 'w-4 h-4 text-amber-600 shrink-0 mt-0.5') ?>
                <div>
                    <strong class="font-bold text-amber-950 block mb-0.5">Pemberitahuan Status Moderasi:</strong>
                    <p class="text-[11px] text-amber-900/90 leading-relaxed">
                        Menyimpan perubahan formulir ini akan memperbarui status barang menjadi <strong>Menunggu Persetujuan</strong> untuk ditinjau ulang oleh Admin sebelum ditampilkan kembali ke katalog umum.
                    </p>
                </div>
            </div>

            <!-- Tombol Aksi Modal -->
            <div class="flex items-center justify-end gap-3 pt-2">
                <button type="button" onclick="closeConfirmEditModal()"
                    class="flex-1 sm:flex-none px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 text-xs font-bold hover:bg-slate-50 transition-colors">
                    Periksa Kembali
                </button>
                <button type="button" id="btnSubmitEditItem" onclick="submitEditItemForm()"
                    class="flex-1 sm:flex-none px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-xs transition-all flex items-center justify-center gap-1.5">
                    <?= render_ui_icon('check', 'w-4 h-4 shrink-0') ?>
                    <span>Ya, Simpan Perubahan</span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    let newUploadedImageDataUrl = null;
    const existingPhotoSrc = <?= json_encode($photoSrc) ?>;

    function previewImage(event) {
        const input = event.target;
        const container = document.getElementById('imagePreviewContainer');
        if (input.files && input.files.length > 0) {
            container.innerHTML = '';
            let shown = 0;
            Array.from(input.files).slice(0, 5).forEach((file, idx) => {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const wrap = document.createElement('div');
                    wrap.className = 'relative w-20 h-20 rounded-lg overflow-hidden border border-slate-200';
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    img.className = 'w-full h-full object-cover';
                    const badge = document.createElement('span');
                    badge.className = 'absolute bottom-0 left-0 right-0 bg-slate-900/70 text-white text-[9px] text-center';
                    badge.textContent = idx === 0 ? 'Utama' : ('+' + idx);
                    wrap.appendChild(img);
                    wrap.appendChild(badge);
                    container.appendChild(wrap);
                };
                reader.readAsDataURL(file);
            });
            container.classList.remove('hidden');
            container.classList.add('flex', 'gap-2', 'overflow-x-auto');
            container.classList.remove('w-40', 'h-32');
        } else {
            container.classList.add('hidden');
        }
    }

    function openConfirmEditModal() {
        const form = document.getElementById('formEditBarang');
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        const title = form.elements['title'].value.trim();
        const catSelect = form.elements['category_id'];
        const category = catSelect.options[catSelect.selectedIndex]?.text.trim() || '-';

        const condSelect = form.elements['condition'];
        const condition = condSelect.options[condSelect.selectedIndex]?.text.trim() || '-';

        const priceVal = parseFloat(form.elements['price'].value) || 0;
        const formattedPrice = new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0
        }).format(priceVal);

        const codLocSelect = form.elements['cod_location'];
        const codLoc = codLocSelect.options[codLocSelect.selectedIndex]?.text.trim() || '-';
        const codNote = form.elements['cod_note'] ? form.elements['cod_note'].value.trim() : '';
        const fullLoc = codNote ? `${codLoc} — ${codNote}` : codLoc;

        document.getElementById('modalEditTitle').textContent = title;
        document.getElementById('modalEditPrice').textContent = formattedPrice;
        document.getElementById('modalEditCategory').textContent = category;
        document.getElementById('modalEditCondition').textContent = condition;
        document.getElementById('modalEditLocation').textContent = fullLoc;

        const thumbContainer = document.getElementById('modalEditPhotoThumb');
        if (newUploadedImageDataUrl) {
            thumbContainer.innerHTML = `<img src="${newUploadedImageDataUrl}" alt="Thumbnail" class="w-full h-full object-cover">`;
        } else if (existingPhotoSrc) {
            thumbContainer.innerHTML = `<img src="${existingPhotoSrc}" alt="Thumbnail" class="w-full h-full object-cover">`;
        } else {
            thumbContainer.innerHTML = <?= json_encode(render_ui_icon('cube', 'w-7 h-7 text-slate-400')) ?>;
        }

        document.getElementById('confirmEditModal').classList.remove('hidden');
    }

    function closeConfirmEditModal() {
        document.getElementById('confirmEditModal').classList.add('hidden');
    }

    function submitEditItemForm() {
        const btn = document.getElementById('btnSubmitEditItem');
        btn.disabled = true;
        btn.innerHTML = `<svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Menyimpan...`;
        document.getElementById('formEditBarang').submit();
    }

    document.getElementById('confirmEditModal')?.addEventListener('click', function(e) {
        if (e.target === this) {
            closeConfirmEditModal();
        }
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeConfirmEditModal();
        }
    });
</script>

<?php require_once __DIR__ . '/../views/partials/footer.php'; ?>