<?php
require 'fungsi.php';
require 'layout.php';
wajibLogin();
wajibSpv();

$bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$bln3  = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
function tglValid($s) { $d = DateTime::createFromFormat('Y-m-d', (string)$s); return $d && $d->format('Y-m-d') === $s ? $s : ''; }

/* Menentukan periode (harian / mingguan / bulanan / triwulan) tempat sebuah tanggal berada */
function periode($tgl, $mode) {
    global $bulan, $bln3;
    $d = new DateTime($tgl);
    switch ($mode) {
        case 'harian':
            return [$tgl, $d->format('d/m/Y'), $tgl, $tgl];
        case 'mingguan':
            $s = (clone $d)->modify('monday this week'); $e = (clone $s)->modify('+6 days');
            return [$s->format('Y-m-d'), 'Minggu ke-' . $d->format('W') . ' (' . $s->format('d/m') . ' - ' . $e->format('d/m/Y') . ')', $s->format('Y-m-d'), $e->format('Y-m-d')];
        case 'triwulan':
            $y = (int)$d->format('Y'); $q = (int)ceil((int)$d->format('n') / 3); $m1 = ($q - 1) * 3 + 1; $m3 = $q * 3;
            $s = sprintf('%04d-%02d-01', $y, $m1); $e = (new DateTime(sprintf('%04d-%02d-01', $y, $m3)))->format('Y-m-t');
            return [$s, "Triwulan $q $y (" . $bln3[$m1] . ' - ' . $bln3[$m3] . ')', $s, $e];
        default:
            $s = $d->format('Y-m-01');
            return [$s, $bulan[(int)$d->format('n')] . ' ' . $d->format('Y'), $s, $d->format('Y-m-t')];
    }
}

$namaMode0 = ['harian' => 'Harian', 'mingguan' => 'Mingguan', 'bulanan' => 'Bulanan', 'triwulan' => 'Triwulan'];
$mode   = in_array($_GET['mode'] ?? '', ['harian', 'mingguan', 'bulanan', 'triwulan'], true) ? $_GET['mode'] : 'bulanan';
$dari   = tglValid($_GET['dari'] ?? '') ?: date('Y-01-01');
$sampai = tglValid($_GET['sampai'] ?? '') ?: date('Y-m-d');
if ($dari > $sampai) [$dari, $sampai] = [$sampai, $dari];
$catatan = '';
$batas = $mode === 'harian' ? 365 : 3650;                 // jaga agar tabel tidak terlalu panjang
if ((strtotime($sampai) - strtotime($dari)) / 86400 > $batas) {
    $dari = date('Y-m-d', strtotime("$sampai -$batas days"));
    $catatan = 'Rentang terlalu panjang, dipersingkat menjadi ' . ($batas + 1) . ' hari terakhir sampai tanggal "Sampai".';
}

/* Data per hari per status, lalu dikelompokkan di PHP */
$data = jalan($db, "SELECT DATE(j.tgl) d, j.status_nota st, COUNT(*) n, COALESCE(SUM(t.brg),0) brg, COALESCE(SUM(COALESCE(j.grand_total, t.hrg, 0)),0) tot
                    FROM penjualan_master j
                    LEFT JOIN (SELECT no_nota, SUM(jumlah) brg, SUM(jumlah*harga-diskon) hrg FROM penjualan_detil GROUP BY no_nota) t ON t.no_nota=j.no_nota
                    WHERE DATE(j.tgl) BETWEEN ? AND ? GROUP BY DATE(j.tgl), j.status_nota", 'ss', [$dari, $sampai])->fetch_all(MYSQLI_ASSOC);
$grup = [];                                               // semua periode dalam rentang, termasuk yang kosong
for ($d = new DateTime($dari), $akhir = new DateTime($sampai); $d <= $akhir; $d->modify('+1 day')) {
    [$k, $label, $s, $e] = periode($d->format('Y-m-d'), $mode);
    if (!isset($grup[$k])) $grup[$k] = ['label' => $label, 'dari' => max($s, $dari), 'sampai' => min($e, $sampai), 'nota' => 0, 'brg' => 0, 'tot' => 0, 'edit' => 0, 'hapus' => 0];
}
foreach ($data as $r) {
    $g = &$grup[periode($r['d'], $mode)[0]];
    if ($r['st'] === 'Dihapus') { $g['hapus'] += $r['n']; }
    else { $g['nota'] += $r['n']; $g['brg'] += $r['brg']; $g['tot'] += $r['tot']; if ($r['st'] === 'Diedit') $g['edit'] += $r['n']; }
    unset($g);
}
$grup = array_reverse(array_values($grup));               // terbaru di atas
$jum = ['nota' => 0, 'brg' => 0, 'tot' => 0, 'edit' => 0, 'hapus' => 0];
foreach ($grup as $g) foreach ($jum as $k => $_) $jum[$k] += $g[$k];

if ($fmt = adaEkspor()) {
    $isi = [];
    foreach ($grup as $g) $isi[] = [$g['label'], (int)$g['nota'], (float)$g['brg'], (float)$g['tot'], (int)$g['edit'], (int)$g['hapus']];
    kirimEkspor($fmt, 'riwayat_' . $mode, 'Riwayat Transaksi per ' . $namaMode0[$mode], ['Periode: ' . date('d/m/Y', strtotime($dari)) . ' - ' . date('d/m/Y', strtotime($sampai))],
                ['Periode', 'Nota', 'Barang', 'Total penjualan', 'Diedit', 'Dihapus'], $isi);
}
$per = 12; $total = count($grup); $hal = halAktif($total, $per);
$baris = array_slice($grup, ($hal - 1) * $per, $per);

/* Pintasan periode */
$hariIni = date('Y-m-d');
$qMulai = date('Y-m-01', strtotime(date('Y') . '-' . (floor((date('n') - 1) / 3) * 3 + 1) . '-01'));
$pintas = [
    'Minggu ini'   => ['harian',   date('Y-m-d', strtotime('monday this week')), date('Y-m-d', strtotime('sunday this week'))],
    'Bulan ini'    => ['harian',   date('Y-m-01'), date('Y-m-t')],
    'Triwulan ini' => ['bulanan',  $qMulai, date('Y-m-t', strtotime("$qMulai +2 months"))],
    'Tahun ini'    => ['triwulan', date('Y-01-01'), date('Y-12-31')],
];
$namaMode = ['harian' => 'Harian', 'mingguan' => 'Mingguan', 'bulanan' => 'Bulanan', 'triwulan' => 'Triwulan'];

mulaiHalaman('Riwayat', 'riwayat');
?>
<main class="wrap">
  <section class="card">
    <h2 class="h-blue">Riwayat Transaksi</h2>
    <div class="pad">
      <div class="presets">
        <?php foreach ($pintas as $nama => [$m, $a, $b]): ?>
          <a class="btn b-out b-sm" href="?<?= e(http_build_query(['mode' => $m, 'dari' => $a, 'sampai' => $b])) ?>"><?= e($nama) ?></a>
        <?php endforeach; ?>
      </div>
      <form method="get" class="filter" autocomplete="off">
        <div><label for="mode">Kelompokkan per</label>
          <select id="mode" name="mode" data-fokus data-cari><?php foreach ($namaMode as $k => $v): ?><option value="<?= $k ?>" <?= $k === $mode ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
        <div><label for="dari">Dari tanggal</label><input id="dari" type="date" name="dari" value="<?= e($dari) ?>"></div>
        <div><label for="sampai">Sampai tanggal</label><input id="sampai" type="date" name="sampai" value="<?= e($sampai) ?>"></div>
        <div class="aksi"><button type="submit" class="b-blue">Tampilkan <kbd>Enter</kbd></button><a class="btn b-out" href="riwayat.php">Reset</a></div>
      </form>
      <?php if ($catatan): ?><div class="warn"><?= e($catatan) ?></div><?php endif; ?>

      <p class="aksi-ekspor"><?= tautEkspor() ?></p>
      <div class="stats">
        <div class="stat"><small>Nota</small><b><?= rp($jum['nota']) ?></b></div>
        <div class="stat"><small>Barang terjual</small><b><?= rp($jum['brg']) ?></b></div>
        <div class="stat"><small>Total penjualan</small><b>Rp<?= rp($jum['tot']) ?></b></div>
        <div class="stat"><small>★ Diedit / ✕ Dihapus</small><b><?= $jum['edit'] ?> / <?= $jum['hapus'] ?></b></div>
      </div>

      <div class="scroll"><table>
        <thead><tr><th>Periode (<?= e($namaMode[$mode]) ?>)</th><th class="n">Nota</th><th class="n">Barang</th><th class="n">Total Penjualan</th><th class="n">★ Diedit</th><th class="n">✕ Dihapus</th></tr></thead>
        <tbody>
        <?php foreach ($baris as $g): ?>
          <tr class="rw" tabindex="0" data-enter="transaksi.php?<?= e(http_build_query(['dari' => $g['dari'], 'sampai' => $g['sampai']])) ?>">
            <td><a href="transaksi.php?<?= e(http_build_query(['dari' => $g['dari'], 'sampai' => $g['sampai']])) ?>"><?= e($g['label']) ?></a></td>
            <td class="n"><?= $g['nota'] ?></td><td class="n"><?= rp($g['brg']) ?></td><td class="n"><?= rp($g['tot']) ?></td>
            <td class="n"><?= $g['edit'] ?: '-' ?></td><td class="n"><?= $g['hapus'] ?: '-' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td>Total seluruh periode</td><td class="n"><?= $jum['nota'] ?></td><td class="n"><?= rp($jum['brg']) ?></td><td class="n"><?= rp($jum['tot']) ?></td><td class="n"><?= $jum['edit'] ?></td><td class="n"><?= $jum['hapus'] ?></td></tr></tfoot>
      </table></div>
      <p><small>Nota berstatus Dihapus tidak dihitung dalam Nota, Barang, dan Total Penjualan. Nota yang pernah diedit tetap dihitung dengan nilai terbarunya.</small></p>
      <?= pager($total, $hal, $per) ?>
    </div>
    <div class="hint"><kbd>F8</kbd> ke tabel <kbd>↑</kbd><kbd>↓</kbd> pilih <kbd>Enter</kbd> lihat nota periode itu <kbd>PgUp</kbd><kbd>PgDn</kbd> halaman <kbd>/</kbd> pilihan periode <kbd>Esc</kbd> kembali ke pilihan</div>
  </section>
</main>
<?php akhiriHalaman(); ?>
