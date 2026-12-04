<?php
require 'auth.php';
require 'email.php';

if (sudah_login()) {
    header('Location: index.php');
    exit;
}

// "Ganti email" dari halaman verifikasi: buang pendaftaran yang belum selesai
if (isset($_GET['batal'])) {
    unset($_SESSION['daftar_tertunda']);
}

// Tujuan setelah masuk (dari pop-up "Coba sendiri"); divalidasi di login.php
$kembali   = (string)($_GET['kembali'] ?? '');
$q_kembali = $kembali !== '' ? '?kembali=' . rawurlencode($kembali) : '';

// Data wilayah (38 provinsi, 514 kabupaten/kota) dari wilayah.json
$file_wilayah = __DIR__ . '/wilayah.json';
if (!file_exists($file_wilayah)) {
    die('File wilayah.json tidak ditemukan di: ' . __DIR__);
}
$wilayah_json = file_get_contents($file_wilayah);

$galat = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama      = trim($_POST['nama'] ?? '');
    $email     = strtolower(trim($_POST['email'] ?? ''));
    $username  = trim($_POST['username'] ?? '');
    $password  = $_POST['password'] ?? '';
    $provinsi  = trim($_POST['provinsi'] ?? '');
    $kabupaten = trim($_POST['kabupaten'] ?? '');

    if ($nama === '' || $email === '' || $username === '' || $password === '') {
        $galat = 'Nama, email, username, dan kata sandi wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $galat = 'Format email tidak valid.';
    } elseif (!domain_email_valid($email)) {
        $galat = 'Domain email tidak ditemukan. Gunakan alamat email yang asli.';
    } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $username)) {
        $galat = 'Username 3-30 karakter: huruf, angka, titik, garis bawah, atau strip (tanpa spasi dan @).';
    } elseif (strlen($password) < 6) {
        $galat = 'Kata sandi minimal 6 karakter.';
    } elseif ($provinsi === '' || $kabupaten === '') {
        $galat = 'Pilih provinsi dan kabupaten/kota.';
    } else {
        $cek = mysqli_prepare($koneksi, "SELECT username, email FROM user WHERE username = ? OR email = ? LIMIT 2");
        mysqli_stmt_bind_param($cek, "ss", $username, $email);
        mysqli_stmt_execute($cek);
        $dipakai = mysqli_fetch_all(mysqli_stmt_get_result($cek), MYSQLI_ASSOC);

        $email_ada = false; $user_ada = false;
        foreach ($dipakai as $r) {
            if (strcasecmp((string)$r['email'], $email) === 0) $email_ada = true;
            if (strcasecmp((string)$r['username'], $username) === 0) $user_ada = true;
        }

        if ($email_ada) {
            $galat = 'Email ini sudah terdaftar. Silakan masuk.';
        } elseif ($user_ada) {
            $galat = 'Username sudah dipakai. Coba username lain.';
        } else {
            // Akun BELUM dibuat. Data ditahan di sesi sampai kode OTP benar.
            $otp = buat_otp();
            $galat_kirim = '';
            if (kirim_otp($email, $nama, $otp, $galat_kirim)) {
                $_SESSION['daftar_tertunda'] = [
                    'nama'         => $nama,
                    'email'        => $email,
                    'username'     => $username,
                    'hash'         => password_hash($password, PASSWORD_DEFAULT),
                    'provinsi'     => $provinsi,
                    'kabupaten'    => $kabupaten,
                    'kembali'      => $kembali,
                    'otp_hash'     => password_hash($otp, PASSWORD_DEFAULT),
                    'kadaluarsa'   => time() + OTP_BERLAKU,
                    'dikirim'      => time(),
                    'jumlah_kirim' => 1,
                    'salah'        => 0,
                ];
                header('Location: verifikasi.php');
                exit;
            }
            $galat = 'Kode verifikasi gagal dikirim ke email Anda. Periksa alamat email lalu coba lagi.';
            if (EMAIL_DEBUG) $galat .= ' [Detail: ' . $galat_kirim . ']';
        }
    }
}

$judul = 'Daftar';
include 'header.php';
?>
<div class="wadah">
    <form class="kartu-form" method="post">
        <h1>Buat akun</h1>
        <p class="ket">Akun pelajar gratis. Kami akan mengirim kode verifikasi ke email Anda.</p>

        <?php if ($galat): ?>
            <div class="pesan galat"><?php echo e($galat); ?></div>
        <?php endif; ?>

        <label for="nama">Nama</label>
        <input type="text" id="nama" name="nama" value="<?php echo e($_POST['nama'] ?? ''); ?>" required>
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?php echo e($_POST['email'] ?? ''); ?>" placeholder="nama@gmail.com" autocomplete="email" required>
        <label for="username">Username</label>
        <input type="text" id="username" name="username" value="<?php echo e($_POST['username'] ?? ''); ?>" required>
        <label for="password">Kata sandi</label>
        <input type="password" id="password" name="password" minlength="6" required>

        <label for="provinsi">Provinsi</label>
        <select name="provinsi" id="provinsi" required>
            <option value="">Pilih provinsi</option>
        </select>
        <label for="kabupaten">Kabupaten/Kota</label>
        <select name="kabupaten" id="kabupaten" required disabled>
            <option value="">Pilih kabupaten/kota</option>
        </select>

        <button class="tombol" type="submit">Daftar dan kirim kode</button>
        <p class="alih">Sudah punya akun? <a href="login.php<?php echo e($q_kembali); ?>">Masuk</a></p>
    </form>
</div>

<script>
    const wilayah = <?php echo $wilayah_json; ?>;
    const selProv = document.getElementById('provinsi');
    const selKab  = document.getElementById('kabupaten');
    const provLama = <?php echo json_encode($_POST['provinsi'] ?? ''); ?>;
    const kabLama  = <?php echo json_encode($_POST['kabupaten'] ?? ''); ?>;

    function isiKabupaten(namaProv, pilih) {
        selKab.innerHTML = '<option value="">Pilih kabupaten/kota</option>';
        const prov = wilayah.find(p => p.nama === namaProv);
        if (!prov) { selKab.disabled = true; return; }
        prov.kabupaten.forEach(k => {
            const o = document.createElement('option');
            o.value = o.textContent = k;
            if (k === pilih) o.selected = true;
            selKab.appendChild(o);
        });
        selKab.disabled = false;
    }

    wilayah.forEach(p => {
        const o = document.createElement('option');
        o.value = o.textContent = p.nama;
        if (p.nama === provLama) o.selected = true;
        selProv.appendChild(o);
    });
    selProv.addEventListener('change', () => isiKabupaten(selProv.value, ''));
    if (provLama) isiKabupaten(provLama, kabLama);
</script>
<?php include 'footer.php'; ?>
