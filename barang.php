<?php
require 'fungsi.php';
require 'layout.php';
wajibLogin();
wajibSpv();

const DIR_FOTO = __DIR__ . '/uploads';
/* Simpan foto yang diupload: hanya JPG/PNG/WEBP, maks 2 MB, diperiksa isi filenya (bukan hanya ekstensi) */
function simpanFoto($f, &$err) {
    if (!isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) { $err = 'Upload gagal (kode ' . $f['error'] . '). Ukuran maksimal 2 MB.'; return null; }
    if ($f['size'] > 2 * 1024 * 1024) { $err = 'Ukuran foto maksimal 2 MB.'; return null; }
    $info = @getimagesize($f['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$ext) { $err = 'File harus berupa gambar JPG, PNG, atau WEBP.'; return null; }
    if (!is_dir(DIR_FOTO)) mkdir(DIR_FOTO, 0755, true);
    if (!file_exists(DIR_FOTO . '/.htaccess')) file_put_contents(DIR_FOTO . '/.htaccess', "<FilesMatch \"\\.(php|phtml|phar)$\">\n  Require all denied\n</FilesMatch>\n");
    $nama = bin2hex(random_bytes(8)) . '.' . $ext;          // nama acak, nama asli dari pengguna tidak dipakai
    if (!move_uploaded_file($f['tmp_name'], DIR_FOTO . '/' . $nama)) { $err = 'Foto tidak bisa disimpan di folder uploads.'; return null; }
    return $nama;
}
function hapusFoto($nama) { if ($nama && preg_match('/^[a-f0-9]{16}\.(jpg|png|webp)$/', $nama)) @unlink(DIR_FOTO . '/' . $nama); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cekCsrf();
    if (($_POST['aksi'] ?? '') === 'impor') {                  // ---- impor data barang dari Excel (.xlsx) atau CSV ----
        $f = $_FILES['berkas'] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) kembali('Pilih file Excel (.xlsx) atau CSV terlebih dahulu.', 'barang.php');
        if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2 * 1024 * 1024) kembali('File gagal diunggah atau lebih dari 2 MB.', 'barang.php');
        $err = ''; $tabel = bacaTabel($f['tmp_name'], $f['name'], $err);
        if ($tabel === null) kembali($err, 'barang.php');
        if (count($tabel) < 2) kembali('File kosong: butuh baris judul kolom dan minimal satu baris data.', 'barang.php');
        if (count($tabel) > 2001) kembali('Maksimal 2000 baris data per impor.', 'barang.php');
        $alias = ['kodebarang' => 'kode', 'kode' => 'kode', 'namabarang' => 'nama', 'nama' => 'nama', 'satuan' => 'satuan', 'harga' => 'harga', 'hargajual' => 'harga',
                  'hargadasar' => 'hd', 'hargabeli' => 'hd', 'stok' => 'stok', 'jumlahstok' => 'stok', 'stokminimal' => 'min', 'minimal' => 'min'];
        $peta = []; $hdrIdx = null;                             // baris judul dicari di 10 baris pertama
        foreach (array_slice($tabel, 0, 10, true) as $i => $baris0) {
            $pt = [];
            foreach ($baris0 as $j => $h) { $k = $alias[preg_replace('/[^a-z]/', '', strtolower($h))] ?? null; if ($k && !isset($pt[$k])) $pt[$k] = $j; }
            if (isset($pt['kode'], $pt['nama'], $pt['harga'])) { $peta = $pt; $hdrIdx = $i; break; }
        }
        if ($hdrIdx === null) kembali('Baris judul kolom tidak ditemukan. Pakai judul: kode_barang, nama_barang, satuan, harga, harga_dasar, stok, stok_minimal.', 'barang.php');
        $angka = fn($v) => preg_match('/^\d+([.,]\d+)?$/', $v) ? (float)str_replace(',', '.', $v) : null;
        $data = []; $galat = []; $dipakai = [];
        foreach (array_slice($tabel, $hdrIdx + 1) as $n => $r) {
            if (implode('', $r) === '') continue;
            $no = $hdrIdx + $n + 2; $ambil = fn($k, $def = '') => isset($peta[$k]) ? trim((string)($r[$peta[$k]] ?? '')) : $def;
            $kode = strtoupper($ambil('kode')); $nama = $ambil('nama'); $sat = $ambil('satuan') ?: 'pcs';
            $harga = $angka($ambil('harga')); $hd = $ambil('hd', '0') === '' ? 0.0 : $angka($ambil('hd', '0'));
            $stok = $ambil('stok', '0') === '' ? 0.0 : $angka($ambil('stok', '0')); $min = $ambil('min', '5') === '' ? 5.0 : $angka($ambil('min', '5'));
            if (!preg_match('/^[A-Z0-9._-]{1,10}$/', $kode)) $galat[] = "Baris $no: kode barang kosong, lebih dari 10 karakter, atau berisi karakter tidak valid.";
            elseif (isset($dipakai[$kode])) $galat[] = "Baris $no: kode $kode muncul dua kali di file.";
            elseif ($nama === '' || mb_strlen($nama) > 100) $galat[] = "Baris $no: nama barang kosong atau lebih dari 100 karakter.";
            elseif (mb_strlen($sat) > 20) $galat[] = "Baris $no: satuan lebih dari 20 karakter.";
            elseif ($harga === null || $hd === null || $stok === null || $min === null || floor($stok) != $stok || floor($min) != $min) $galat[] = "Baris $no: harga, harga dasar, stok, atau stok minimal bukan angka yang valid (stok harus bilangan bulat, tidak negatif).";
            else { $dipakai[$kode] = 1; $data[] = ['kode' => $kode, 'nama' => $nama, 'satuan' => $sat, 'harga' => $harga, 'hd' => $hd, 'stok' => (int)$stok, 'min' => (int)$min]; }
        }
        if ($galat) kembali('Impor dibatalkan, tidak ada data yang masuk. ' . count($galat) . ' baris bermasalah. ' . implode(' ', array_slice($galat, 0, 3)), 'barang.php');
        if (!$data) kembali('Tidak ada baris data yang bisa diimpor.', 'barang.php');
        $baru = 0; $ubahN = 0;
        try {
            $db->begin_transaction();
            $kolomDb = ['nama' => ['nama_barang', 's'], 'satuan' => ['satuan', 's'], 'harga' => ['harga', 'd'], 'hd' => ['harga_dasar', 'd'], 'stok' => ['stok', 'i'], 'min' => ['stok_minimal', 'i']];
            foreach ($data as $d) {
                if (jalan($db, "SELECT 1 FROM barang WHERE kode_barang=?", 's', [$d['kode']])->num_rows) {
                    $ubahN++;                 // barang lama: hanya kolom yang ada di file yang diubah (kolom lain, mis. harga dasar, tidak ditimpa)
                    $set = []; $tipe = ''; $nilai = [];
                    foreach ($kolomDb as $k => [$kol, $t]) if (isset($peta[$k])) { $set[] = "$kol=?"; $tipe .= $t; $nilai[] = $d[$k]; }
                    jalan($db, "UPDATE barang SET " . implode(', ', $set) . " WHERE kode_barang=?", $tipe . 's', array_merge($nilai, [$d['kode']]));
                } else {
                    $baru++;
                    jalan($db, "INSERT INTO barang (kode_barang,nama_barang,satuan,harga,harga_dasar,stok,stok_minimal) VALUES (?,?,?,?,?,?,?)", 'sssddii',
                          [$d['kode'], $d['nama'], $d['satuan'], $d['harga'], $d['hd'], $d['stok'], $d['min']]);
                }
            }
            $db->commit();
        } catch (Throwable $x) { $db->rollback(); kembali('Impor gagal: ' . $x->getMessage(), 'barang.php'); }
        kembali("Impor selesai: $baru barang baru, $ubahN barang diperbarui.", 'barang.php');
    }
    $mode = ($_POST['mode'] ?? '') === 'ubah' ? 'ubah' : 'tambah';
    $kode = strtoupper(trim($_POST['kode'] ?? '')); $nama = trim($_POST['nama'] ?? '');
    $satuan = trim($_POST['satuan'] ?? 'pcs'); $harga = (float)($_POST['harga'] ?? 0);
    $hd = (float)($_POST['harga_dasar'] ?? 0); $stok = (int)($_POST['stok'] ?? 0); $min = (int)($_POST['stok_minimal'] ?? 0);
    $balik = 'barang.php' . ($mode === 'ubah' ? '?ubah=' . urlencode($kode) : '');
    if ($kode === '' || $nama === '' || $harga < 0) kembali('Kode, nama, dan harga barang wajib diisi.', $balik);
    if ($hd < 0 || $stok < 0 || $min < 0) kembali('Harga dasar, stok, dan stok minimal tidak boleh negatif.', $balik);
    $catatan = $hd > $harga ? ' Peringatan: harga dasar lebih tinggi dari harga jual.' : '';
    if (strlen($kode) > 10) kembali('Kode barang maksimal 10 karakter.', $balik);
    $err = '';
    $foto = simpanFoto($_FILES['foto'] ?? [], $err);
    if ($err) kembali($err, $balik);
    if ($mode === 'tambah') {
        if (jalan($db, "SELECT 1 FROM barang WHERE kode_barang=?", 's', [$kode])->num_rows) { hapusFoto($foto); kembali("Kode $kode sudah dipakai.", $balik); }
        jalan($db, "INSERT INTO barang (kode_barang,nama_barang,satuan,harga,foto,harga_dasar,stok,stok_minimal) VALUES (?,?,?,?,?,?,?,?)", 'sssdsdii', [$kode, $nama, $satuan, $harga, $foto, $hd, $stok, $min]);
        kembali("Barang $nama ditambahkan.$catatan", 'barang.php');
    }
    $lama = jalan($db, "SELECT foto FROM barang WHERE kode_barang=?", 's', [$kode])->fetch_assoc();
    if (!$lama) { hapusFoto($foto); kembali('Barang tidak ditemukan.', 'barang.php'); }
    jalan($db, "UPDATE barang SET nama_barang=?, satuan=?, harga=?, foto=?, harga_dasar=?, stok=?, stok_minimal=? WHERE kode_barang=?", 'ssdsdiis', [$nama, $satuan, $harga, $foto ?? $lama['foto'], $hd, $stok, $min, $kode]);
    if ($foto) hapusFoto($lama['foto']);                    // foto lama dibuang setelah yang baru tersimpan
    kembali("Barang $nama diperbarui.$catatan", 'barang.php');
}

if ($fmt = adaEkspor()) {                                   // judul kolom sama dengan format impor, jadi file ini bisa dipakai sebagai templat
    $isi = [];
    foreach ($db->query("SELECT kode_barang, nama_barang, satuan, harga, harga_dasar, stok, stok_minimal FROM barang ORDER BY kode_barang")->fetch_all(MYSQLI_ASSOC) as $r)
        $isi[] = [$r['kode_barang'], $r['nama_barang'], $r['satuan'], (float)$r['harga'], (float)$r['harga_dasar'], (int)$r['stok'], (int)$r['stok_minimal']];
    kirimEkspor($fmt, 'data_barang', 'Data Barang', ['Per tanggal ' . date('d/m/Y')], ['kode_barang', 'nama_barang', 'satuan', 'harga', 'harga_dasar', 'stok', 'stok_minimal'], $isi, true);
}
$ubah = isset($_GET['ubah']) ? jalan($db, "SELECT * FROM barang WHERE kode_barang=?", 's', [$_GET['ubah']])->fetch_assoc() : null;
if (isset($_GET['ubah']) && !$ubah) kembali('Barang tidak ditemukan.', 'barang.php');

$q = trim($_GET['q'] ?? ''); $per = 10;
$w = $q !== '' ? "WHERE kode_barang LIKE ? OR nama_barang LIKE ?" : ''; $t = $q !== '' ? 'ss' : ''; $p = $q !== '' ? ["%$q%", "%$q%"] : [];
$total = (int)jalan($db, "SELECT COUNT(*) c FROM barang $w", $t, $p)->fetch_assoc()['c'];
$hal = halAktif($total, $per);
$rows = jalan($db, "SELECT * FROM barang $w ORDER BY kode_barang LIMIT ? OFFSET ?", $t . 'ii', array_merge($p, [$per, ($hal - 1) * $per]))->fetch_all(MYSQLI_ASSOC);
$satuan = array_unique(array_merge(['pcs', 'pack', 'kg', 'box', 'lusin'], $ubah ? [$ubah['satuan']] : []));

mulaiHalaman('Barang', 'barang');
?>
<div class="cols">
  <div class="kolom-kiri">
  <section class="card">
    <h2 class="h-purple"><?= $ubah ? 'Ubah Barang' : 'Tambah Barang' ?></h2>
    <form method="post" enctype="multipart/form-data" class="pad" autocomplete="off" data-konfirmasi="<?= $ubah ? 'Apakah Anda yakin akan mengubah Data?' : 'Apakah Anda yakin akan menambah Data?' ?>">
      <?= csrfField() ?>
      <input type="hidden" name="mode" value="<?= $ubah ? 'ubah' : 'tambah' ?>">
      <label for="bKode">Kode Barang *</label>
      <input id="bKode" name="kode" required maxlength="10" value="<?= e($ubah['kode_barang'] ?? '') ?>" <?= $ubah ? 'readonly' : 'data-fokus' ?>>
      <label for="bNama">Nama Barang *</label><input id="bNama" name="nama" required maxlength="100" value="<?= e($ubah['nama_barang'] ?? '') ?>" <?= $ubah ? 'data-fokus' : '' ?>>
      <label for="bSatuan">Satuan *</label>
      <select id="bSatuan" name="satuan"><?php foreach ($satuan as $s): ?><option <?= ($ubah['satuan'] ?? 'pcs') === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
      <label for="bHarga">Harga *</label><input id="bHarga" name="harga" type="number" min="0" step="any" required value="<?= e($ubah['harga'] ?? '') ?>">
      <label for="bHD">Harga dasar / harga beli *</label><input id="bHD" name="harga_dasar" type="number" min="0" step="any" required value="<?= e($ubah['harga_dasar'] ?? '0') ?>">
      <label for="bStok">Stok (jumlah)</label><input id="bStok" name="stok" type="number" min="0" step="1" value="<?= e($ubah['stok'] ?? '0') ?>">
      <label for="bMin">Stok minimal (peringatan kulakan)</label><input id="bMin" name="stok_minimal" type="number" min="0" step="1" value="<?= e($ubah['stok_minimal'] ?? '0') ?>">
      <label for="bFoto">Foto barang (JPG/PNG/WEBP, maks 2 MB)</label>
      <input id="bFoto" name="foto" type="file" accept="image/jpeg,image/png,image/webp">
      <?php if (!empty($ubah['foto'])): ?><img class="preview" src="uploads/<?= e($ubah['foto']) ?>" alt="Foto <?= e($ubah['nama_barang']) ?>"><br><small>Pilih file baru untuk mengganti foto.</small><?php endif; ?>
      <div class="foot"><a class="btn b-out" href="barang.php">Batal</a><button type="submit" class="b-purple">Simpan <kbd>Enter</kbd></button></div>
    </form>
  </section>

  <section class="card">
    <h2 class="h-purple">Impor dari Excel atau CSV</h2>
    <form method="post" enctype="multipart/form-data" class="pad" autocomplete="off" data-konfirmasi="Apakah Anda yakin akan menambah Data?">
      <?= csrfField() ?>
      <input type="hidden" name="aksi" value="impor">
      <label for="bBerkas">File .xlsx atau .csv (maks. 2 MB)</label>
      <input id="bBerkas" name="berkas" type="file" accept=".xlsx,.csv" required>
      <p><small>Judul kolom: kode_barang, nama_barang, satuan, harga, harga_dasar, stok, stok_minimal. Kode yang sudah ada diperbarui, yang baru ditambahkan. Kalau ada satu baris salah, seluruh impor dibatalkan. <a href="<?= e(urlQuery(['ekspor' => 'xlsx'])) ?>">Unduh data barang sebagai templat</a>.</small></p>
      <button type="submit" class="b-purple">Impor <kbd>Enter</kbd></button>
    </form>
  </section>
  </div>

  <section class="card">
    <h2 class="h-purple">Daftar Barang</h2>
    <div class="pad">
      <form method="get" class="filter" autocomplete="off">
        <div><label for="q">Cari kode / nama</label><input id="q" name="q" value="<?= e($q) ?>" data-cari></div>
        <div class="aksi"><button type="submit" class="b-blue">Cari</button><a class="btn b-out" href="barang.php">Reset</a></div>
      </form>
      <p class="aksi-ekspor"><?= tautEkspor() ?></p>
      <div class="scroll"><table>
        <thead><tr><th>Foto</th><th>Kode</th><th>Nama</th><th>Satuan</th><th class="n">Harga dasar</th><th class="n">Harga jual</th><th class="n">Stok</th><th class="n">Min</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="9" class="empty">Tidak ada barang yang cocok.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr class="rw <?= (int)$r['stok'] <= (int)$r['stok_minimal'] ? 'merah' : '' ?>" tabindex="0" data-enter="?ubah=<?= urlencode($r['kode_barang']) ?>" data-edit="?ubah=<?= urlencode($r['kode_barang']) ?>">
            <td><?php if ($r['foto']): ?><img class="thumb" src="uploads/<?= e($r['foto']) ?>" alt="" loading="lazy"><?php else: ?><small>-</small><?php endif; ?></td>
            <td><?= e($r['kode_barang']) ?></td><td><?= e($r['nama_barang']) ?></td><td><?= e($r['satuan']) ?></td><td class="n"><?= rp($r['harga_dasar']) ?></td><td class="n"><?= rp($r['harga']) ?></td><td class="n"><?= (int)$r['stok'] ?><?= (int)$r['stok'] <= (int)$r['stok_minimal'] ? ' ⚠' : '' ?></td><td class="n"><?= (int)$r['stok_minimal'] ?></td>
            <td><a class="btn b-green b-sm" href="?ubah=<?= urlencode($r['kode_barang']) ?>" aria-label="Ubah <?= e($r['nama_barang']) ?>">Ubah</a></td>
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
