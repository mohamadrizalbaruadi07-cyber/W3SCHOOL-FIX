<?php
/*
 * jalankan_java.php - mengompilasi dan menjalankan kode Java dari editor "Coba sendiri".
 *
 * PERINGATAN KEAMANAN: kode Java dijalankan langsung di server dengan hak akses
 * pengguna web server. Pakai hanya di komputer lokal (XAMPP) atau untuk pengguna
 * yang dipercaya. Untuk situs publik, jalankan di sandbox terpisah (Docker tanpa
 * jaringan, Judge0, Piston, dsb.).
 */
require 'auth.php';
header('Content-Type: application/json; charset=utf-8');

const BATAS_KODE     = 20000;  // karakter
const WAKTU_KOMPILASI = 10;    // detik
const WAKTU_JALAN     = 5;     // detik
const BATAS_OUTPUT    = 20000; // byte yang dibaca dari output

function balas($ok, $output, $status = 200) {
    http_response_code($status);
    echo json_encode(['ok' => $ok, 'output' => $output], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function hapus_folder($dir) {
    if (!is_dir($dir)) return;
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..') continue;
        $p = $dir . DIRECTORY_SEPARATOR . $f;
        is_dir($p) ? hapus_folder($p) : @unlink($p);
    }
    @rmdir($dir);
}

/**
 * Jalankan perintah (array) dengan batas waktu. Output ditulis ke file agar
 * berfungsi di Windows maupun Linux. Mengembalikan [kode_keluar, output, habis_waktu].
 */
function jalankan(array $perintah, $cwd, $detik, $folder, $nama) {
    $fileOut = $folder . DIRECTORY_SEPARATOR . $nama . '.out';
    $spec = [
        0 => ['pipe', 'r'],
        1 => ['file', $fileOut, 'w'],
        2 => ['file', $fileOut, 'a'],
    ];
    $proses = @proc_open($perintah, $spec, $pipes, $cwd);
    if (!is_resource($proses)) {
        return [-1, 'Tidak bisa menjalankan "' . $perintah[0] . '". Pastikan JDK terpasang dan JDK_BIN di auth.php benar.', false];
    }
    fclose($pipes[0]); // tidak ada input

    $mulai = microtime(true);
    $kodeKeluar = -1;
    $habis = false;
    while (true) {
        $st = proc_get_status($proses);
        if (!$st['running']) {
            $kodeKeluar = $st['exitcode'];
            break;
        }
        if (microtime(true) - $mulai > $detik) {
            proc_terminate($proses);
            usleep(200000);
            if (proc_get_status($proses)['running']) {
                // paksa berhenti
                if (stripos(PHP_OS, 'WIN') === 0) {
                    @exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' 2>&1');
                } else {
                    proc_terminate($proses, 9);
                }
            }
            $habis = true;
            break;
        }
        usleep(50000);
    }
    proc_close($proses);

    $out = is_file($fileOut) ? (string)file_get_contents($fileOut, false, null, 0, BATAS_OUTPUT) : '';
    return [$kodeKeluar, $out, $habis];
}

/* ---------- validasi permintaan ---------- */
if (!sudah_login()) {
    balas(false, 'Silakan masuk dulu.', 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    balas(false, 'Metode tidak diizinkan.', 405);
}
session_write_close(); // lepas kunci sesi supaya halaman lain tidak menunggu

$data = json_decode(file_get_contents('php://input'), true);
$kode = is_array($data) ? (string)($data['kode'] ?? '') : '';

if (trim($kode) === '') {
    balas(false, 'Kode masih kosong.');
}
if (strlen($kode) > BATAS_KODE) {
    balas(false, 'Kode terlalu panjang (maksimal ' . BATAS_KODE . ' karakter).');
}
if (!preg_match('/\bclass\s+Main\b/', $kode)) {
    balas(false, 'Nama class harus Main, contoh: public class Main { ... }');
}

/* ---------- siapkan folder sementara ---------- */
$folder = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'java_' . bin2hex(random_bytes(8));
if (!mkdir($folder, 0700)) {
    balas(false, 'Gagal membuat folder sementara di server.', 500);
}

try {
    file_put_contents($folder . DIRECTORY_SEPARATOR . 'Main.java', $kode);

    // 1) kompilasi
    [$kk, $out, $habis] = jalankan(
        [JDK_BIN . 'javac', '-encoding', 'UTF-8', 'Main.java'],
        $folder, WAKTU_KOMPILASI, $folder, 'javac'
    );
    $bersih = function ($s) use ($folder) {
        return trim(str_replace([$folder . DIRECTORY_SEPARATOR, $folder . '/', $folder], '', $s));
    };
    if ($habis) {
        balas(false, 'Kompilasi terlalu lama.');
    }
    if ($kk !== 0) {
        balas(false, $bersih($out) ?: 'Kompilasi gagal.');
    }

    // 2) jalankan
    [$kk, $out, $habis] = jalankan(
        [JDK_BIN . 'java', '-Xmx128m', '-Xss512k', '-Dfile.encoding=UTF-8', '-cp', $folder, 'Main'],
        $folder, WAKTU_JALAN, $folder, 'java'
    );
    $out = $bersih($out);
    if ($habis) {
        balas(false, ($out !== '' ? $out . "\n" : '') . 'Waktu habis (' . WAKTU_JALAN . ' detik). Mungkin ada perulangan tanpa akhir.');
    }
    if ($kk !== 0) {
        balas(false, $out !== '' ? $out : 'Program berhenti dengan kode ' . $kk . '.');
    }
    balas(true, $out !== '' ? $out : '(program selesai, tidak ada output.)');
} finally {
    hapus_folder($folder);
}
