<?php
// ============================================================
//  PREVO - Modul Manajemen Sesi & Auth Guard
// ============================================================

require_once __DIR__ . '/../config/app.php';

function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.cookie_httponly', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_samesite', 'Lax');
        session_start();
    }
}

// Inisialisasi otomatis
start_session();

function is_logged_in(): bool {
    return !empty($_SESSION['user']['id']);
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function user_id(): ?int {
    return $_SESSION['user']['id'] ?? null;
}

function is_admin(): bool {
    return is_logged_in() && ($_SESSION['user']['role'] ?? '') === 'admin';
}

function is_whatsapp_verified(): bool {
    return is_logged_in() && !empty($_SESSION['user']['whatsapp_verified_at']);
}

function has_pending_whatsapp_change(): bool {
    return is_logged_in() && !empty($_SESSION['user']['pending_whatsapp']);
}

/**
 * Penjaga otorisasi halaman (Auth Guard)
 * Memvalidasi sesi login, role, verifikasi nomor WhatsApp, dan mengembalikan data user sesi
 */
function auth_guard(?string $requiredRole = null, bool $requireVerifiedWa = false): array {
    if (!is_logged_in()) {
        set_flash('error', 'Silakan login terlebih dahulu untuk mengakses halaman ini.');
        $currentUrl = $_SERVER['REQUEST_URI'] ?? '';
        header("Location: " . BASE_URL . "/auth/login.php?redirect=" . urlencode($currentUrl));
        exit;
    }

    // Validasi status aktif akun secara real-time di database (menangani kasus suspend/aktivasi manual oleh admin)
    require_once __DIR__ . '/../config/database.php';
    try {
        $db = get_db();
        $stmtStatus = $db->prepare("SELECT is_active, role, whatsapp, pending_whatsapp, whatsapp_verified_at, email_verified_at FROM users WHERE id = :id");
        $stmtStatus->execute(['id' => (int)$_SESSION['user']['id']]);
        $liveUser = $stmtStatus->fetch();

        if (!$liveUser || !$liveUser['is_active']) {
            unset($_SESSION['user']);
            set_flash('error', 'Sesi dihentikan: Akun Anda sedang dinonaktifkan oleh Administrator PREVO.');
            header("Location: " . BASE_URL . "/auth/login.php");
            exit;
        }

        // Sinkronisasi status verifikasi & nomor WA terbaru ke sesi
        $_SESSION['user']['role'] = $liveUser['role'];
        $_SESSION['user']['whatsapp'] = $liveUser['whatsapp'];
        $_SESSION['user']['pending_whatsapp'] = $liveUser['pending_whatsapp'];
        $_SESSION['user']['whatsapp_verified_at'] = $liveUser['whatsapp_verified_at'];
        $_SESSION['user']['email_verified_at'] = $liveUser['email_verified_at'];
    } catch (Throwable $e) {
        // Fallback aman jika koneksi DB bermasalah sementara
    }

    if ($requiredRole !== null && ($_SESSION['user']['role'] ?? '') !== $requiredRole) {
        http_response_code(403);
        set_flash('error', 'Akses ditolak: Anda tidak memiliki izin untuk halaman ini.');
        header("Location: " . BASE_URL . "/barang/index.php");
        exit;
    }

    // Jika membutuhkan verifikasi nomor WhatsApp (misal untuk pasang iklan atau booking)
    if ($requireVerifiedWa && !is_admin() && !is_whatsapp_verified()) {
        set_flash('warning', 'Nomor WhatsApp Anda belum diverifikasi. Silakan masukkan kode OTP untuk mengaktifkan fitur ini.');
        header("Location: " . BASE_URL . "/auth/verifikasi_wa.php");
        exit;
    }

    return $_SESSION['user'];
}

/**
 * Menyimpan pesan flash (success, error, warning, info)
 */
function set_flash(string $type, string $message): void {
    $_SESSION['flash'][$type][] = $message;
}

/**
 * Mengambil dan membersihkan pesan flash
 */
function get_flashes(): array {
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}
