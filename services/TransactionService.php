<?php
// ============================================================
//  PREVO - Service Transaksi COD Atomik
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

class TransactionService {
    private PDO $db;

    public function __construct() {
        $this->db = get_db();
    }

    /**
     * Membuat transaksi booking 1-klik via Stored Procedure create_booking
     */
    public function createBooking(int $itemId, int $buyerId): array {
        try {
            $stmt = $this->db->prepare("CALL create_booking(:item_id, :buyer_id)");
            $stmt->execute([
                'item_id'  => $itemId,
                'buyer_id' => $buyerId
            ]);
            return ['success' => true];
        } catch (PDOException $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'Barang tidak tersedia')) {
                return ['success' => false, 'error' => 'Maaf, barang ini baru saja dibooking atau sudah tidak tersedia.'];
            }
            if (str_contains($msg, 'Penjual tidak dapat')) {
                return ['success' => false, 'error' => 'Anda tidak dapat membooking barang jualan Anda sendiri.'];
            }
            return ['success' => false, 'error' => 'Gagal membooking barang: ' . $msg];
        }
    }

    /**
     * Penjual memperbarui harga kesepakatan nego WhatsApp / lokasi COD
     */
    public function updateBookingDeal(int $txId, int $sellerId, float $agreedPrice, ?string $location, ?string $meetupTime): array {
        try {
            $stmt = $this->db->prepare("CALL update_booking_deal(:tx_id, :seller_id, :agreed_price, :location, :meetup_time)");
            $stmt->execute([
                'tx_id'         => $txId,
                'seller_id'     => $sellerId,
                'agreed_price'  => $agreedPrice,
                'location'      => $location ?: null,
                'meetup_time'   => $meetupTime ?: null
            ]);
            return ['success' => true];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal memperbarui kesepakatan: ' . $e->getMessage()];
        }
    }

    /**
     * Konfirmasi penyerahan barang oleh penjual (Tahap 1). Foto bukti WAJIB.
     * $file = $_FILES['photo'] (satu file). Foto dan konfirmasi disimpan dalam satu transaksi database.
     */
    public function confirmSellerHandover(int $txId, int $sellerId, ?array $file = null): array
    {
        return $this->runWithPhoto(
            'handover',
            $txId,
            $sellerId,
            $file,
            true,
            "CALL confirm_seller_handover(:tx_id, :actor_id)",
            'Gagal mengonfirmasi penyerahan barang.'
        );
    }

    /**
     * Konfirmasi penerimaan barang oleh pembeli (Tahap 2). Foto bukti OPSIONAL.
     */
    public function completeTransaction(int $txId, int $actorId, ?array $file = null): array
    {
        return $this->runWithPhoto(
            'receipt',
            $txId,
            $actorId,
            $file,
            false,
            "CALL complete_transaction(:tx_id, :actor_id)",
            'Gagal menyelesaikan transaksi.'
        );
    }

    /**
     * Simpan foto (bila ada) lalu jalankan prosedur tersimpan.
     */
    private function runWithPhoto(string $kind, int $txId, int $userId, ?array $file, bool $required, string $callSql, string $fallback): array
    {
        $hasFile = is_array($file) && ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE)) !== UPLOAD_ERR_NO_FILE;
        if (!$hasFile && $required) {
            return ['success' => false, 'error' => 'Foto bukti serah terima wajib diunggah.'];
        }

        $savedName = null;
        if ($hasFile) {
            $up = upload_private_photo($file, HANDOVER_UPLOAD_PATH);
            if (!$up['success']) {
                return ['success' => false, 'error' => $up['error']];
            }
            $savedName = $up['path'];
        }
        return $this->finalizeWithPhoto($kind, $txId, $userId, $savedName, $callSql, $fallback);
    }

    /**
     * Catat foto + panggil prosedur dalam SATU transaksi: kalau salah satu gagal, keduanya dibatalkan dan file fisik dihapus.
     */
    private function finalizeWithPhoto(string $kind, int $txId, int $userId, ?string $savedName, string $callSql, string $fallback): array
    {
        try {
            $this->db->beginTransaction();
            if ($savedName !== null) {
                $this->db->prepare(
                    "INSERT INTO transaction_photos (transaction_id, uploader_id, kind, path) VALUES (:tx, :uid, :kind, :path)"
                )->execute(['tx' => $txId, 'uid' => $userId, 'kind' => $kind, 'path' => $savedName]);
            }
            $this->db->prepare($callSql)->execute(['tx_id' => $txId, 'actor_id' => $userId]);
            $this->db->commit();
            return ['success' => true];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($savedName !== null) {
                @unlink(HANDOVER_UPLOAD_PATH . '/' . $savedName);
            }
            return ['success' => false, 'error' => $this->dbMessage($e, $fallback)];
        }
    }

    /**
     * Ambil pesan RAISE EXCEPTION dari prosedur; error lain dicatat ke log.
     */
    private function dbMessage(PDOException $e, string $fallback): string
    {
        $code = $e->errorInfo[0] ?? '';
        if ($code === 'P0001' && preg_match('/ERROR:\s+(.+?)(?:\R|$)/', (string)($e->errorInfo[2] ?? ''), $m)) {
            return $m[1];
        }
        if ($code === '23505') {
            return 'Foto bukti untuk tahap ini sudah pernah diunggah.';
        }
        error_log('[PREVO] ' . $e->getMessage());
        return $fallback;
    }

    /**
     * Data foto + pihak transaksinya, untuk pemeriksaan hak akses di transaksi/foto.php
     */
    public function getPhoto(int $photoId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT p.id, p.path, p.kind, t.buyer_id, t.seller_id
             FROM transaction_photos p JOIN transactions t ON t.id = p.transaction_id
             WHERE p.id = :id"
        );
        $stmt->execute(['id' => $photoId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Batalkan transaksi pending via Stored Procedure cancel_transaction
     */
    public function cancelTransaction(int $txId, int $actorId, ?string $reason = null): array {
        try {
            $stmt = $this->db->prepare("CALL cancel_transaction(:tx_id, :actor_id, :reason)");
            $stmt->execute([
                'tx_id'    => $txId,
                'actor_id' => $actorId,
                'reason'   => $reason ?: null
            ]);
            return ['success' => true];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal membatalkan transaksi: ' . $e->getMessage()];
        }
    }

    /**
     * Mengambil riwayat transaksi user (terpisah sebagai pembeli & penjual)
     */
    public function getUserTransactions(int $userId): array {
        $sql = "SELECT t.*, 
                       i.title AS item_title, 
                       i.image_url AS item_image,
                       i.price AS original_price,
                       c.name AS category_name,
                       buyer.name AS buyer_name,
                       buyer.whatsapp AS buyer_whatsapp,
                       buyer.nim AS buyer_nim,
                       seller.name AS seller_name,
                       seller.whatsapp AS seller_whatsapp,
                       seller.nim AS seller_nim,
                       r.id AS review_id,
                       r.rating AS review_rating,
                       (SELECT p.id FROM transaction_photos p WHERE p.transaction_id = t.id AND p.kind = 'handover') AS handover_photo_id,
                       (SELECT p.id FROM transaction_photos p WHERE p.transaction_id = t.id AND p.kind = 'receipt')  AS receipt_photo_id
                FROM transactions t
                JOIN items i ON i.id = t.item_id
                JOIN categories c ON c.id = i.category_id
                JOIN users buyer ON buyer.id = t.buyer_id
                JOIN users seller ON seller.id = t.seller_id
                LEFT JOIN reviews r ON r.transaction_id = t.id
                WHERE t.buyer_id = :uid OR t.seller_id = :uid
                ORDER BY t.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['uid' => $userId]);
        $rows = $stmt->fetchAll();

        $buying = [];
        $selling = [];

        foreach ($rows as $r) {
            if ((int)$r['buyer_id'] === $userId) {
                $buying[] = $r;
            } else {
                $selling[] = $r;
            }
        }

        return ['buying' => $buying, 'selling' => $selling];
    }

    /**
     * Mengambil detail transaksi tunggal
     */
    public function getTransactionById(int $txId): ?array {
        $sql = "SELECT t.*, 
                       i.title AS item_title, 
                       i.image_url AS item_image,
                       seller.name AS seller_name,
                       seller.whatsapp AS seller_whatsapp,
                       buyer.name AS buyer_name,
                       r.id AS review_id
                FROM transactions t
                JOIN items i ON i.id = t.item_id
                JOIN users seller ON seller.id = t.seller_id
                JOIN users buyer ON buyer.id = t.buyer_id
                LEFT JOIN reviews r ON r.transaction_id = t.id
                WHERE t.id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $txId]);
        $res = $stmt->fetch();
        return $res ?: null;
    }

    /**
     * Mengambil riwayat transaksi user dengan validasi otorisasi viewer.
     * Hanya admin atau pemilik akun sendiri yang diizinkan mengambil data ini.
     */
    public function getUserTransactionsAuthorized(int $targetUserId, array $viewer): array {
        $isAdmin = (($viewer['role'] ?? '') === 'admin');
        $isOwner = ((int)($viewer['id'] ?? 0) === $targetUserId);

        if (!$isAdmin && !$isOwner) {
            return ['authorized' => false, 'buying' => [], 'selling' => []];
        }

        $data = $this->getUserTransactions($targetUserId);
        return [
            'authorized' => true,
            'buying'     => $data['buying'],
            'selling'    => $data['selling'],
        ];
    }
}
