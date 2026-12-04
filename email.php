<?php
/*
 * email.php - pengaturan SMTP dan fungsi pengiriman kode OTP.
 * Sertakan dengan: require 'email.php';
 *
 * CARA MEMAKAI GMAIL (gratis):
 *  1. Aktifkan "Verifikasi 2 Langkah" di akun Google yang akan dipakai mengirim.
 *  2. Buka https://myaccount.google.com/apppasswords lalu buat "Sandi aplikasi" (16 huruf).
 *  3. Isi SMTP_USER dengan alamat Gmail tersebut dan SMTP_PASS dengan sandi aplikasi itu
 *     (BUKAN sandi login Gmail biasa).
 *
 * JANGAN membagikan file ini atau mengunggahnya ke GitHub karena berisi sandi.
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

require_once __DIR__ . '/phpmailer/Exception.php';
require_once __DIR__ . '/phpmailer/PHPMailer.php';
require_once __DIR__ . '/phpmailer/SMTP.php';

/* ---------- ISI BAGIAN INI ---------- */
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);                          // 587 = STARTTLS, 465 = SSL
define('SMTP_USER', 'bolanonton076@gmail.com');        // alamat pengirim
define('SMTP_PASS', 'xqdjplhhohgfazam');    // sandi aplikasi
define('SMTP_FROM', SMTP_USER);
define('SMTP_FROM_NAMA', defined('NAMA_SITUS') ? NAMA_SITUS : 'TorangCoding');

// true = tampilkan alasan gagal kirim di halaman (untuk uji coba). Ubah ke false saat situs dipublikasikan.
define('EMAIL_DEBUG', true);
/* ------------------------------------ */

// Aturan OTP
define('OTP_BERLAKU',    600); // detik (10 menit)
define('OTP_MAKS_SALAH', 5);   // salah memasukkan kode sebelum harus kirim ulang
define('OTP_JEDA_KIRIM', 60);  // detik antar pengiriman ulang
define('OTP_MAKS_KIRIM', 5);   // total pengiriman per pendaftaran

/** Buat kode 6 digit yang aman secara kriptografis. */
function buat_otp() {
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

/** Cek sederhana apakah domain email benar-benar ada (punya MX atau A record). */
function domain_email_valid($email) {
    $pos = strrpos($email, '@');
    if ($pos === false) return false;
    $domain = substr($email, $pos + 1);
    if (!function_exists('checkdnsrr')) return true; // tidak bisa dicek, anggap lolos
    return checkdnsrr($domain . '.', 'MX') || checkdnsrr($domain . '.', 'A');
}

/** Samarkan email untuk ditampilkan: sa***@gmail.com */
function samarkan_email($email) {
    $bagian = explode('@', $email, 2);
    if (count($bagian) !== 2) return $email;
    $u = $bagian[0];
    return substr($u, 0, min(2, strlen($u))) . str_repeat('*', max(1, strlen($u) - 2)) . '@' . $bagian[1];
}

/** Kirim email lewat SMTP. Mengembalikan true/false; alasan gagal ada di $galat. */
function kirim_email($ke, $nama, $subjek, $html, $teks, &$galat = '') {
    if (SMTP_USER === 'emailanda@gmail.com' || SMTP_PASS === 'sandi-aplikasi-16-huruf') {
        $galat = 'SMTP belum diisi. Buka email.php lalu isi SMTP_USER dan SMTP_PASS.';
        return false;
    }
    $m = new PHPMailer(true);
    try {
        $m->isSMTP();
        $m->Host       = SMTP_HOST;
        $m->SMTPAuth   = true;
        $m->Username   = SMTP_USER;
        $m->Password   = SMTP_PASS;
        $m->SMTPSecure = (SMTP_PORT == 465) ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $m->Port       = SMTP_PORT;
        $m->CharSet    = 'UTF-8';
        $m->Timeout    = 15;

        $m->setFrom(SMTP_FROM, SMTP_FROM_NAMA);
        $m->addAddress($ke, $nama);
        $m->isHTML(true);
        $m->Subject = $subjek;
        $m->Body    = $html;
        $m->AltBody = $teks;
        $m->send();
        return true;
    } catch (MailException $e) {
        $galat = $m->ErrorInfo ?: $e->getMessage();
        error_log('Gagal kirim email: ' . $galat);
        return false;
    }
}

/** Kirim kode OTP verifikasi pendaftaran. */
function kirim_otp($email, $nama, $otp, &$galat = '') {
    $situs   = e(SMTP_FROM_NAMA);
    $menit   = (int)(OTP_BERLAKU / 60);
    $subjek  = $otp . ' adalah kode verifikasi ' . SMTP_FROM_NAMA;
    $html = '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:480px;margin:auto;padding:24px;color:#212736">'
          . '<h2 style="margin:0 0 12px">Verifikasi email Anda</h2>'
          . '<p>Halo ' . e($nama) . ', gunakan kode berikut untuk menyelesaikan pendaftaran di ' . $situs . ':</p>'
          . '<p style="font-size:34px;font-weight:700;letter-spacing:8px;background:#f4f5f9;padding:14px;text-align:center;border-radius:8px;margin:18px 0">' . e($otp) . '</p>'
          . '<p>Kode berlaku ' . $menit . ' menit. Jangan berikan kode ini kepada siapa pun.</p>'
          . '<p style="color:#5d6579;font-size:13px">Jika Anda tidak merasa mendaftar, abaikan email ini.</p>'
          . '</div>';
    $teks = "Halo $nama,\n\nKode verifikasi " . SMTP_FROM_NAMA . " Anda: $otp\nBerlaku $menit menit. Jangan berikan kode ini kepada siapa pun.\n\nJika Anda tidak merasa mendaftar, abaikan email ini.";
    return kirim_email($email, $nama, $subjek, $html, $teks, $galat);
}
