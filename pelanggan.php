<?php
require 'fungsi.php';
require 'layout.php';
wajibLogin();
wajibSpv();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cekCsrf();
    $mode = ($_POST['mode'] ?? '') === 'ubah' ? 'ubah' : 'tambah';
    $kode = trim($_POST['kode'] ?? ''); $nama = trim($_POST['nama'] ?? '');
    $tgl = ($_POST['tgl'] ?? '') ?: date('Y-m-d');
    $status = ($_POST['status'] ?? '') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';
    $balik = 'pelanggan.php' . ($mode === 'ubah' ? '?ubah=' . urlencode($kode) : '');
    if ($kode === '' || $nama === '') kembali('Kode dan nama pelanggan wajib diisi.', $balik);
    if (strlen($kode) > 10) kembali('Kode pelanggan maksimal 10 karakter.', $balik);
    if ($mode === 'tambah') {
        if (jalan($db, "SELECT 1 FROM pelanggan WHERE kode_pelanggan=?", 's', [$kode])->num_rows) kembali("Kode $kode sudah dipakai.", $balik);
        jalan($db, "INSERT INTO pelanggan (kode_pelanggan,nama,tgl_daftar,status_pelanggan) VALUES (?,?,?,?)", 'ssss', [$kode, $nama, $tgl, $status]);
        kembali("Pelanggan $nama ditambahkan.", 'pelanggan.php');
    }
    jalan($db, "UPDATE pelanggan SET nama=?, tgl_daftar=?, status_pelanggan=? WHERE kode_pelanggan=?", 'ssss', [$nama, $tgl, $status, $kode]);
    kembali("Pelanggan $nama diperbarui.", 'pelanggan.php');
}

$ubah = isset($_GET['ubah']) ? jalan($db, "SELECT * FROM pelanggan WHERE kode_pelanggan=?", 's', [$_GET['ubah']])->fetch_assoc() : null;
if (isset($_GET['ubah']) && !$ubah) kembali('Pelanggan tidak ditemukan.', 'pelanggan.php');

$q = trim($_GET['q'] ?? ''); $per = 10;
$w = $q !== '' ? "WHERE kode_pelanggan LIKE ? OR nama LIKE ?" : ''; $t = $q !== '' ? 'ss' : ''; $p = $q !== '' ? ["%$q%", "%$q%"] : [];
$total = (int)jalan($db, "SELECT COUNT(*) c FROM pelanggan $w", $t, $p)->fetch_assoc()['c'];
$hal = halAktif($total, $per);
$rows = jalan($db, "SELECT * FROM pelanggan $w ORDER BY kode_pelanggan LIMIT ? OFFSET ?", $t . 'ii', array_merge($p, [$per, ($hal - 1) * $per]))->fetch_all(MYSQLI_ASSOC);

mulaiHalaman('Pelanggan', 'pelanggan');
?>
<div class="cols">
  <section class="card">
    <h2 class="h-green"><?= $ubah ? 'Ubah Pelanggan' : 'Tambah Pelanggan' ?></h2>
    <form method="post" class="pad" autocomplete="off">
      <?= csrfField() ?>
      <input type="hidden" name="mode" value="<?= $ubah ? 'ubah' : 'tambah' ?>">
      <label for="pKode">Kode Pelanggan *</label>
      <input id="pKode" name="kode" required maxlength="10" value="<?= e($ubah['kode_pelanggan'] ?? '') ?>" <?= $ubah ? 'readonly' : 'data-fokus' ?>>
      <label for="pNama">Nama *</label><input id="pNama" name="nama" required maxlength="100" value="<?= e($ubah['nama'] ?? '') ?>" <?= $ubah ? 'data-fokus' : '' ?>>
      <label for="pTgl">Tanggal Daftar</label><input id="pTgl" name="tgl" type="date" value="<?= e($ubah['tgl_daftar'] ?? date('Y-m-d')) ?>">
      <label for="pStatus">Status Pelanggan</label>
      <select id="pStatus" name="status"><?php foreach (['Aktif', 'Nonaktif'] as $s): ?><option <?= ($ubah['status_pelanggan'] ?? 'Aktif') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
      <div class="foot"><a class="btn b-out" href="pelanggan.php">Batal</a><button type="submit" class="b-green">Simpan <kbd>Enter</kbd></button></div>
    </form>
  </section>

  <section class="card">
    <h2 class="h-green">Daftar Pelanggan</h2>
    <div class="pad">
      <form method="get" class="filter" autocomplete="off">
        <div><label for="q">Cari kode / nama</label><input id="q" name="q" value="<?= e($q) ?>" data-cari></div>
        <div class="aksi"><button type="submit" class="b-blue">Cari</button><a class="btn b-out" href="pelanggan.php">Reset</a></div>
      </form>
      <div class="scroll"><table>
        <thead><tr><th>Kode</th><th>Nama</th><th>Tgl Daftar</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="5" class="empty">Tidak ada pelanggan yang cocok.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr class="rw" tabindex="0" data-enter="?ubah=<?= urlencode($r['kode_pelanggan']) ?>" data-edit="?ubah=<?= urlencode($r['kode_pelanggan']) ?>">
            <td><?= e($r['kode_pelanggan']) ?></td><td><?= e($r['nama']) ?></td><td><?= date('d/m/Y', strtotime($r['tgl_daftar'])) ?></td><td><?= e($r['status_pelanggan']) ?></td>
            <td><a class="btn b-green b-sm" href="?ubah=<?= urlencode($r['kode_pelanggan']) ?>" aria-label="Ubah <?= e($r['nama']) ?>">Ubah</a></td>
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
