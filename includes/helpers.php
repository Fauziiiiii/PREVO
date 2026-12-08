<?php
// ============================================================
//  PREVO - Fungsi Pembantu (Helpers)
// ============================================================

require_once __DIR__ . '/../config/app.php';

/**
 * Format angka ke format mata uang Rupiah (contoh: Rp120.000)
 */
function format_rupiah($amount): string {
    $num = (float)$amount;
    return 'Rp' . number_format($num, 0, ',', '.');
}

/**
 * Format timestamp ISO/PostgreSQL ke format tanggal Indonesia
 */
function format_tanggal(?string $timestamp, bool $includeTime = false): string {
    if (empty($timestamp)) {
        return '-';
    }
    $time = strtotime($timestamp);
    if (!$time) {
        return '-';
    }

    $bulanIndo = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'
    ];

    $d = date('j', $time);
    $m = $bulanIndo[(int)date('n', $time)];
    $y = date('Y', $time);

    $dateStr = "$d $m $y";
    if ($includeTime) {
        $dateStr .= ' ' . date('H:i', $time) . ' WIB';
    }
    return $dateStr;
}

/**
 * Menghasilkan tautan langsung WhatsApp dengan format nomor Indonesia (628...)
 */
function wa_link(?string $phone, string $message = ''): string {
    if (empty($phone)) {
        return '#';
    }
    // Bersihkan karakter non-digit
    $clean = preg_replace('/[^0-9]/', '', $phone);
    // Konversi format lokal 08... menjadi 628...
    if (str_starts_with($clean, '0')) {
        $clean = '62' . substr($clean, 1);
    }
    $url = "https://wa.me/" . $clean;
    if (!empty($message)) {
        $url .= "?text=" . urlencode($message);
    }
    return $url;
}

/**
 * Redirect aman ke URL internal
 */
function redirect(string $path): void {
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        header("Location: " . $path);
    } else {
        header("Location: " . BASE_URL . '/' . ltrim($path, '/'));
    }
    exit;
}

/**
 * Helper URL Aset
 */
function asset_url(string $path): string {
    return BASE_URL . '/' . ltrim($path, '/');
}

/**
 * Penanganan unggahan foto barang (Validasi MIME & Ukuran maks 2MB)
 */
function upload_item_photo(array $file): array {
    if (empty($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Tidak ada file yang diunggah atau terjadi kesalahan upload.'];
    }

    // Maksimal 2MB
    if ($file['size'] > 2 * 1024 * 1024) {
        return ['success' => false, 'error' => 'Ukuran foto maksimal 2MB.'];
    }

    // Validasi tipe MIME
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowedMimes = [
        'image/jpeg' => '.jpg',
        'image/png'  => '.png',
        'image/webp' => '.webp',
    ];

    if (!array_key_exists($mime, $allowedMimes)) {
        return ['success' => false, 'error' => 'Format file harus berupa gambar (JPG, PNG, atau WEBP).'];
    }

    $ext = $allowedMimes[$mime];
    $filename = 'item_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . $ext;
    
    $destDir = UPLOAD_PATH;
    if (!is_dir($destDir)) {
        mkdir($destDir, 0755, true);
    }

    $destPath = $destDir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['success' => false, 'error' => 'Gagal memindahkan file ke direktori uploads.'];
    }

    // Simpan path relatif terhadap web root
    return ['success' => true, 'path' => 'uploads/items/' . $filename];
}

/**
 * Sumber URL gambar barang, fallback ke default.jpg jika tidak ada
 */
function item_image_url(?string $path): string {
    $path = ltrim((string)$path, '/');
    if ($path !== '' && is_file(ROOT_PATH . '/' . $path)) {
        return asset_url($path);
    }
    return asset_url('uploads/items/default.jpg');
}

/**
 * Format teks lokasi COD terpadu (Nama Lokasi + Catatan Patokan)
 */
function format_lokasi_cod(string $location, ?string $note = null): string {
    $loc = trim($location);
    $nt = trim($note ?? '');
    if (!empty($nt)) {
        return $loc . ' — ' . $nt;
    }
    return $loc;
}

/**
 * Parsing teks lokasi COD terpadu menjadi komponen nama lokasi & catatan patokan
 */
function parse_lokasi_cod(?string $rawLocation): array {
    $raw = trim($rawLocation ?? '');
    if (empty($raw)) {
        return ['location' => '', 'note' => ''];
    }

    if (str_contains($raw, ' — ')) {
        $parts = explode(' — ', $raw, 2);
        return ['location' => trim($parts[0]), 'note' => trim($parts[1])];
    }

    if (str_contains($raw, ' - ')) {
        $parts = explode(' - ', $raw, 2);
        return ['location' => trim($parts[0]), 'note' => trim($parts[1])];
    }

    return ['location' => $raw, 'note' => ''];
}

/**
 * Daftar preset SVG icon terkurasi untuk Master Kategori Barang
 * Kompatibel dengan key awal seed data (devices, menu_book, single_bed, dll.)
 */
function get_category_icon_presets(): array {
    return [
        'devices' => [
            'label' => 'Elektronik',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />',
        ],
        'menu_book' => [
            'label' => 'Buku & ATK',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />',
        ],
        'single_bed' => [
            'label' => 'Perabot Kos',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />',
        ],
        'checkroom' => [
            'label' => 'Fashion',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />',
        ],
        'soup_kitchen' => [
            'label' => 'Dapur & Masak',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z" /><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 16.121A3 3 0 1012.015 11L11 14H9c0 .768.293 1.536.879 2.121z" />',
        ],
        'sports_soccer' => [
            'label' => 'Olahraga & Hobi',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />',
        ],
        'science' => [
            'label' => 'Praktikum & Lab',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />',
        ],
        'smartphone' => [
            'label' => 'HP & Gadget',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />',
        ],
        'headphones' => [
            'label' => 'Audio & Musik',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 19V6l12-3v13M9 19c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zm12-3c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zM9 10l12-3" />',
        ],
        'camera' => [
            'label' => 'Kamera & Foto',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />',
        ],
        'backpack' => [
            'label' => 'Tas & Perlengkapan',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />',
        ],
        'calculator' => [
            'label' => 'Alat Hitung',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />',
        ],
        'lamp' => [
            'label' => 'Lampu & Listrik',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z" />',
        ],
        'bicycle' => [
            'label' => 'Transportasi',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />',
        ],
        'box' => [
            'label' => 'Barang Umum',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />',
        ],
        'more_horiz' => [
            'label' => 'Lain-lain',
            'svg'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />',
        ],
    ];
}

/**
 * Render SVG icon kategori berdasarkan key icon dari database
 */
function render_category_icon(?string $iconKey, string $class = 'w-4 h-4'): string {
    $presets = get_category_icon_presets();
    $key = trim((string)$iconKey);
    $svgInner = $presets[$key]['svg'] ?? $presets['box']['svg'];
    $safeClass = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');

    return '<svg class="' . $safeClass . '" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">' . $svgInner . '</svg>';
}

/**
 * Pesan ramah untuk kode error unggahan PHP
 */
function upload_error_message(int $code): string {
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran foto melebihi batas server (maks 2MB).',
        UPLOAD_ERR_PARTIAL                        => 'Foto hanya terunggah sebagian. Coba lagi.',
        UPLOAD_ERR_NO_FILE                        => 'Tidak ada foto yang dipilih.',
        default                                   => 'Terjadi kesalahan saat mengunggah foto.',
    };
}

/**
 * Unggah foto PRIVAT (bukti serah terima). Nama file acak 128-bit, folder dijaga .htaccess,
 * dan hanya disajikan lewat skrip PHP yang memeriksa hak akses. Mengembalikan nama file saja.
 */
function upload_private_photo(array $file, string $dir): array {
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
        return ['success' => false, 'error' => upload_error_message($err)];
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['success' => false, 'error' => 'Ukuran foto maksimal 2MB.'];
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed = ['image/jpeg' => '.jpg', 'image/png' => '.png', 'image/webp' => '.webp'];
    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
        return ['success' => false, 'error' => 'Format file harus berupa gambar (JPG, PNG, atau WEBP).'];
    }

    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['success' => false, 'error' => 'Folder penyimpanan foto tidak dapat dibuat.'];
    }
    $guard = $dir . '/.htaccess';
    if (!is_file($guard)) {
        @file_put_contents($guard, "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
    }

    $name = bin2hex(random_bytes(16)) . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        return ['success' => false, 'error' => 'Gagal menyimpan foto di server.'];
    }
    return ['success' => true, 'path' => $name];
}