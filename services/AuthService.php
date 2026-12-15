<?php
// ============================================================
//  PREVO - Service Autentikasi & Verifikasi Mahasiswa
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';

class AuthService
{
    public const OTP_RESEND_COOLDOWN_SECONDS = 30;
    public const OTP_TTL_SECONDS             = 180; // 3 menit masa berlaku kode OTP
    public const OTP_MAX_ATTEMPTS            = 3;   // Maksimal 3 kali salah input OTP
    public const OTP_LOCKOUT_SECONDS         = 120; // 2 menit jeda tunggu setelah gagal 3x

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
                    is_active, verification_token, whatsapp_otp,
                    whatsapp_otp_sent_at, whatsapp_otp_expires_at, whatsapp_otp_attempts
                ) VALUES (
                    :nim, :email, :name, :password, :jurusan, :prodi, :whatsapp, :phone, 'mahasiswa',
                    FALSE, :token, :otp,
                    NOW(), NOW() + (:ttl || ' seconds')::INTERVAL, 0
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
                'otp'      => $whatsappOtp,
                'ttl'      => self::OTP_TTL_SECONDS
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
     * Mengambil status terkini proses verifikasi OTP WhatsApp (berbasis jam server PostgreSQL)
     */
    public function getWhatsAppOtpState(int $userId): ?array
    {
        $sql = "SELECT id, whatsapp, pending_whatsapp, whatsapp_verified_at, whatsapp_otp,
                       whatsapp_otp_attempts,
                       COALESCE(GREATEST(0, CEIL(EXTRACT(EPOCH FROM (whatsapp_otp_expires_at - NOW())))), 0)::INT AS expires_in,
                       COALESCE(GREATEST(0, CEIL(EXTRACT(EPOCH FROM ((whatsapp_otp_sent_at + (:cooldown || ' seconds')::INTERVAL) - NOW())))), 0)::INT AS resend_in,
                       COALESCE(GREATEST(0, CEIL(EXTRACT(EPOCH FROM (whatsapp_otp_locked_until - NOW())))), 0)::INT AS locked_in
                FROM users
                WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'id'       => $userId,
            'cooldown' => self::OTP_RESEND_COOLDOWN_SECONDS,
        ]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $attempts = (int)($row['whatsapp_otp_attempts'] ?? 0);
        $isPendingChange = !empty($row['pending_whatsapp']);
        $targetWa = $isPendingChange ? $row['pending_whatsapp'] : ($row['whatsapp'] ?? '');
        $needsVerification = empty($row['whatsapp_verified_at']) || $isPendingChange;

        return [
            'id'                 => (int)$row['id'],
            'whatsapp'           => $row['whatsapp'] ?? '',
            'pending_whatsapp'   => $row['pending_whatsapp'] ?: null,
            'target_wa'          => $targetWa,
            'is_verified'        => !empty($row['whatsapp_verified_at']),
            'is_pending_change'  => $isPendingChange,
            'needs_verification' => $needsVerification,
            'otp'                => $row['whatsapp_otp'] ?: null,
            'attempts'           => $attempts,
            'max_attempts'       => self::OTP_MAX_ATTEMPTS,
            'remaining_attempts' => max(0, self::OTP_MAX_ATTEMPTS - $attempts),
            'expires_in'         => (int)$row['expires_in'],
            'resend_in'          => (int)$row['resend_in'],
            'locked_in'          => (int)$row['locked_in'],
            'is_expired'         => empty($row['whatsapp_otp']) || ((int)$row['expires_in'] <= 0),
            'is_locked'          => ((int)$row['locked_in'] > 0),
        ];
    }

    /**
     * Verifikasi kode OTP WhatsApp (mendukung registrasi baru & staged ganti nomor,
     * lengkap dengan cek TTL, limit gagal 3x, rollback otomatis ke nomor awal, & lockout)
     */
    public function verifyWhatsAppOtp(int $userId, string $otp): array
    {
        $state = $this->getWhatsAppOtpState($userId);
        if (!$state) {
            return ['success' => false, 'error' => 'Pengguna tidak ditemukan.'];
        }

        if (!$state['needs_verification']) {
            return ['success' => true, 'already_verified' => true];
        }

        // 1. Cek apakah sedang dalam masa lockout akibat gagal 3x sebelumnya
        if ($state['is_locked']) {
            return [
                'success'   => false,
                'locked'    => true,
                'locked_in' => $state['locked_in'],
                'error'     => 'Terlalu banyak percobaan OTP gagal. Silakan tunggu ' . $state['locked_in'] . ' detik sebelum mencoba lagi.'
            ];
        }

        // 2. Cek apakah kode OTP belum tersedia atau sudah melewati batas waktu (TTL)
        if ($state['is_expired']) {
            return [
                'success' => false,
                'expired' => true,
                'error'   => 'Kode OTP sudah kedaluwarsa. Silakan klik "Kirim Ulang OTP" untuk mendapatkan kode baru.'
            ];
        }

        // 3. Bandingkan kode OTP secara aman (constant-time comparison)
        $submittedOtp = trim($otp);
        if (!hash_equals((string)$state['otp'], $submittedOtp)) {
            $newAttempts = $state['attempts'] + 1;

            if ($newAttempts >= self::OTP_MAX_ATTEMPTS) {
                if ($state['is_pending_change']) {
                    // Rollback otomatis ke nomor WA awal + hentikan proses + lockout sementara
                    $rollback = $this->db->prepare("UPDATE users
                                                    SET pending_whatsapp = NULL,
                                                        whatsapp_otp = NULL,
                                                        whatsapp_otp_sent_at = NULL,
                                                        whatsapp_otp_expires_at = NULL,
                                                        whatsapp_otp_attempts = 0,
                                                        whatsapp_otp_locked_until = NOW() + (:lockout || ' seconds')::INTERVAL,
                                                        updated_at = NOW()
                                                    WHERE id = :id");
                    $rollback->execute([
                        'lockout' => self::OTP_LOCKOUT_SECONDS,
                        'id'      => $userId
                    ]);

                    if (isset($_SESSION['user']) && $_SESSION['user']['id'] == $userId) {
                        $_SESSION['user']['pending_whatsapp'] = null;
                    }

                    $lockMinutes = (int)ceil(self::OTP_LOCKOUT_SECONDS / 60);
                    return [
                        'success'     => false,
                        'rolled_back' => true,
                        'locked'      => true,
                        'error'       => 'Gagal memasukkan kode OTP sebanyak ' . self::OTP_MAX_ATTEMPTS . ' kali. Perubahan nomor WhatsApp dibatalkan dan dikembalikan ke nomor awal Anda (+' . $state['whatsapp'] . '). Anda dapat mencoba lagi setelah ' . $lockMinutes . ' menit.'
                    ];
                }

                // Registrasi baru (belum punya nomor lama terverifikasi): hanguskan OTP + lockout
                $lockStmt = $this->db->prepare("UPDATE users
                                                SET whatsapp_otp = NULL,
                                                    whatsapp_otp_expires_at = NULL,
                                                    whatsapp_otp_attempts = 0,
                                                    whatsapp_otp_locked_until = NOW() + (:lockout || ' seconds')::INTERVAL,
                                                    updated_at = NOW()
                                                WHERE id = :id");
                $lockStmt->execute([
                    'lockout' => self::OTP_LOCKOUT_SECONDS,
                    'id'      => $userId
                ]);

                $lockMinutes = (int)ceil(self::OTP_LOCKOUT_SECONDS / 60);
                return [
                    'success'   => false,
                    'locked'    => true,
                    'locked_in' => self::OTP_LOCKOUT_SECONDS,
                    'error'     => 'Gagal memasukkan kode OTP sebanyak ' . self::OTP_MAX_ATTEMPTS . ' kali. Kode OTP dihanguskan demi keamanan. Silakan tunggu ' . $lockMinutes . ' menit untuk meminta kode baru.'
                ];
            }

            // Belum mencapai batas: catat jumlah gagal ke DB
            $incStmt = $this->db->prepare("UPDATE users
                                           SET whatsapp_otp_attempts = :attempts,
                                               updated_at = NOW()
                                           WHERE id = :id");
            $incStmt->execute([
                'attempts' => $newAttempts,
                'id'       => $userId
            ]);

            $remaining = self::OTP_MAX_ATTEMPTS - $newAttempts;
            return [
                'success'            => false,
                'remaining_attempts' => $remaining,
                'error'              => 'Kode OTP tidak cocok. Sisa percobaan: ' . $remaining . ' kali.'
            ];
        }

        // 4. OTP Valid -> Terapkan perubahan nomor (jika pending_whatsapp) & tandai terverifikasi
        $finalWa = $state['target_wa'];
        if ($state['is_pending_change']) {
            // Cek ulang duplikasi sesaat sebelum promosi nomor baru (mencegah race condition)
            $localWa = '0' . substr($finalWa, 2);
            $checkDup = $this->db->prepare("SELECT id FROM users
                                            WHERE (whatsapp = :wa OR whatsapp = :local_wa OR phone = :wa OR phone = :local_wa)
                                              AND id <> :id");
            $checkDup->execute([
                'wa'       => $finalWa,
                'local_wa' => $localWa,
                'id'       => $userId
            ]);
            if ($checkDup->fetch()) {
                return ['success' => false, 'error' => 'Nomor WhatsApp baru ini sudah digunakan oleh akun mahasiswa lain.'];
            }

            $update = $this->db->prepare("UPDATE users
                                          SET whatsapp = :wa,
                                              phone = :phone,
                                              pending_whatsapp = NULL,
                                              whatsapp_verified_at = NOW(),
                                              whatsapp_otp = NULL,
                                              whatsapp_otp_sent_at = NULL,
                                              whatsapp_otp_expires_at = NULL,
                                              whatsapp_otp_attempts = 0,
                                              whatsapp_otp_locked_until = NULL,
                                              updated_at = NOW()
                                          WHERE id = :id");
            $update->execute([
                'wa'    => $finalWa,
                'phone' => $finalWa,
                'id'    => $userId
            ]);
        } else {
            $update = $this->db->prepare("UPDATE users
                                          SET whatsapp_verified_at = NOW(),
                                              whatsapp_otp = NULL,
                                              whatsapp_otp_sent_at = NULL,
                                              whatsapp_otp_expires_at = NULL,
                                              whatsapp_otp_attempts = 0,
                                              whatsapp_otp_locked_until = NULL,
                                              updated_at = NOW()
                                          WHERE id = :id");
            $update->execute(['id' => $userId]);
        }

        // Perbarui sesi aktif
        if (isset($_SESSION['user']) && $_SESSION['user']['id'] == $userId) {
            $_SESSION['user']['whatsapp'] = $finalWa;
            $_SESSION['user']['pending_whatsapp'] = null;
            $_SESSION['user']['whatsapp_verified_at'] = date('c');
        }

        return [
            'success'    => true,
            'wa_updated' => $state['is_pending_change'],
            'whatsapp'   => $finalWa
        ];
    }

    /**
     * Membatalkan proses ganti nomor WA yang masih pending (kembali ke nomor lama yang terverifikasi)
     */
    public function cancelPendingWhatsAppChange(int $userId): array
    {
        $state = $this->getWhatsAppOtpState($userId);
        if (!$state) {
            return ['success' => false, 'error' => 'Pengguna tidak ditemukan.'];
        }
        if (!$state['is_pending_change']) {
            return ['success' => false, 'error' => 'Tidak ada proses perubahan nomor WhatsApp yang sedang berlangsung.'];
        }

        try {
            $stmt = $this->db->prepare("UPDATE users
                                        SET pending_whatsapp = NULL,
                                            whatsapp_otp = NULL,
                                            whatsapp_otp_sent_at = NULL,
                                            whatsapp_otp_expires_at = NULL,
                                            whatsapp_otp_attempts = 0,
                                            updated_at = NOW()
                                        WHERE id = :id");
            $stmt->execute(['id' => $userId]);

            if (isset($_SESSION['user']) && $_SESSION['user']['id'] == $userId) {
                $_SESSION['user']['pending_whatsapp'] = null;
            }

            return ['success' => true, 'whatsapp' => $state['whatsapp']];
        } catch (PDOException $e) {
            return ['success' => false, 'error' => 'Gagal membatalkan perubahan nomor WA: ' . $e->getMessage()];
        }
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
                                           whatsapp, pending_whatsapp, jurusan, prodi, whatsapp_verified_at, email_verified_at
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
            'pending_whatsapp'     => $user['pending_whatsapp'],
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
     * 2. Mahasiswa tidak dapat mengubah nomor WA selama proses verifikasi OTP aktif atau akun sedang lockout.
     * 3. Saat mahasiswa mengganti nomor WA yang sudah terverifikasi, nomor baru masuk ke pending_whatsapp
     *    (nomor lama tetap aktif sampai OTP nomor baru valid; jika gagal 3x, otomatis rollback ke nomor awal).
     */
    public function updateProfile(int $userId, array $data): array
    {
        $currentUser = $this->getUserById($userId);
        if (!$currentUser) {
            return ['success' => false, 'error' => 'Pengguna tidak ditemukan.'];
        }

        $otpState = $this->getWhatsAppOtpState($userId);
        $isStudent = (($currentUser['role'] ?? 'mahasiswa') === 'mahasiswa');
        $isWaLocked = $isStudent && ($otpState['needs_verification'] || $otpState['is_locked']);

        $whatsappRaw = trim($data['whatsapp'] ?? '');
        $instagram = trim($data['instagram'] ?? '');
        $telegram = trim($data['telegram'] ?? '');
        $cleanIg = ltrim($instagram, '@');
        $cleanTg = ltrim($telegram, '@');

        // Jika input WA dikunci pada sisi mahasiswa (belum terverifikasi / sedang pending / sedang lockout)
        if ($isWaLocked) {
            // Jika user memaksa mengirim nomor berbeda (bypass disabled di browser), tolak tegas!
            if ($whatsappRaw !== '') {
                $attemptedWa = preg_replace('/[^0-9]/', '', $whatsappRaw);
                if (str_starts_with($attemptedWa, '0')) {
                    $attemptedWa = '62' . substr($attemptedWa, 1);
                } elseif (str_starts_with($attemptedWa, '8')) {
                    $attemptedWa = '62' . $attemptedWa;
                }
                $oldWaClean = preg_replace('/[^0-9]/', '', (string)($currentUser['whatsapp'] ?? ''));

                if ($attemptedWa !== $oldWaClean) {
                    if ($otpState['is_locked']) {
                        return ['success' => false, 'error' => 'Pengubahan nomor WhatsApp sedang dikunci sementara karena percobaan OTP gagal. Silakan tunggu ' . $otpState['locked_in'] . ' detik.'];
                    }
                    if ($otpState['is_pending_change']) {
                        return ['success' => false, 'error' => 'Anda masih memiliki perubahan nomor WhatsApp (+' . $otpState['pending_whatsapp'] . ') yang menunggu verifikasi OTP. Selesaikan atau batalkan terlebih dahulu.'];
                    }
                    return ['success' => false, 'error' => 'Nomor WhatsApp tidak dapat diubah selama nomor saat ini belum diverifikasi. Silakan selesaikan verifikasi OTP terlebih dahulu.'];
                }
            }

            // Tetap izinkan pembaruan Instagram & Telegram tanpa mengganggu proses OTP
            try {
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
            } catch (PDOException $e) {
                return ['success' => false, 'error' => 'Gagal memperbarui profil: ' . $e->getMessage()];
            }
        }

        if ($whatsappRaw === '') {
            return ['success' => false, 'error' => 'Nomor WhatsApp wajib diisi.'];
        }

        // Normalisasi format nomor WhatsApp Indonesia
        $cleanWa = preg_replace('/[^0-9]/', '', $whatsappRaw);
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

        // Jika nomor berubah, periksa duplikasi di akun lain (termasuk yang sedang pending_whatsapp)
        if ($waChanged) {
            $localWa = '0' . substr($cleanWa, 2);
            $checkWa = $this->db->prepare("SELECT id FROM users 
                                           WHERE (whatsapp = :wa 
                                              OR whatsapp = :local_wa 
                                              OR phone = :wa 
                                              OR phone = :local_wa
                                              OR pending_whatsapp = :wa) 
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

        $needsWaVerification = ($waChanged && $isStudent);

        try {
            if ($needsWaVerification) {
                // Mahasiswa mengganti nomor WA: simpan di pending_whatsapp (nomor lama tetap aktif & terverifikasi!)
                $newOtp = sprintf('%06d', mt_rand(100000, 999999));

                $stmt = $this->db->prepare("UPDATE users 
                                            SET pending_whatsapp = :pending_wa,
                                                whatsapp_otp = :otp,
                                                whatsapp_otp_sent_at = NOW(),
                                                whatsapp_otp_expires_at = NOW() + (:ttl || ' seconds')::INTERVAL,
                                                whatsapp_otp_attempts = 0,
                                                instagram = :ig, 
                                                telegram = :tg,
                                                updated_at = NOW()
                                            WHERE id = :id");
                $stmt->execute([
                    'pending_wa' => $cleanWa,
                    'otp'        => $newOtp,
                    'ttl'        => self::OTP_TTL_SECONDS,
                    'ig'         => $cleanIg ?: null,
                    'tg'         => $cleanTg ?: null,
                    'id'         => $userId
                ]);

                if (isset($_SESSION['user']) && $_SESSION['user']['id'] == $userId) {
                    $_SESSION['user']['pending_whatsapp'] = $cleanWa;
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
     * Membuat ulang (resend) kode OTP WhatsApp baru dengan pengecekan lockout & cooldown server-side
     */
    public function resendWhatsAppOtp(int $userId, bool $bypassCooldown = false): array
    {
        $state = $this->getWhatsAppOtpState($userId);
        if (!$state) {
            return ['success' => false, 'error' => 'Pengguna tidak ditemukan.'];
        }

        if (!$state['needs_verification']) {
            return ['success' => false, 'error' => 'Nomor WhatsApp Anda sudah terverifikasi.'];
        }

        if ($state['is_locked']) {
            return [
                'success'   => false,
                'locked'    => true,
                'locked_in' => $state['locked_in'],
                'error'     => 'Kirim ulang OTP sedang dikunci sementara. Tunggu ' . $state['locked_in'] . ' detik lagi.'
            ];
        }

        if (!$bypassCooldown && $state['resend_in'] > 0) {
            return [
                'success'   => false,
                'resend_in' => $state['resend_in'],
                'error'     => 'Mohon tunggu ' . $state['resend_in'] . ' detik sebelum meminta kode OTP baru.'
            ];
        }

        $newOtp = sprintf('%06d', mt_rand(100000, 999999));
        try {
            $stmt = $this->db->prepare("UPDATE users 
                                        SET whatsapp_otp = :otp, 
                                            whatsapp_otp_sent_at = NOW(),
                                            whatsapp_otp_expires_at = NOW() + (:ttl || ' seconds')::INTERVAL,
                                            whatsapp_otp_attempts = 0,
                                            updated_at = NOW() 
                                        WHERE id = :id");
            $stmt->execute([
                'otp' => $newOtp,
                'ttl' => self::OTP_TTL_SECONDS,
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
