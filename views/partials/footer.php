    </main>

    <!-- Global Footer -->
    <footer class="bg-white border-t border-slate-200 mt-12 text-slate-500 text-xs py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col md:flex-row items-center justify-between gap-4">
                <div class="flex items-center gap-2">
                    <span class="font-extrabold text-slate-900 tracking-tight text-sm">PRE<span class="text-emerald-600">VO</span></span>
                    <span class="text-slate-300">|</span>
                    <span>Marketplace Barang Bekas Kampus Polinema</span>
                </div>
                <div class="flex flex-wrap items-center gap-4 text-slate-600">
                    <a href="<?= BASE_URL ?>/barang/index.php" class="hover:text-emerald-700">Katalog</a>
                    <?php if (is_logged_in()): ?>
                        <?php if (is_admin()): ?>
                            <span>•</span>
                            <a href="<?= BASE_URL ?>/admin/dashboard.php" class="hover:text-emerald-700">Dashboard SIM</a>
                            <span>•</span>
                            <a href="<?= BASE_URL ?>/admin/moderasi.php" class="hover:text-emerald-700">Moderasi</a>
                            <span>•</span>
                            <a href="<?= BASE_URL ?>/admin/pengguna.php" class="hover:text-emerald-700">Pengguna</a>
                        <?php else: ?>
                            <span>•</span>
                            <a href="<?= BASE_URL ?>/barang/tambah.php" class="hover:text-emerald-700">Jual Barang</a>
                            <span>•</span>
                            <a href="<?= BASE_URL ?>/transaksi/riwayat.php" class="hover:text-emerald-700">Transaksi</a>
                            <span>•</span>
                            <a href="<?= BASE_URL ?>/auth/profil.php" class="hover:text-emerald-700">Profil Saya</a>
                        <?php endif; ?>
                    <?php else: ?>
                        <span>•</span>
                        <a href="<?= BASE_URL ?>/auth/login.php" class="hover:text-emerald-700">Masuk Akun</a>
                        <span>•</span>
                        <a href="<?= BASE_URL ?>/auth/register.php" class="hover:text-emerald-700">Daftar Mahasiswa</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="mt-4 pt-4 border-t border-slate-100 text-center md:text-left text-[11px] text-slate-400">
                &copy; <?= date('Y') ?> PREVO Team (Kelompok 3) · D-IV Teknik Informatika · Jurusan Teknologi Informasi · Politeknik Negeri Malang.
            </div>
        </div>
    </footer>

</body>
</html>
