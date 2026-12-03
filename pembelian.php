<?php
require 'fungsi.php';
require 'layout.php';
wajibLogin();
wajibSpv();
$user = pengguna()['username'];

/* ---------- Simpan pembelian ke supplier: stok bertambah ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cekCsrf();
    if (!pakaiToken()) kembali('Formulir ini sudah diproses atau kedaluwarsa, jadi tidak disimpan dua kali. Muat ulang halaman jika perlu.', 'pembelian.php');
    $items = json_decode($_POST['items'] ?? '[]', true) ?: [];
    $kodeSup = trim($_POST['kode_supplier'] ?? '');
    $sup = $kodeSup === '' ? null : jalan($db, "SELECT kode_supplier, nama FROM supplier WHERE kode_supplier=?", 's', [$kodeSup])->fetch_assoc();
    if (!$sup || !$items) kembali('Pilih supplier dan tambahkan minimal satu barang.', 'pembelian.php');
    $supplier = $sup['nama'];
    try {
        $db->begin_transaction();
        $baris = []; $total = 0;
        foreach ($items as $it) {                       // satu baris per barang (PK detil = no_beli + kode_barang)
            $k = (string)($it['kode'] ?? ''); $q = (int)($it['qty'] ?? 0); $h = (float)($it['harga'] ?? -1);
            if ($q < 1 || $h < 0) throw new Exception("Jumlah atau harga beli barang $k tidak valid.");
            if (!isset($baris[$k])) $baris[$k] = [0, $h];
            $baris[$k][0] += $q; $baris[$k][1] = $h;
        }
        foreach ($baris as $k => [$q, $h]) {
            if (!jalan($db, "SELECT 1 FROM barang WHERE kode_barang=? FOR UPDATE", 's', [$k])->num_rows) throw new Exception("Barang $k tidak ditemukan.");
            $total += $q * $h;
        }
        $no = nomorBerikut($db, 'pembelian_master', 'no_beli', 'P0001');
        jalan($db, "INSERT INTO pembelian_master (no_beli,tgl,supplier,kode_supplier,total,dibuat_oleh) VALUES (?,NOW(),?,?,?,?)", 'sssds', [$no, $supplier, $sup['kode_supplier'], $total, $user]);
        foreach ($baris as $k => [$q, $h]) {
            jalan($db, "INSERT INTO pembelian_detil (no_beli,kode_barang,jumlah,harga_beli) VALUES (?,?,?,?)", 'ssid', [$no, $k, $q, $h]);
            jalan($db, "UPDATE barang SET stok = stok + ?, harga_dasar = ? WHERE kode_barang=?", 'ids', [$q, $h, $k]);   // harga dasar = harga beli terakhir
        }
        $db->commit();
    } catch (Throwable $x) {
        $db->rollback();
        kembali('Gagal menyimpan pembelian: ' . $x->getMessage(), 'pembelian.php');
    }
    kembali("Pembelian $no dari $supplier disimpan (Rp" . rp($total) . '). Stok barang bertambah.', 'pembelian.php');
}

$barang = $db->query("SELECT kode_barang kode, nama_barang nama, satuan, harga_dasar, stok, stok_minimal FROM barang ORDER BY kode_barang")->fetch_all(MYSQLI_ASSOC);
$byKode = [];
foreach ($barang as &$b) { $b['harga_dasar'] = (float)$b['harga_dasar']; $b['stok'] = (int)$b['stok']; $b['stok_minimal'] = (int)$b['stok_minimal']; $byKode[$b['kode']] = $b; }
unset($b);
$daftarSupplier = $db->query("SELECT kode_supplier, nama FROM supplier ORDER BY nama")->fetch_all(MYSQLI_ASSOC);

/* Isi awal dari laporan kulakan: ?barang=B001:5,B002:3 */
$isi = [];
foreach (explode(',', $_GET['barang'] ?? '') as $x) {
    if ($x === '') continue;
    [$k, $q] = array_pad(explode(':', $x, 2), 2, 1); $k = strtoupper(trim($k));
    if (isset($byKode[$k])) $isi[] = ['kode' => $k, 'nama' => $byKode[$k]['nama'], 'qty' => max(1, (int)$q), 'harga' => $byKode[$k]['harga_dasar']];
}

/* Riwayat pembelian */
$per = 10;
$total = (int)$db->query("SELECT COUNT(*) c FROM pembelian_master")->fetch_assoc()['c'];
$hal = halAktif($total, $per);
$rows = jalan($db, "SELECT m.no_beli, m.tgl, m.supplier, m.total, m.dibuat_oleh, COALESCE(SUM(d.jumlah),0) brg
                    FROM pembelian_master m LEFT JOIN pembelian_detil d ON d.no_beli=m.no_beli
                    GROUP BY m.no_beli, m.tgl, m.supplier, m.total, m.dibuat_oleh ORDER BY m.tgl DESC, m.no_beli DESC LIMIT ? OFFSET ?", 'ii', [$per, ($hal - 1) * $per])->fetch_all(MYSQLI_ASSOC);
$lihat = null;
if (isset($_GET['lihat'])) {
    $lihat = jalan($db, "SELECT no_beli, tgl, supplier, total, dibuat_oleh FROM pembelian_master WHERE no_beli=?", 's', [$_GET['lihat']])->fetch_assoc();
    if (!$lihat) kembali('Pembelian tidak ditemukan.', 'pembelian.php');
    $lihat['items'] = jalan($db, "SELECT d.kode_barang kode, b.nama_barang nama, d.jumlah, d.harga_beli FROM pembelian_detil d LEFT JOIN barang b ON b.kode_barang=d.kode_barang WHERE d.no_beli=? ORDER BY d.kode_barang", 's', [$lihat['no_beli']])->fetch_all(MYSQLI_ASSOC);
}
$tutup = urlQuery(['hal' => $hal]);

mulaiHalaman('Pembelian', 'pembelian');
?>
<main class="wrap">
  <section class="card">
    <h2 class="h-green">Pembelian ke Supplier (Kulakan)</h2>
    <form method="post" id="formBeli" class="jual" autocomplete="off">
      <?= csrfField() ?><?= tokenForm() ?>
      <input type="hidden" name="items" id="items">
      <div class="left">
        <h3>Data Pembelian</h3>
        <label for="supplier">Supplier <kbd>F1</kbd></label>
        <select id="supplier" name="kode_supplier" required>
          <option value="">Pilih supplier</option>
          <?php foreach ($daftarSupplier as $s): ?><option value="<?= e($s['kode_supplier']) ?>"><?= e($s['kode_supplier'] . ' - ' . $s['nama']) ?></option><?php endforeach; ?>
        </select>
        <?php if (!$daftarSupplier): ?><small>Belum ada supplier. <a href="supplier.php">Tambahkan di menu Supplier</a>.</small><?php endif; ?>
        <h3 style="margin-top:22px">Tambah Barang</h3>
        <label for="kode">Kode / nama barang <kbd>F2</kbd></label>
        <input id="kode" list="dlKode" placeholder="B001 lalu Enter" data-fokus>
        <datalist id="dlKode"><?php foreach ($barang as $b): ?><option value="<?= e($b['kode']) ?>"><?= e($b['nama']) ?> · stok <?= $b['stok'] ?> (min <?= $b['stok_minimal'] ?>)</option><?php endforeach; ?></datalist>
        <p id="msg" class="err" role="alert"></p>
      </div>
      <div class="right">
        <h3 style="margin:0">Barang yang dibeli</h3>
        <div class="scroll"><table>
          <thead><tr><th>No</th><th>Kode</th><th>Nama Barang</th><th>Stok kini</th><th>Jumlah beli</th><th>Harga beli</th><th class="n">Subtotal</th><th>Hapus</th></tr></thead>
          <tbody id="cart"></tbody>
        </table></div>
        <div class="sum">
          <div><span>Total barang</span><span id="tBrg">0</span></div>
          <div class="gt"><span>Total pembelian</span><span id="gt">0</span></div>
        </div>
        <div class="actions">
          <a class="btn b-out" href="pembelian.php">Batal <kbd>F10</kbd></a>
          <button type="submit" class="b-green">Simpan Pembelian <kbd>F9</kbd></button>
        </div>
      </div>
    </form>
    <div class="hint"><kbd>F1</kbd> Supplier <kbd>F2</kbd> Barang <kbd>F7</kbd> Ubah jumlah/harga <kbd>F8</kbd> Riwayat <kbd>F9</kbd> Simpan <kbd>F10</kbd> Batal <kbd>Ctrl+↑/↓</kbd> pilih baris <kbd>+</kbd><kbd>−</kbd> jumlah <kbd>Del</kbd> hapus baris. Harga beli yang disimpan menjadi harga dasar barang.</div>
  </section>

  <section class="card" style="margin-top:18px">
    <h2 class="h-green">Riwayat Pembelian</h2>
    <div class="pad">
      <div class="scroll"><table>
        <thead><tr><th>No. Beli</th><th>Tanggal</th><th>Supplier</th><th class="n">Barang</th><th class="n">Total</th><th>Oleh</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="7" class="empty">Belum ada pembelian.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr class="rw" tabindex="0" data-enter="<?= e(urlQuery(['lihat' => $r['no_beli'], 'hal' => $hal])) ?>">
            <td><?= e($r['no_beli']) ?></td><td><?= date('d/m/Y H:i', strtotime($r['tgl'])) ?></td><td><?= e($r['supplier']) ?></td>
            <td class="n"><?= (int)$r['brg'] ?></td><td class="n"><?= rp($r['total']) ?></td><td><?= e($r['dibuat_oleh'] ?? '-') ?></td>
            <td><a class="btn b-blue b-sm" href="<?= e(urlQuery(['lihat' => $r['no_beli'], 'hal' => $hal])) ?>" aria-label="Lihat <?= e($r['no_beli']) ?>">Lihat</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?= pager($total, $hal, $per) ?>
    </div>
    <div class="hint"><kbd>F8</kbd> ke daftar <kbd>↑</kbd><kbd>↓</kbd> pilih <kbd>Enter</kbd> lihat <kbd>PgUp</kbd><kbd>PgDn</kbd> halaman <kbd>Esc</kbd> ke form</div>
  </section>
</main>

<?php if ($lihat): ?>
<dialog id="dlg">
  <h3>Pembelian <?= e($lihat['no_beli']) ?></h3>
  <p><?= date('d/m/Y H:i', strtotime($lihat['tgl'])) ?> · Supplier: <?= e($lihat['supplier']) ?> · Oleh: <?= e($lihat['dibuat_oleh'] ?? '-') ?></p>
  <table>
    <thead><tr><th>Barang</th><th class="n">Jml</th><th class="n">Harga beli</th><th class="n">Subtotal</th></tr></thead>
    <tbody>
    <?php foreach ($lihat['items'] as $i): ?>
      <tr><td><?= e($i['nama'] ?? $i['kode']) ?></td><td class="n"><?= (int)$i['jumlah'] ?></td><td class="n"><?= rp($i['harga_beli']) ?></td><td class="n"><?= rp($i['jumlah'] * $i['harga_beli']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p><strong>Total: <?= rp($lihat['total']) ?></strong></p>
  <p><a class="btn b-out" href="<?= e($tutup) ?>" autofocus>Tutup (Esc)</a></p>
</dialog>
<?php endif; ?>
<script>
const BARANG    = <?= json_encode($barang) ?>;
const ISI_AWAL  = <?= json_encode($isi) ?>;
const DLG_TUTUP = <?= json_encode($tutup) ?>;
</script>
<?php akhiriHalaman(['pembelian.js']); ?>
