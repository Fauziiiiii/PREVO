# PREVO (PREloved, Value, and Opportunity)

Platform web jual beli barang bekas khusus civitas akademika Politeknik Negeri Malang (Polinema) dengan transaksi tatap muka (*Cash on Delivery* / COD) di lingkungan kampus.

- **Situs Aktif:** [https://prevo.shop](https://prevo.shop)
- **Laporan Akhir PBL (Markdown):** [LAPORAN_AKHIR_PREVO.md](LAPORAN_AKHIR_PREVO.md)
- **Laporan Akhir PBL (PDF):** [LAPORAN_AKHIR_PREVO.pdf](LAPORAN_AKHIR_PREVO.pdf)

---

## Anggota Kelompok 3 (Kelas TI-2G)

Proyek ini dikembangkan untuk mata kuliah Project-Based Learning (PBL) Semester 3 Program Studi D-IV Teknik Informatika, Jurusan Teknologi Informasi, Politeknik Negeri Malang Tahun Akademik 2026/2027.

| No | Nama | NIM | Peran |
| :-: | :--- | :---: | :--- |
| 1 | Reyhandhika Zikri Prijadi | 254107020219 | Project Manager dan QA |
| 2 | Muhammad Fauzi Fadillah | 254107020085 | Frontend Developer |
| 3 | Achmad Pradita Dwi Firmansyah | 254107020130 | Backend Developer dan Database Architect |
| 4 | L.G Adama Vito | 254107020047 | UI/UX Designer |

---

## Ringkasan Proyek

Mahasiswa Polinema sering menjual buku kuliah, alat praktikum, perangkat elektronik, dan perlengkapan kos bekas melalui grup percakapan atau media sosial umum. Cara tersebut membuat informasi barang cepat tertimbun, tidak memiliki penyaringan pencarian, tidak mencatat status transaksi, dan rawan penipuan karena identitas penjual tidak terverifikasi.

PREVO menyediakan wadah khusus civitas akademika Polinema yang langsung terbuka ke halaman katalog barang. Pendaftaran akun dibatasi pada email resmi kampus (`@student.polinema.ac.id` dan `@polinema.ac.id`) dan dilengkapi verifikasi nomor WhatsApp. Setiap transaksi dilakukan secara tatap muka di titik pertemuan resmi area kampus dengan alur konfirmasi berurutan dan bukti foto serah terima.

---

## Fitur Utama

1. **Autentikasi Kampus dan Verifikasi WhatsApp**
   Pendaftaran akun memvalidasi domain email resmi Polinema dan NIM mahasiswa. Pengubahan nomor WhatsApp di halaman profil mewajibkan verifikasi ulang kode OTP yang disimpan pada PostgreSQL dengan masa berlaku 3 menit, jeda kirim ulang, dan pengembalian otomatis ke nomor sebelumnya jika percobaan gagal sebanyak 3 kali. Tersedia pula fitur lupa dan atur ulang kata sandi berbasis token acak.
2. **Katalog Barang dengan Pencarian Cerdas dan Pembagian Halaman**
   Halaman utama langsung menampilkan katalog barang tersedia dengan pembagian halaman (*pagination*), penyaringan 7 kategori, kondisi fisik, serta pengurutan harga dan waktu unggah. Pencarian barang memanfaatkan kombinasi *Full-Text Search* (`search_vector` dengan indeks GIN), pencocokan *fuzzy* (`pg_trgm`) untuk variasi kata, serta `ILIKE` untuk pencocokan parsial, nama kategori, dan lokasi.
3. **Pengelolaan Barang dan Multi-Gambar**
   Penjual dapat mengunggah beberapa foto sekaligus untuk satu barang (`item_images`), menyunting data, menghapus foto satu per satu, serta menghapus iklan dengan mekanisme *soft delete* agar histori transaksi tetap terjaga. Setiap barang baru masuk ke antrean kurasi admin terlebih dahulu sebelum tayang di katalog.
4. **Transaksi Tatap Muka (COD) Dua Tahap dan Foto Bukti Privat**
   Pemesanan (*booking*) barang dilakukan secara atomik menggunakan penguncian baris (`SELECT ... FOR UPDATE`) agar satu barang tidak dapat dipesan dua pembeli sekaligus. Nomor WhatsApp penjual baru terbuka setelah pesanan dibuat, disertai kesepakatan harga, lokasi COD resmi kampus, dan jadwal pertemuan minimal 5 menit ke depan. Penyelesaian dilakukan secara berurutan: penjual mengunggah foto bukti serah terima terlebih dahulu dan menekan konfirmasi, lalu pembeli dapat mengunggah foto penerimaan dan mengonfirmasi transaksi selesai. Foto bukti disimpan di direktori privat dan hanya dapat diakses oleh pembeli, penjual, serta admin melalui `transaksi/foto.php`. Pesanan yang tertunda lebih dari 24 jam tanpa tindak lanjut akan dibatalkan otomatis oleh basis data.
5. **Notifikasi dan Reputasi Penjual**
   Sistem menyediakan notifikasi otomatis melalui pemicu basis data untuk kejadian pemesanan baru, perubahan kesepakatan COD, serah terima, pembatalan, hingga hasil moderasi barang. Ikon lonceng di bilah navigasi memperbarui jumlah notifikasi belum dibaca setiap 30 detik. Setelah transaksi selesai, pembeli dapat memberikan rating bintang 1 sampai 5 beserta ulasan yang diagregasi otomatis ke reputasi penjual.
6. **Profil Bertab dan Perlindungan Privasi**
   Halaman profil mengelompokkan informasi akun, daftar barang, ulasan, dan pengaturan kontak dalam tab terpisah. Untuk menjaga privasi, NIM pengguna lain disamarkan (*masked*) pada tampilan detail barang dan profil bagi pengguna non-admin.
7. **Panel Admin dan Sistem Informasi Manajemen (SIM)**
   Administrator memiliki dasbor ringkasan yang menampilkan metrik utama, laporan bulanan (`monthly_summary`), statistik kategori (`category_stats`), dan penjual berperingkat tertinggi (`seller_ratings`). Admin dapat melakukan moderasi antrean barang baru maupun penindakan langsung barang tayang, menangani laporan pelanggaran, mengelola status akun pengguna (aktivasi manual, penangguhan, dan pembuatan akun admin), serta mengelola data master kategori dan titik COD kampus.

---

## Teknologi yang Digunakan

| Lapisan | Teknologi |
| :--- | :--- |
| Antarmuka (*Frontend*) | HTML5, Tailwind CSS v4, JavaScript, Heroicons v2 SVG |
| Server (*Backend*) | PHP 8+ natif, arsitektur *Service Layer* dan *Reusable Partials*, PDO (*native prepared statements*), proteksi CSRF dan XSS |
| Basis Data | PostgreSQL 15+ dengan ekstensi `pg_trgm`, 12 tabel, 5 tipe `ENUM`, 22 indeks, 7 *Stored Procedures*, 8 *Triggers*, dan 3 *Views* |
| Zona Waktu | `Asia/Jakarta` (diselaraskan pada PHP dan sesi koneksi PostgreSQL) |
| Pengelolaan Kode | Git dan GitHub dengan cabang produksi (`main`) dan cabang pengembangan (`dev`) |

---

## Arsitektur Sistem dan Alur Transaksi COD

```mermaid
flowchart LR
    A[Browser Mahasiswa / Admin] --> B[Page Controllers PHP]
    B --> C[Security & Session Guards]
    B --> D[Reusable Partials UI]
    B --> E[Service Layer PHP]
    E --> F[(PostgreSQL 15+)]
    F --> G[Stored Procedures & Triggers]
    F --> H[SQL Views SIM]
```

```mermaid
sequenceDiagram
    participant B as Pembeli
    participant S as Sistem PREVO & PostgreSQL
    participant P as Penjual

    B->>S: Klik Booking Barang
    S->>S: CALL create_booking (Row-Level Lock FOR UPDATE)
    S-->>B: Status barang jadi 'booking' & tombol WhatsApp terbuka
    B->>P: Diskusi harga, jadwal, dan titik COD via WhatsApp
    P->>S: Perbarui kesepakatan COD (CALL update_booking_deal)
    P->>S: Unggah foto serah terima & konfirmasi (CALL confirm_seller_handover)
    B->>S: Konfirmasi barang diterima (CALL complete_transaction)
    S->>S: Trigger otomatis ubah status barang menjadi 'terjual'
    B->>S: Beri rating (1-5) dan ulasan penjual
```

---

## Skema Basis Data (12 Tabel)

```mermaid
erDiagram
    users ||--o{ items : menjual
    users ||--o{ items : memoderasi
    categories ||--o{ items : mengelompokkan
    items ||--o{ item_images : memiliki_galeri
    users ||--o{ favorites : menyimpan
    items ||--o{ favorites : difavoritkan
    items ||--o{ transactions : ditransaksikan
    users ||--o{ transactions : membeli
    users ||--o{ transactions : menjual
    transactions ||--o{ transaction_photos : bukti_cod
    transactions ||--o| reviews : menghasilkan_ulasan
    users ||--o{ reports : melaporkan
    items ||--o{ reports : dilaporkan
    users ||--o{ notifications : menerima
    cod_locations ||..o{ transactions : referensi_lokasi
    users ||..o{ password_resets : pemulihan_akun
```

---

## Struktur Direktori Proyek

```text
PREVO/
├── index.php                  # Pengalihan langsung ke katalog utama
├── README.md                  # Dokumentasi utama repositori
├── LAPORAN_AKHIR_PREVO.md     # Laporan Akhir PBL versi Markdown
├── LAPORAN_AKHIR_PREVO.pdf    # Laporan Akhir PBL versi PDF
├── config/
│   ├── app.php                # Konfigurasi aplikasi, domain Polinema, daftar jurusan, zona waktu
│   └── database.php           # Koneksi PDO PostgreSQL & pemanggilan berkala release_expired_bookings()
├── includes/
│   ├── session.php            # Guard sesi, peran pengguna, status aktif akun, verifikasi WhatsApp
│   ├── security.php           # Token CSRF dan sanitasi XSS e()
│   └── helpers.php            # Format rupiah/tanggal, tautan WA, masking NIM, unggah foto, ikon SVG
├── services/
│   ├── AuthService.php        # Registrasi, login, OTP WhatsApp berbasis DB, reset sandi, profil
│   ├── ItemService.php        # Katalog, pagination, FTS + fuzzy search, CRUD barang, multi-gambar
│   ├── TransactionService.php # Pemanggilan Stored Procedures COD, foto bukti, riwayat transaksi
│   ├── ReviewService.php      # Penyimpanan ulasan dan perhitungan reputasi
│   ├── NotificationService.php# Pengambilan dan penandaan notifikasi pengguna
│   └── AdminService.php       # Ringkasan SIM, moderasi, laporan, manajemen pengguna, kategori, lokasi
├── views/partials/            # header, navbar, footer, card-item, modal-booking, pagination, tx-photos
├── auth/                      # login, register, logout, profil, verifikasi_email, verifikasi_wa, forgot/reset_password
├── barang/                    # index, detail, tambah, edit, hapus, hapus_foto, kelola, favorit
├── transaksi/                 # proses_booking, riwayat, update_deal, selesai, batal, foto, beri_ulasan
├── notifikasi/                # index, buka, jumlah
├── admin/                     # dashboard, moderasi, pengguna, kategori, lokasi, laporan
├── assets/                    # CSS, JavaScript, dan gambar statis pendukung
├── uploads/                   # Penyimpanan foto barang (items/) dan foto bukti COD privat (handover/)
└── db/
    ├── prevo_schema.sql       # DDL lengkap 12 tabel, 5 ENUM, 22 indeks, 7 prosedur, 8 pemicu, 3 view
    ├── prevo_seed_data.sql    # Data uji awal untuk pengembangan dan demonstrasi
    └── migrate.php            # Skrip CLI untuk membuat basis data, skema, dan data awal
```

---

## Panduan Instalasi Lokal

### Prasyarat
- PHP 8.1 atau lebih baru dengan ekstensi `pdo_pgsql` dan `fileinfo` aktif.
- PostgreSQL 15 atau lebih baru dengan dukungan ekstensi `pg_trgm`.

### Langkah Menjalankan

1. **Kloning repositori**
   ```bash
   git clone https://github.com/Fauziiiiii/PREVO.git
   cd PREVO
   git checkout dev
   ```

2. **Sesuaikan konfigurasi basis data (opsional)**
   Secara baku, `config/database.php` dan `db/migrate.php` memakai nilai berikut yang dapat diubah lewat variabel lingkungan (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`):
   - Host: `localhost`
   - Port: `5432`
   - Nama basis data: `prevo`
   - Pengguna: `postgres`
   - Kata sandi: `postgres16`

3. **Jalankan skrip migrasi dan data awal**
   ```bash
   php db/migrate.php
   ```
   Untuk lingkungan produksi tanpa akun demo, jalankan `php db/migrate.php --no-seed`.

4. **Jalankan server pengembangan PHP**
   ```bash
   php -S localhost:8000
   ```
   Buka browser dan akses `http://localhost:8000`.

### Akun Demo Lokal (`db/prevo_seed_data.sql`)

Seluruh akun uji pada data awal menggunakan kata sandi `Test@12345`.

| Peran | NIM | Email | Nama |
| :--- | :---: | :--- | :--- |
| Admin | `ADMIN001` | `admin@prevo.polinema.ac.id` | Administrator PREVO |
| Mahasiswa | `254107020219` | `reyhandhika@student.polinema.ac.id` | Reyhandhika Zikri Prijadi |
| Mahasiswa | `254107020085` | `fauzi@student.polinema.ac.id` | Muhammad Fauzi Fadillah |
| Mahasiswa | `254107020047` | `vito@student.polinema.ac.id` | L.G Adama Vito |
| Mahasiswa | `254107020130` | `adit@student.polinema.ac.id` | Achmad Pradita Dwi Firmansyah |
| Mahasiswa | `244107020001` | `buyer1@student.polinema.ac.id` | Budi Santoso |
| Mahasiswa | `244107020002` | `buyer2@student.polinema.ac.id` | Siti Rahmawati |

---

## Lisensi dan Penggunaan Akademik

Repositori ini dibuat untuk keperluan tugas proyek akademik Program Studi D-IV Teknik Informatika, Politeknik Negeri Malang.
