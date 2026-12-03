<?php
require 'fungsi.php';
require 'layout.php';
wajibLogin();
wajibSpv();

$daftar = ['terlaris' => 'Barang Terlaris', 'pelanggan' => 'Pelanggan Teraktif', 'keuntungan' => 'Keuntungan', 'stok' => 'Stok Barang', 'persediaan' => 'Persediaan', 'kulakan' => 'Harus Kulakan', 'tidaklaku' => 'Barang Tidak Laku'];
$jenis = array_key_exists($_GET['jenis'] ?? '', $daftar) ? $_GET['jenis'] : 'terlaris';
$bulan = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['bulan'] ?? '') ? $_GET['bulan'] : date('Y-m');
$namaBulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$labelBulan = $namaBulan[(int)substr($bulan, 5, 2)] . ' ' . substr($bulan, 0, 4);
$awal = "$bulan-01 00:00:00"; $akhir = date('Y-m-d H:i:s', strtotime("$awal +1 month"));
$perBulan = in_array($jenis, ['terlaris', 'pelanggan', 'keuntungan'], true);
$sampai = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['sampai'] ?? '') && strtotime($_GET['sampai']) ? $_GET['sampai'] : date('Y-m-d');
$mulai7 = date('Y-m-d', strtotime("$sampai -6 days"));            // barang tidak laku: jendela 7 hari yang berakhir di tanggal "sampai"
const BATAS_TIDAK_LAKU = 5;                                        // terjual kurang dari 5 dalam seminggu
$per = 15;
$semua = []; $ringkas = [];

/* Subquery total harga per nota (untuk nota lama yang belum punya grand_total) */
$totalNota = "(SELECT no_nota, SUM(jumlah*harga-diskon) hrg FROM penjualan_detil GROUP BY no_nota)";
$filter = "j.status_nota <> 'Dihapus' AND j.tgl >= ? AND j.tgl < ?";

if ($jenis === 'terlaris') {
    $semua = jalan($db, "SELECT d.kode_barang kode, COALESCE(b.nama_barang, d.kode_barang) nama, COALESCE(b.satuan,'') satuan, SUM(d.jumlah) qty, SUM((d.jumlah*d.harga-d.diskon)) nilai, COUNT(DISTINCT d.no_nota) nota
                         FROM penjualan_detil d JOIN penjualan_master j ON j.no_nota=d.no_nota LEFT JOIN barang b ON b.kode_barang=d.kode_barang
                         WHERE $filter GROUP BY d.kode_barang, b.nama_barang, b.satuan ORDER BY qty DESC, nilai DESC, nama", 'ss', [$awal, $akhir])->fetch_all(MYSQLI_ASSOC);
} elseif ($jenis === 'pelanggan') {
    $semua = jalan($db, "SELECT j.kode_pelanggan kode, COALESCE(p.nama,'-') nama, COUNT(*) nota, SUM(COALESCE(j.grand_total, t.hrg, 0)) total
                         FROM penjualan_master j LEFT JOIN pelanggan p ON p.kode_pelanggan=j.kode_pelanggan LEFT JOIN $totalNota t ON t.no_nota=j.no_nota
                         WHERE $filter GROUP BY j.kode_pelanggan, p.nama ORDER BY nota DESC, total DESC, nama", 'ss', [$awal, $akhir])->fetch_all(MYSQLI_ASSOC);
} elseif ($jenis === 'keuntungan') {
    $n = jalan($db, "SELECT COUNT(*) nota, COALESCE(SUM(COALESCE(j.grand_total, t.hrg, 0)),0) bersih, COALESCE(SUM(COALESCE(t.hrg,0)),0) kotor
                     FROM penjualan_master j LEFT JOIN $totalNota t ON t.no_nota=j.no_nota WHERE $filter", 'ss', [$awal, $akhir])->fetch_assoc();
    $semua = jalan($db, "SELECT d.kode_barang kode, COALESCE(b.nama_barang, d.kode_barang) nama, SUM(d.jumlah) qty, SUM((d.jumlah*d.harga-d.diskon)) penjualan,
                                SUM(d.jumlah*COALESCE(d.harga_pokok, b.harga_dasar, 0)) hpp,
                                MIN(COALESCE(d.harga_pokok, b.harga_dasar, 0)) hp_min
                         FROM penjualan_detil d JOIN penjualan_master j ON j.no_nota=d.no_nota LEFT JOIN barang b ON b.kode_barang=d.kode_barang
                         WHERE $filter GROUP BY d.kode_barang, b.nama_barang ORDER BY (SUM((d.jumlah*d.harga-d.diskon)) - SUM(d.jumlah*COALESCE(d.harga_pokok, b.harga_dasar, 0))) DESC", 'ss', [$awal, $akhir])->fetch_all(MYSQLI_ASSOC);
    $hpp = array_sum(array_column($semua, 'hpp'));
    $tanpaModal = count(array_filter($semua, fn($r) => (float)$r['hp_min'] <= 0));
    $ringkas = ['nota' => (int)$n['nota'], 'kotor' => (float)$n['kotor'], 'bersih' => (float)$n['bersih'], 'diskon' => (float)$n['kotor'] - (float)$n['bersih'],
                'hpp' => (float)$hpp, 'laba' => (float)$n['bersih'] - (float)$hpp, 'tanpaModal' => $tanpaModal];
} elseif ($jenis === 'stok') {
    $semua = $db->query("SELECT kode_barang kode, nama_barang nama, satuan, stok, stok_minimal FROM barang ORDER BY kode_barang")->fetch_all(MYSQLI_ASSOC);
    $ringkas = ['jenis' => count($semua), 'unit' => array_sum(array_column($semua, 'stok')),
                'habis' => count(array_filter($semua, fn($r) => (int)$r['stok'] <= 0)), 'tipis' => count(array_filter($semua, fn($r) => (int)$r['stok'] <= (int)$r['stok_minimal']))];
} elseif ($jenis === 'persediaan') {
    $semua = $db->query("SELECT kode_barang kode, nama_barang nama, satuan, stok, harga_dasar, harga, stok*harga_dasar nilai_modal, stok*harga nilai_jual FROM barang ORDER BY kode_barang")->fetch_all(MYSQLI_ASSOC);
    $ringkas = ['unit' => array_sum(array_column($semua, 'stok')), 'modal' => array_sum(array_column($semua, 'nilai_modal')), 'jual' => array_sum(array_column($semua, 'nilai_jual')),
                'tanpaModal' => count(array_filter($semua, fn($r) => (float)$r['harga_dasar'] <= 0))];
} elseif ($jenis === 'tidaklaku') {
    $semua = jalan($db, "SELECT b.kode_barang kode, b.nama_barang nama, b.satuan, b.stok, COALESCE(s.qty,0) qty
                         FROM barang b LEFT JOIN (SELECT d.kode_barang, SUM(d.jumlah) qty FROM penjualan_detil d JOIN penjualan_master j ON j.no_nota=d.no_nota
                                                  WHERE j.status_nota <> 'Dihapus' AND j.tgl >= ? AND j.tgl < ? GROUP BY d.kode_barang) s ON s.kode_barang=b.kode_barang
                         WHERE COALESCE(s.qty,0) < ? ORDER BY qty ASC, b.nama_barang", 'ssi', ["$mulai7 00:00:00", date('Y-m-d 00:00:00', strtotime("$sampai +1 day")), BATAS_TIDAK_LAKU])->fetch_all(MYSQLI_ASSOC);
} else {   // kulakan
    $semua = $db->query("SELECT kode_barang kode, nama_barang nama, satuan, stok, stok_minimal, harga_dasar FROM barang WHERE stok <= stok_minimal ORDER BY (stok - stok_minimal), nama_barang")->fetch_all(MYSQLI_ASSOC);
}

/* ---------- Ekspor XLS / PDF: seluruh data laporan, bukan hanya halaman yang tampil ---------- */
if ($fmt = adaEkspor()) {
    $periodeTeks = $perBulan ? 'Periode: ' . $labelBulan : ($jenis === 'tidaklaku' ? 'Periode: ' . date('d/m/Y', strtotime($mulai7)) . ' - ' . date('d/m/Y', strtotime($sampai)) . ' (7 hari)' : 'Per tanggal ' . date('d/m/Y'));
    $info = [$periodeTeks];
    if ($jenis === 'terlaris')       { $kol = ['No', 'Kode', 'Nama Barang', 'Jumlah terjual', 'Total penjualan', 'Di nota']; $isi = []; foreach ($semua as $n => $r) $isi[] = [$n + 1, $r['kode'], $r['nama'], (float)$r['qty'], (float)$r['nilai'], (int)$r['nota']]; }
    elseif ($jenis === 'pelanggan')  { $kol = ['No', 'Kode', 'Nama Pelanggan', 'Jumlah transaksi', 'Total pembelian']; $isi = []; foreach ($semua as $n => $r) $isi[] = [$n + 1, $r['kode'], $r['nama'], (int)$r['nota'], (float)$r['total']]; }
    elseif ($jenis === 'keuntungan') {
        $info = array_merge($info, ['Total penjualan (setelah diskon): ' . rp($ringkas['bersih']), 'Total HPP: ' . rp($ringkas['hpp']), 'Keuntungan: ' . rp($ringkas['laba'])]);
        $kol = ['Kode', 'Nama Barang', 'Terjual', 'Penjualan', 'Harga pokok', 'Laba (sebelum diskon nota)']; $isi = [];
        foreach ($semua as $r) $isi[] = [$r['kode'], $r['nama'], (float)$r['qty'], (float)$r['penjualan'], (float)$r['hpp'], (float)$r['penjualan'] - (float)$r['hpp']];
    }
    elseif ($jenis === 'stok')       { $kol = ['Kode', 'Nama Barang', 'Jumlah stok', 'Stok minimal', 'Status']; $isi = []; foreach ($semua as $r) $isi[] = [$r['kode'], $r['nama'], (int)$r['stok'], (int)$r['stok_minimal'], (int)$r['stok'] <= (int)$r['stok_minimal'] ? 'Harus kulakan' : 'Aman']; }
    elseif ($jenis === 'persediaan') { $info[] = 'Total nilai persediaan: ' . rp($ringkas['modal']); $kol = ['Kode', 'Nama Barang', 'Jumlah stok', 'Harga dasar', 'Nilai persediaan (stok x harga dasar)', 'Harga jual', 'Nilai jual (stok x harga jual)']; $isi = []; foreach ($semua as $r) $isi[] = [$r['kode'], $r['nama'], (int)$r['stok'], (float)$r['harga_dasar'], (float)$r['nilai_modal'], (float)$r['harga'], (float)$r['nilai_jual']]; }
    elseif ($jenis === 'tidaklaku')  { $kol = ['Kode', 'Nama Barang', 'Stok', 'Terjual 7 hari']; $isi = []; foreach ($semua as $r) $isi[] = [$r['kode'], $r['nama'], (int)$r['stok'], (float)$r['qty']]; }
    else                             { $kol = ['Kode', 'Nama Barang', 'Stok', 'Stok minimal', 'Saran beli']; $isi = []; foreach ($semua as $r) $isi[] = [$r['kode'], $r['nama'], (int)$r['stok'], (int)$r['stok_minimal'], max(1, (int)$r['stok_minimal'] - (int)$r['stok'] + 1)]; }
    kirimEkspor($fmt, 'laporan_' . $jenis, 'Laporan ' . $daftar[$jenis], $info, $kol, $isi);
}
$total = count($semua); $hal = halAktif($total, $per);
$baris = array_slice($semua, ($hal - 1) * $per, $per);
$no0 = ($hal - 1) * $per;
function tautJenis($j, $bulan) { return '?' . http_build_query(['jenis' => $j, 'bulan' => $bulan]); }

mulaiHalaman('Laporan', 'laporan');
?>
<main class="wrap">
  <section class="card">
    <h2 class="h-blue">Laporan</h2>
    <div class="pad">
      <nav class="tabs" aria-label="Jenis laporan">
        <?php $i = 0; foreach ($daftar as $k => $v): $i++; ?>
          <a href="<?= e(tautJenis($k, $bulan)) ?>" class="<?= $k === $jenis ? 'on' : '' ?>" data-tab="<?= $i ?>" <?= $k === $jenis ? 'aria-current="page"' : '' ?>><?= e($v) ?> <kbd><?= $i ?></kbd></a>
        <?php endforeach; ?>
      </nav>

      <?php if ($perBulan): ?>
      <form method="get" class="filter" autocomplete="off">
        <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
        <div><label for="bulan">Bulan</label><input id="bulan" type="month" name="bulan" value="<?= e($bulan) ?>" data-fokus data-cari></div>
        <div class="aksi"><button type="submit" class="b-blue">Tampilkan <kbd>Enter</kbd></button><a class="btn b-out" href="<?= e(tautJenis($jenis, date('Y-m'))) ?>">Bulan ini</a></div>
      </form>
      <h3>Periode: <?= e($labelBulan) ?></h3>
      <?php endif; ?>
      <?php if ($jenis === 'tidaklaku'): ?>
      <form method="get" class="filter" autocomplete="off">
        <input type="hidden" name="jenis" value="tidaklaku">
        <div><label for="sampai">Sampai tanggal (7 hari terakhir)</label><input id="sampai" type="date" name="sampai" value="<?= e($sampai) ?>" data-fokus data-cari></div>
        <div class="aksi"><button type="submit" class="b-blue">Tampilkan <kbd>Enter</kbd></button><a class="btn b-out" href="?jenis=tidaklaku">Hari ini</a></div>
      </form>
      <h3>Periode: <?= e(date('d/m/Y', strtotime($mulai7))) ?> - <?= e(date('d/m/Y', strtotime($sampai))) ?></h3>
      <?php endif; ?>
      <p class="aksi-ekspor"><?= tautEkspor() ?></p>

<?php if ($jenis === 'terlaris'): ?>
      <p><small>Urut dari jumlah terjual terbanyak. Nota yang dihapus tidak dihitung. Nilai penjualan dihitung sebelum diskon nota.</small></p>
      <div class="scroll"><table>
        <thead><tr><th>#</th><th>Kode</th><th>Nama Barang</th><th class="n">Jumlah terjual</th><th class="n">Nilai penjualan</th><th class="n">Di nota</th></tr></thead>
        <tbody>
        <?php if (!$baris): ?><tr><td colspan="6" class="empty">Belum ada penjualan pada bulan ini.</td></tr><?php endif; ?>
        <?php foreach ($baris as $n => $r): ?><tr><td><?= $no0 + $n + 1 ?></td><td><?= e($r['kode']) ?></td><td><?= e($r['nama']) ?></td><td class="n"><?= rp($r['qty']) ?> <?= e($r['satuan']) ?></td><td class="n"><?= rp($r['nilai']) ?></td><td class="n"><?= (int)$r['nota'] ?></td></tr><?php endforeach; ?>
        </tbody>
      </table></div>

<?php elseif ($jenis === 'pelanggan'): ?>
      <p><small>Urut dari jumlah transaksi terbanyak (nota yang dihapus tidak dihitung).</small></p>
      <div class="scroll"><table>
        <thead><tr><th>#</th><th>Kode</th><th>Pelanggan</th><th class="n">Jumlah transaksi</th><th class="n">Total belanja</th></tr></thead>
        <tbody>
        <?php if (!$baris): ?><tr><td colspan="5" class="empty">Belum ada transaksi pada bulan ini.</td></tr><?php endif; ?>
        <?php foreach ($baris as $n => $r): ?><tr><td><?= $no0 + $n + 1 ?></td><td><?= e($r['kode']) ?></td><td><?= e($r['nama']) ?></td><td class="n"><?= (int)$r['nota'] ?></td><td class="n"><?= rp($r['total']) ?></td></tr><?php endforeach; ?>
        </tbody>
      </table></div>

<?php elseif ($jenis === 'keuntungan'): $L = $ringkas; ?>
      <?php if ($L['tanpaModal'] > 0): ?><div class="alert-merah">⚠ <?= $L['tanpaModal'] ?> barang terjual belum punya harga dasar (0), sehingga keuntungan tampak terlalu besar. Isi harga dasarnya di menu Barang.</div><?php endif; ?>
      <div class="stats">
        <div class="stat"><small>Nota</small><b><?= $L['nota'] ?></b></div>
        <div class="stat"><small>Penjualan kotor</small><b>Rp<?= rp($L['kotor']) ?></b></div>
        <div class="stat"><small>Diskon</small><b>Rp<?= rp($L['diskon']) ?></b></div>
        <div class="stat"><small>Total penjualan</small><b>Rp<?= rp($L['bersih']) ?></b></div>
        <div class="stat"><small>Harga pokok barang terjual</small><b>Rp<?= rp($L['hpp']) ?></b></div>
        <div class="stat"><small>Keuntungan</small><b class="<?= $L['laba'] < 0 ? 'merah-txt' : 'hijau-txt' ?>">Rp<?= rp($L['laba']) ?></b><small><?= $L['bersih'] > 0 ? round($L['laba'] / $L['bersih'] * 100, 1) . '% dari penjualan' : '-' ?></small></div>
      </div>
      <p><small>Keuntungan = total penjualan (setelah diskon) − harga pokok barang terjual. Harga pokok memakai harga dasar saat barang dijual. Rincian per barang di bawah dihitung sebelum diskon nota.</small></p>
      <div class="scroll"><table>
        <thead><tr><th>Kode</th><th>Nama Barang</th><th class="n">Terjual</th><th class="n">Penjualan</th><th class="n">Harga pokok</th><th class="n">Laba (sebelum diskon)</th></tr></thead>
        <tbody>
        <?php if (!$baris): ?><tr><td colspan="6" class="empty">Belum ada penjualan pada bulan ini.</td></tr><?php endif; ?>
        <?php foreach ($baris as $r): ?><tr class="<?= (float)$r['hp_min'] <= 0 ? 'merah' : '' ?>"><td><?= e($r['kode']) ?></td><td><?= e($r['nama']) ?><?= (float)$r['hp_min'] <= 0 ? ' ⚠ harga dasar 0' : '' ?></td><td class="n"><?= rp($r['qty']) ?></td><td class="n"><?= rp($r['penjualan']) ?></td><td class="n"><?= rp($r['hpp']) ?></td><td class="n"><?= rp($r['penjualan'] - $r['hpp']) ?></td></tr><?php endforeach; ?>
        </tbody>
      </table></div>

<?php elseif ($jenis === 'stok'): $S = $ringkas; ?>
      <div class="stats">
        <div class="stat"><small>Jenis barang</small><b><?= $S['jenis'] ?></b></div>
        <div class="stat"><small>Total unit di stok</small><b><?= rp($S['unit']) ?></b></div>
        <div class="stat"><small>Stok habis</small><b class="<?= $S['habis'] ? 'merah-txt' : '' ?>"><?= $S['habis'] ?></b></div>
        <div class="stat"><small>Harus kulakan</small><b class="<?= $S['tipis'] ? 'merah-txt' : 'hijau-txt' ?>"><?= $S['tipis'] ?></b></div>
      </div>
      <div class="scroll"><table>
        <thead><tr><th>Kode</th><th>Nama Barang</th><th>Satuan</th><th class="n">Stok</th><th class="n">Stok minimal</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($baris as $r): $st = (int)$r['stok']; $mn = (int)$r['stok_minimal']; ?>
          <tr class="<?= $st <= $mn ? 'merah' : '' ?>"><td><?= e($r['kode']) ?></td><td><?= e($r['nama']) ?></td><td><?= e($r['satuan']) ?></td><td class="n"><?= $st ?></td><td class="n"><?= $mn ?></td>
            <td><?= $st <= 0 ? '⚠ Habis, harus kulakan' : ($st <= $mn ? '⚠ Menipis, harus kulakan' : '<span class="b-ok">✓ Aman</span>') ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>

<?php elseif ($jenis === 'persediaan'): $P = $ringkas; ?>
      <?php if ($P['tanpaModal'] > 0): ?><div class="alert-merah">⚠ <?= $P['tanpaModal'] ?> barang belum punya harga dasar (0), sehingga nilai persediaan (modal) belum akurat.</div><?php endif; ?>
      <div class="stats">
        <div class="stat"><small>Total unit</small><b><?= rp($P['unit']) ?></b></div>
        <div class="stat"><small>Nilai persediaan (stok × harga dasar)</small><b>Rp<?= rp($P['modal']) ?></b></div>
        <div class="stat"><small>Nilai jual (stok × harga jual)</small><b>Rp<?= rp($P['jual']) ?></b></div>
        <div class="stat"><small>Potensi selisih</small><b>Rp<?= rp($P['jual'] - $P['modal']) ?></b></div>
      </div>
      <div class="scroll"><table>
        <thead><tr><th>Kode</th><th>Nama Barang</th><th class="n">Jumlah</th><th class="n">Harga dasar</th><th class="n">Jumlah × harga dasar</th><th class="n">Harga jual</th><th class="n">Jumlah × harga jual</th></tr></thead>
        <tbody>
        <?php foreach ($baris as $r): ?><tr><td><?= e($r['kode']) ?></td><td><?= e($r['nama']) ?></td><td class="n"><?= (int)$r['stok'] ?></td><td class="n"><?= rp($r['harga_dasar']) ?></td><td class="n"><?= rp($r['nilai_modal']) ?></td><td class="n"><?= rp($r['harga']) ?></td><td class="n"><?= rp($r['nilai_jual']) ?></td></tr><?php endforeach; ?>
        </tbody>
        <tfoot><tr><td colspan="2">Total seluruh barang</td><td class="n"><?= rp($P['unit']) ?></td><td></td><td class="n"><?= rp($P['modal']) ?></td><td></td><td class="n"><?= rp($P['jual']) ?></td></tr></tfoot>
      </table></div>

<?php elseif ($jenis === 'tidaklaku'): ?>
      <p><small>Barang yang terjual kurang dari <?= BATAS_TIDAK_LAKU ?> dalam 7 hari terakhir (nota yang dihapus tidak dihitung), termasuk yang tidak terjual sama sekali.</small></p>
      <div class="scroll"><table>
        <thead><tr><th>Kode</th><th>Nama Barang</th><th class="n">Stok</th><th class="n">Terjual 7 hari</th><th>Keterangan</th></tr></thead>
        <tbody>
        <?php if (!$baris): ?><tr><td colspan="5" class="empty">Semua barang terjual <?= BATAS_TIDAK_LAKU ?> atau lebih dalam periode ini.</td></tr><?php endif; ?>
        <?php foreach ($baris as $r): ?><tr><td><?= e($r['kode']) ?></td><td><?= e($r['nama']) ?></td><td class="n"><?= (int)$r['stok'] ?></td><td class="n"><?= rp($r['qty']) ?></td><td><?= (float)$r['qty'] == 0 ? 'Tidak terjual' : 'Kurang laku' ?></td></tr><?php endforeach; ?>
        </tbody>
      </table></div>

<?php else: ?>
      <?php if (!$semua): ?>
        <div class="alert-ok">✓ Semua stok di atas batas minimal. Tidak ada barang yang harus dibeli.</div>
      <?php else: ?>
        <div class="alert-merah" role="alert">⚠ HARUS KULAKAN: <?= $total ?> barang stoknya sama dengan atau di bawah batas minimal. Segera beli ke supplier.
          <a href="pembelian.php?barang=<?= e(implode(',', array_map(fn($r) => $r['kode'] . ':' . max(1, (int)$r['stok_minimal'] - (int)$r['stok'] + 1), $semua))) ?>">Kulakan semua barang ini</a></div>
      <?php endif; ?>
      <div class="scroll"><table>
        <thead><tr><th>Kode</th><th>Nama Barang</th><th class="n">Stok</th><th class="n">Stok minimal</th><th class="n">Saran beli</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($baris as $r): $saran = max(1, (int)$r['stok_minimal'] - (int)$r['stok'] + 1); ?>
          <tr class="merah rw" tabindex="0" data-enter="pembelian.php?barang=<?= urlencode($r['kode'] . ':' . $saran) ?>"><td><?= e($r['kode']) ?></td><td><?= e($r['nama']) ?></td><td class="n"><?= (int)$r['stok'] ?> ⚠</td><td class="n"><?= (int)$r['stok_minimal'] ?></td><td class="n"><?= $saran ?></td>
            <td><a class="btn b-green b-sm" href="pembelian.php?barang=<?= urlencode($r['kode'] . ':' . $saran) ?>">Kulakan</a></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p><small>Saran beli = jumlah minimal agar stok kembali di atas batas minimal.</small></p>
<?php endif; ?>
      <?= pager($total, $hal, $per) ?>
    </div>
    <div class="hint"><kbd>1</kbd>-<kbd>7</kbd> ganti laporan <kbd>F8</kbd> ke tabel (laporan kulakan: <kbd>Enter</kbd> kulakan barang) <kbd>PgUp</kbd><kbd>PgDn</kbd> halaman <kbd>/</kbd> pilih bulan <kbd>Esc</kbd> kembali</div>
  </section>
</main>
<?php akhiriHalaman(['laporan.js']); ?>
