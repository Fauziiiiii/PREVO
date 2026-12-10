# Laporan Progress PREVO Setelah Milestone 2

**Proyek:** PREVO (PREloved Value & Opportunity), Kelompok 3 PBL, TI-2G, Politeknik Negeri Malang
**Periode:** 26 November 2026 s.d. 9 Desember 2026 (minggu ini)

---

## 1. Ringkasan

| Item                                    | Nilai                                                                                            |
| --------------------------------------- | ------------------------------------------------------------------------------------------------ |
| Total commit (tanpa merge) sejak 26 Nov | **49** (7 oleh Fauziiiiii pada 26 Nov, 42 oleh praditadf pada 27 Nov s.d. 9 Des)                 |
| Fitur utama yang ditambahkan            | 7 (lihat bagian 2)                                                                               |
| Posisi terakhir                         | Semua digabung ke **`dev`** lewat Pull Request #23 (9 Des). Branch `main` masih di commit 25 Nov |

**Tindak lanjut:** menggabungkan `dev` ke `main` setelah verifikasi akhir.

## 2. Pekerjaan per Fitur

### 2.1 Manajemen admin dan katalog (26 Nov)

- Footer dinamis sesuai status login (`f79bdeb`).
- Ikon kategori berupa SVG dengan pemilih preset di panel admin (`ca40ae2`).
- **Pagination katalog** dengan partial yang dapat dipakai ulang (`4c68a44`).
- **Moderasi:** tab riwayat, tampilan barang yang ditolak di laporan, moderasi langsung barang yang sudah tayang (`17fa302`).
- **Manajemen pengguna admin:** aktivasi manual, tombol suspend, pembuatan akun admin (`e685d14`).
- Perapian repo: abaikan file konfigurasi agen AI, hapus emote (`fedb131`, `6df6d42`).

### 2.2 Multi-gambar per barang (27 Nov, 6 Des)

- Unggah beberapa foto sekaligus dengan penanganan error dan transaksi database (`8e44921`, `841671b`).
- Galeri foto di halaman detail (`180a4fa`).
- Tabel `item_images` di schema (`09d5d6d`).
- Halaman edit: tampilan beberapa foto dan hapus foto satu per satu (`0ce95c2`, `2a0d07e`).
- Perbaikan sintaks `DROP TABLE` pada schema (`89c3208`) dan perapian file migrasi (`bccb8ee`).

### 2.3 Perbaikan transaksi dan jadwal COD (30 Nov, 2 Des, 8 Des)

- Perbaikan nama tabel pada query transaksi kedaluwarsa (`cea6cab`, `c3228b9`).
- Validasi jadwal COD dan prosedur `disable_transaction_expiry` (`72e6947`).
- Waktu COD tidak boleh di masa lalu: batas minimum pada form dan pengecekan di database (minimal 5 menit ke depan) (`a7a6828`).
- **Zona waktu default Asia/Jakarta** di aplikasi dan koneksi database (`d80e576`). Tanpa ini, waktu dari `datetime-local` bisa dibaca sebagai UTC sehingga waktu yang sudah lewat lolos validasi.

### 2.4 Foto bukti serah terima COD (6 Des)

- Tabel `transaction_photos` dengan satu foto per jenis per transaksi, yaitu `handover` (penjual) dan `receipt` (pembeli) (`cdce055`).
- **Foto wajib dari penjual** sebelum konfirmasi serah terima; penegakannya berlapis di PHP dan di prosedur database (`5ff782d`, `b00a436`, `ed0e03b`).
- Unggah foto **privat**: nama file acak, tidak dapat diakses langsung lewat URL (`0489b3c`, `bdd53a1`, `91b23ba`).
- Penyajian foto lewat `transaksi/foto.php` dengan pengecekan hak akses: hanya pembeli, penjual, dan admin (`dcad924`).
- Tautan foto di riwayat transaksi (`e0578f6`).

### 2.5 Notifikasi (8–9 Des)

- Tabel `notifications` dan trigger otomatis untuk booking baru, transaksi selesai atau batal, serah terima, perubahan jadwal atau harga COD, serta persetujuan atau penolakan barang (`e0730b8`).
- `NotificationService`, halaman daftar notifikasi, dan penandaan dibaca (`4fbce2b`, `d8e2e3f`, `8f65dea`).
- Ikon lonceng di navbar dengan jumlah belum dibaca dan penyegaran otomatis tiap 30 detik (`c39c992`, `85f95e2`, `d839230`).
- **Pengaman:** kegagalan notifikasi tidak boleh membatalkan transaksi bisnis (blok `EXCEPTION` pada fungsi notifikasi dan trigger). Tautan notifikasi dibatasi ke alamat internal.

### 2.6 Pencarian (8–9 Des)

- **Full-text search** dengan kolom `search_vector` (judul berbobot A, deskripsi berbobot D), indeks GIN, dan urutan berdasarkan `ts_rank_cd` (`af5e92c`, `8d22377`).
- **Pencarian fuzzy** dengan `pg_trgm` agar kata varian seperti "nabrak" ditemukan oleh kata "tabrak" tanpa daftar sinonim manual (`f50f0a4`, `0a2ea0f`).
- `ILIKE` dipertahankan untuk kata parsial, nama kategori, dan lokasi.

### 2.7 Riwayat transaksi pada profil, khusus admin (9 Des)

- Admin dapat melihat riwayat pembelian dan penjualan pengguna, lengkap dengan lawan transaksi, harga, lokasi COD, status, dan foto bukti (`525ae53`, `9f91c0b`).
- Tautan **"Profil & Transaksi"** pada daftar pengguna admin (`774b6fb`).
- Tab default menyesuaikan data yang ada (jual atau beli) (`0ae39b1`).
- **Pembedaan otorisasi:**

| Peran                       | Akses di halaman profil                                              |
| --------------------------- | -------------------------------------------------------------------- |
| Tamu                        | Diarahkan ke login                                                   |
| Pengguna, profil sendiri    | Ubah kontak, lihat kontak privat                                     |
| Pengguna, profil orang lain | Hanya barang aktif dan ulasan                                        |
| Admin                       | Seperti pengguna, ditambah riwayat transaksi (hanya baca) dan kontak |

- Perubahan profil orang lain ditolak untuk semua peran, termasuk admin.

## 3. Kontribusi

| Anggota          | Peran    | Lingkup                                                                                                                                                              |
| ---------------- | -------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Fauziiiiii       | Frontend | Pagination katalog, moderasi, manajemen pengguna, perapian UI (26 Nov)                                                                                               |
| praditadf (Adit) | Backend  | Multi-gambar, foto bukti COD, validasi jadwal dan zona waktu, notifikasi, pencarian FTS dan fuzzy, riwayat transaksi admin (27 Nov s.d. 9 Des) |
