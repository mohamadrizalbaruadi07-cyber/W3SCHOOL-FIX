<?php
require 'auth.php';
require 'email.php';

if (sudah_login()) {
    header('Location: index.php');
    exit;
}

$p = $_SESSION['daftar_tertunda'] ?? null;
if (!$p) {
    header('Location: daftar.php');
    exit;
}

$galat = '';
$info  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? 'verifikasi';

    if ($aksi === 'kirim_ulang') {
        $sisa = OTP_JEDA_KIRIM - (time() - $p['dikirim']);
        if ($p['jumlah_kirim'] >= OTP_MAKS_KIRIM) {
            $galat = 'Batas pengiriman ulang tercapai. Silakan mulai pendaftaran dari awal.';
        } elseif ($sisa > 0) {
            $galat = 'Tunggu ' . $sisa . ' detik sebelum meminta kode baru.';
        } else {
            $otp = buat_otp();
            $galat_kirim = '';
            if (kirim_otp($p['email'], $p['nama'], $otp, $galat_kirim)) {
                $p['otp_hash']     = password_hash($otp, PASSWORD_DEFAULT);
                $p['kadaluarsa']   = time() + OTP_BERLAKU;
                $p['dikirim']      = time();
                $p['jumlah_kirim'] += 1;
                $p['salah']        = 0;
                $_SESSION['daftar_tertunda'] = $p;
                $info = 'Kode baru sudah dikirim. Kode sebelumnya tidak berlaku lagi.';
            } else {
                $galat = 'Kode gagal dikirim. Coba lagi sebentar lagi.';
                if (EMAIL_DEBUG) $galat .= ' [Detail: ' . $galat_kirim . ']';
            }
        }
    } else {
        $kode = preg_replace('/\D/', '', $_POST['kode'] ?? '');

        if (time() > $p['kadaluarsa']) {
            $galat = 'Kode sudah kedaluwarsa. Klik "Kirim ulang kode".';
        } elseif ($p['salah'] >= OTP_MAKS_SALAH) {
            $galat = 'Terlalu banyak percobaan salah. Klik "Kirim ulang kode" untuk mendapat kode baru.';
        } elseif (strlen($kode) !== 6) {
            $galat = 'Masukkan 6 digit kode.';
        } elseif (!password_verify($kode, $p['otp_hash'])) {
            $p['salah']++;
            $_SESSION['daftar_tertunda'] = $p;
            $sisa_coba = OTP_MAKS_SALAH - $p['salah'];
            $galat = $sisa_coba > 0
                ? 'Kode salah. Sisa percobaan: ' . $sisa_coba . '.'
                : 'Kode salah. Percobaan habis, silakan kirim ulang kode.';
        } else {
            // Kode benar: baru sekarang akun dibuat
            try {
                $stmt = mysqli_prepare($koneksi, "INSERT INTO user (nama, username, email, password, provinsi, kabupaten) VALUES (?, ?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmt, "ssssss", $p['nama'], $p['username'], $p['email'], $p['hash'], $p['provinsi'], $p['kabupaten']);
                mysqli_stmt_execute($stmt);

                $kembali = $p['kembali'] ?? '';
                unset($_SESSION['daftar_tertunda']);
                header('Location: login.php?daftar=ok' . ($kembali !== '' ? '&kembali=' . rawurlencode($kembali) : ''));
                exit;
            } catch (mysqli_sql_exception $ex) {
                // username/email keburu dipakai orang lain, atau galat database
                unset($_SESSION['daftar_tertunda']);
                header('Location: daftar.php');
                exit;
            }
        }
    }
}

// hitung ulang setelah kemungkinan kirim ulang
$p = $_SESSION['daftar_tertunda'];
$jeda = max(0, OTP_JEDA_KIRIM - (time() - $p['dikirim']));
$q_kembali = ($p['kembali'] ?? '') !== '' ? '&kembali=' . rawurlencode($p['kembali']) : '';

$judul = 'Verifikasi email';
include 'header.php';
?>
<div class="wadah">
    <div class="kartu-form">
        <h1>Cek email Anda</h1>
        <p class="ket">Kami mengirim kode 6 digit ke <strong><?php echo e(samarkan_email($p['email'])); ?></strong>. Kode berlaku <?php echo (int)(OTP_BERLAKU / 60); ?> menit. Periksa juga folder spam.</p>

        <?php if ($info): ?>
            <div class="pesan ok"><?php echo e($info); ?></div>
        <?php endif; ?>
        <?php if ($galat): ?>
            <div class="pesan galat"><?php echo e($galat); ?></div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="aksi" value="verifikasi">
            <label for="kode">Kode verifikasi</label>
            <input class="input-otp" type="text" id="kode" name="kode" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required autofocus>
            <button class="tombol" type="submit">Verifikasi</button>
        </form>

        <form method="post">
            <input type="hidden" name="aksi" value="kirim_ulang">
            <button class="tombol-garis tombol-blok" type="submit" id="btn-ulang" <?php echo $jeda > 0 ? 'disabled' : ''; ?>>
                Kirim ulang kode<span id="hitung"><?php echo $jeda > 0 ? ' (' . $jeda . ')' : ''; ?></span>
            </button>
        </form>

        <p class="alih">Salah email? <a href="daftar.php?batal=1<?php echo e($q_kembali); ?>">Ubah data pendaftaran</a></p>
    </div>
</div>

<script>
    (function () {
        var sisa = <?php echo (int)$jeda; ?>;
        var btn = document.getElementById('btn-ulang');
        var label = document.getElementById('hitung');
        if (sisa <= 0) return;
        var t = setInterval(function () {
            sisa--;
            if (sisa <= 0) {
                clearInterval(t);
                btn.disabled = false;
                label.textContent = '';
            } else {
                label.textContent = ' (' + sisa + ')';
            }
        }, 1000);
    })();
</script>
<?php include 'footer.php'; ?>
