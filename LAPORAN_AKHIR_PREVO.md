# LAPORAN AKHIR PROJECT-BASED LEARNING (PBL)

## PREVO (PREloved, Value, and Opportunity): Marketplace Barang Bekas Berbasis Web Khusus Civitas Akademika Politeknik Negeri Malang

**Kelompok 3 · Kelas TI-2G · Semester 3**  
Program Studi D-IV Teknik Informatika  
Jurusan Teknologi Informasi  
Politeknik Negeri Malang  
Desember 2026

| No | Nama Anggota | NIM | Peran di Proyek |
| :-: | :--- | :---: | :--- |
| 1 | Reyhandhika Zikri Prijadi | 254107020219 | Project Manager dan QA |
| 2 | Muhammad Fauzi Fadillah | 254107020085 | Frontend Developer |
| 3 | Achmad Pradita Dwi Firmansyah | 254107020130 | Backend Developer dan Database Architect |
| 4 | L.G Adama Vito | 254107020047 | UI/UX Designer |

- **Tautan Aplikasi Aktif:** [https://prevo.shop](https://prevo.shop)
- **Tautan Repositori GitHub:** [https://github.com/Fauziiiiii/PREVO](https://github.com/Fauziiiiii/PREVO)

---

## Daftar Isi

1. [Bab 1. Pendahuluan](#bab-1-pendahuluan)
2. [Bab 2. Analisis Kebutuhan dan Perancangan](#bab-2-analisis-kebutuhan-dan-perancangan)
3. [Bab 3. Implementasi](#bab-3-implementasi)
4. [Bab 4. Pengujian dan Evaluasi](#bab-4-pengujian-dan-evaluasi)
5. [Bab 5. Pengelolaan Proyek dan Penutup](#bab-5-pengelolaan-proyek-dan-penutup)
6. [Lampiran](#lampiran)

---

## Bab 1. Pendahuluan

### 1.1 Latar Belakang dan Rumusan Masalah

Setiap pergantian semester dan masa kelulusan, banyak mahasiswa Politeknik Negeri Malang (Polinema) memiliki barang perlengkapan kuliah dan kos yang masih layak pakai, seperti buku referensi, alat praktikum, perangkat elektronik, kipas angin, hingga meja belajar. Di sisi lain, mahasiswa baru dan mahasiswa aktif membutuhkan barang serupa dengan harga terjangkau.

Berdasarkan pengamatan kami di lingkungan kampus, transaksi jual beli barang bekas antar mahasiswa selama ini banyak berlangsung melalui grup percakapan atau media sosial umum. Mekanisme tersebut menimbulkan beberapa kendala. Pertama, informasi barang cepat tertimbun oleh pesan lain dan sulit dicari berdasarkan kategori atau kondisi. Kedua, tidak ada verifikasi identitas kampus sehingga rawan akun palsu dan penipuan. Ketiga, riwayat pemesanan dan kesepakatan tatap muka tidak tercatat sehingga menyulitkan pelacakan apabila terjadi pembatalan sepihak.

Dari permasalahan tersebut, kami merumuskan dua pertanyaan utama:
1. Bagaimana merancang dan membangun aplikasi web marketplace barang bekas yang terstruktur khusus bagi civitas akademika Polinema?
2. Bagaimana menerapkan verifikasi identitas kampus, mekanisme transaksi tatap muka (*Cash on Delivery* / COD) yang aman, serta panel pengelolaan admin secara terintegrasi menggunakan PHP 8 dan PostgreSQL?

### 1.2 Tujuan Proyek

Tujuan yang kami capai melalui pembangunan PREVO adalah sebagai berikut:
1. Menyediakan wadah jual beli barang bekas berbasis web yang langsung terbuka ke katalog barang dengan fitur pencarian dan penyaringan yang jelas.
2. Membatasi akses pendaftaran akun hanya untuk email resmi Polinema dan memverifikasi kepemilikan nomor WhatsApp pengguna.
3. Mencatat seluruh alur transaksi COD secara berurutan di titik pertemuan resmi area kampus, lengkap dengan bukti foto serah terima dan sistem ulasan penjual.
4. Menyediakan panel administrator untuk kurasi iklan barang, penanganan laporan pelanggaran, pengelolaan akun pengguna, serta pemantauan ringkasan data transaksi.

### 1.3 Cakupan Fitur dan Batasan Sistem

**Fitur yang dikerjakan (In-Scope):**
1. Registrasi dan masuk akun khusus domain email `@student.polinema.ac.id` dan `@polinema.ac.id`, verifikasi email, verifikasi kode OTP WhatsApp berbasis basis data, serta fitur lupa dan atur ulang kata sandi.
2. Katalog publik responsif dengan pembagian halaman (*pagination*), penyaringan 7 kategori dan kondisi fisik, pengurutan harga atau waktu, pencarian *Full-Text Search* dan *fuzzy*, serta penyimpanan barang favorit.
3. Pengelolaan barang jualan oleh mahasiswa dengan unggah multi-gambar, sunting data, hapus foto satu per satu, dan *soft delete*.
4. Transaksi COD dua tahap dengan penguncian stok 1-klik, batas waktu kedaluwarsa otomatis 24 jam, tautan WhatsApp otomatis pasca-pemesanan, pembaruan kesepakatan jadwal dan lokasi COD resmi kampus, unggah foto bukti serah terima privat, serta pemberian rating bintang 1 sampai 5.
5. Sistem notifikasi otomatis di dalam aplikasi untuk pembaruan transaksi dan hasil moderasi barang.
6. Panel Administrator Sistem Informasi Manajemen (SIM) yang meliputi dasbor ringkasan KPI, antrean moderasi barang dan penindakan langsung, penanganan laporan pelanggaran, manajemen pengguna, serta pengelolaan master kategori dan lokasi COD kampus.

**Batasan sistem (Out-of-Scope):**
1. Tidak menyediakan gerbang pembayaran daring (*payment gateway*). Seluruh pembayaran diselesaikan secara langsung saat pertemuan tatap muka di kampus.
2. Tidak menyediakan fitur percakapan langsung (*in-app live chat*). Komunikasi lanjutan antara pembeli dan penjual diarahkan ke WhatsApp setelah pemesanan resmi dibuat.
3. Aplikasi dibangun sebagai web responsif untuk peramban desktop dan seluler, bukan aplikasi seluler natif (Android/iOS).

### 1.4 Pemangku Kepentingan dan Manfaat

| No | Pemangku Kepentingan | Peran | Manfaat yang Diperoleh |
| :-: | :--- | :--- | :--- |
| 1 | Mahasiswa Penjual | Mengunggah dan mengelola barang bekas layak pakai. | Menjangkau pembeli terpercaya di lingkungan kampus dengan proses pencatatan pesanan yang jelas. |
| 2 | Mahasiswa Pembeli | Mencari, memesan, dan menilai barang bekas kebutuhan kuliah atau kos. | Menemukan barang terjangkau dengan pencarian terstruktur, identitas penjual jelas, dan lokasi COD aman di kampus. |
| 3 | Administrator Kampus | Memoderasi iklan, mengelola akun, dan memantau data transaksi. | Menjaga ketertiban konten katalog, menindak laporan pelanggaran, dan memperoleh rekap data sirkulasi barang bekas. |
| 4 | Dosen Pengampu PBL | Mengevaluasi penerapan rekayasa web, basis data lanjut, SIM, dan manajemen proyek. | Memeriksa keterpaduan kode sumber, skema basis data PostgreSQL, antarmuka web, dan dokumentasi proyek. |

### 1.5 Kriteria Keberhasilan Proyek

| ID | Kriteria Keberhasilan | Target | Metode Pengukuran |
| :-: | :--- | :--- | :--- |
| KR-01 | Kelengkapan alur fungsional | Seluruh fitur inti (autentikasi, katalog, transaksi COD, notifikasi, dan admin SIM) berjalan tanpa galat fatal. | Pengujian fungsional (*Black-Box Testing*) dan uji langsung di `prevo.shop`. |
| KR-02 | Integritas dan keamanan data | Seluruh kueri memakai *prepared statements*, formulir dilindungi CSRF, dan aturan transaksi dijaga di PostgreSQL. | Audit kode sumber PHP dan verifikasi skema `db/prevo_schema.sql`. |
| KR-03 | Ketercapaian tampilan responsif | Antarmuka dapat digunakan dengan baik pada layar desktop maupun ponsel tanpa elemen bertumpuk. | Audit antarmuka Wave 1 dan Wave 2 pada ukuran layar desktop dan seluler. |
| KR-04 | Publikasi aplikasi | Aplikasi berjalan daring pada domain publik sehingga dapat diuji langsung saat demonstrasi. | Akses langsung situs `https://prevo.shop`. |

---

## Bab 2. Analisis Kebutuhan dan Perancangan

### 2.1 Kebutuhan Fungsional dan Non-Fungsional

| ID | Kategori | Deskripsi Kebutuhan | Status Akhir |
| :-: | :--- | :--- | :---: |
| FR-01 | Fungsional | Registrasi akun khusus domain email Polinema, verifikasi email, dan verifikasi OTP WhatsApp. | Selesai |
| FR-02 | Fungsional | Masuk akun dengan NIM atau email, proteksi sesi per peran, serta lupa dan atur ulang kata sandi. | Selesai |
| FR-03 | Fungsional | Katalog barang publik dengan pencarian kata kunci (FTS dan *fuzzy*), filter kategori, kondisi, urutan, dan *pagination*. | Selesai |
| FR-04 | Fungsional | Detail barang dengan galeri multi-gambar, reputasi penjual, penyamaran NIM untuk non-admin, dan privasi kontak WA sebelum pemesanan. | Selesai |
| FR-05 | Fungsional | Pengelolaan barang penjual (tambah dengan multi-gambar, sunting, hapus foto, *soft delete*, dan ajukan ulang bila ditolak). | Selesai |
| FR-06 | Fungsional | Pemesanan 1-klik dengan penguncian baris basis data, pembatalan otomatis 24 jam, dan pembaruan kesepakatan jadwal serta titik COD. | Selesai |
| FR-07 | Fungsional | Konfirmasi COD dua tahap (penjual unggah foto serah terima terlebih dahulu, lalu pembeli konfirmasi selesai) dan ulasan bintang 1 sampai 5. | Selesai |
| FR-08 | Fungsional | Notifikasi otomatis perubahan transaksi dan moderasi barang dengan indikator jumlah belum dibaca di navigasi. | Selesai |
| FR-09 | Fungsional | Panel Admin SIM untuk moderasi barang, laporan pelanggaran, manajemen pengguna, master kategori, dan master titik COD Polinema. | Selesai |
| FR-10 | Fungsional | Ringkasan laporan SIM bulanan, statistik kategori, dan penjual terbaik berbasis *SQL Views*. | Selesai |
| NFR-01 | Keamanan | Penggunaan PDO *native prepared statements*, *hashing* sandi `bcrypt`, proteksi CSRF, sanitasi XSS, dan penyimpanan privat untuk foto bukti COD. | Selesai |
| NFR-02 | Ketergunaan | Tata letak responsif untuk desktop dan seluler dengan ikon seragam Heroicons v2 SVG dan navigasi langsung ke katalog. | Selesai |
| NFR-03 | Konsistensi Waktu | Seluruh pencatatan waktu dan validasi jadwal COD diselaraskan ke zona waktu `Asia/Jakarta`. | Selesai |

### 2.2 Arsitektur Sistem

PREVO menggunakan arsitektur web berlapis dengan PHP 8 natif tanpa kerangka kerja tambahan agar struktur kode ringan dan mudah dipelihara. Permintaan dari peramban diterima oleh berkas halaman (*Page Controllers*) yang memeriksa sesi serta token CSRF, memanggil kelas logika di direktori `services/`, lalu merender antarmuka memakai komponen parsial di `views/partials/`. Logika transaksional kritis dijalankan langsung di PostgreSQL melalui prosedur tersimpan dan pemicu otomatis.

```mermaid
flowchart TD
    U[Pengguna: Mahasiswa / Admin] --> C[Page Controllers: auth/, barang/, transaksi/, notifikasi/, admin/]
    C --> G[Guards & Utilities: includes/session.php, security.php, helpers.php]
    C --> V[Reusable Partials: views/partials/*.php]
    C --> S[Service Layer: AuthService, ItemService, TransactionService, ReviewService, NotificationService, AdminService]
    S --> DB[(PostgreSQL 15+ via PDO)]
    DB --> SP[7 Stored Procedures & 8 Triggers]
    DB --> VW[3 SQL Views SIM]
```

### 2.3 Rancangan Basis Data

Skema basis data pada `db/prevo_schema.sql` terdiri atas **12 tabel**, **5 tipe ENUM** (`user_role`, `item_condition`, `item_status`, `transaction_status`, `report_status`), **22 indeks**, **7 prosedur tersimpan**, **8 pemicu otomatis**, dan **3 tampilan (*views*)**. Seluruh skema menggunakan ekstensi `pg_trgm` untuk pencarian *fuzzy*.

```mermaid
erDiagram
    users ||--o{ items : menjual
    users ||--o{ items : memoderasi
    categories ||--o{ items : mengkategorikan
    items ||--o{ item_images : memiliki_galeri
    users ||--o{ favorites : menyimpan
    items ||--o{ favorites : difavoritkan
    items ||--o{ transactions : ditransaksikan
    users ||--o{ transactions : membeli
    users ||--o{ transactions : menjual
    cod_locations ||..o{ transactions : referensi_cod
    transactions ||--o{ transaction_photos : bukti_cod
    users ||--o{ transaction_photos : mengunggah
    transactions ||--o| reviews : menghasilkan_ulasan
    users ||--o{ reviews : mengulas
    users ||--o{ reports : melaporkan
    items ||--o{ reports : dilaporkan
    users ||--o{ notifications : menerima
    users ||..o{ password_resets : pemulihan_sandi
```

**Ringkasan 12 Tabel Basis Data:**

| No | Nama Tabel | Fungsi Utama | Aturan Integritas Kunci |
| :-: | :--- | :--- | :--- |
| 1 | `users` | Data mahasiswa dan admin, status aktif, verifikasi email, serta status dan penguncian OTP WhatsApp. | Unik pada `nim` dan `email`, peran berbasis `user_role`. |
| 2 | `categories` | Master kategori barang (7 kategori awal). | Nama kategori unik, ikon memakai kunci Heroicons. |
| 3 | `cod_locations` | Master titik temu COD resmi di area kampus Polinema. | Nama lokasi unik dengan penanda `is_active`. |
| 4 | `items` | Data iklan barang beserta kolom `search_vector` (`tsvector` otomatis) dan status moderasi. | `price >= 0`, FK ke `users` dan `categories`, indeks GIN untuk FTS dan trigram. |
| 5 | `item_images` | Penyimpanan multi-foto per barang beserta urutan tampilan (`sort_order`). | `ON DELETE CASCADE` dari `items`. |
| 6 | `favorites` | Daftar barang yang disimpan pengguna. | Pasangan `(user_id, item_id)` unik. |
| 7 | `transactions` | Pencatatan transaksi COD, kesepakatan harga, jadwal, lokasi, dan batas 24 jam. | `buyer_id <> seller_id` dan indeks unik parsial `uq_active_item_transaction`. |
| 8 | `transaction_photos` | Jalur foto bukti serah terima (`handover`) dan penerimaan (`receipt`) di penyimpanan privat. | Pasangan `(transaction_id, kind)` unik, `kind IN ('handover', 'receipt')`. |
| 9 | `reviews` | Rating bintang 1 sampai 5 dan komentar pembeli setelah transaksi selesai. | Satu ulasan per transaksi, `reviewer_id <> seller_id`. |
| 10 | `reports` | Laporan pelanggaran iklan beserta catatan dan admin penangan. | Satu pelapor hanya dapat melaporkan satu barang satu kali. |
| 11 | `notifications` | Riwayat notifikasi pengguna terkait transaksi dan moderasi barang. | Batasan tautan internal (`CHECK` jalur relatif). |
| 12 | `password_resets` | Token acak ter-hash (SHA-256) dan masa berlaku pemulihan kata sandi. | Indeks pada `token_hash`. |

### 2.4 Rancangan Antarmuka

Antarmuka PREVO mengusung konsep *Modern Campus Bulletin* yang berfokus pada keterbacaan cepat, kontras warna yang jelas, dan navigasi ringkas tanpa halaman pengantar terpisah. Pengguna yang mengakses alamat utama langsung melihat katalog barang. Komponen tampilan diseragamkan melalui tujuh berkas parsial pada `views/partials/`, yaitu `header.php`, `navbar.php`, `footer.php`, `card-item.php`, `modal-booking.php`, `pagination.php`, dan `tx-photos.php`. Seluruh ikon menggunakan SVG Heroicons v2 melalui fungsi `render_ui_icon()` dan `render_category_icon()` pada `includes/helpers.php` tanpa emoji dekoratif.

---

## Bab 3. Implementasi

### 3.1 Teknologi dan Struktur Modular

PREVO dijalankan pada PHP 8+ dengan koneksi PDO PostgreSQL yang menonaktifkan emulasi *prepared statement* (`PDO::ATTR_EMULATE_PREPARES => false`). Lapisan layanan dibagi menjadi enam kelas utama:
1. `AuthService.php` menangani pendaftaran, verifikasi email, pengelolaan OTP WhatsApp di PostgreSQL, masuk akun, atur ulang kata sandi, dan pembaruan profil.
2. `ItemService.php` menangani katalog dengan *pagination*, pencarian FTS dan *fuzzy*, CRUD barang, unggah multi-gambar, favorit, dan pelaporan barang.
3. `TransactionService.php` membungkus pemanggilan prosedur tersimpan transaksi COD, pengelolaan foto bukti privat, serta riwayat transaksi dengan validasi otorisasi.
4. `ReviewService.php` menangani validasi dan penyimpanan ulasan pasca-COD.
5. `NotificationService.php` mengambil daftar notifikasi, menghitung jumlah belum dibaca, dan menandai notifikasi telah dibaca.
6. `AdminService.php` menyajikan metrik dasbor SIM dari tiga *view* SQL, moderasi barang, penanganan laporan, pengelolaan pengguna, kategori, dan lokasi COD.

### 3.2 Implementasi Fitur Utama dan Keamanan Web

1. **Verifikasi Identitas Kampus dan OTP WhatsApp Berbasis Basis Data**
   Pendaftaran memeriksa domain email terhadap daftar `ALLOWED_EMAIL_DOMAINS` di `config/app.php`. Saat pengguna mengganti nomor WhatsApp di `auth/profil.php`, nomor baru disimpan sementara pada kolom `pending_whatsapp` beserta waktu kirim, masa berlaku 3 menit, penghitung percobaan gagal, dan batas kunci sementara. Jika pengguna gagal memverifikasi sebanyak 3 kali, sistem membatalkan perubahan dan mempertahankan nomor awal.
2. **Katalog, Pencarian FTS + Fuzzy, dan Multi-Gambar**
   Kolom `search_vector` pada tabel `items` dibentuk otomatis oleh PostgreSQL dengan bobot judul lebih tinggi dibanding deskripsi. Pengurutan relevansi memakai `ts_rank_cd`, dilengkapi pencocokan *fuzzy* `pg_trgm` pada judul agar variasi kata tetap ditemukan. Pada unggah barang (`barang/tambah.php` dan `barang/edit.php`), penjual dapat mengunggah beberapa gambar sekaligus dalam satu transaksi basis data dan menghapus foto tertentu lewat `barang/hapus_foto.php`.
3. **Alur Transaksi COD Dua Tahap dan Foto Bukti Privat**
   Saat pembeli menekan tombol pemesanan, `TransactionService::createBooking()` memanggil `CALL create_booking(...)` yang mengunci baris barang menggunakan `SELECT ... FOR UPDATE`. Penjual dapat memperbarui kesepakatan harga, lokasi COD, dan jadwal pertemuan dengan validasi waktu minimal 5 menit ke depan pada zona waktu `Asia/Jakarta`. Saat serah terima, penjual wajib mengunggah foto bukti terlebih dahulu (`confirm_seller_handover`), baru tombol konfirmasi penerimaan terbuka di sisi pembeli (`complete_transaction`). Foto bukti disimpan di `uploads/handover/` dengan nama file acak dan disajikan melalui `transaksi/foto.php` yang hanya mengizinkan pembeli, penjual, dan admin terkait.
4. **Otomasi Basis Data: Pemicu dan Pembatalan Kedaluwarsa**
   Pemicu `sync_item_status_after_transaction_update` otomatis mengubah status barang menjadi `terjual` saat transaksi selesai dan mengembalikannya menjadi `tersedia` saat transaksi dibatalkan. Tiga pemicu notifikasi (`notify_on_transaction_change`, `notify_on_item_status`, dan `notify_on_item_insert`) membuat catatan notifikasi dengan pengaman blok `EXCEPTION` agar kendala notifikasi tidak membatalkan transaksi bisnis utama. Selain itu, `config/database.php` memanggil `CALL release_expired_bookings()` secara berkala untuk membatalkan pesanan yang melewati batas 24 jam.
5. **Pengamanan Aplikasi Web**
   Seluruh formulir `POST` dilindungi oleh token CSRF (`csrf_field()` dan `verify_csrf()`), seluruh keluaran teks ke HTML disaring dengan fungsi `e()`, akses halaman terautentikasi dicek melalui `auth_guard()` yang juga memverifikasi status `is_active` secara langsung ke basis data, dan NIM pengguna lain disamarkan pada tampilan detail barang maupun profil bagi pengguna non-admin.

### 3.3 Ringkasan Pembaruan Pasca-Milestone 2 (26 November sampai 16 Desember 2026)

Setelah evaluasi Milestone 2, kami menyelesaikan lebih dari 55 commit pengembangan pada cabang `dev` untuk menyempurnakan fitur dan keamanan aplikasi:
1. Penambahan *pagination* katalog, moderasi tab riwayat serta penindakan langsung barang tayang, dan halaman manajemen pengguna admin (`admin/pengguna.php`).
2. Implementasi multi-gambar per barang (`item_images`), galeri detail produk, dan penghapusan foto satuan pada halaman edit.
3. Implementasi tabel `transaction_photos` untuk bukti foto serah terima COD privat beserta otorisasi akses di `transaksi/foto.php`.
4. Validasi jadwal pertemuan COD minimal 5 menit ke depan dan penyelarasan zona waktu `Asia/Jakarta` di PHP serta PostgreSQL.
5. Penambahan sistem notifikasi (`notifications`, `NotificationService`, halaman `notifikasi/`, dan pembaruan otomatis indikator lonceng setiap 30 detik).
6. Peningkatan pencarian barang memakai `search_vector` berbobot dan `pg_trgm`, disertai penambahan riwayat transaksi pengguna khusus admin di halaman profil.
7. Penyimpanan status OTP WhatsApp di PostgreSQL, penegakan alur verifikasi OTP bagi admin, perancangan ulang halaman profil bertab, penyeragaman ikon Heroicons v2 SVG, penyamaran NIM untuk non-admin, serta perbaikan temuan audit antarmuka Wave 1 dan Wave 2.

---

## Bab 4. Pengujian dan Evaluasi

### 4.1 Rencana dan Cakupan Pengujian

Pengujian dilakukan menggunakan metode *Black-Box Testing* pada seluruh alur utama mahasiswa dan administrator, pengujian skrip otomatis akhir ke akhir (*End-to-End*) pada lingkungan lokal, audit antarmuka lintas ukuran layar (Wave 1 dan Wave 2), serta pengujian langsung pada situs produksi `https://prevo.shop`.

### 4.2 Hasil Pengujian Fungsional Utama

| Kode | Skenario Uji | Hasil yang Diharapkan | Status |
| :-: | :--- | :--- | :---: |
| TC-01 | Registrasi dengan email non-Polinema (misalnya `@gmail.com`) | Sistem menolak pendaftaran dengan pesan validasi domain kampus. | Lulus |
| TC-02 | Registrasi dan verifikasi email serta OTP WhatsApp | Akun aktif, status verifikasi tercatat di basis data, dan dapat masuk. | Lulus |
| TC-03 | Ganti nomor WhatsApp di profil dengan 3 kali salah OTP | Perubahan dibatalkan otomatis dan nomor kembali ke nomor sebelumnya. | Lulus |
| TC-04 | Pencarian kata kunci dengan variasi ejaan (*fuzzy*) dan filter kategori | Barang relevan tampil terurut berdasarkan skor relevansi dan *pagination* berjalan. | Lulus |
| TC-05 | Unggah barang baru dengan beberapa foto | Barang tersimpan beserta galeri `item_images` dengan status `menunggu_persetujuan`. | Lulus |
| TC-06 | Moderasi admin (setujui, tolak dengan alasan, atau takedown langsung) | Status barang berubah, penjual menerima notifikasi, dan katalog langsung terbarui. | Lulus |
| TC-07 | Pemesanan barang oleh dua pengguna secara bersamaan | Hanya satu transaksi berhasil berkat `FOR UPDATE` dan `uq_active_item_transaction`. | Lulus |
| TC-08 | Penjual menjadwalkan COD dengan waktu lampau | Formulir dan prosedur basis data menolak jadwal di bawah 5 menit ke depan. | Lulus |
| TC-09 | Penjual mengonfirmasi serah terima tanpa foto bukti | Sistem menolak konfirmasi sebelum foto bukti `handover` terunggah. | Lulus |
| TC-10 | Akses langsung URL foto bukti COD oleh pengguna lain yang tidak terkait | `transaksi/foto.php` menolak akses (403/404) selain pembeli, penjual, dan admin. | Lulus |
| TC-11 | Pembeli mengonfirmasi penerimaan barang dan mengirim ulasan | Transaksi berstatus `selesai`, pemicu mengubah barang ke `terjual`, dan rating penjual terbarui. | Lulus |
| TC-12 | Pengguna non-admin melihat detail barang atau profil pengguna lain | NIM pengguna lain tampil tersamar (*masked*) dan formulir ubah profil orang lain ditolak. | Lulus |
| TC-13 | Admin menangguhkan akun pengguna melalui `admin/pengguna.php` | Sesi pengguna tertangguhkan otomatis ditolak oleh `auth_guard()`. | Lulus |
| TC-14 | Akses Dasbor SIM Admin (`admin/dashboard.php`) | Enam kartu KPI dan tiga tabel *SQL View* tampil sesuai data aktual basis data. | Lulus |

### 4.3 Catatan Perbaikan Bug dan Audit Antarmuka

Selama tahap akhir pengembangan, kami menemukan dan menyelesaikan beberapa masalah teknis penting:
1. **Selisih zona waktu jadwal COD:** Masukan `datetime-local` sempat terbaca sebagai UTC sehingga jadwal yang sudah lewat lolos validasi. Diperbaiki dengan menetapkan `Asia/Jakarta` di `config/app.php` dan `SET TIME ZONE 'Asia/Jakarta'` pada `config/database.php`.
2. **Pencarian deskripsi barang:** Pencarian sempat belum mencakup deskripsi barang secara optimal setelah penambahan *fuzzy search*. Diperbaiki pada commit `85a20a2` agar judul dan deskripsi tercakup konsisten.
3. **Alur verifikasi OTP pada akun admin dan perubahan nomor:** Dilengkapi penyimpanan status OTP di PostgreSQL (`89f9678`) dan penegakan alur verifikasi bagi akun admin (`9c5d35b`).
4. **Privasi NIM pengguna:** NIM pengguna lain sebelumnya masih tampil utuh pada halaman detail barang dan profil. Diperbaiki dengan mekanisme penyamaran NIM pada commit `9d09c13` dan `58282c4`.
5. **Audit Antarmuka Wave 1 dan Wave 2:** Perbaikan konsistensi tombol, modal, spasi, kontras, serta tata letak responsif pada katalog, detail barang, transaksi, profil, dasbor, dan moderasi (`7e53033` dan `8b97ddc`).

### 4.4 Ketercapaian Kriteria Keberhasilan

| ID | Target | Capaian Akhir | Keterangan |
| :-: | :--- | :--- | :---: |
| KR-01 | Seluruh fitur inti berjalan tanpa galat fatal | Seluruh 14 skenario pengujian fungsional lulus dan aplikasi telah didemonstrasikan. | Tercapai |
| KR-02 | Kueri berparameter, proteksi CSRF, dan integritas PostgreSQL | PDO *native prepared statements*, CSRF, 12 tabel, 7 prosedur, 8 pemicu, dan penyimpanan foto privat aktif. | Tercapai |
| KR-03 | Antarmuka responsif di desktop dan seluler | Audit UI Wave 1 dan Wave 2 selesai diterapkan dengan ikon seragam Heroicons v2 SVG. | Tercapai |
| KR-04 | Aplikasi berjalan daring pada domain publik | Aplikasi aktif di `https://prevo.shop` dan kode terkelola di GitHub. | Tercapai |

---

## Bab 5. Pengelolaan Proyek dan Penutup

### 5.1 Realisasi Pengerjaan Proyek

Pengembangan PREVO dilaksanakan selama 16 minggu dalam tiga fase utama:
1. **Minggu 1 sampai 8 (Inisiasi, Perancangan, dan Milestone 1):** Perumusan masalah, *Project Charter*, *Team Charter*, *Scope Statement*, WBS, perancangan ERD PostgreSQL, dan desain awal antarmuka.
2. **Minggu 9 sampai 12 (Implementasi Inti dan Milestone 2):** Percepatan pembangunan modul autentikasi, katalog, transaksi COD, ulasan, dan dasbor SIM admin, disertai penyusunan *Resource Plan*, *RACI Matrix*, jadwal jalur kritis (CPM), dan rencana anggaran.
3. **Minggu 13 sampai 16 (Penyempurnaan, Keamanan, Publikasi, dan Presentasi Akhir):** Penambahan multi-gambar, foto bukti serah terima privat, notifikasi otomatis, pencarian FTS + *fuzzy*, OTP WhatsApp berbasis PostgreSQL, manajemen pengguna admin, audit UI Wave 1 dan Wave 2, publikasi daring di `prevo.shop`, serta demonstrasi akhir di kelas pada 16 Desember 2026.

### 5.2 Kontribusi Anggota Tim

| Nama Anggota | NIM | Peran | Lingkup Kontribusi Utama |
| :--- | :---: | :--- | :--- |
| Reyhandhika Zikri Prijadi | 254107020219 | Project Manager dan QA | Koordinasi jadwal dan WBS tim, penyusunan dokumen manajemen proyek, perencanaan pengujian, dan dokumentasi laporan. |
| Muhammad Fauzi Fadillah | 254107020085 | Frontend Developer | Pengembangan antarmuka responsif Tailwind CSS v4, katalog dan *pagination*, profil bertab, halaman transaksi, manajemen pengguna, ikon SVG, dan perbaikan audit UI. |
| Achmad Pradita Dwi Firmansyah | 254107020130 | Backend Developer dan DB Architect | Perancangan skema PostgreSQL 12 tabel, prosedur tersimpan, pemicu notifikasi, multi-gambar, foto bukti COD privat, pencarian FTS + *fuzzy*, OTP WhatsApp di basis data, dan publikasi server `prevo.shop`. |
| L.G Adama Vito | 254107020047 | UI/UX Designer | Perancangan tata letak antarmuka, alur pengalaman pengguna transaksi COD, dan evaluasi kesesuaian tampilan. |

### 5.3 Kesimpulan

Kami telah merancang, membangun, menguji, dan memublikasikan aplikasi web **PREVO** pada alamat `https://prevo.shop` sebagai wadah jual beli barang bekas khusus mahasiswa Politeknik Negeri Malang. Seluruh fungsi inti yang direncanakan telah berjalan dan saling terintegrasi, mulai dari pembatasan pendaftaran email kampus, verifikasi OTP WhatsApp berbasis PostgreSQL, katalog dengan pencarian FTS dan *fuzzy*, pengunggahan multi-gambar, transaksi COD dua tahap dengan penguncian stok serta bukti foto privat, notifikasi otomatis, hingga panel pengelolaan dan pelaporan admin SIM.

### 5.4 Pelajaran dan Saran Pengembangan

Dari pengerjaan proyek ini, kami belajar bahwa memisahkan logika antarmuka, layanan PHP, dan aturan integritas di tingkat basis data PostgreSQL membuat pengembangan paralel oleh beberapa anggota jauh lebih terarah dan aman dari kerusakan data. Penerapan batas ruang lingkup sejak awal juga membantu tim fokus menyelesaikan fitur inti hingga layak tayang.

Sebagai catatan keterbatasan saat ini, pembaruan notifikasi masih menggunakan penarikan berkala (*polling*) setiap 30 detik dan komunikasi pembeli dengan penjual masih diarahkan ke aplikasi WhatsApp di luar situs. Untuk pengembangan selanjutnya, kami menyarankan penambahan notifikasi waktu nyata (*push notification* atau *WebSocket*), fitur percakapan langsung di dalam aplikasi, serta sistem migrasi basis data bertahap (*incremental migrations*) untuk mempermudah pembaruan di lingkungan produksi.

---

## Lampiran

### A. Tautan Eksternal Proyek

| No | Keterangan | Tautan |
| :-: | :--- | :--- |
| 1 | Aplikasi Web Aktif (Produksi) | [https://prevo.shop](https://prevo.shop) |
| 2 | Repositori Kode Sumber GitHub | [https://github.com/Fauziiiiii/PREVO](https://github.com/Fauziiiiii/PREVO) |
| 3 | Dokumentasi Utama Repositori | [README.md](README.md) |
| 4 | Skema Basis Data PostgreSQL | [db/prevo_schema.sql](db/prevo_schema.sql) |

### B. Deklarasi Penggunaan Kecerdasan Buatan (AI)

| Bagian yang Dibantu | Alat yang Digunakan | Tujuan dan Verifikasi Tim |
| :--- | :--- | :--- |
| Audit antarmuka dan perapian tata letak CSS | Asisten pengkodean AI | Mengidentifikasi ketidakkonsistenan spasi, kontras, dan ikon. Seluruh perubahan ditinjau dan diuji langsung oleh tim pada peramban. |
| Saran struktur kode dan optimasi kueri SQL | Asisten pengkodean AI | Membantu penulisan kueri pencarian FTS, indeks, dan penanganan galat. Seluruh kode divalidasi dan diuji di PostgreSQL lokal serta server produksi. |
| Penyuntingan bahasa dokumentasi dan laporan | Asisten penulisan AI | Merapikan struktur kalimat agar baku, ringkas, dan bebas kesalahan ketik. Seluruh fakta dan angka dicocokkan langsung dengan berkas aktual proyek. |
