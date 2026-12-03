<?php
require 'fungsi.php';
require 'layout.php';
wajibLogin();
wajibSpv();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cekCsrf();
    $mode = ($_POST['mode'] ?? '') === 'ubah' ? 'ubah' : 'tambah';
    $username = trim($_POST['username'] ?? ''); $nama = trim($_POST['nama'] ?? '');
    $peran = ($_POST['peran'] ?? '') === 'spv' ? 'spv' : 'kasir';
    $pass = (string)($_POST['password'] ?? '');
    $balik = 'pengguna.php' . ($mode === 'ubah' ? '?ubah=' . urlencode($username) : '');
    if ($nama === '') kembali('Nama wajib diisi.', $balik);
    if ($pass !== '' && strlen($pass) < 8) kembali('Password minimal 8 karakter.', $balik);
    if ($mode === 'tambah') {
        if (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $username)) kembali('Username 3-30 karakter tanpa spasi: huruf, angka, titik, strip, atau garis bawah.', $balik);
        if ($pass === '') kembali('Password wajib diisi.', $balik);
        if (jalan($db, "SELECT 1 FROM pengguna WHERE username=?", 's', [$username])->num_rows) kembali("Username $username sudah dipakai.", $balik);
        jalan($db, "INSERT INTO pengguna (username,nama,password_hash,peran) VALUES (?,?,?,?)", 'ssss', [$username, $nama, password_hash($pass, PASSWORD_DEFAULT), $peran]);
        kembali("Pengguna $username ditambahkan sebagai " . peranLabel($peran) . '.', 'pengguna.php');
    }
    $ada = jalan($db, "SELECT peran FROM pengguna WHERE username=?", 's', [$username])->fetch_assoc();
    if (!$ada) kembali('Pengguna tidak ditemukan.', 'pengguna.php');
    if ($ada['peran'] === 'spv' && $peran !== 'spv') {         // jangan sampai tidak ada supervisor sama sekali
        $sisa = (int)jalan($db, "SELECT COUNT(*) c FROM pengguna WHERE peran='spv' AND username<>?", 's', [$username])->fetch_assoc()['c'];
        if ($sisa < 1) kembali('Harus tersisa minimal satu supervisor.', $balik);
    }
    if ($pass !== '') jalan($db, "UPDATE pengguna SET nama=?, peran=?, password_hash=? WHERE username=?", 'ssss', [$nama, $peran, password_hash($pass, PASSWORD_DEFAULT), $username]);
    else              jalan($db, "UPDATE pengguna SET nama=?, peran=? WHERE username=?", 'sss', [$nama, $peran, $username]);
    kembali("Pengguna $username diperbarui.", 'pengguna.php');
}

$ubah = isset($_GET['ubah']) ? jalan($db, "SELECT username, nama, peran FROM pengguna WHERE username=?", 's', [$_GET['ubah']])->fetch_assoc() : null;
if (isset($_GET['ubah']) && !$ubah) kembali('Pengguna tidak ditemukan.', 'pengguna.php');

$q = trim($_GET['q'] ?? ''); $per = 10;
$w = $q !== '' ? "WHERE username LIKE ? OR nama LIKE ?" : ''; $t = $q !== '' ? 'ss' : ''; $p = $q !== '' ? ["%$q%", "%$q%"] : [];
$total = (int)jalan($db, "SELECT COUNT(*) c FROM pengguna $w", $t, $p)->fetch_assoc()['c'];
$hal = halAktif($total, $per);
$rows = jalan($db, "SELECT username, nama, peran, dibuat_pada FROM pengguna $w ORDER BY peran DESC, username LIMIT ? OFFSET ?", $t . 'ii', array_merge($p, [$per, ($hal - 1) * $per]))->fetch_all(MYSQLI_ASSOC);

mulaiHalaman('Pengguna', 'pengguna');
?>
<div class="cols">
  <section class="card">
    <h2 class="h-green"><?= $ubah ? 'Ubah Pengguna' : 'Tambah Pengguna' ?></h2>
    <form method="post" class="pad" autocomplete="off">
      <?= csrfField() ?>
      <input type="hidden" name="mode" value="<?= $ubah ? 'ubah' : 'tambah' ?>">
      <label for="uUser">Username *</label>
      <input id="uUser" name="username" required maxlength="30" value="<?= e($ubah['username'] ?? '') ?>" <?= $ubah ? 'readonly' : 'data-fokus' ?>>
      <label for="uNama">Nama lengkap *</label><input id="uNama" name="nama" required maxlength="100" value="<?= e($ubah['nama'] ?? '') ?>" <?= $ubah ? 'data-fokus' : '' ?>>
      <label for="uPeran">Peran</label>
      <select id="uPeran" name="peran">
        <option value="kasir" <?= ($ubah['peran'] ?? 'kasir') === 'kasir' ? 'selected' : '' ?>>Kasir (hanya halaman Kasir)</option>
        <option value="spv" <?= ($ubah['peran'] ?? '') === 'spv' ? 'selected' : '' ?>>Supervisor (semua halaman)</option>
      </select>
      <label for="uPass"><?= $ubah ? 'Password baru (kosongkan jika tidak diganti)' : 'Password * (minimal 8 karakter)' ?></label>
      <input id="uPass" name="password" type="password" autocomplete="new-password" <?= $ubah ? '' : 'required' ?>>
      <div class="foot"><a class="btn b-out" href="pengguna.php">Batal</a><button type="submit" class="b-green">Simpan <kbd>Enter</kbd></button></div>
    </form>
  </section>

  <section class="card">
    <h2 class="h-green">Daftar Pengguna</h2>
    <div class="pad">
      <form method="get" class="filter" autocomplete="off">
        <div><label for="q">Cari username / nama</label><input id="q" name="q" value="<?= e($q) ?>" data-cari></div>
        <div class="aksi"><button type="submit" class="b-blue">Cari</button><a class="btn b-out" href="pengguna.php">Reset</a></div>
      </form>
      <div class="scroll"><table>
        <thead><tr><th>Username</th><th>Nama</th><th>Peran</th><th>Dibuat</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="5" class="empty">Tidak ada pengguna yang cocok.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr class="rw" tabindex="0" data-enter="?ubah=<?= urlencode($r['username']) ?>" data-edit="?ubah=<?= urlencode($r['username']) ?>">
            <td><?= e($r['username']) ?></td><td><?= e($r['nama']) ?></td><td><?= e(peranLabel($r['peran'])) ?></td><td><?= date('d/m/Y', strtotime($r['dibuat_pada'])) ?></td>
            <td><a class="btn b-green b-sm" href="?ubah=<?= urlencode($r['username']) ?>" aria-label="Ubah <?= e($r['username']) ?>">Ubah</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?= pager($total, $hal, $per) ?>
    </div>
    <div class="hint"><kbd>F8</kbd> ke daftar <kbd>↑</kbd><kbd>↓</kbd> pilih <kbd>Enter</kbd>/<kbd>E</kbd> ubah <kbd>PgUp</kbd><kbd>PgDn</kbd> halaman <kbd>/</kbd> cari <kbd>Esc</kbd> ke form</div>
  </section>
</div>
<?php akhiriHalaman(); ?>
