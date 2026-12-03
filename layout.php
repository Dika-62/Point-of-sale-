<?php
/* Kerangka halaman: menu atas + pemuatan CSS/JS */
function mulaiHalaman($judul, $aktif) {
    $u = pengguna();
    $menu = [['kasir', 'index.php', 'Kasir', false], ['transaksi', 'transaksi.php', 'Transaksi', true], ['riwayat', 'riwayat.php', 'Riwayat', true],
             ['laporan', 'laporan.php', 'Laporan', true], ['pembelian', 'pembelian.php', 'Pembelian', true], ['supplier', 'supplier.php', 'Supplier', true],
             ['pelanggan', 'pelanggan.php', 'Pelanggan', true], ['barang', 'barang.php', 'Barang', true], ['pengguna', 'pengguna.php', 'Pengguna', true]];
    $no = 0;
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul) ?> - POS</title>
<script>(function(){try{var t=localStorage.getItem('tema');if(!t)t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';document.documentElement.dataset.tema=t}catch(e){}})()</script>
<link rel="stylesheet" href="style.css">
</head>
<body class="hal-<?= e($aktif) ?>">
<?php if ($u): ?>
<nav class="menu" aria-label="Menu utama">
  <span class="brand">POS Toko</span>
  <?php foreach ($menu as [$k, $href, $teks, $khususSpv]): if ($khususSpv && !adalahSpv()) continue; $no++; ?>
    <a href="<?= $href ?>" data-alt="<?= $no ?>" class="<?= $k === $aktif ? 'on' : '' ?>" <?= $k === $aktif ? 'aria-current="page"' : '' ?>><?= $teks ?> <kbd>Alt+<?= $no ?></kbd></a>
  <?php endforeach; ?>
  <span class="sp"></span>
  <span class="user"><?= e($u['nama']) ?> <small>(<?= e(peranLabel($u['peran'] ?? '')) ?>)</small></span>
  <button type="button" id="btnTema" class="b-nav" aria-pressed="false">Tema <kbd>Alt+T</kbd></button>
  <form method="post" action="logout.php" id="formKeluar"><?= csrfField() ?><button type="submit" class="b-nav">Keluar <kbd>Alt+L</kbd></button></form>
</nav>
<?php if (adalahSpv() && ($kulakan = jumlahKulakan($GLOBALS['db'])) > 0): ?>
<div class="alert-kulakan" role="alert">⚠ <b><?= $kulakan ?> barang harus kulakan</b> (stok sama dengan atau di bawah minimal). <a href="laporan.php?jenis=kulakan">Lihat laporan kulakan</a></div>
<?php endif; ?>
<?php endif; ?>
<?php
}
function akhiriHalaman($skrip = []) {
    $pesan = $_SESSION['pesan'] ?? ''; unset($_SESSION['pesan']);
    if ($pesan): ?><div id="toast" role="status"><?= e($pesan) ?></div><?php endif; ?>
<script src="app.js"></script>
<?php foreach ($skrip as $s): ?><script src="<?= e($s) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

/* Dialog rincian nota (dipakai halaman Transaksi dan Kasir) */
function dialogLihat($lihat, $tutup) { ?>
<dialog id="dlg">
  <h3>Nota <?= e($lihat['no_nota']) ?>
    <?php if ($lihat['status_nota'] === 'Diedit'): ?><span class="badge b-edit">★ Diedit ×<?= (int)$lihat['jumlah_edit'] ?></span>
    <?php elseif ($lihat['status_nota'] === 'Dihapus'): ?><span class="badge b-del">✕ Dihapus</span><?php endif; ?></h3>
  <p><?= date('d/m/Y H:i', strtotime($lihat['tanggal'])) ?> · <?= e($lihat['nama'] ?? '-') ?> (<?= e($lihat['kode_pelanggan']) ?>) · Kasir: <?= e($lihat['kasir'] ?? '-') ?></p>
  <table>
    <thead><tr><th>Barang</th><th class="n">Jml</th><th class="n">Harga</th><th class="n">Diskon</th><th class="n">Subtotal</th></tr></thead>
    <tbody>
    <?php foreach ($lihat['items'] as $i): ?>
      <tr><td><?= e($i['nama']) ?></td><td class="n"><?= $i['qty'] ?></td><td class="n"><?= rp($i['harga']) ?></td><td class="n"><?= rp($i['diskon']) ?></td><td class="n"><?= rp($i['qty'] * $i['harga'] - $i['diskon']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p>Subtotal: <?= rp($lihat['subtotal']) ?><br>
     Diskon: <?= e($lihat['diskon']) ?> <?= e($lihat['tipe_diskon']) ?> (potongan <?= rp($lihat['potongan']) ?>)<br>
     <strong>Grand total: <?= rp($lihat['grand_total']) ?></strong><br>
     <?php if ($lihat['total_bayar'] > 0): ?>
     Uang bayar: <?= rp($lihat['total_bayar']) ?><br>Kembalian: <?= rp($lihat['kembalian']) ?> → <?= e(teksPecahan($lihat['kembalian'])) ?>
     <?php else: ?><em>Data pembayaran tidak tersedia (nota lama).</em><?php endif; ?></p>
  <?php if ($lihat['status_nota'] !== 'Normal'): ?>
    <p><b>Terakhir <?= $lihat['status_nota'] === 'Dihapus' ? 'dihapus' : 'diedit' ?>:</b> <?= $lihat['diubah_pada'] ? date('d/m/Y H:i', strtotime($lihat['diubah_pada'])) : '-' ?> oleh <?= e($lihat['diubah_oleh'] ?? '-') ?><br>
       <b>Alasan:</b> <?= e($lihat['alasan_ubah'] ?? '-') ?></p>
  <?php endif; ?>
  <p><a class="btn b-out" href="<?= e($tutup) ?>" autofocus>Tutup (Esc)</a></p>
</dialog>
<?php }
