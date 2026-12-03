<?php
require 'fungsi.php';
require 'layout.php';
if (pengguna()) { header('Location: index.php'); exit; }

$kosong = (int)$db->query("SELECT COUNT(*) c FROM pengguna")->fetch_assoc()['c'] === 0;   // belum ada akun sama sekali
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cekCsrf();
    $username = trim($_POST['username'] ?? '');
    $pass = (string)($_POST['password'] ?? '');
    if ($kosong && ($_POST['aksi'] ?? '') === 'setup') {          // akun pertama
        $nama = trim($_POST['nama'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $username)) $err = 'Username 3-30 karakter tanpa spasi: hanya huruf, angka, titik, strip, atau garis bawah (contoh: kasir1).';
        elseif ($nama === '') $err = 'Nama wajib diisi.';
        elseif (strlen($pass) < 8) $err = 'Password minimal 8 karakter.';
        elseif ($pass !== (string)($_POST['password2'] ?? '')) $err = 'Konfirmasi password tidak sama.';
        else {
            jalan($db, "INSERT INTO pengguna (username,nama,password_hash,peran) VALUES (?,?,?,'spv')", 'sss', [$username, $nama, password_hash($pass, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['user'] = ['username' => $username, 'nama' => $nama, 'peran' => 'spv'];
            kembali("Akun $username dibuat. Selamat datang!");
        }
    } elseif (($_POST['aksi'] ?? '') === 'login') {
        $u = jalan($db, "SELECT username, nama, peran, password_hash FROM pengguna WHERE username=?", 's', [$username])->fetch_assoc();
        if ($u && password_verify($pass, $u['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = ['username' => $u['username'], 'nama' => $u['nama'], 'peran' => $u['peran']];
            header('Location: index.php'); exit;
        }
        usleep(600000);                                           // memperlambat tebak-tebakan password
        $err = 'Username atau password salah.';
    }
}
mulaiHalaman('Login', 'login');
?>
<main class="login">
  <section class="card">
    <h2 class="h-blue"><?= $kosong ? 'Buat Akun Pertama' : 'Login' ?></h2>
    <form method="post" autocomplete="off">
      <?= csrfField() ?>
      <input type="hidden" name="aksi" value="<?= $kosong ? 'setup' : 'login' ?>">
      <?php if ($kosong): ?><p><small>Belum ada akun. Akun pertama ini otomatis menjadi Supervisor (SPV).</small></p><?php endif; ?>
      <label for="username">Username</label><input id="username" name="username" data-fokus required maxlength="30" value="<?= e($_POST['username'] ?? '') ?>">
      <?php if ($kosong): ?><label for="nama">Nama lengkap</label><input id="nama" name="nama" required maxlength="100" value="<?= e($_POST['nama'] ?? '') ?>"><?php endif; ?>
      <label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="<?= $kosong ? 'new-password' : 'current-password' ?>">
      <?php if ($kosong): ?><label for="password2">Ulangi password</label><input id="password2" name="password2" type="password" required autocomplete="new-password"><?php endif; ?>
      <p class="err" role="alert"><?= e($err) ?></p>
      <button type="submit" class="b-blue"><?= $kosong ? 'Buat akun & masuk' : 'Masuk' ?> <kbd>Enter</kbd></button>
    </form>
  </section>
</main>
<?php akhiriHalaman(); ?>
