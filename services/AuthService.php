<?php
// ============================================================
//  PREVO - Service Autentikasi & Verifikasi Mahasiswa
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';

class AuthService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = get_db();
    }

    /**
     * Pendaftaran mahasiswa baru
     */
    public function register(array $data): array
    {
        $nim = trim($data['nim'] ?? '');
        $email = strtolower(trim($data['email'] ?? ''));
        $name = trim($data['name'] ?? '');
        $password = $data['password'] ?? '';
        $whatsapp = trim($data['whatsapp'] ?? '');
        $jurusan = trim($data['jurusan'] ?? '');
        $prodi = trim($data['prodi'] ?? '');

        // 1. Validasi Kelengkapan
        if (empty($nim) || empty($email) || empty($name) || empty($password) || empty($whatsapp) || empty($jurusan) || empty($prodi)) {
            return ['success' => false, 'error' => 'Semua kolom wajib diisi.'];
        }

        // 2. Validasi NIM Numerik
        if (!preg_match('/^[0-9]{8,20}$/', $nim)) {
            return ['success' => false, 'error' => 'Format NIM tidak valid (harus berupa 8-20 digit angka).'];
        }

        // 3. Validasi Domain Email Kampus
        $emailParts = explode('@', $email);
        $domain = $emailParts[1] ?? '';
        if (!in_array($domain, ALLOWED_EMAIL_DOMAINS)) {
            return ['success' => false, 'error' => 'Pendaftaran dibatasi khusus email resmi Polinema (@student.polinema.ac.id atau @polinema.ac.id).'];
        }

        // 4. Validasi Format WhatsApp
        $cleanWa = preg_replace('/[^0-9]/', '', $whatsapp);
        if (str_starts_with($cleanWa, '0')) {
            $cleanWa = '62' . substr($cleanWa, 1);
        } elseif (str_starts_with($cleanWa, '8')) {
            $cleanWa = '62' . $cleanWa;
        }
        if (!preg_match('/^628[0-9]{8,13}$/', $cleanWa)) {
            return ['success' => false, 'error' => 'Format nomor WhatsApp tidak valid (harus format nomor seluler Indonesia yang aktif).'];
        }

        // 5. Cek Duplikasi NIM atau Email
        $stmt = $this->db->prepare("SELECT id, nim, email FROM users WHERE nim = :nim OR email = :email");
        $stmt->execute(['nim' => $nim, 'email' => $email]);
        $existing = $stmt->fetch();
        if ($existing) {
            if ($existing['nim'] === $nim) {
                return ['success' => false, 'error' => 'NIM ' . e($nim) . ' sudah terdaftar di sistem PREVO.'];
            }
            if ($existing['email'] === $email) {
                return ['success' => false, 'error' => 'Email ' . e($email) . ' sudah digunakan.'];
            }
        }

        // 6. Buat Hash Kata Sandi & Token Verifikasi
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
        $emailToken = bin2hex(random_bytes(32));
        $whatsappOtp = sprintf('%06d', mt_rand(100000, 999999));

        $sql = "INSERT INTO users (
                    nim, email, name, password, jurusan, prodi, whatsapp, phone, role,
                    is_active, verification_token, whatsapp_otp
                ) VALUES (
                    :nim, :email, :name, :password, :jurusan, :prodi, :whatsapp, :phone, 'mahasiswa',
                    FALSE, :token, :otp
                ) RETURNING id";

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'nim'      => $nim,
                'email'    => $email,
                'name'     => $name,
                'password' => $hashedPassword,
                'jurusan'  => $jurusan,
                'prodi'    => $prodi,
                'whatsapp' => $cleanWa,
                'phone'    => $cleanWa,
                'token'    => $emailToken,
                'otp'      => $whatsappOtp
            ]);
            $userId = $stmt->fetchColumn();

            return [
                'success'  => true,
                'user_id'  => $userId,
                'token'    => $emailToken,
                'email'    => $email,
                'name'     => $name,
                'otp'      => $whatsappOtp
            ];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal mendaftar: ' . $e->getMessage()];
        }
    }

    /**
     * Verifikasi token aktivasi email
     */
    public function verifyEmailToken(string $token): array
    {
        if (empty($token)) {
            return ['success' => false, 'error' => 'Token verifikasi tidak valid.'];
        }

        $stmt = $this->db->prepare("SELECT id, name, email, is_active FROM users WHERE verification_token = :token");
        $stmt->execute(['token' => $token]);
        $user = $stmt->fetch();

        if (!$user) {
            return ['success' => false, 'error' => 'Token verifikasi email sudah kedaluwarsa atau tidak ditemukan.'];
        }

        $update = $this->db->prepare("UPDATE users 
                                      SET is_active = TRUE, 
                                          email_verified_at = NOW(), 
                                          verification_token = NULL 
                                      WHERE id = :id");
        $update->execute(['id' => $user['id']]);

        return ['success' => true, 'name' => $user['name'], 'email' => $user['email']];
    }

    /**
     * Verifikasi kode OTP WhatsApp
     */
    public function verifyWhatsAppOtp(int $userId, string $otp): array
    {
        $stmt = $this->db->prepare("SELECT id, whatsapp_otp FROM users WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();

        if (!$user) {
            return ['success' => false, 'error' => 'Pengguna tidak ditemukan.'];
        }

        if (trim($user['whatsapp_otp'] ?? '') !== trim($otp)) {
            return ['success' => false, 'error' => 'Kode OTP tidak cocok. Silakan periksa kembali.'];
        }

        $update = $this->db->prepare("UPDATE users 
                                      SET whatsapp_verified_at = NOW(), 
                                          whatsapp_otp = NULL 
                                      WHERE id = :id");
        $update->execute(['id' => $userId]);

        // Perbarui sesi
        if (isset($_SESSION['user']) && $_SESSION['user']['id'] == $userId) {
            $_SESSION['user']['whatsapp_verified_at'] = date('c');
        }

        return ['success' => true];
    }

    /**
     * Login kredensial
     */
    public function login(string $identifier, string $password): array
    {
        $identifier = strtolower(trim($identifier));
        if (empty($identifier) || empty($password)) {
            return ['success' => false, 'error' => 'NIM/Email dan Kata Sandi wajib diisi.'];
        }

        $stmt = $this->db->prepare("SELECT id, nim, email, name, password, role, is_active, 
                                           whatsapp, jurusan, prodi, whatsapp_verified_at, email_verified_at
                                    FROM users 
                                    WHERE email = :id_email OR nim = :id_nim");
        $stmt->execute(['id_email' => $identifier, 'id_nim' => $identifier]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            return ['success' => false, 'error' => 'Kombinasi NIM/Email atau Kata Sandi salah.'];
        }

        // Cek aktivasi email vs akun disuspend oleh admin
        if (!$user['is_active']) {
            if (empty($user['email_verified_at'])) {
                return [
                    'success' => false,
                    'error'   => 'Akun Anda belum aktif. Silakan lakukan verifikasi email kampus terlebih dahulu.',
                    'need_email_verification' => true
                ];
            }
            return [
                'success' => false,
                'error'   => 'Akun Anda sedang dinonaktifkan (suspend) oleh Administrator PREVO. Silakan hubungi admin kampus untuk informasi lebih lanjut.'
            ];
        }

        // Set Sesi Pengguna
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'                   => (int)$user['id'],
            'nim'                  => $user['nim'],
            'email'                => $user['email'],
            'name'                 => $user['name'],
            'role'                 => $user['role'],
            'whatsapp'             => $user['whatsapp'],
            'jurusan'              => $user['jurusan'],
            'prodi'                => $user['prodi'],
            'whatsapp_verified_at' => $user['whatsapp_verified_at'],
            'email_verified_at'    => $user['email_verified_at']
        ];

        return ['success' => true, 'role' => $user['role']];
    }

    /**
     * Update profil kontak & data diri
     * Catatan Kebijakan PREVO:
     * 1. Nama mahasiswa terkunci pada data resmi Polinema (tidak dapat diubah di profil).
     * 2. Jika nomor WhatsApp diganti, status verifikasi WA di-reset dan wajib verifikasi ulang dengan kode OTP baru.
     */
    public function updateProfile(int $userId, array $data): array
    {
        $currentUser = $this->getUserById($userId);
        if (!$currentUser) {
            return ['success' => false, 'error' => 'Pengguna tidak ditemukan.'];
        }

        $whatsapp = trim($data['whatsapp'] ?? '');
        $instagram = trim($data['instagram'] ?? '');
        $telegram = trim($data['telegram'] ?? '');

        if (empty($whatsapp)) {
            return ['success' => false, 'error' => 'Nomor WhatsApp wajib diisi.'];
        }

        // Normalisasi format nomor WhatsApp Indonesia
        $cleanWa = preg_replace('/[^0-9]/', '', $whatsapp);
        if (str_starts_with($cleanWa, '0')) {
            $cleanWa = '62' . substr($cleanWa, 1);
        } elseif (str_starts_with($cleanWa, '8')) {
            $cleanWa = '62' . $cleanWa;
        }

        if (!preg_match('/^628[0-9]{8,13}$/', $cleanWa)) {
            return ['success' => false, 'error' => 'Format nomor WhatsApp tidak valid (harus format nomor seluler Indonesia yang aktif, contoh: 081234567890).'];
        }

        // Periksa apakah nomor WhatsApp berubah
        $oldWa = preg_replace('/[^0-9]/', '', (string)($currentUser['whatsapp'] ?? ''));
        $waChanged = ($cleanWa !== $oldWa);

        // Jika nomor berubah, periksa duplikasi di akun mahasiswa lain (format 628... maupun 08...)
        if ($waChanged) {
            $localWa = '0' . substr($cleanWa, 2);
            $checkWa = $this->db->prepare("SELECT id FROM users 
                                           WHERE (whatsapp = :wa 
                                              OR whatsapp = :local_wa 
                                              OR phone = :wa 
                                              OR phone = :local_wa) 
                                             AND id <> :id");
            $checkWa->execute([
                'wa'       => $cleanWa,
                'local_wa' => $localWa,
                'id'       => $userId
            ]);
            if ($checkWa->fetch()) {
                return ['success' => false, 'error' => 'Nomor WhatsApp sudah digunakan oleh akun mahasiswa lain.'];
            }
        }

        // Bersihkan username sosial media (buang karakter @ di depan jika ada)
        $cleanIg = ltrim(trim($instagram), '@');
        $cleanTg = ltrim(trim($telegram), '@');
        $isStudent = (($currentUser['role'] ?? 'mahasiswa') === 'mahasiswa');
        $needsWaVerification = ($waChanged && $isStudent);

        try {
            if ($needsWaVerification) {
                // Mahasiswa mengganti nomor WA: buat 6-digit OTP baru dan reset tanggal verifikasi
                $newOtp = sprintf('%06d', mt_rand(100000, 999999));

                $stmt = $this->db->prepare("UPDATE users 
                                            SET whatsapp = :wa, 
                                                phone = :phone, 
                                                whatsapp_otp = :otp,
                                                whatsapp_verified_at = NULL,
                                                instagram = :ig, 
                                                telegram = :tg,
                                                updated_at = NOW()
                                            WHERE id = :id");
                $stmt->execute([
                    'wa'    => $cleanWa,
                    'phone' => $cleanWa,
                    'otp'   => $newOtp,
                    'ig'    => $cleanIg ?: null,
                    'tg'    => $cleanTg ?: null,
                    'id'    => $userId
                ]);

                // Perbarui sesi aktif user (status WA menjadi unverified)
                if (isset($_SESSION['user']) && $_SESSION['user']['id'] == $userId) {
                    $_SESSION['user']['whatsapp'] = $cleanWa;
                    $_SESSION['user']['whatsapp_verified_at'] = null;
                }

                return [
                    'success'               => true,
                    'wa_changed'            => true,
                    'needs_wa_verification' => true,
                    'new_wa'                => $cleanWa,
                    'otp'                   => $newOtp
                ];
            } elseif ($waChanged) {
                // Akun Admin mengganti nomor WA: langsung diperbarui tanpa mengunci akses verifikasi mahasiswa
                $stmt = $this->db->prepare("UPDATE users 
                                            SET whatsapp = :wa, 
                                                phone = :phone, 
                                                whatsapp_verified_at = COALESCE(whatsapp_verified_at, NOW()),
                                                instagram = :ig, 
                                                telegram = :tg,
                                                updated_at = NOW()
                                            WHERE id = :id");
                $stmt->execute([
                    'wa'    => $cleanWa,
                    'phone' => $cleanWa,
                    'ig'    => $cleanIg ?: null,
                    'tg'    => $cleanTg ?: null,
                    'id'    => $userId
                ]);

                if (isset($_SESSION['user']) && $_SESSION['user']['id'] == $userId) {
                    $_SESSION['user']['whatsapp'] = $cleanWa;
                    if (empty($_SESSION['user']['whatsapp_verified_at'])) {
                        $_SESSION['user']['whatsapp_verified_at'] = date('c');
                    }
                }

                return [
                    'success'               => true,
                    'wa_changed'            => true,
                    'needs_wa_verification' => false,
                    'new_wa'                => $cleanWa
                ];
            } else {
                // Nomor WA tidak berubah: hanya perbarui sosmed
                $stmt = $this->db->prepare("UPDATE users 
                                            SET instagram = :ig, 
                                                telegram = :tg,
                                                updated_at = NOW()
                                            WHERE id = :id");
                $stmt->execute([
                    'ig' => $cleanIg ?: null,
                    'tg' => $cleanTg ?: null,
                    'id' => $userId
                ]);

                return [
                    'success'               => true,
                    'wa_changed'            => false,
                    'needs_wa_verification' => false
                ];
            }
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal memperbarui profil: ' . $e->getMessage()];
        }
    }

    /**
     * Membuat ulang (resend) kode OTP WhatsApp baru
     */
    public function resendWhatsAppOtp(int $userId): array
    {
        $newOtp = sprintf('%06d', mt_rand(100000, 999999));
        try {
            $stmt = $this->db->prepare("UPDATE users 
                                        SET whatsapp_otp = :otp, 
                                            whatsapp_verified_at = NULL,
                                            updated_at = NOW() 
                                        WHERE id = :id");
            $stmt->execute([
                'otp' => $newOtp,
                'id'  => $userId
            ]);

            return ['success' => true, 'otp' => $newOtp];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal mengirim ulang OTP: ' . $e->getMessage()];
        }
    }

    /**
     * Ambil data lengkap user berdasarkan ID
     */
    public function getUserById(int $userId): ?array
    {
        $stmt = $this->db->prepare("SELECT u.*, sr.avg_rating, sr.total_reviews 
                                    FROM users u
                                    LEFT JOIN seller_ratings sr ON sr.seller_id = u.id
                                    WHERE u.id = :id");
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    /**
     * Ambil data lengkap user berdasarkan Email
     */
    public function getUserByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare("SELECT u.*, sr.avg_rating, sr.total_reviews 
                                    FROM users u
                                    LEFT JOIN seller_ratings sr ON sr.seller_id = u.id
                                    WHERE LOWER(u.email) = LOWER(:email)");
        $stmt->execute(['email' => trim($email)]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    /** 
     * Ajukan reset password: buat token reset & tandai waktu kedaluwarsa (30 menit).
     */
    public function requestPasswordReset(string $email): array
    {
        $user = $this->getUserByEmail($email);

        if (!$user || (int)$user['is_active'] === 0) {
            return ['success' => true];
        }

        $token = bin2hex(random_bytes(32));
        $hashedToken = hash('sha256', $token);

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO password_resets (email, token_hash, expires_at)
                VALUES (?, ?, NOW() + INTERVAL '30 minutes')"
            );
            $stmt->execute([$email, $hashedToken]);
        } catch (PDOException $e) {
            return ['success' => true];
        }

        // Lingkungan demo PHPmailer SMTP
        return ['success' => true, 'token' => $token];
    }

    /**
     * Cek validitas token reset (ada & belum kedaluwarsa)
     */
    public function isResetTokenValid(string $token): bool
    {
        if ($token === '') return false;
        $stmt = $this->db->prepare(
            "SELECT 1 FROM password_resets
            WHERE token_hash = ? AND expires_at > NOW()"
        );
        $stmt->execute([hash('sha256', $token)]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Terapkan password baru dari token reset yang valid, lalu hapus token (pakai sekali)
     */
    public function resetPassword(string $token, string $newPassword): array
    {
        if (!$this->isResetTokenValid($token)) {
            return ['success' => false, 'error' => 'Tautan reset tidak valid atau sudah kedaluwarsa.'];
        }

        $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT);

        try {
            $stmt = $this->db->prepare(
                "SELECT email FROM password_resets
                WHERE token_hash = ? AND expires_at > NOW()"
            );
            $stmt->execute([hash('sha256', $token)]);
            $emailRow = $stmt->fetchColumn();
            if (!$emailRow) {
                return ['success' => false, 'error' => 'Token invalid/expired'];
            }

            $stmt = $this->db->prepare(
                "UPDATE users SET password = ? WHERE LOWER(email) = LOWER(?)"
            );
            $stmt->execute([$hashedPassword, $emailRow]);

            // habis dipakai: hapus semua token milik email ini
            $this->db->prepare("DELETE FROM password_resets WHERE email = ?")
                ->execute([$emailRow]);
            return ['success' => true];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal mengubah password: ' . $e->getMessage()];
        }
    }
}
