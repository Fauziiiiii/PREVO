<?php
/**
 * WhatsAppService — kirim OTP WhatsApp via Fonnte (https://api.fonnte.com/send).
 * Token dibaca dari config/secrets.php: define('FONNTE_TOKEN', '...');
 * Jika token belum diisi → mode simulasi (OTP tampil di halaman, dicatat di log).
 */
class WhatsAppService
{
    private string $token;

    public function __construct()
    {
        $this->token = defined('FONNTE_TOKEN') ? FONNTE_TOKEN : '';
    }

    public function isEnabled(): bool
    {
        return $this->token !== '';
    }

    /**
     * Kirim pesan WA. $target = nomor format internasional tanpa '+' (mis. 6281234567890).
     * Return ['success' => bool, 'error' => ?string]
     */
    public function send(string $target, string $message): array
    {
        if (!$this->isEnabled()) {
            error_log('[WhatsAppService] SIMULASI (FONNTE_TOKEN belum diisi): ke=' . $target);
            return ['success' => false, 'error' => 'fonnte_not_configured'];
        }

        $ch = curl_init('https://api.fonnte.com/send');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => ['Authorization: ' . $this->token],
            CURLOPT_POSTFIELDS     => http_build_query([
                'target'      => $target,
                'message'     => $message,
                'countryCode' => '62',
            ]),
        ]);
        $res   = curl_exec($ch);
        $http  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err   = curl_error($ch);
        curl_close($ch);

        if ($res === false) {
            error_log('[WhatsAppService] curl gagal: ' . $err);
            return ['success' => false, 'error' => 'curl: ' . $err];
        }
        $json = json_decode($res, true);
        if ($http !== 200 || empty($json['status'])) {
            error_log('[WhatsAppService] API gagal HTTP ' . $http . ': ' . substr((string)$res, 0, 200));
            return ['success' => false, 'error' => 'fonnte: ' . ($json['reason'] ?? ('HTTP ' . $http))];
        }
        return ['success' => true, 'error' => null];
    }

    /**
     * Kirim OTP verifikasi WhatsApp (template pesan).
     */
    public function sendOtp(string $targetWa, string $otp, int $ttlMinutes): array
    {
        $msg = "*PREVO Polinema* 🎓\n\n"
             . "Kode verifikasi WhatsApp kamu:\n"
             . "*{$otp}*\n\n"
             . "Berlaku {$ttlMinutes} menit. Jangan bagikan kode ini ke siapa pun, termasuk pihak yang mengaku admin PREVO.";
        return $this->send($targetWa, $msg);
    }
}
