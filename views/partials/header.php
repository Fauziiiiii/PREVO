<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/security.php';

$title = isset($pageTitle) ? e($pageTitle) . ' · ' . APP_NAME : APP_NAME . ' · ' . APP_TAGLINE;
?>
<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?></title>
    
    <!-- Google Fonts: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Tailwind CSS v4 CDN -->
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <style type="text/tailwindcss">
        @theme {
            --font-sans: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            --color-polinema: #0f172a;
            --color-emerald-action: #059669;
        }
    </style>
</head>
<body class="flex flex-col min-h-full font-sans text-slate-800 antialiased selection:bg-emerald-500 selection:text-white">

    <?php require_once __DIR__ . '/navbar.php'; ?>

    <!-- Persistent Global Banner: Pengingat Verifikasi OTP WhatsApp -->
    <?php
    $currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if (is_logged_in() && (!is_whatsapp_verified() || has_pending_whatsapp_change()) && $currentScript !== 'verifikasi_wa.php'):
        $isPendingWaChange = has_pending_whatsapp_change();
        $bannerWaNumber = $isPendingWaChange
            ? (current_user()['pending_whatsapp'] ?? '')
            : (current_user()['whatsapp'] ?? '');
    ?>
    <div class="bg-amber-50 border-b border-amber-200 text-amber-950" role="status">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 text-xs">
            <div class="flex items-start sm:items-center gap-2">
                <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5 sm:mt-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                </svg>
                <p class="leading-snug">
                    <?php if ($isPendingWaChange): ?>
                        Perubahan nomor WhatsApp ke <strong class="font-mono">+<?= e($bannerWaNumber) ?></strong> sedang menunggu verifikasi OTP. Nomor lama Anda tetap aktif hingga verifikasi selesai.
                    <?php elseif (is_admin()): ?>
                        Nomor WhatsApp akun Administrator (<strong class="font-mono">+<?= e($bannerWaNumber) ?></strong>) belum terverifikasi. Selesaikan verifikasi OTP untuk mengamankan kontak akun Anda.
                    <?php else: ?>
                        Nomor WhatsApp Anda (<strong class="font-mono">+<?= e($bannerWaNumber) ?></strong>) belum terverifikasi. Selesaikan verifikasi OTP agar dapat menjual dan mem-booking barang.
                    <?php endif; ?>
                </p>
            </div>
            <a href="<?= BASE_URL ?>/auth/verifikasi_wa.php<?= $isPendingWaChange ? '?from=profile' : '' ?>"
               class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold shrink-0 transition-colors shadow-2xs">
                <span>Verifikasi OTP Sekarang</span>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                </svg>
            </a>
        </div>
    </div>
    <?php endif; ?>

    <!-- Flash Messages Container -->
    <?php
    $flashes = get_flashes();
    if (!empty($flashes)):
    ?>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-4 w-full">
        <?php foreach ($flashes as $type => $messages): ?>
            <?php foreach ($messages as $msg): 
                $bg = 'bg-blue-50 border-blue-200 text-blue-800';
                $iconName = 'information-circle';
                $iconColor = 'text-blue-600';
                if ($type === 'success') {
                    $bg = 'bg-emerald-50 border-emerald-200 text-emerald-800';
                    $iconName = 'check-circle';
                    $iconColor = 'text-emerald-600';
                } elseif ($type === 'error') {
                    $bg = 'bg-rose-50 border-rose-200 text-rose-800';
                    $iconName = 'exclamation-triangle';
                    $iconColor = 'text-rose-600';
                } elseif ($type === 'warning') {
                    $bg = 'bg-amber-50 border-amber-200 text-amber-800';
                    $iconName = 'bell';
                    $iconColor = 'text-amber-600';
                }
            ?>
            <div class="flex items-center justify-between p-3.5 mb-2.5 rounded-lg border text-sm font-medium shadow-xs <?= $bg ?>" role="alert">
                <div class="flex items-center gap-2.5">
                    <?= render_ui_icon($iconName, 'w-5 h-5 shrink-0 ' . $iconColor) ?>
                    <span><?= e($msg) ?></span>
                </div>
                <button type="button" onclick="this.parentElement.remove()" aria-label="Tutup notifikasi"
                        class="w-8 h-8 inline-flex items-center justify-center rounded-md text-slate-500 hover:text-slate-700 hover:bg-black/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 font-bold ml-4 text-lg leading-none shrink-0">&times;</button>
            </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Main Content Wrapper -->
    <main class="flex-1">
