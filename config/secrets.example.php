<?php
/**
 * TEMPLATE kredensial — SALIN jadi config/secrets.php lalu isi nilai aslinya.
 *
 *   cp config/secrets.example.php config/secrets.php
 *
 * config/secrets.php TIDAK di-commit ke GitHub (lihat .gitignore).
 * Ambil nilai dari:
 *  - Email : Brevo (SMTP & API → SMTP) — https://app.brevo.com
 *  - WhatsApp : Fonnte (Devices → token) — https://fonnte.com
 *  - MAIL_FROM harus sama dengan sender yang terverifikasi di Brevo.
 */

// ---------- Email (Brevo SMTP) ----------
define('SMTP_HOST', 'smtp-relay.brevo.com');
define('SMTP_PORT', 587);                      // STARTTLS
define('SMTP_USER', '');                       // xxxxxxxx@smtp-brevo.com
define('SMTP_PASS', '');                       // xsmtpsib-...
define('MAIL_FROM', 'no-reply@prevo.shop');    // sender verified
define('MAIL_FROM_NAME', 'PREVO Polinema');

// ---------- WhatsApp OTP (Fonnte) ----------
define('FONNTE_TOKEN', '');                    // kosong = mode simulasi (OTP tampil di halaman)
