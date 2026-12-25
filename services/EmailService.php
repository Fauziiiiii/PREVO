<?php
/**
 * EmailService — kirim email via SMTP domain sendiri (Brevo, dll).
 * Kredensial dibaca dari config/secrets.php (JANGAN COMMIT).
 * Kalau secrets tidak ada / SMTP_USER kosong → mode simulasi: email dicatat di log, tanpa error.
 */
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

class EmailService
{
    private bool $enabled;

    public function __construct()
    {
        $this->enabled = defined('SMTP_HOST') && defined('SMTP_USER') && SMTP_USER !== '';
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Kirim email HTML. Return ['success' => bool, 'error' => ?string]
     */
    public function send(string $toEmail, string $toName, string $subject, string $htmlBody): array
    {
        if (!$this->enabled) {
            error_log('[EmailService] SIMULASI (SMTP belum dikonfig): ke=' . $toEmail . ' subjek=' . $subject);
            return ['success' => false, 'error' => 'smtp_not_configured'];
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->Port       = SMTP_PORT ?? 587;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USER;
            $mail->Password   = SMTP_PASS;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom(MAIL_FROM ?? SMTP_USER, MAIL_FROM_NAME ?? 'PREVO');
            $mail->addAddress($toEmail, $toName);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = strip_tags(str_replace(['<br>', '</p>'], ["\n", "\n\n"], $htmlBody));

            $mail->send();
            return ['success' => true, 'error' => null];
        } catch (\Throwable $e) {
            error_log('[EmailService] gagal kirim ke ' . $toEmail . ': ' . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Email verifikasi pendaftaran PREVO (HTML, tema katalog).
     */
    public function sendVerificationEmail(string $toEmail, string $toName, string $verifyUrl): array
    {
        $subject = 'Aktivasi Akun PREVO Anda';
        $html = <<<HTML
<div style="max-width:520px;margin:0 auto;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
  <div style="background:#0f172a;padding:20px 24px;border-radius:12px 12px 0 0;">
    <span style="color:#ffffff;font-size:20px;font-weight:800;">PRE<span style="color:#34d399;">VO</span></span>
  </div>
  <div style="border:1px solid #e2e8f0;border-top:none;border-radius:0 0 12px 12px;padding:24px;">
    <h2 style="margin:0 0 12px;font-size:18px;">Halo {$toName}, selamat datang di PREVO! 🎓</h2>
    <p style="font-size:14px;line-height:1.6;color:#334155;">
      Terima kasih telah mendaftar di PREVO — marketplace barang bekas khusus mahasiswa Polinema.
      Klik tombol di bawah untuk mengaktifkan akun Anda:
    </p>
    <p style="text-align:center;margin:24px 0;">
      <a href="{$verifyUrl}" style="background:#059669;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 28px;border-radius:10px;display:inline-block;">
        Aktivasi Akun Sekarang
      </a>
    </p>
    <p style="font-size:12px;color:#64748b;line-height:1.6;">
      Atau salin tautan berikut ke browser:<br>
      <span style="word-break:break-all;color:#059669;">{$verifyUrl}</span>
    </p>
    <p style="font-size:12px;color:#64748b;">
      Tautan berlaku selama 24 jam. Jika Anda tidak merasa mendaftar, abaikan email ini.
    </p>
  </div>
</div>
HTML;
        return $this->send($toEmail, $toName, $subject, $html);
    }

    /**
     * Email reset kata sandi (HTML).
     */
    public function sendPasswordResetEmail(string $toEmail, string $toName, string $resetUrl): array
    {
        $subject = 'Reset Kata Sandi PREVO Anda';
        $html = <<<HTML
<div style="max-width:520px;margin:0 auto;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
  <div style="background:#0f172a;padding:20px 24px;border-radius:12px 12px 0 0;">
    <span style="color:#ffffff;font-size:20px;font-weight:800;">PRE<span style="color:#34d399;">VO</span></span>
  </div>
  <div style="border:1px solid #e2e8f0;border-top:none;border-radius:0 0 12px 12px;padding:24px;">
    <h2 style="margin:0 0 12px;font-size:18px;">Halo {$toName}, permintaan reset kata sandi</h2>
    <p style="font-size:14px;line-height:1.6;color:#334155;">
      Kami menerima permintaan untuk mengatur ulang kata sandi akun PREVO Anda.
      Klik tombol di bawah untuk membuat kata sandi baru:
    </p>
    <p style="text-align:center;margin:24px 0;">
      <a href="{$resetUrl}" style="background:#0f172a;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 28px;border-radius:10px;display:inline-block;">
        Atur Ulang Kata Sandi
      </a>
    </p>
    <p style="font-size:12px;color:#64748b;line-height:1.6;">
      Atau salin tautan berikut ke browser:<br>
      <span style="word-break:break-all;color:#059669;">{$resetUrl}</span>
    </p>
    <p style="font-size:12px;color:#64748b;">
      Tautan hanya berlaku 1 jam dan dapat dipakai sekali. Jika Anda tidak meminta reset ini, abaikan email ini — kata sandi Anda tidak berubah.
    </p>
  </div>
</div>
HTML;
        return $this->send($toEmail, $toName, $subject, $html);
    }
}
