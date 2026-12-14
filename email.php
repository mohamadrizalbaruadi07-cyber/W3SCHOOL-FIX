<?php
/*
 * email.php - pengaturan Brevo HTTPS API dan fungsi pengiriman kode OTP.
 * Sertakan dengan: require 'email.php';
 */

/* ---------- PENGATURAN PENGIRIM ---------- */
define('BREVO_API_KEY', getenv('BREVO_API_KEY') ?: ''); // Mengambil otomatis dari Variables Railway
define('SMTP_FROM', 'bolanonton076@gmail.com');           // Alamat Gmail yang terdaftar di Brevo
define('SMTP_FROM_NAMA', defined('NAMA_SITUS') ? NAMA_SITUS : 'TorangCoding');

// true = tampilkan alasan gagal kirim di halaman (untuk uji coba). Ubah ke false saat situs dipublikasikan.
define('EMAIL_DEBUG', true);
/* ----------------------------------------- */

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

/** Kirim email lewat Brevo HTTPS API. Mengembalikan true/false; alasan gagal ada di $galat. */
function kirim_email($ke, $nama, $subjek, $html, $teks, &$galat = '') {
    if (empty(BREVO_API_KEY)) {
        $galat = 'BREVO_API_KEY belum diisi di Variables Railway.';
        return false;
    }
#url api jang lupa
    
    $url ='https://API. brevo.com' . '/v3/smtp/email'; #jangan lupa
    $data = [
        'sender' => [
            'name'  => SMTP_FROM_NAMA,
            'email' => SMTP_FROM
        ],
        'to' => [
            [
                'email' => $ke,
                'name'  => $nama ?: $ke
            ]
        ],
        'subject'     => $subjek,
        'htmlContent' => $html,
        'textContent' => $teks
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'accept: application/json',
        'api-key: ' . BREVO_API_KEY,
        'content-type: application/json'
    ]);

    $response = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErr) {
        $galat = 'Koneksi cURL gagal: ' . $curlErr;
        error_log('Gagal kirim email: ' . $galat);
        return false;
    }

    if ($httpCode !== 201) {
        $resData = json_decode($response, true);
        $pesanBrevo = $resData['message'] ?? $response;
        $galat = 'Brevo API Error (' . $httpCode . '): ' . $pesanBrevo;
        error_log('Gagal kirim email: ' . $galat);
        return false;
    }

    return true;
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
