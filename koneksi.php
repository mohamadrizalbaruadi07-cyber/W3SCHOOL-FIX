<?php
$host = getenv('DB_HOST') ?: 'etixnx.h.filess.io';
$user = getenv('DB_USER') ?: 'TorangCoding_cavehadwho';
$pass = getenv('DB_PASSWORD') ?: '1109784cbf8f926ce3d0c381517aab81343eea72a51';
$db   = getenv('DB_NAME') ?: 'TorangCoding_cavehadwho';
$port = (int)(getenv('DB_PORT') ?: 61032);

$koneksi = mysqli_connect($host, $user, $pass, $db, $port);

if (!$koneksi) {
    die("Koneksi ke Filess.io gagal: " . mysqli_connect_error());
}
$koneksi = $conn;
