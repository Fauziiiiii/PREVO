<?php
// ============================================================
//  PREVO - Service Administrator & Eksekutif SIM
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

class AdminService {
    private PDO $db;

    public function __construct() {
        $this->db = get_db();
    }

    /**
     * Mengambil ringkasan metrik KPI untuk Dashboard SIM
     */
    public function getDashboardSummary(): array {
        // Total Mahasiswa Terdaftar
        $userCount = (int)$this->db->query("SELECT COUNT(*) FROM users WHERE role = 'mahasiswa'")->fetchColumn();

        // Total Listing Aktif (Tersedia)
        $activeItems = (int)$this->db->query("SELECT COUNT(*) FROM items WHERE status = 'tersedia'")->fetchColumn();

        // Listing Menunggu Persetujuan Admin
        $pendingItems = (int)$this->db->query("SELECT COUNT(*) FROM items WHERE status = 'menunggu_persetujuan'")->fetchColumn();

        // Transaksi Selesai & Total Volume COD
        $txStats = $this->db->query("SELECT COUNT(*) AS total_selesai, COALESCE(SUM(agreed_price), 0) AS total_volume FROM transactions WHERE status = 'selesai'")->fetch();

        // Total Laporan Menunggu Ditindak (Status enum: 'pending')
        $pendingReports = (int)$this->db->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'")->fetchColumn();

        // Ringkasan Aktivitas Bulanan (View: monthly_summary)
        $monthly = $this->db->query("SELECT * FROM monthly_summary LIMIT 12")->fetchAll();

        // Statistik Transaksi per Kategori (View: category_stats)
        $categories = $this->db->query("SELECT * FROM category_stats")->fetchAll();

        // Reputasi Penjual Teratas (View: seller_ratings)
        $topSellers = $this->db->query("SELECT * FROM seller_ratings WHERE total_reviews > 0 ORDER BY avg_rating DESC, total_reviews DESC LIMIT 5")->fetchAll();

        return [
            'total_students'   => $userCount,
            'active_items'     => $activeItems,
            'pending_items'    => $pendingItems,
            'completed_tx'     => (int)($txStats['total_selesai'] ?? 0),
            'total_volume'     => (float)($txStats['total_volume'] ?? 0),
            'pending_reports'  => $pendingReports,
            'monthly_summary'  => $monthly,
            'category_stats'   => $categories,
            'top_sellers'      => $topSellers
        ];
    }

    /**
     * Mengambil daftar barang yang menunggu persetujuan (Antrean Moderasi)
     */
    public function getPendingItems(): array {
        $sql = "SELECT i.*, 
                       c.name AS category_name, 
                       u.name AS seller_name, 
                       u.nim AS seller_nim,
                       u.jurusan AS seller_jurusan,
                       u.prodi AS seller_prodi,
                       u.whatsapp AS seller_whatsapp
                FROM items i
                JOIN categories c ON c.id = i.category_id
                JOIN users u ON u.id = i.seller_id
                WHERE i.status = 'menunggu_persetujuan'
                ORDER BY i.created_at ASC";
        return $this->db->query($sql)->fetchAll();
    }

    /**
     * Mengambil hitungan status listing untuk tab moderasi admin
     */
    public function getModerationCounts(): array {
        $sql = "SELECT
                    COUNT(*) FILTER (WHERE status = 'menunggu_persetujuan') AS pending,
                    COUNT(*) FILTER (WHERE status IN ('tersedia', 'booking')) AS tayang,
                    COUNT(*) FILTER (WHERE status = 'ditolak') AS ditolak,
                    COUNT(*) FILTER (WHERE status = 'dihapus') AS dihapus
                FROM items";
        $row = $this->db->query($sql)->fetch() ?: [];
        return [
            'menunggu_persetujuan' => (int)($row['pending'] ?? 0),
            'tayang'               => (int)($row['tayang'] ?? 0),
            'ditolak'              => (int)($row['ditolak'] ?? 0),
            'dihapus'              => (int)($row['dihapus'] ?? 0),
        ];
    }

    /**
     * Mengambil daftar barang untuk moderasi berdasarkan tab status & pencarian
     */
    public function getItemsForModeration(string $tab = 'menunggu_persetujuan', string $search = ''): array {
        $sql = "SELECT i.*, 
                       c.name AS category_name, 
                       u.name AS seller_name, 
                       u.nim AS seller_nim,
                       u.jurusan AS seller_jurusan,
                       u.prodi AS seller_prodi,
                       u.whatsapp AS seller_whatsapp,
                       mod_u.name AS moderator_name
                FROM items i
                JOIN categories c ON c.id = i.category_id
                JOIN users u ON u.id = i.seller_id
                LEFT JOIN users mod_u ON mod_u.id = i.approved_by
                WHERE 1=1";
        $params = [];

        if ($tab === 'tayang') {
            $sql .= " AND i.status IN ('tersedia', 'booking')";
            $orderSql = " ORDER BY i.updated_at DESC, i.created_at DESC";
        } elseif ($tab === 'ditolak') {
            $sql .= " AND i.status = 'ditolak'";
            $orderSql = " ORDER BY COALESCE(i.approved_at, i.updated_at) DESC";
        } elseif ($tab === 'dihapus') {
            $sql .= " AND i.status = 'dihapus'";
            $orderSql = " ORDER BY i.updated_at DESC";
        } else {
            $sql .= " AND i.status = 'menunggu_persetujuan'";
            $orderSql = " ORDER BY i.created_at ASC";
        }

        $search = trim($search);
        if ($search !== '') {
            $sql .= " AND (i.title ILIKE :q OR u.name ILIKE :q OR u.nim ILIKE :q OR c.name ILIKE :q)";
            $params['q'] = '%' . $search . '%';
        }

        $stmt = $this->db->prepare($sql . $orderSql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Menyetujui barang jualan oleh admin (dari menunggu_persetujuan atau ditolak)
     */
    public function approveItem(int $itemId, int $adminId): array {
        try {
            $stmt = $this->db->prepare("UPDATE items 
                                        SET status = 'tersedia', 
                                            approved_by = :admin_id, 
                                            approved_at = NOW(), 
                                            rejection_reason = NULL,
                                            updated_at = NOW() 
                                        WHERE id = :id AND status IN ('menunggu_persetujuan', 'ditolak')");
            $stmt->execute([
                'admin_id' => $adminId,
                'id'       => $itemId
            ]);

            if ($stmt->rowCount() > 0) {
                return ['success' => true];
            }
            return ['success' => false, 'error' => 'Barang tidak ditemukan atau sudah diproses.'];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal menyetujui barang: ' . $e->getMessage()];
        }
    }

    /**
     * Menolak barang jualan dengan alasan spesifik
     */
    public function rejectItem(int $itemId, int $adminId, string $reason): array {
        $reason = trim($reason);
        if (empty($reason)) {
            return ['success' => false, 'error' => 'Alasan penolakan wajib diisi untuk edukasi mahasiswa.'];
        }

        try {
            $stmt = $this->db->prepare("UPDATE items 
                                        SET status = 'ditolak', 
                                            approved_by = :admin_id, 
                                            approved_at = NOW(), 
                                            rejection_reason = :reason,
                                            updated_at = NOW() 
                                        WHERE id = :id AND status = 'menunggu_persetujuan'");
            $stmt->execute([
                'admin_id' => $adminId,
                'reason'   => $reason,
                'id'       => $itemId
            ]);

            if ($stmt->rowCount() > 0) {
                return ['success' => true];
            }
            return ['success' => false, 'error' => 'Barang tidak ditemukan atau sudah diproses.'];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal menolak barang: ' . $e->getMessage()];
        }
    }

    /**
     * Penindakan langsung oleh Admin terhadap barang yang sudah tayang tanpa harus menunggu laporan user
     * $permanent = false -> Tarik & Minta Revisi (status = 'ditolak')
     * $permanent = true  -> Takedown Permanen (status = 'dihapus')
     */
    public function adminModerateLiveItem(int $itemId, int $adminId, string $reason, bool $permanent = false): array {
        $reason = trim($reason);
        if (empty($reason)) {
            return ['success' => false, 'error' => 'Alasan penindakan wajib diisi untuk transparansi dan audit kampus.'];
        }

        $targetStatus = $permanent ? 'dihapus' : 'ditolak';

        try {
            $this->db->beginTransaction();

            $check = $this->db->prepare("SELECT id, status FROM items WHERE id = :id FOR UPDATE");
            $check->execute(['id' => $itemId]);
            $item = $check->fetch();

            if (!$item) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Barang tidak ditemukan.'];
            }

            if ($item['status'] === 'terjual') {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Barang yang sudah terjual tidak dapat ditindak lagi.'];
            }

            if ($item['status'] === 'dihapus') {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Barang ini sudah di-takedown sebelumnya.'];
            }

            // Batalkan transaksi booking pending jika ada agar tidak menggantung
            $cancelTx = $this->db->prepare("UPDATE transactions
                                            SET status = 'dibatalkan', updated_at = NOW()
                                            WHERE item_id = :item_id AND status = 'pending'");
            $cancelTx->execute(['item_id' => $itemId]);

            // Update status item beserta catatan moderator
            $updateItem = $this->db->prepare("UPDATE items
                                              SET status = :status,
                                                  approved_by = :admin_id,
                                                  approved_at = NOW(),
                                                  rejection_reason = :reason,
                                                  updated_at = NOW()
                                              WHERE id = :id");
            $updateItem->execute([
                'status'   => $targetStatus,
                'admin_id' => $adminId,
                'reason'   => $reason,
                'id'       => $itemId
            ]);

            // Selesaikan juga laporan pending (jika kebetulan ada) untuk barang ini
            $resolveReports = $this->db->prepare("UPDATE reports
                                                  SET status = 'ditangani',
                                                      handled_by = :admin_id,
                                                      admin_note = :note,
                                                      handled_at = NOW(),
                                                      updated_at = NOW()
                                                  WHERE item_id = :item_id AND status = 'pending'");
            $resolveReports->execute([
                'admin_id' => $adminId,
                'note'     => 'Penindakan langsung admin: ' . $reason,
                'item_id'  => $itemId
            ]);

            $this->db->commit();
            return ['success' => true, 'new_status' => $targetStatus];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'error' => 'Gagal menindak barang: ' . $e->getMessage()];
        }
    }

    /**
     * Mengambil riwayat barang yang ditolak atau di-takedown oleh admin (untuk tab di admin/laporan.php)
     */
    public function getRejectedAndTakedownItems(?string $subStatus = null): array {
        $sql = "SELECT i.*,
                       c.name AS category_name,
                       u.name AS seller_name,
                       u.nim AS seller_nim,
                       u.prodi AS seller_prodi,
                       mod_u.name AS moderator_name
                FROM items i
                JOIN categories c ON c.id = i.category_id
                JOIN users u ON u.id = i.seller_id
                LEFT JOIN users mod_u ON mod_u.id = i.approved_by";

        if ($subStatus && in_array($subStatus, ['ditolak', 'dihapus'], true)) {
            $sql .= " WHERE i.status = :sub_status";
            $stmt = $this->db->prepare($sql . " ORDER BY COALESCE(i.approved_at, i.updated_at) DESC");
            $stmt->execute(['sub_status' => $subStatus]);
            return $stmt->fetchAll();
        }

        $sql .= " WHERE i.status IN ('ditolak', 'dihapus')
                  ORDER BY COALESCE(i.approved_at, i.updated_at) DESC";
        return $this->db->query($sql)->fetchAll();
    }

    /**
     * Mengambil daftar laporan pelanggaran
     */
    public function getReports(?string $statusFilter = null): array {
        $sql = "SELECT r.*, 
                       i.title AS item_title, 
                       i.image_url AS item_image,
                       i.status AS item_status,
                       reporter.name AS reporter_name,
                       reporter.nim AS reporter_nim,
                       seller.name AS seller_name,
                       seller.nim AS seller_nim,
                       admin.name AS handler_name
                FROM reports r
                JOIN items i ON i.id = r.item_id
                JOIN users reporter ON reporter.id = r.reporter_id
                JOIN users seller ON seller.id = i.seller_id
                LEFT JOIN users admin ON admin.id = r.handled_by";

        if ($statusFilter && in_array($statusFilter, ['pending', 'ditangani', 'ditolak'])) {
            $sql .= " WHERE r.status = " . $this->db->quote($statusFilter);
        }

        $sql .= " ORDER BY r.created_at DESC";
        return $this->db->query($sql)->fetchAll();
    }

    /**
     * Menangani laporan pelanggaran
     */
    public function handleReport(int $reportId, int $adminId, string $newStatus, ?string $adminNote, bool $takedownItem = false): array {
        if (!in_array($newStatus, ['ditangani', 'ditolak'])) {
            return ['success' => false, 'error' => 'Status laporan tidak valid.'];
        }

        try {
            $this->db->beginTransaction();

            // Ambil item_id dan reason laporan
            $stmt = $this->db->prepare("SELECT item_id, reason FROM reports WHERE id = :id");
            $stmt->execute(['id' => $reportId]);
            $reportRow = $stmt->fetch();

            if (!$reportRow) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Laporan tidak ditemukan.'];
            }

            $itemId = (int)$reportRow['item_id'];
            $cleanNote = trim($adminNote ?? '');

            // Update laporan
            $updateReport = $this->db->prepare("UPDATE reports 
                                                SET status = :status, 
                                                    handled_by = :admin_id, 
                                                    admin_note = :note,
                                                    handled_at = NOW(),
                                                    updated_at = NOW() 
                                                WHERE id = :id");
            $updateReport->execute([
                'status'   => $newStatus,
                'admin_id' => $adminId,
                'note'     => $cleanNote ?: null,
                'id'       => $reportId
            ]);

            // Jika pilih takedown item
            if ($takedownItem) {
                // Batalkan booking pending jika ada
                $cancelTx = $this->db->prepare("UPDATE transactions
                                                SET status = 'dibatalkan', updated_at = NOW()
                                                WHERE item_id = :item_id AND status = 'pending'");
                $cancelTx->execute(['item_id' => $itemId]);

                $takedownReason = $cleanNote !== '' ? $cleanNote : ('Takedown berdasarkan laporan: ' . $reportRow['reason']);
                $takedown = $this->db->prepare("UPDATE items 
                                                SET status = 'dihapus', 
                                                    approved_by = :admin_id,
                                                    approved_at = NOW(),
                                                    rejection_reason = :reason,
                                                    updated_at = NOW() 
                                                WHERE id = :item_id");
                $takedown->execute([
                    'admin_id' => $adminId,
                    'reason'   => $takedownReason,
                    'item_id'  => $itemId
                ]);
            }

            $this->db->commit();
            return ['success' => true];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'error' => 'Gagal memproses laporan: ' . $e->getMessage()];
        }
    }

    /**
     * Mengambil daftar master kategori beserta jumlah item
     */
    public function getCategories(): array {
        $sql = "SELECT c.*, COUNT(i.id) AS total_items
                FROM categories c
                LEFT JOIN items i ON i.category_id = c.id
                GROUP BY c.id
                ORDER BY c.name ASC";
        return $this->db->query($sql)->fetchAll();
    }

    /**
     * Menambah kategori baru
     */
    public function addCategory(string $name, ?string $description = null, ?string $icon = null): array {
        $name = trim($name);
        if (empty($name)) {
            return ['success' => false, 'error' => 'Nama kategori wajib diisi.'];
        }

        try {
            $stmt = $this->db->prepare("INSERT INTO categories (name, description, icon) VALUES (:name, :description, :icon)");
            $stmt->execute([
                'name'        => $name,
                'description' => trim($description ?? '') ?: null,
                'icon'        => trim($icon ?? '') ?: null
            ]);
            return ['success' => true];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal menambah kategori (mungkin nama sudah ada): ' . $e->getMessage()];
        }
    }

    /**
     * Memperbarui kategori
     */
    public function updateCategory(int $id, string $name, ?string $description = null, ?string $icon = null): array {
        $name = trim($name);
        if (empty($name)) {
            return ['success' => false, 'error' => 'Nama kategori wajib diisi.'];
        }

        try {
            $stmt = $this->db->prepare("UPDATE categories SET name = :name, description = :description, icon = :icon WHERE id = :id");
            $stmt->execute([
                'name'        => $name,
                'description' => trim($description ?? '') ?: null,
                'icon'        => trim($icon ?? '') ?: null,
                'id'          => $id
            ]);
            return ['success' => true];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal mengubah kategori: ' . $e->getMessage()];
        }
    }

    /**
     * Menghapus kategori (hanya jika belum ada barang)
     */
    public function deleteCategory(int $id): array {
        $count = (int)$this->db->query("SELECT COUNT(*) FROM items WHERE category_id = {$id}")->fetchColumn();
        if ($count > 0) {
            return ['success' => false, 'error' => "Kategori tidak dapat dihapus karena masih digunakan oleh {$count} barang."];
        }

        try {
            $stmt = $this->db->prepare("DELETE FROM categories WHERE id = :id");
            $stmt->execute(['id' => $id]);
            return ['success' => true];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal menghapus kategori: ' . $e->getMessage()];
        }
    }

    /**
     * Mengambil seluruh daftar master titik COD kampus
     */
    public function getLocations(): array {
        $sql = "SELECT * FROM cod_locations ORDER BY is_active DESC, name ASC";
        return $this->db->query($sql)->fetchAll();
    }

    /**
     * Menambah titik COD baru
     */
    public function addLocation(string $name): array {
        $name = trim($name);
        if (empty($name)) {
            return ['success' => false, 'error' => 'Nama titik COD tidak boleh kosong.'];
        }

        try {
            $stmt = $this->db->prepare("INSERT INTO cod_locations (name, is_active) VALUES (:name, TRUE) RETURNING id");
            $stmt->execute(['name' => $name]);
            $newId = (int)$stmt->fetchColumn();
            return ['success' => true, 'id' => $newId];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal menambah titik COD (mungkin nama lokasi sudah ada): ' . $e->getMessage()];
        }
    }

    /**
     * Memperbarui nama dan status titik COD
     */
    public function updateLocation(int $id, string $name, bool $isActive): array {
        $name = trim($name);
        if (empty($name)) {
            return ['success' => false, 'error' => 'Nama titik COD tidak boleh kosong.'];
        }

        try {
            $stmt = $this->db->prepare("UPDATE cod_locations SET name = :name, is_active = :is_active, updated_at = NOW() WHERE id = :id");
            $stmt->execute([
                'name'      => $name,
                'is_active' => $isActive ? 'true' : 'false',
                'id'        => $id
            ]);
            return ['success' => true];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal mengubah titik COD: ' . $e->getMessage()];
        }
    }

    /**
     * Mengubah status aktif/nonaktif titik COD
     */
    public function toggleLocationStatus(int $id): array {
        try {
            $stmt = $this->db->prepare("UPDATE cod_locations SET is_active = NOT is_active, updated_at = NOW() WHERE id = :id RETURNING is_active");
            $stmt->execute(['id' => $id]);
            $newStatus = (bool)$stmt->fetchColumn();
            return ['success' => true, 'new_status' => $newStatus];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal mengubah status: ' . $e->getMessage()];
        }
    }

    /**
     * Menghapus titik COD
     */
    public function deleteLocation(int $id): array {
        try {
            $stmt = $this->db->prepare("DELETE FROM cod_locations WHERE id = :id");
            $stmt->execute(['id' => $id]);
            return ['success' => true];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal menghapus lokasi: ' . $e->getMessage()];
        }
    }

    // ============================================================
    //  MANAJEMEN PENGGUNA (MAHASISWA & ADMIN)
    // ============================================================

    /**
     * Mengambil ringkasan statistik pengguna untuk halaman Manajemen Pengguna
     */
    public function getUserStatsSummary(): array {
        $sql = "SELECT
                    COUNT(*) AS total_users,
                    COUNT(*) FILTER (WHERE role = 'mahasiswa' AND is_active = TRUE) AS active_students,
                    COUNT(*) FILTER (WHERE role = 'mahasiswa' AND (email_verified_at IS NULL OR whatsapp_verified_at IS NULL)) AS unverified_students,
                    COUNT(*) FILTER (WHERE is_active = FALSE AND email_verified_at IS NOT NULL) AS suspended_users,
                    COUNT(*) FILTER (WHERE role = 'admin') AS total_admins
                FROM users";
        $row = $this->db->query($sql)->fetch() ?: [];
        return [
            'total_users'         => (int)($row['total_users'] ?? 0),
            'active_students'     => (int)($row['active_students'] ?? 0),
            'unverified_students' => (int)($row['unverified_students'] ?? 0),
            'suspended_users'     => (int)($row['suspended_users'] ?? 0),
            'total_admins'        => (int)($row['total_admins'] ?? 0),
        ];
    }

    /**
     * Mengambil daftar pengguna terpaginasi lengkap dengan metrik aktivitas
     */
    public function getUsersPaginated(array $filters = [], int $page = 1, int $perPage = 15): array {
        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);

        $where = " WHERE 1=1";
        $params = [];

        $search = trim($filters['q'] ?? '');
        if ($search !== '') {
            $where .= " AND (u.name ILIKE :q OR u.nim ILIKE :q OR u.email ILIKE :q OR u.whatsapp ILIKE :q)";
            $params['q'] = '%' . $search . '%';
        }

        if (!empty($filters['role']) && in_array($filters['role'], ['mahasiswa', 'admin'], true)) {
            $where .= " AND u.role = :role";
            $params['role'] = $filters['role'];
        }

        if (!empty($filters['jurusan'])) {
            $where .= " AND u.jurusan = :jurusan";
            $params['jurusan'] = trim($filters['jurusan']);
        }

        $status = $filters['status'] ?? '';
        if ($status === 'aktif') {
            $where .= " AND u.is_active = TRUE";
        } elseif ($status === 'suspended') {
            $where .= " AND u.is_active = FALSE AND u.email_verified_at IS NOT NULL";
        } elseif ($status === 'belum_verifikasi') {
            $where .= " AND (u.email_verified_at IS NULL OR u.whatsapp_verified_at IS NULL)";
        }

        $countSql = "SELECT COUNT(*) FROM users u" . $where;
        $countStmt = $this->db->prepare($countSql);
        $countStmt->execute($params);
        $totalItems = (int)$countStmt->fetchColumn();

        $totalPages = max(1, (int)ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT u.id, u.nim, u.email, u.name, u.jurusan, u.prodi, u.whatsapp,
                       u.role, u.is_active, u.email_verified_at, u.whatsapp_verified_at, u.created_at,
                       COALESCE(sr.avg_rating, 0.0) AS avg_rating,
                       COALESCE(sr.total_reviews, 0) AS total_reviews,
                       (SELECT COUNT(*) FROM items i WHERE i.seller_id = u.id AND i.status <> 'dihapus') AS total_items,
                       (SELECT COUNT(*) FROM transactions t WHERE (t.seller_id = u.id OR t.buyer_id = u.id) AND t.status = 'selesai') AS completed_tx,
                       (SELECT COUNT(*) FROM reports r JOIN items ri ON ri.id = r.item_id WHERE ri.seller_id = u.id) AS total_reports
                FROM users u
                LEFT JOIN seller_ratings sr ON sr.seller_id = u.id"
                . $where
                . " ORDER BY (u.role = 'admin') DESC, u.created_at DESC
                    LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'users'        => $stmt->fetchAll(),
            'total_items'  => $totalItems,
            'total_pages'  => $totalPages,
            'current_page' => $page,
            'per_page'     => $perPage,
        ];
    }

    /**
     * Suspend atau aktifkan kembali akun pengguna
     */
    public function toggleUserActive(int $targetUserId, int $adminId, bool $active): array {
        if ($targetUserId === $adminId) {
            return ['success' => false, 'error' => 'Anda tidak dapat menonaktifkan akun administrator Anda sendiri.'];
        }

        try {
            $stmt = $this->db->prepare("SELECT id, name, email_verified_at FROM users WHERE id = :id");
            $stmt->execute(['id' => $targetUserId]);
            $target = $stmt->fetch();
            if (!$target) {
                return ['success' => false, 'error' => 'Pengguna tidak ditemukan.'];
            }

            // Jika sedang disuspend padahal email belum pernah diverifikasi, pastikan email_verified_at tetap terjaga
            $upd = $this->db->prepare("UPDATE users SET is_active = :active, updated_at = NOW() WHERE id = :id");
            $upd->execute([
                'active' => $active ? 'true' : 'false',
                'id'     => $targetUserId
            ]);

            return ['success' => true, 'user_name' => $target['name']];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal memperbarui status pengguna: ' . $e->getMessage()];
        }
    }

    /**
     * Aktivasi & verifikasi manual akun mahasiswa oleh admin (bypass kendala verifikasi email / OTP WA)
     */
    public function activateUserManually(int $targetUserId, int $adminId): array {
        try {
            $stmt = $this->db->prepare("SELECT id, name FROM users WHERE id = :id");
            $stmt->execute(['id' => $targetUserId]);
            $target = $stmt->fetch();
            if (!$target) {
                return ['success' => false, 'error' => 'Pengguna tidak ditemukan.'];
            }

            $upd = $this->db->prepare("UPDATE users
                                       SET is_active = TRUE,
                                           email_verified_at = COALESCE(email_verified_at, NOW()),
                                           whatsapp_verified_at = COALESCE(whatsapp_verified_at, NOW()),
                                           pending_whatsapp = NULL,
                                           verification_token = NULL,
                                           whatsapp_otp = NULL,
                                           whatsapp_otp_sent_at = NULL,
                                           whatsapp_otp_expires_at = NULL,
                                           whatsapp_otp_attempts = 0,
                                           whatsapp_otp_locked_until = NULL,
                                           updated_at = NOW()
                                       WHERE id = :id");
            $upd->execute(['id' => $targetUserId]);

            return ['success' => true, 'user_name' => $target['name']];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal melakukan aktivasi manual: ' . $e->getMessage()];
        }
    }

    /**
     * Menambahkan akun Administrator baru secara resmi oleh admin yang sedang login
     */
    public function createAdminAccount(array $data): array {
        $nim = strtoupper(trim($data['nim'] ?? ''));
        $name = trim($data['name'] ?? '');
        $email = strtolower(trim($data['email'] ?? ''));
        $whatsapp = trim($data['whatsapp'] ?? '');
        $password = $data['password'] ?? '';
        $confirmPassword = $data['confirm_password'] ?? '';

        if ($nim === '' || $name === '' || $email === '' || $whatsapp === '' || $password === '') {
            return ['success' => false, 'error' => 'Seluruh kolom wajib diisi.'];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Format alamat email tidak valid.'];
        }

        if (strlen($password) < 8) {
            return ['success' => false, 'error' => 'Kata sandi admin minimal 8 karakter.'];
        }

        if ($password !== $confirmPassword) {
            return ['success' => false, 'error' => 'Konfirmasi kata sandi tidak cocok.'];
        }

        // Normalisasi nomor WhatsApp Indonesia
        $cleanWa = preg_replace('/[^0-9]/', '', $whatsapp);
        if (str_starts_with($cleanWa, '0')) {
            $cleanWa = '62' . substr($cleanWa, 1);
        } elseif (str_starts_with($cleanWa, '8')) {
            $cleanWa = '62' . $cleanWa;
        }
        if (!preg_match('/^628[0-9]{8,13}$/', $cleanWa)) {
            return ['success' => false, 'error' => 'Format nomor WhatsApp tidak valid (gunakan nomor seluler Indonesia aktif).'];
        }

        // Cek duplikasi ID/NIP atau Email
        $check = $this->db->prepare("SELECT id, nim, email FROM users WHERE nim = :nim OR LOWER(email) = LOWER(:email)");
        $check->execute(['nim' => $nim, 'email' => $email]);
        $existing = $check->fetch();
        if ($existing) {
            if (strtoupper($existing['nim']) === $nim) {
                return ['success' => false, 'error' => 'ID/NIP Admin "' . $nim . '" sudah terdaftar.'];
            }
            return ['success' => false, 'error' => 'Alamat email "' . $email . '" sudah digunakan.'];
        }

        try {
            $hashed = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $this->db->prepare("INSERT INTO users (
                                            nim, email, name, password, jurusan, prodi,
                                            phone, whatsapp, role, is_active,
                                            email_verified_at, whatsapp_verified_at
                                        ) VALUES (
                                            :nim, :email, :name, :password, NULL, NULL,
                                            :phone, :wa, 'admin', TRUE,
                                            NOW(), NOW()
                                        ) RETURNING id");
            $stmt->execute([
                'nim'      => $nim,
                'email'    => $email,
                'name'     => $name,
                'password' => $hashed,
                'phone'    => $cleanWa,
                'wa'       => $cleanWa
            ]);
            $newId = (int)$stmt->fetchColumn();
            return ['success' => true, 'user_id' => $newId];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal membuat akun administrator: ' . $e->getMessage()];
        }
    }
}
