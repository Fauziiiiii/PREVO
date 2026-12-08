<?php
// ============================================================
//  PREVO - Service Notifikasi (in-app)
//  Baris notifikasi dibuat oleh trigger database; service ini hanya membaca dan menandai dibaca.
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

class NotificationService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = get_db();
    }

    /** Jumlah notifikasi yang belum dibaca (dipakai ikon lonceng di setiap halaman) */
    public function unreadCount(int $userId): int
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = FALSE");
        $stmt->execute(['uid' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    /** Daftar berhalaman, terbaru dulu */
    public function paginate(int $userId, int $page = 1, int $perPage = 20): array
    {
        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = :uid");
        $stmt->execute(['uid' => $userId]);
        $total = (int)$stmt->fetchColumn();
        $pages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $pages);

        $stmt = $this->db->prepare(
            "SELECT id, type, title, body, link, is_read, created_at
             FROM notifications WHERE user_id = :uid
             ORDER BY created_at DESC, id DESC
             LIMIT :limit OFFSET :offset"
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /**
     * Tandai satu notifikasi dibaca. Hanya milik pengguna itu sendiri.
     * Mengembalikan link tujuan, atau null bila notifikasi tidak ada / bukan miliknya.
     */
    public function markRead(int $id, int $userId): ?string
    {
        $stmt = $this->db->prepare(
            "UPDATE notifications SET is_read = TRUE
             WHERE id = :id AND user_id = :uid
             RETURNING COALESCE(link, '')"
        );
        $stmt->execute(['id' => $id, 'uid' => $userId]);
        $row = $stmt->fetchColumn();
        return $row === false ? null : (string)$row;
    }

    public function markAllRead(int $userId): int
    {
        $stmt = $this->db->prepare("UPDATE notifications SET is_read = TRUE WHERE user_id = :uid AND is_read = FALSE");
        $stmt->execute(['uid' => $userId]);
        return $stmt->rowCount();
    }
}