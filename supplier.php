<?php
require 'fungsi.php';
require 'layout.php';
wajibLogin();
wajibSpv();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cekCsrf();
    $mode = ($_POST['mode'] ?? '') === 'ubah' ? 'ubah' : 'tambah';
    $kode = strtoupper(trim($_POST['kode'] ?? '')); $nama = trim($_POST['nama'] ?? '');
    $telp = trim($_POST['telepon'] ?? ''); $alamat = trim($_POST['alamat'] ?? '');
    $balik = 'supplier.php' . ($mode === 'ubah' ? '?ubah=' . urlencode($kode) : '');
    if ($kode === '' || $nama === '') kembali('Kode dan nama supplier wajib diisi.', $balik);
    if (strlen($kode) > 10) kembali('Kode supplier maksimal 10 karakter.', $balik);
    if ($mode === 'tambah') {
        if (jalan($db, "SELECT 1 FROM supplier WHERE kode_supplier=?", 's', [$kode])->num_rows) kembali("Kode $kode sudah dipakai.", $balik);
        jalan($db, "INSERT INTO supplier (kode_supplier,nama,telepon,alamat) VALUES (?,?,?,?)", 'ssss', [$kode, $nama, $telp, $alamat]);
        kembali("Supplier $nama ditambahkan.", 'supplier.php');
    }
    jalan($db, "UPDATE supplier SET nama=?, telepon=?, alamat=? WHERE kode_supplier=?", 'ssss', [$nama, $telp, $alamat, $kode]);
    kembali("Supplier $nama diperbarui.", 'supplier.php');
}

$ubah = isset($_GET['ubah']) ? jalan($db, "SELECT * FROM supplier WHERE kode_supplier=?", 's', [$_GET['ubah']])->fetch_assoc() : null;
if (isset($_GET['ubah']) && !$ubah) kembali('Supplier tidak ditemukan.', 'supplier.php');

$q = trim($_GET['q'] ?? ''); $per = 10;
$w = $q !== '' ? "WHERE kode_supplier LIKE ? OR nama LIKE ?" : ''; $t = $q !== '' ? 'ss' : ''; $p = $q !== '' ? ["%$q%", "%$q%"] : [];
$total = (int)jalan($db, "SELECT COUNT(*) c FROM supplier $w", $t, $p)->fetch_assoc()['c'];
$hal = halAktif($total, $per);
$rows = jalan($db, "SELECT * FROM supplier $w ORDER BY kode_supplier LIMIT ? OFFSET ?", $t . 'ii', array_merge($p, [$per, ($hal - 1) * $per]))->fetch_all(MYSQLI_ASSOC);

mulaiHalaman('Supplier', 'supplier');
?>
<div class="cols">
  <section class="card">
    <h2 class="h-green"><?= $ubah ? 'Ubah Supplier' : 'Tambah Supplier' ?></h2>
    <form method="post" class="pad" autocomplete="off" data-konfirmasi="<?= $ubah ? 'Apakah Anda yakin akan mengubah Data?' : 'Apakah Anda yakin akan menambah Data?' ?>">
      <?= csrfField() ?>
      <input type="hidden" name="mode" value="<?= $ubah ? 'ubah' : 'tambah' ?>">
      <label for="sKode">Kode Supplier *</label>
      <input id="sKode" name="kode" required maxlength="10" value="<?= e($ubah['kode_supplier'] ?? '') ?>" <?= $ubah ? 'readonly' : 'data-fokus' ?>>
      <label for="sNama">Nama Supplier *</label><input id="sNama" name="nama" required maxlength="100" value="<?= e($ubah['nama'] ?? '') ?>" <?= $ubah ? 'data-fokus' : '' ?>>
      <label for="sTelp">Telepon</label><input id="sTelp" name="telepon" maxlength="30" value="<?= e($ubah['telepon'] ?? '') ?>">
      <label for="sAlamat">Alamat</label><input id="sAlamat" name="alamat" maxlength="200" value="<?= e($ubah['alamat'] ?? '') ?>">
      <div class="foot"><a class="btn b-out" href="supplier.php">Batal</a><button type="submit" class="b-green">Simpan <kbd>Enter</kbd></button></div>
    </form>
  </section>

  <section class="card">
    <h2 class="h-green">Daftar Supplier</h2>
    <div class="pad">
      <form method="get" class="filter" autocomplete="off">
        <div><label for="q">Cari kode / nama</label><input id="q" name="q" value="<?= e($q) ?>" data-cari></div>
        <div class="aksi"><button type="submit" class="b-blue">Cari</button><a class="btn b-out" href="supplier.php">Reset</a></div>
      </form>
      <div class="scroll"><table>
        <thead><tr><th>Kode</th><th>Nama</th><th>Telepon</th><th>Alamat</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="5" class="empty">Belum ada supplier. Tambahkan di formulir sebelah kiri.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr class="rw" tabindex="0" data-enter="?ubah=<?= urlencode($r['kode_supplier']) ?>" data-edit="?ubah=<?= urlencode($r['kode_supplier']) ?>">
            <td><?= e($r['kode_supplier']) ?></td><td><?= e($r['nama']) ?></td><td><?= e($r['telepon']) ?></td><td><?= e($r['alamat']) ?></td>
            <td><a class="btn b-green b-sm" href="?ubah=<?= urlencode($r['kode_supplier']) ?>" aria-label="Ubah <?= e($r['nama']) ?>">Ubah</a></td>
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
