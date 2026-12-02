<?php
// ============================================================
//  PREVO - Service Pengelolaan & Katalog Barang
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

class ItemService
{
    private PDO $db;
    private const MAX_IMAGES = 5;

    public function __construct()
    {
        $this->db = get_db();
    }

    /**
     * Membangun klausa WHERE dan parameter untuk filter katalog barang publik
     */
    private function buildCatalogWhere(array $filters = []): array {
        $where = " WHERE i.status IN ('tersedia', 'booking')";
        $params = [];

        // Filter Kategori
        if (!empty($filters['category_id']) && is_numeric($filters['category_id'])) {
            $where .= " AND i.category_id = :cat_id";
            $params['cat_id'] = (int)$filters['category_id'];
        }

        // Filter Kondisi
        if (!empty($filters['condition']) && in_array($filters['condition'], ['baru', 'bekas_baik', 'bekas_rusak'])) {
            $where .= " AND i.condition = :condition";
            $params['condition'] = $filters['condition'];
        }

        // Filter Pencarian Teks (FTS)
        if (!empty($filters['q'])) {
            $term = trim($filters['q']);
            $where .= " AND (
                to_tsvector('simple', i.title || ' ' || i.description) @@ plainto_tsquery('simple', :query_fts)
                OR i.title ILIKE :query_like
                OR c.name ILIKE :query_like
                OR i.location_info ILIKE :query_like
            )";
            $params['query_fts'] = $term;
            $params['query_like'] = '%' . $term . '%';
        }

        return ['where' => $where, 'params' => $params];
    }

    /**
     * Mengambil klausa ORDER BY untuk katalog
     */
    private function buildCatalogOrder(?string $sort): string {
        if ($sort === 'termurah') {
            return " ORDER BY (i.status = 'tersedia') DESC, i.price ASC, i.created_at DESC";
        }
        if ($sort === 'termahal') {
            return " ORDER BY (i.status = 'tersedia') DESC, i.price DESC, i.created_at DESC";
        }
        return " ORDER BY (i.status = 'tersedia') DESC, i.created_at DESC";
    }

    /**
     * Mengambil daftar barang publik untuk katalog (hanya status 'tersedia' dan 'booking')
     */
    public function getCatalogItems(array $filters = []): array {
        $built = $this->buildCatalogWhere($filters);
        $sql = "SELECT i.*, 
                       c.name AS category_name, 
                       u.name AS seller_name, 
                       u.nim  AS seller_nim,
                       u.prodi AS seller_prodi,
                       COALESCE(sr.avg_rating, 0.0) AS avg_rating,
                       COALESCE(sr.total_reviews, 0) AS total_reviews
                FROM items i
                JOIN categories c ON c.id = i.category_id
                JOIN users u      ON u.id = i.seller_id
                LEFT JOIN seller_ratings sr ON sr.seller_id = u.id"
                . $built['where']
                . $this->buildCatalogOrder($filters['sort'] ?? 'terbaru');

        $stmt = $this->db->prepare($sql);
        $stmt->execute($built['params']);
        return $stmt->fetchAll();
    }

    /**
     * Mengambil daftar barang publik untuk katalog dengan pagination (LIMIT & OFFSET)
     */
    public function getCatalogPaginated(array $filters = [], int $page = 1, int $perPage = 12): array {
        $perPage = max(1, min(48, $perPage));
        $page = max(1, $page);

        $built = $this->buildCatalogWhere($filters);

        $countSql = "SELECT COUNT(*) 
                     FROM items i
                     JOIN categories c ON c.id = i.category_id
                     JOIN users u      ON u.id = i.seller_id" . $built['where'];
        $countStmt = $this->db->prepare($countSql);
        $countStmt->execute($built['params']);
        $totalItems = (int)$countStmt->fetchColumn();

        $totalPages = max(1, (int)ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT i.*, 
                       c.name AS category_name, 
                       u.name AS seller_name, 
                       u.nim  AS seller_nim,
                       u.prodi AS seller_prodi,
                       COALESCE(sr.avg_rating, 0.0) AS avg_rating,
                       COALESCE(sr.total_reviews, 0) AS total_reviews
                FROM items i
                JOIN categories c ON c.id = i.category_id
                JOIN users u      ON u.id = i.seller_id
                LEFT JOIN seller_ratings sr ON sr.seller_id = u.id"
                . $built['where']
                . $this->buildCatalogOrder($filters['sort'] ?? 'terbaru')
                . " LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($built['params'] as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items'        => $stmt->fetchAll(),
            'total_items'  => $totalItems,
            'total_pages'  => $totalPages,
            'current_page' => $page,
            'per_page'     => $perPage,
        ];
    }

    /**
     * Mengambil detail satu barang secara lengkap
     */
    public function getItemDetail(int $itemId, bool $includeDeleted = false): ?array {
        $statusFilter = $includeDeleted ? "" : " AND i.status <> 'dihapus'";
        $sql = "SELECT i.*, 
                       c.name AS category_name, 
                       u.id   AS seller_id,
                       u.name AS seller_name, 
                       u.nim  AS seller_nim,
                       u.jurusan AS seller_jurusan,
                       u.prodi AS seller_prodi,
                       u.whatsapp AS seller_whatsapp,
                       u.instagram AS seller_instagram,
                       u.telegram AS seller_telegram,
                       mod_u.name AS moderator_name,
                       COALESCE(sr.avg_rating, 0.0) AS avg_rating,
                       COALESCE(sr.total_reviews, 0) AS total_reviews
                FROM items i
                JOIN categories c ON c.id = i.category_id
                JOIN users u      ON u.id = i.seller_id
                LEFT JOIN users mod_u ON mod_u.id = i.approved_by
                LEFT JOIN seller_ratings sr ON sr.seller_id = u.id
                WHERE i.id = :id" . $statusFilter;

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $itemId]);
        $item = $stmt->fetch();

        if (!$item) {
            return null;
        }

        // Multi-gambar: foto dari item_images, cover (items.image_url) selalu pertama
        $stmtImgs = $this->db->prepare(
            "SELECT path FROM item_images WHERE item_id = :id ORDER BY sort_order ASC, id ASC"
        );
        $stmtImgs->execute(['id' => $itemId]);
        $images = $stmtImgs->fetchAll(PDO::FETCH_COLUMN);

        $mainPath = $item['image_url'] ?? null;
        if ($mainPath && !in_array($mainPath, $images)) {
            array_unshift($images, $mainPath);
        }
        $item['images'] = $images;

        return $item;
    }

    /**
     * Mengambil seluruh master kategori
     */
    public function getCategories(): array
    {
        $stmt = $this->db->query("SELECT c.*, COUNT(i.id) FILTER (WHERE i.status = 'tersedia') AS active_count
                                  FROM categories c
                                  LEFT JOIN items i ON i.category_id = c.id
                                  GROUP BY c.id
                                  ORDER BY c.name ASC");
        return $stmt->fetchAll();
    }

    /**
     * Mengambil daftar titik lokasi COD yang aktif untuk dropdown formulir
     */
    public function getActiveLocations(): array
    {
        $stmt = $this->db->query("SELECT id, name FROM cod_locations WHERE is_active = TRUE ORDER BY name ASC");
        return $stmt->fetchAll();
    }

    /**
     * Memeriksa apakah barang di-bookmark pengguna
     */
    public function isFavorited(int $userId, int $itemId): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM favorites WHERE user_id = :uid AND item_id = :iid");
        $stmt->execute(['uid' => $userId, 'iid' => $itemId]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Toggle bookmark barang
     */
    public function toggleFavorite(int $userId, int $itemId): bool
    {
        if ($this->isFavorited($userId, $itemId)) {
            $stmt = $this->db->prepare("DELETE FROM favorites WHERE user_id = :uid AND item_id = :iid");
            $stmt->execute(['uid' => $userId, 'iid' => $itemId]);
            return false; // Dihapus dari favorit
        } else {
            $stmt = $this->db->prepare("INSERT INTO favorites (user_id, item_id) VALUES (:uid, :iid) ON CONFLICT DO NOTHING");
            $stmt->execute(['uid' => $userId, 'iid' => $itemId]);
            return true; // Ditambahkan ke favorit
        }
    }

    /**
     * Mengambil daftar barang favorit user
     */
    public function getUserFavorites(int $userId): array
    {
        $sql = "SELECT i.*, 
                       c.name AS category_name, 
                       u.name AS seller_name, 
                       COALESCE(sr.avg_rating, 0.0) AS avg_rating,
                       COALESCE(sr.total_reviews, 0) AS total_reviews
                FROM favorites f
                JOIN items i ON i.id = f.item_id
                JOIN categories c ON c.id = i.category_id
                JOIN users u ON u.id = i.seller_id
                LEFT JOIN seller_ratings sr ON sr.seller_id = u.id
                WHERE f.user_id = :uid AND i.status <> 'dihapus'
                ORDER BY f.created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Pelaporan barang pelanggaran
     */
    public function reportItem(int $reporterId, int $itemId, string $reason, string $description): array
    {
        if (empty($reason)) {
            return ['success' => false, 'error' => 'Alasan pelaporan wajib dipilih.'];
        }

        try {
            $stmt = $this->db->prepare("INSERT INTO reports (reporter_id, item_id, reason, description, status)
                                        VALUES (:rid, :iid, :reason, :desc, 'pending')
                                        ON CONFLICT (reporter_id, item_id) 
                                        DO UPDATE SET reason = EXCLUDED.reason, description = EXCLUDED.description, updated_at = NOW()");
            $stmt->execute([
                'rid'    => $reporterId,
                'iid'    => $itemId,
                'reason' => $reason,
                'desc'   => $description
            ]);
            return ['success' => true];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal mengirim laporan: ' . $e->getMessage()];
        }
    }

    /**
     * Mengambil seluruh listing milik penjual tertentu (termasuk pending & ditolak)
     */
    public function getSellerItems(int $sellerId): array
    {
        $sql = "SELECT i.*, c.name AS category_name
                FROM items i
                JOIN categories c ON c.id = i.category_id
                WHERE i.seller_id = :sid AND i.status <> 'dihapus'
                ORDER BY i.created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['sid' => $sellerId]);
        return $stmt->fetchAll();
    }

    /**
     * Menambah listing barang baru (status awal: 'menunggu_persetujuan').
     * $files = $_FILES['photo'] (array multi-file) atau null.
     */
    public function createItem(int $sellerId, array $data, ?array $files = null): array
    {
        $title = trim($data['title'] ?? '');
        $categoryId = (int)($data['category_id'] ?? 0);
        $price = (float)($data['price'] ?? 0);
        $condition = $data['condition'] ?? '';
        $description = trim($data['description'] ?? '');
        $locationInfo = trim($data['location_info'] ?? '');

        if (empty($title) || empty($categoryId) || $price < 0 || empty($condition) || empty($description)) {
            return ['success' => false, 'error' => 'Mohon lengkapi seluruh informasi barang dengan benar.'];
        }

        if (!in_array($condition, ['baru', 'bekas_baik', 'bekas_rusak'])) {
            return ['success' => false, 'error' => 'Kondisi barang tidak valid.'];
        }

        // Upload & simpan multi-foto DULU (foto pertama = cover)
        // Dilakukan sebelum insert agar error upload tidak meninggalkan item tanpa foto
        $uploadedPaths = [];
        if ($files && !empty($files['name']) && is_array($files['name'])) {
            foreach ($files['name'] as $i => $name) {
                $single = [
                    'name'     => $files['name'][$i]     ?? '',
                    'type'     => $files['type'][$i]     ?? '',
                    'tmp_name' => $files['tmp_name'][$i] ?? '',
                    'error'    => $files['error'][$i]    ?? UPLOAD_ERR_NO_FILE,
                    'size'     => $files['size'][$i]     ?? 0,
                ];
                if ($single['error'] !== UPLOAD_ERR_OK || $single['tmp_name'] === '') {
                    continue;
                }

                $up = upload_item_photo($single);
                if (!$up['success']) {
                    return ['success' => false, 'error' => $up['error']];
                }
                $uploadedPaths[] = $up['path'];
            }
        }

        if (count($uploadedPaths) > self::MAX_IMAGES) {
            // Hapus file yang sudah terlanjur diupload
            foreach ($uploadedPaths as $p) {
                @unlink(ROOT_PATH . '/' . $p);
            }
            return ['success' => false, 'error' => 'Maksimal ' . self::MAX_IMAGES . ' foto per barang.'];
        }

        $imageUrl = $uploadedPaths[0] ?? null;

        $sql = "INSERT INTO items (
                    seller_id, category_id, title, description, price, condition, 
                    location_info, image_url, status
                ) VALUES (
                    :sid, :cid, :title, :desc, :price, :cond, 
                    :loc, :img, 'menunggu_persetujuan'
                ) RETURNING id";

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'sid'   => $sellerId,
                'cid'   => $categoryId,
                'title' => $title,
                'desc'  => $description,
                'price' => $price,
                'cond'  => $condition,
                'loc'   => $locationInfo,
                'img'   => $imageUrl
            ]);
            $itemId = $stmt->fetchColumn();

            if ($itemId && $uploadedPaths) {
                $stmtImg = $this->db->prepare(
                    "INSERT INTO item_images (item_id, path, sort_order) VALUES (?, ?, ?)"
                );
                foreach ($uploadedPaths as $i => $p) {
                    $stmtImg->execute([$itemId, $p, $i + 1]);
                }
            }

            return ['success' => true, 'item_id' => $itemId];
        } catch (PDOException $e) {
            // Gagal DB → bersihkan file yang sudah terlanjur diupload
            foreach ($uploadedPaths as $p) {
                @unlink(ROOT_PATH . '/' . $p);
            }
            return ['success' => false, 'error' => 'Gagal menyimpan barang: ' . $e->getMessage()];
        }
    }

    /**
     * Update barang milik penjual. Status selalu reset ke 'menunggu_persetujuan'
     * dan foto baru di-append (tidak menimpa foto lama).
     */
    public function updateItem(int $itemId, int $sellerId, array $data, ?array $files = null): array
    {
        $current = $this->getItemDetail($itemId);
        if (!$current || (int)$current['seller_id'] !== $sellerId) {
            return ['success' => false, 'error' => 'Anda tidak memiliki hak akses untuk mengedit barang ini.'];
        }

        if ($current['status'] === 'terjual' || $current['status'] === 'dihapus' || $current['status'] === 'booking') {
            return ['success' => false, 'error' => 'Saat ini barang tidak dapat diubah.'];
        }

        $title = trim($data['title'] ?? '');
        $categoryId = (int)($data['category_id'] ?? 0);
        $price = (float)($data['price'] ?? 0);
        $condition = $data['condition'] ?? '';
        $description = trim($data['description'] ?? '');
        $locationInfo = trim($data['location_info'] ?? '');

        if (empty($title) || empty($categoryId) || $price < 0 || empty($condition) || empty($description)) {
            return ['success' => false, 'error' => 'Mohon lengkapi seluruh kolom wajib.'];
        }

        // Upload foto tambahan (append, tidak menimpa yang lama)
        $newPaths = [];
        if ($files && !empty($files['name']) && is_array($files['name'])) {
            foreach ($files['name'] as $i => $name) {
                $single = [
                    'name'     => $files['name'][$i]     ?? '',
                    'type'     => $files['type'][$i]     ?? '',
                    'tmp_name' => $files['tmp_name'][$i] ?? '',
                    'error'    => $files['error'][$i]    ?? UPLOAD_ERR_NO_FILE,
                    'size'     => $files['size'][$i]     ?? 0,
                ];
                if ($single['error'] !== UPLOAD_ERR_OK || $single['tmp_name'] === '') {
                    continue;
                }

                $up = upload_item_photo($single);
                if (!$up['success']) {
                    return ['success' => false, 'error' => $up['error']];
                }
                $newPaths[] = $up['path'];
            }
        }

        // Batasi total: existing + new <= MAX_IMAGES
        $stmtCount = $this->db->prepare("SELECT COUNT(*) FROM item_images WHERE item_id = ?");
        $stmtCount->execute([$itemId]);
        $existingCount = (int)$stmtCount->fetchColumn();
        if ($existingCount + count($newPaths) > self::MAX_IMAGES) {
            foreach ($newPaths as $p) {
                @unlink(ROOT_PATH . '/' . $p);
            }
            return ['success' => false, 'error' => 'Total foto maksimal ' . self::MAX_IMAGES . '. Barang ini sudah memiliki ' . $existingCount . ' foto.'];
        }

        // State machine: edit apa pun → kembali ke review admin
        $newStatus = 'menunggu_persetujuan';
        $rejectionReason = null;

        try {
            $this->db->beginTransaction();

            $sql = "UPDATE items 
                    SET title = :title, 
                        category_id = :cid, 
                        price = :price, 
                        condition = :cond, 
                        description = :desc, 
                        location_info = :loc, 
                        status = :status, 
                        rejection_reason = :rej,
                        updated_at = NOW()
                    WHERE id = :id AND seller_id = :sid";

            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'title'  => $title,
                'cid'    => $categoryId,
                'price'  => $price,
                'cond'   => $condition,
                'desc'   => $description,
                'loc'    => $locationInfo,
                'status' => $newStatus,
                'rej'    => $rejectionReason,
                'id'     => $itemId,
                'sid'    => $sellerId
            ]);

            // Simpan foto baru (append)
            if ($newPaths) {
                $stmtMax = $this->db->prepare(
                    "SELECT COALESCE(MAX(sort_order), 0) FROM item_images WHERE item_id = ?"
                );
                $stmtMax->execute([$itemId]);
                $nextSort = (int)$stmtMax->fetchColumn() + 1;

                $stmtImg = $this->db->prepare(
                    "INSERT INTO item_images (item_id, path, sort_order) VALUES (?, ?, ?)"
                );
                foreach ($newPaths as $i => $p) {
                    $stmtImg->execute([$itemId, $p, $nextSort + $i]);
                }

                // Kalau barang belum punya cover → foto baru pertama jadi cover
                if (empty($current['image_url'])) {
                    $stmtCover = $this->db->prepare("UPDATE items SET image_url = :img WHERE id = :id");
                    $stmtCover->execute(['img' => $newPaths[0], 'id' => $itemId]);
                }
            }

            $this->db->commit();
            return ['success' => true, 'new_status' => $newStatus];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            // Bersihkan file yang gagal tersimpan
            foreach ($newPaths as $p) {
                @unlink(ROOT_PATH . '/' . $p);
            }
            return ['success' => false, 'error' => 'Gagal memperbarui barang: ' . $e->getMessage()];
        }
    }

    /**
     * Soft-delete barang (status 'dihapus') + hapus file fisik foto-fotonya.
     */
     public function deleteItem(int $itemId, int $sellerId): array {
        $current = $this->getItemDetail($itemId, true);
        if (!$current || (int)$current['seller_id'] !== $sellerId) {
            return ['success' => false, 'error' => 'Anda tidak memiliki hak akses untuk menghapus barang ini.'];
        }

        if ($current['status'] === 'booking') {
            return ['success' => false, 'error' => 'Barang yang sedang dalam proses booking tidak dapat dihapus. Batalkan booking terlebih dahulu.'];
        }

        try {
            $stmt = $this->db->prepare("UPDATE items SET status = 'dihapus', updated_at = NOW() WHERE id = :id AND seller_id = :sid");
            $stmt->execute(['id' => $itemId, 'sid' => $sellerId]);

            $this->deleteItemImageFiles($itemId);

            $stmtDel = $this->db->prepare("DELETE FROM item_images WHERE item_id = :id");
            $stmtDel->execute(['id' => $itemId]);

            return ['success' => true];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal menghapus barang: ' . $e->getMessage()];
        }
    }

    /**
     * Proses array $_FILES multi-file ("photo[]"), upload & simpan ke item_images.
     * Foto pertama yang berhasil = cover (dipakai untuk items.image_url).
     */
    private function saveItemImages(int $itemId, ?array $files, int $startSort = 1): array
    {
        if (empty($files) || empty($files['name']) || !is_array($files['name'])) {
            return ['success' => true, 'cover' => null, 'saved' => 0];
        }

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM item_images WHERE item_id = ?");
        $stmt->execute([$itemId]);
        $existing = (int)$stmt->fetchColumn();
        $room = max(0, self::MAX_IMAGES - $existing);
        if ($room === 0) {
            return ['success' => false, 'error' => 'Maksimal ' . self::MAX_IMAGES . ' foto per barang.'];
        }

        $saved = 0;
        $cover = null;
        $fileCount = count($files['name']);

        for ($i = 0; $i < $fileCount && $saved < $room; $i++) {
            $single = [
                'name'     => $files['name'][$i]     ?? '',
                'type'     => $files['type'][$i]     ?? '',
                'tmp_name' => $files['tmp_name'][$i] ?? '',
                'error'    => $files['error'][$i]    ?? UPLOAD_ERR_NO_FILE,
                'size'     => $files['size'][$i]     ?? 0,
            ];

            if ($single['error'] !== UPLOAD_ERR_OK || $single['tmp_name'] === '') {
                continue;
            }

            $up = upload_item_photo($single);
            if (!$up['success']) {
                continue;
            }

            $sort = $startSort + $saved;
            $stmtImg = $this->db->prepare(
                "INSERT INTO item_images (item_id, path, sort_order) VALUES (?, ?, ?)"
            );
            $stmtImg->execute([$itemId, $up['path'], $sort]);

            if ($saved === 0) {
                $cover = $up['path'];
            }
            $saved++;
        }

        return ['success' => true, 'cover' => $cover, 'saved' => $saved];
    }

    /**
     * Hapus file fisik semua foto milik barang (URL eksternal di-skip).
     */
    private function deleteItemImageFiles(int $itemId): void
    {
        $stmt = $this->db->prepare("SELECT path FROM item_images WHERE item_id = ?");
        $stmt->execute([$itemId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $path) {
            if ($path !== '' && !str_starts_with($path, 'http')) {
                @unlink(ROOT_PATH . '/' . ltrim($path, '/'));
            }
        }
    }
}
