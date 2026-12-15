<?php
// ============================================================
//  PREVO - Database Setup CLI (schema + seed)
//
//  Pemakaian:
//    php db/migrate.php                 # jalankan schema + seed (langsung di lokal/dev)
//    php db/migrate.php --no-seed       # schema saja (tanpa akun demo)
//    php db/migrate.php --force         # wajib hanya bila APP_ENV=production & DB berisi data
//
//  PERINGATAN: schema ini MENGHAPUS semua tabel. Hanya untuk database baru/dev.
//  Untuk database yang sudah berjalan, pakai file di db/migrations/.
// ============================================================

// Hanya boleh dijalankan dari terminal. Kalau folder db/ terbuka lewat web,
// siapa pun tidak boleh bisa memicu reset database dari browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/app.php';

function fail(string $msg): never
{
    fwrite(STDERR, "\n❌ {$msg}\n");
    exit(1);
}

$args    = array_slice($argv, 1);
$force   = in_array('--force', $args, true);
$noSeed  = in_array('--no-seed', $args, true);
foreach ($args as $a) {
    if (!in_array($a, ['--force', '--no-seed'], true)) {
        fail("Opsi tidak dikenal: {$a}\nOpsi yang tersedia: --force, --no-seed");
    }
}

$host   = getenv('DB_HOST') ?: 'localhost';
$port   = getenv('DB_PORT') ?: '5432';
$dbname = getenv('DB_NAME') ?: 'prevo';
$user   = getenv('DB_USER') ?: 'postgres';
$pass   = getenv('DB_PASS') ?: 'postgres16';
$isProd = strtolower((string)getenv('APP_ENV')) === 'production';

// Nama database dipakai sebagai identifier SQL, jadi dibatasi huruf/angka/underscore
if (!preg_match('/^[A-Za-z0-9_]{1,63}$/', $dbname)) {
    fail("DB_NAME tidak valid: hanya huruf, angka, dan underscore (maks 63 karakter).");
}
// Akun demo berkata sandi publik; jangan pernah dimuat di production
if ($isProd && !$noSeed) {
    fail("APP_ENV=production: seed data (akun demo dengan sandi publik) ditolak.\nJalankan dengan --no-seed.");
}

echo "====================================================\n";
echo "       PREVO DATABASE SETUP (schema + seed)         \n";
echo "====================================================\n\n";

$opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];

// 1. Buat database bila belum ada
try {
    $init = new PDO("pgsql:host={$host};port={$port};dbname=postgres;options='--client_encoding=UTF8'", $user, $pass, $opts);
    $st = $init->prepare('SELECT 1 FROM pg_database WHERE datname = :n');
    $st->execute(['n' => $dbname]);
    if (!$st->fetchColumn()) {
        $init->exec("CREATE DATABASE \"{$dbname}\" ENCODING 'UTF8' TEMPLATE template0");
        echo "[1/4] Database '{$dbname}' dibuat.\n";
    } else {
        echo "[1/4] Database '{$dbname}' sudah ada.\n";
    }
} catch (PDOException $e) {
    echo "⚠️  Tidak bisa memeriksa/membuat database lewat 'postgres': " . $e->getMessage() . "\n";
    echo "    Mencoba langsung terhubung ke '{$dbname}'...\n";
}

// 2. Hubungkan ke database target
try {
    $db = new PDO("pgsql:host={$host};port={$port};dbname={$dbname};options='--client_encoding=UTF8'", $user, $pass, $opts);
    echo "[2/4] Terhubung ke '{$dbname}'.\n";
} catch (PDOException $e) {
    fail("Gagal terhubung ke database '{$dbname}': " . $e->getMessage());
}

// Pengaman khusus production: di lokal/dev boleh langsung migrate tanpa --force
if ($isProd && $db->query("SELECT to_regclass('public.users') IS NOT NULL")->fetchColumn()) {
    $existing = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($existing > 0 && !$force) {
        fail("APP_ENV=production: Database '{$dbname}' sudah berisi {$existing} user. Setup ini akan MENGHAPUS SEMUA DATA.\n"
           . "Backup dulu (pg_dump), lalu jalankan ulang dengan --force jika memang yakin.");
    }
}

// 3. Schema
$schemaFile = __DIR__ . '/prevo_schema.sql';
if (!is_file($schemaFile)) {
    fail("File skema tidak ditemukan: {$schemaFile}");
}
echo "[3/4] Mengimpor schema (tabel, trigger, prosedur, view)...\n";
try {
    // exec() tanpa parameter memakai simple query: seluruh file satu transaksi implisit,
    // jadi kalau ada yang gagal, tidak ada perubahan setengah jadi
    $db->exec(file_get_contents($schemaFile));
    echo "      ✓ Schema berhasil.\n";
} catch (PDOException $e) {
    $hint = (stripos($e->getMessage(), 'pg_trgm') !== false || stripos($e->getMessage(), 'extension') !== false)
        ? "\n   Petunjuk: ekstensi pg_trgm butuh hak khusus. Minta superuser menjalankan: CREATE EXTENSION pg_trgm;"
        : '';
    if (stripos($e->getMessage(), 'indonesian') !== false) {
        $hint = "\n   Petunjuk: konfigurasi teks 'indonesian' tidak ada di PostgreSQL ini (cek: SELECT cfgname FROM pg_ts_config;).";
    }
    fail("Gagal mengimpor schema: " . $e->getMessage() . $hint);
}

// 4. Seed
if ($noSeed) {
    echo "[4/4] Seed dilewati (--no-seed).\n";
} else {
    $seedFile = __DIR__ . '/prevo_seed_data.sql';
    if (!is_file($seedFile)) {
        fail("File seed tidak ditemukan: {$seedFile}");
    }
    echo "[4/4] Mengimpor data awal (seed)...\n";
    try {
        $db->exec(file_get_contents($seedFile));
        echo "      ✓ Seed berhasil.\n";
    } catch (PDOException $e) {
        fail("Gagal mengimpor seed: " . $e->getMessage());
    }
}

// Ringkasan
echo "\n====================================================\n";
echo "            RINGKASAN DATA                          \n";
echo "====================================================\n";
$tables = ['users', 'categories', 'cod_locations', 'items', 'item_images', 'favorites',
           'transactions', 'transaction_photos', 'reviews', 'reports', 'notifications'];
foreach ($tables as $t) {
    try {
        printf(" - %-19s : %d baris\n", $t, (int)$db->query("SELECT COUNT(*) FROM {$t}")->fetchColumn());
    } catch (Throwable $e) {
        printf(" - %-19s : GAGAL query\n", $t);
    }
}

if (!$noSeed) {
    echo "\nAkun demo (sandi semua akun: Test@12345):\n";
    echo " - Admin     : admin@prevo.polinema.ac.id\n";
    echo " - Mahasiswa : fauzi@student.polinema.ac.id\n";
    echo " - Mahasiswa : reyhandhika@student.polinema.ac.id\n";
    echo "   (Jangan dipakai di server publik: sandinya diketahui semua orang.)\n";
}
echo "====================================================\n";
echo "✅ Setup selesai.\n";
