<?php
require 'fungsi.php';
require 'layout.php';
wajibLogin();
wajibSpv();
$user = pengguna()['username'];

/* ---------- Hapus nota (soft delete: data tetap ada, hanya ditandai) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cekCsrf();
    $nota = trim($_POST['no_nota'] ?? ''); $alasan = trim($_POST['alasan'] ?? '');
    if ($alasan === '') kembali('Alasan penghapusan wajib diisi.', 'transaksi.php');
    try {
        $db->begin_transaction();
        $lama = ambilTrx($db, $nota);
        if (!$lama) throw new Exception('Nota tidak ditemukan.');
        if ($lama['status_nota'] === 'Dihapus') throw new Exception('Nota sudah dihapus.');
        foreach ($lama['items'] as $i) {   // nota dibatalkan: barang kembali ke stok (hanya baris yang stoknya pernah dikurangi)
            if ($i['harga_pokok'] !== null) jalan($db, "UPDATE barang SET stok = stok + ? WHERE kode_barang=?", 'is', [(int)round($i['qty']), $i['kode']]);
        }
        jalan($db, "UPDATE penjualan_master SET status_nota='Dihapus', diubah_pada=NOW(), alasan_ubah=?, diubah_oleh=? WHERE no_nota=?", 'sss', [$alasan, $user, $nota]);
        $db->commit();
    } catch (Throwable $x) {
        $db->rollback();
        kembali('Gagal menghapus nota: ' . $x->getMessage(), 'transaksi.php');
    }
    kembali("Nota $nota ditandai Dihapus.", 'transaksi.php');
}

/* ---------- Pencarian: 2 kolom (no. nota, pelanggan) + periode tanggal ---------- */
$fNota = trim($_GET['nota'] ?? ''); $fPlg = trim($_GET['plg'] ?? '');
$dari = $_GET['dari'] ?? ''; $sampai = $_GET['sampai'] ?? '';
if ($dari !== '' && $sampai !== '' && $dari > $sampai) [$dari, $sampai] = [$sampai, $dari];
$w = []; $t = ''; $p = [];
if ($fNota !== '') { $w[] = "j.no_nota LIKE ?"; $t .= 's'; $p[] = "%$fNota%"; }
if ($fPlg !== '')  { $w[] = "(p.nama LIKE ? OR j.kode_pelanggan LIKE ?)"; $t .= 'ss'; $p[] = "%$fPlg%"; $p[] = "%$fPlg%"; }
if ($dari !== '')   { $w[] = "DATE(j.tgl) >= ?"; $t .= 's'; $p[] = $dari; }
if ($sampai !== '') { $w[] = "DATE(j.tgl) <= ?"; $t .= 's'; $p[] = $sampai; }
$from = "FROM penjualan_master j
         LEFT JOIN pelanggan p ON p.kode_pelanggan=j.kode_pelanggan
         LEFT JOIN (SELECT no_nota, SUM(jumlah) brg, SUM(jumlah*harga-diskon) hrg FROM penjualan_detil GROUP BY no_nota) t ON t.no_nota=j.no_nota"
      . ($w ? " WHERE " . implode(' AND ', $w) : "");
$per   = 10;
$total = (int)jalan($db, "SELECT COUNT(*) c $from", $t, $p)->fetch_assoc()['c'];
$hal   = halAktif($total, $per);
$rows  = jalan($db, "SELECT j.no_nota, j.tgl AS tanggal, j.kode_pelanggan, p.nama, j.kasir, COALESCE(t.brg,0) total_barang,
                            COALESCE(j.grand_total, t.hrg, 0) grand_total, j.status_nota, j.jumlah_edit
                     $from ORDER BY j.tgl DESC, j.no_nota DESC LIMIT ? OFFSET ?", $t . 'ii', array_merge($p, [$per, ($hal - 1) * $per]))->fetch_all(MYSQLI_ASSOC);

if ($fmt = adaEkspor()) {                                   // semua transaksi yang cocok dengan filter, bukan hanya satu halaman
    $semua = jalan($db, "SELECT j.no_nota, j.tgl, p.nama, j.kasir, COALESCE(t.brg,0) brg, COALESCE(j.grand_total, t.hrg, 0) total, j.status_nota
                         $from ORDER BY j.tgl DESC, j.no_nota DESC", $t, $p)->fetch_all(MYSQLI_ASSOC);
    $info = [];
    if ($fNota !== '') $info[] = 'No. Nota: ' . $fNota;
    if ($fPlg !== '') $info[] = 'Pelanggan: ' . $fPlg;
    if ($dari !== '' || $sampai !== '') $info[] = 'Tanggal: ' . ($dari ?: '...') . ' s/d ' . ($sampai ?: '...');
    $isi = [];
    foreach ($semua as $r) $isi[] = [$r['no_nota'], date('d/m/Y H:i', strtotime($r['tgl'])), $r['nama'] ?? '-', $r['kasir'] ?? '-', (float)$r['brg'], (float)$r['total'], $r['status_nota']];
    kirimEkspor($fmt, 'transaksi', 'Daftar Transaksi Penjualan', $info ?: ['Semua transaksi'], ['No. Nota', 'Tanggal', 'Pelanggan', 'Kasir', 'Jumlah item', 'Total penjualan', 'Status'], $isi);
}
$lihat = isset($_GET['lihat']) ? ambilTrx($db, $_GET['lihat']) : null;
$hapus = isset($_GET['hapus']) ? ambilTrx($db, $_GET['hapus']) : null;
if ($hapus && $hapus['status_nota'] === 'Dihapus') $hapus = null;
$tutup = urlQuery(['hal' => $hal]);

mulaiHalaman('Transaksi', 'transaksi');
?>
<main class="wrap">
  <section class="card">
    <h2 class="h-blue">Daftar Transaksi</h2>
    <div class="pad">
      <form method="get" class="filter" autocomplete="off">
        <div><label for="fNota">No. Nota</label><input id="fNota" name="nota" value="<?= e($fNota) ?>" data-cari data-fokus placeholder="N0001"></div>
        <div><label for="fPlg">Pelanggan (nama / kode)</label><input id="fPlg" name="plg" value="<?= e($fPlg) ?>"></div>
        <div><label for="fDari">Dari tanggal</label><input id="fDari" type="date" name="dari" value="<?= e($dari) ?>"></div>
        <div><label for="fSampai">Sampai tanggal</label><input id="fSampai" type="date" name="sampai" value="<?= e($sampai) ?>"></div>
        <div class="aksi"><button type="submit" class="b-blue">Cari <kbd>Enter</kbd></button><a class="btn b-out" href="transaksi.php">Reset</a></div>
      </form>
      <p class="aksi-ekspor"><?= tautEkspor() ?></p>
      <div class="scroll"><table>
        <thead><tr><th>No. Nota</th><th>Tanggal</th><th>Pelanggan</th><th>Kasir</th><th class="n">Brg</th><th class="n">Grand Total</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8" class="empty">Tidak ada transaksi yang cocok. Ubah kata kunci atau rentang tanggal.</td></tr>
        <?php endif; foreach ($rows as $r): $del = $r['status_nota'] === 'Dihapus'; ?>
          <tr class="rw <?= $del ? 'dihapus' : '' ?>" tabindex="0"
              data-enter="<?= e(urlQuery(['lihat' => $r['no_nota'], 'hal' => $hal])) ?>"
              <?php if (!$del): ?>data-edit="index.php?edit=<?= urlencode($r['no_nota']) ?>" data-hapus="<?= e(urlQuery(['hapus' => $r['no_nota'], 'hal' => $hal])) ?>"<?php endif; ?>>
            <td><?= e($r['no_nota']) ?></td>
            <td><?= date('d/m/Y H:i', strtotime($r['tanggal'])) ?></td>
            <td><?= e($r['nama'] ?? '-') ?> <small>(<?= e($r['kode_pelanggan']) ?>)</small></td>
            <td><?= e($r['kasir'] ?? '-') ?></td>
            <td class="n"><?= (int)$r['total_barang'] ?></td>
            <td class="n"><?= rp($r['grand_total']) ?></td>
            <td class="st">
              <?php if ($r['status_nota'] === 'Diedit'): ?><span class="badge b-edit" title="Nota ini pernah diedit">★ Diedit ×<?= (int)$r['jumlah_edit'] ?></span>
              <?php elseif ($del): ?><span class="badge b-del">✕ Dihapus</span>
              <?php else: ?><span class="b-ok">✓</span><?php endif; ?>
            </td>
            <td>
              <a class="btn b-blue b-sm" href="<?= e(urlQuery(['lihat' => $r['no_nota'], 'hal' => $hal])) ?>" aria-label="Lihat <?= e($r['no_nota']) ?>">Lihat</a>
              <?php if (!$del): ?>
              <a class="btn b-green b-sm" href="index.php?edit=<?= urlencode($r['no_nota']) ?>" aria-label="Ubah <?= e($r['no_nota']) ?>">Ubah</a>
              <a class="btn b-red" href="<?= e(urlQuery(['hapus' => $r['no_nota'], 'hal' => $hal])) ?>" aria-label="Hapus <?= e($r['no_nota']) ?>">Hapus</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?= pager($total, $hal, $per) ?>
    </div>
    <div class="hint"><kbd>F8</kbd> ke daftar <kbd>↑</kbd><kbd>↓</kbd> pilih <kbd>Enter</kbd> lihat <kbd>E</kbd> edit <kbd>Del</kbd> hapus <kbd>PgUp</kbd><kbd>PgDn</kbd> halaman <kbd>/</kbd> cari <kbd>Esc</kbd> ke kolom cari</div>
  </section>
</main>

<?php if ($lihat) dialogLihat($lihat, $tutup); ?>

<?php if ($hapus): ?>
<dialog id="dlgHapus">
  <h3>Hapus nota <?= e($hapus['no_nota']) ?>?</h3>
  <p>Grand total Rp<?= rp($hapus['grand_total']) ?>. Nota tidak dihapus permanen: hanya ditandai <b>Dihapus</b> dan dicatat beserta alasannya.</p>
  <form method="post" autocomplete="off" data-konfirmasi="Apakah Anda yakin akan menghapus Data?">
    <?= csrfField() ?>
    <input type="hidden" name="no_nota" value="<?= e($hapus['no_nota']) ?>">
    <label for="alasanHapus">Alasan *</label><input id="alasanHapus" name="alasan" required maxlength="200" autofocus>
    <div class="foot"><a class="btn b-out" href="<?= e($tutup) ?>">Batal (Esc)</a><button type="submit" class="b-red">Hapus (Enter)</button></div>
  </form>
</dialog>
<?php endif; ?>
<script>const DLG_TUTUP = <?= json_encode($tutup) ?>;</script>
<?php akhiriHalaman(); ?>
