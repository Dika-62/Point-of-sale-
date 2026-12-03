<?php
require 'fungsi.php';
require 'layout.php';
wajibLogin();
$user = pengguna()['username'];

/* ---------- Simpan transaksi (baru / edit) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cekCsrf();
    if (!pakaiToken()) kembali('Formulir ini sudah diproses atau kedaluwarsa, jadi tidak disimpan dua kali. Muat ulang halaman jika perlu.');
    $items  = json_decode($_POST['items'] ?? '[]', true) ?: [];
    $pk     = trim($_POST['pelanggan'] ?? '');
    $tipe   = ($_POST['tipe'] ?? '%') === 'Rp' ? 'Rp' : '%';
    $dsk    = max(0, (float)($_POST['diskon'] ?? 0));
    $bayar  = (float)($_POST['bayar'] ?? 0);
    $edit   = trim($_POST['edit'] ?? '');
    $alasan = trim($_POST['alasan'] ?? '');
    $notaIn = trim($_POST['nota_baru'] ?? '');          // nomor nota yang diketik untuk transaksi baru
    if ($edit !== '' && !adalahSpv()) kembali('Edit nota hanya untuk supervisor (SPV).');
    if ($edit === '' && $notaIn !== '') {
        if (!preg_match('~^[A-Za-z0-9._/-]{1,20}$~', $notaIn)) kembali('Nomor nota hanya boleh huruf, angka, titik, strip, atau garis miring (maksimal 20 karakter).');
        if (jalan($db, "SELECT 1 FROM penjualan_master WHERE no_nota=?", 's', [$notaIn])->num_rows) kembali("Nomor nota $notaIn sudah ada. Ketik nomornya di kolom No. Nota untuk membuka dan mengubahnya.");
    }
    if (!$items || $pk === '') kembali('Pilih pelanggan dan tambahkan minimal satu barang.');
    if ($edit !== '' && $alasan === '') kembali('Alasan edit wajib diisi.', 'index.php?edit=' . urlencode($edit));
    try {
        $db->begin_transaction();
        $gabung = [];                        // satu baris per barang (PK detil = no_nota + kode_barang)
        foreach ($items as $it) {
            $k = (string)($it['kode'] ?? '');
            $gabung[$k]['q'] = ($gabung[$k]['q'] ?? 0) + max(1, (int)($it['qty'] ?? 1));
            $gabung[$k]['d'] = ($gabung[$k]['d'] ?? 0) + max(0, (float)($it['diskon'] ?? 0));    // diskon item (Rp), tidak boleh negatif
        }
        $hpLama = [];                        // harga pokok nota lama dipertahankan saat edit
        if ($edit !== '') {
            $lama = ambilTrx($db, $edit);
            if (!$lama) throw new Exception('Nota tidak ditemukan.');
            if ($lama['status_nota'] === 'Dihapus') throw new Exception('Nota yang sudah dihapus tidak bisa diedit.');
            foreach ($lama['items'] as $i) {  // stok nota lama dikembalikan dulu (hanya baris yang stoknya pernah dikurangi)
                if ($i['harga_pokok'] === null) continue;
                jalan($db, "UPDATE barang SET stok = stok + ? WHERE kode_barang=?", 'is', [(int)round($i['qty']), $i['kode']]);
                $hpLama[$i['kode']] = (float)$i['harga_pokok'];
            }
        }
        $baris = []; $hrg = 0;
        foreach ($gabung as $k => $g) {      // harga & stok diambil dari database, bukan dari browser
            $qty = $g['q']; $dItem = $g['d'];
            $r = jalan($db, "SELECT nama_barang, harga, harga_dasar, stok FROM barang WHERE kode_barang=? FOR UPDATE", 's', [$k])->fetch_assoc();
            if (!$r) throw new Exception("Barang $k tidak ditemukan.");
            if ((int)$r['stok'] < $qty) throw new Exception("Stok {$r['nama_barang']} tidak cukup (tersisa {$r['stok']}, diminta $qty).");
            if ($dItem > $qty * (float)$r['harga']) throw new Exception("Diskon item {$r['nama_barang']} melebihi nilai barangnya.");
            $baris[] = [$k, $qty, (float)$r['harga'], $hpLama[$k] ?? (float)$r['harga_dasar'], $dItem];
            $hrg += $qty * (float)$r['harga'] - $dItem;       // subtotal item = jumlah x harga - diskon item
            jalan($db, "UPDATE barang SET stok = stok - ? WHERE kode_barang=?", 'is', [$qty, $k]);
        }
        [$sub, $pot, $grand] = hitungTotal($hrg, $dsk, $tipe);
        if ($bayar < $grand) throw new Exception('Uang bayar kurang dari grand total.');
        $kemb = $bayar - $grand;

        if ($edit !== '') {
            $nota = $edit;                   // tanggal nota sengaja tidak bisa diubah
            jalan($db, "UPDATE penjualan_master SET kode_pelanggan=?, subtotal=?, tipe_diskon=?, diskon=?, potongan=?, grand_total=?,
                        total_bayar=?, kembalian=?, status_nota='Diedit', jumlah_edit=jumlah_edit+1, diubah_pada=NOW(), alasan_ubah=?, diubah_oleh=?
                        WHERE no_nota=?", 'sdsdddddsss', [$pk, $sub, $tipe, $dsk, $pot, $grand, $bayar, $kemb, $alasan, $user, $nota]);
            jalan($db, "DELETE FROM penjualan_detil WHERE no_nota=?", 's', [$nota]);
        } else {
            $nota = $notaIn !== '' ? $notaIn : notaBaru($db);
            jalan($db, "INSERT INTO penjualan_master (no_nota,tgl,kode_pelanggan,subtotal,tipe_diskon,diskon,potongan,grand_total,total_bayar,kembalian,status_nota,jumlah_edit,kasir)
                        VALUES (?,NOW(),?,?,?,?,?,?,?,?,'Normal',0,?)", 'ssdsddddds', [$nota, $pk, $sub, $tipe, $dsk, $pot, $grand, $bayar, $kemb, $user]);
        }
        foreach ($baris as [$k, $qty, $h, $hp, $di]) {
            jalan($db, "INSERT INTO penjualan_detil (no_nota,kode_barang,jumlah,harga,harga_pokok,diskon) VALUES (?,?,?,?,?,?)", 'ssiddd', [$nota, $k, $qty, $h, $hp, $di]);
        }
        $db->commit();
    } catch (Throwable $x) {
        $db->rollback();
        kembali('Gagal menyimpan transaksi: ' . $x->getMessage());
    }
    kembali("Transaksi $nota disimpan. Kembalian Rp" . rp($kemb) . ': ' . teksPecahan($kemb));
}

/* ---------- Data form ---------- */
$barang = $db->query("SELECT kode_barang kode, nama_barang nama, satuan, harga, stok FROM barang ORDER BY kode_barang")->fetch_all(MYSQLI_ASSOC);
foreach ($barang as &$b) { $b['harga'] = (float)$b['harga']; $b['stok'] = (int)$b['stok']; }
unset($b);
$pelanggan = $db->query("SELECT kode_pelanggan kode, nama, status_pelanggan status FROM pelanggan ORDER BY kode_pelanggan")->fetch_all(MYSQLI_ASSOC);
if (isset($_GET['edit']) && !adalahSpv()) kembali('Edit nota hanya untuk supervisor (SPV).');
$edit = isset($_GET['edit']) ? ambilTrx($db, $_GET['edit']) : null;
if (isset($_GET['edit']) && !$edit) kembali('Nota tidak ditemukan.', 'transaksi.php');
if ($edit && $edit['status_nota'] === 'Dihapus') kembali('Nota yang sudah dihapus tidak bisa diedit.', 'transaksi.php');
$lihat = isset($_GET['lihat']) ? ambilTrx($db, $_GET['lihat']) : null;       // mode lihat: nota ditampilkan di form, tidak bisa diubah
if (isset($_GET['lihat']) && !$lihat) kembali('Nota tidak ditemukan.');
if ($lihat) $edit = null;
$data = $edit ?: $lihat;                                                       // nota yang sedang tampil di form (edit atau lihat)
$notaForm = $data ? $data['no_nota'] : notaBaru($db);
if (!$data && isset($_GET['nota']) && preg_match('~^[A-Za-z0-9._/-]{1,20}$~', $_GET['nota'])) {      // nomor yang diketik di kolom No. Nota
    if (jalan($db, "SELECT 1 FROM penjualan_master WHERE no_nota=?", 's', [$_GET['nota']])->num_rows) { header('Location: index.php?lihat=' . urlencode($_GET['nota'])); exit; }
    $notaForm = $_GET['nota'];
}
$tglForm  = date('d/m/Y H:i', $data ? strtotime($data['tanggal']) : time());

mulaiHalaman('Kasir', 'kasir');
?>
<main class="wrap">
  <section class="card">
    <h2 class="h-blue">Form Penjualan</h2>
    <form method="post" id="formJual" class="jual" autocomplete="off">
      <?= csrfField() ?><?= tokenForm() ?>
      <input type="hidden" name="edit" value="<?= $edit ? e($edit['no_nota']) : '' ?>">
      <input type="hidden" name="items" id="items">
      <div class="left">
        <?php if ($lihat): $st = $lihat['status_nota']; ?>
          <div class="info"><b>Mode lihat (hanya baca)</b><br>
            Status: <?php if ($st === 'Diedit'): ?><span class="badge b-edit">★ Diedit ×<?= (int)$lihat['jumlah_edit'] ?></span><?php elseif ($st === 'Dihapus'): ?><span class="badge b-del">✕ Dihapus</span><?php else: ?><span class="b-ok">✓ Normal</span><?php endif; ?>
            · Kasir: <?= e($lihat['kasir'] ?? '-') ?>
            <?php if ($st !== 'Normal'): ?><br>Terakhir <?= $st === 'Dihapus' ? 'dihapus' : 'diedit' ?>: <?= $lihat['diubah_pada'] ? date('d/m/Y H:i', strtotime($lihat['diubah_pada'])) : '-' ?> oleh <?= e($lihat['diubah_oleh'] ?? '-') ?><br>Alasan: <?= e($lihat['alasan_ubah'] ?? '-') ?><?php endif; ?>
            <?php if ($lihat['total_bayar'] <= 0): ?><br><em>Data pembayaran tidak tersedia (nota lama).</em><?php endif; ?>
          </div>
        <?php endif; ?>
        <?php if ($edit): ?><div class="warn">★ Mode <b>EDIT</b> nota <?= e($edit['no_nota']) ?>. Perubahan dicatat dan nota ditandai "Diedit". Isi alasan dan masukkan ulang uang bayar.</div><?php endif; ?>
        <h3>Data Transaksi</h3>
        <label for="nota">No. Nota <kbd>Alt+N</kbd></label>
        <input id="nota" <?= $data ? '' : 'name="nota_baru" maxlength="20"' ?> list="dlNota" value="<?= e($notaForm) ?>" data-awal="<?= e($notaForm) ?>" aria-describedby="infoNota" <?= $lihat ? 'data-fokus' : '' ?>>
        <datalist id="dlNota"></datalist>
        <small id="infoNota">Ketik nomor nota lalu Enter. Nomor yang sudah ada dibuka, nomor yang belum ada dipakai untuk transaksi baru.</small>
        <label for="tgl"><?= $data ? 'Tanggal nota (terkunci)' : 'Tanggal (otomatis)' ?></label><input id="tgl" value="<?= e($tglForm) ?>" readonly>
        <label for="plg">Pelanggan <kbd>F1</kbd></label>
        <select id="plg" name="pelanggan" <?= $lihat ? 'disabled' : '' ?>>
          <?php foreach ($pelanggan as $pl): if ($pl['status'] === 'Aktif' || ($data && $data['kode_pelanggan'] == $pl['kode'])): ?>
            <option value="<?= e($pl['kode']) ?>" <?= ($data && $data['kode_pelanggan'] == $pl['kode']) ? 'selected' : '' ?>><?= e($pl['kode'] . ' - ' . $pl['nama']) ?></option>
          <?php endif; endforeach; ?>
        </select>
        <?php if ($edit): ?><label for="alasan">Alasan edit *</label><input id="alasan" name="alasan" data-fokus required maxlength="200"><?php endif; ?>
        <h3 style="margin-top:22px">Tambah Barang</h3>
        <label for="kode">Kode / nama barang <kbd>F2</kbd></label>
        <input id="kode" list="dlKode" placeholder="B001 lalu Enter" <?= ($edit || $lihat) ? '' : 'data-fokus' ?> <?= $lihat ? 'disabled' : '' ?>>
        <datalist id="dlKode"><?php foreach ($barang as $b): ?><option value="<?= e($b['kode']) ?>"><?= e($b['nama']) ?> · stok <?= $b['stok'] ?></option><?php endforeach; ?></datalist>
        <p id="msg" class="err" role="alert"></p>
      </div>
      <div class="right">
        <h3 style="margin:0">Daftar Barang</h3>
        <div class="scroll"><table>
          <thead><tr><th>No</th><th>Kode Barang</th><th>Nama Barang</th><th>Jumlah</th><th class="n">Harga</th><th class="n">Diskon</th><th class="n">Subtotal</th><th>Hapus</th></tr></thead>
          <tbody id="cart"></tbody>
        </table></div>
        <div class="sum">
          <div><span>Total Barang</span><span id="tBrg">0</span></div>
          <div><span>Subtotal</span><span id="tHrg">0</span></div>
          <div><span>Diskon <kbd>F3</kbd></span><span class="dk">
            <input id="dsk" name="diskon" type="number" min="0" step="any" value="<?= $data ? e($data['diskon']) : 0 ?>" <?= $lihat ? 'readonly' : '' ?>>
            <select id="dskTipe" name="tipe" <?= $lihat ? 'disabled' : '' ?>><option <?= !$data || $data['tipe_diskon'] === '%' ? 'selected' : '' ?>>%</option><option <?= $data && $data['tipe_diskon'] === 'Rp' ? 'selected' : '' ?>>Rp</option></select>
          </span></div>
          <div class="gt"><span>Grand Total</span><span id="gt">0</span></div>
          <div><span>Uang Bayar <kbd>F4</kbd></span><input id="bayar" name="bayar" inputmode="numeric" placeholder="= uang pas" <?= $lihat ? 'readonly value="' . ($lihat['total_bayar'] > 0 ? (int)$lihat['total_bayar'] : '') . '"' : '' ?>></div>
          <div><span>Kembalian</span><span id="kemb">0</span></div>
          <ul id="pecah" class="pecah" aria-live="polite"></ul>
        </div>
        <div class="actions">
          <?php if ($lihat): ?>
            <a class="btn b-out" href="index.php">Nota baru <kbd>F10</kbd></a>
            <?php if (adalahSpv() && $lihat['status_nota'] !== 'Dihapus'): ?><a class="btn b-green" href="index.php?edit=<?= urlencode($lihat['no_nota']) ?>">Edit nota ini</a><?php endif; ?>
          <?php else: ?>
            <a class="btn b-out" href="index.php">Batal <kbd>F10</kbd></a>
            <button type="submit" class="b-blue"><?= $edit ? 'Simpan Perubahan' : 'Simpan Transaksi' ?> <kbd>F9</kbd></button>
          <?php endif; ?>
        </div>
      </div>
    </form>
    <div class="hint"><kbd>Alt+N</kbd> Cari nota <kbd>F1</kbd> Pelanggan <kbd>F2</kbd> Barang <kbd>F3</kbd> Diskon <kbd>F4</kbd> Bayar <kbd>F7</kbd> Ubah jumlah <?php if (adalahSpv()): ?><kbd>F8</kbd> Daftar transaksi <?php endif; ?><kbd>F9</kbd> Simpan <kbd>F10</kbd> Batal
      <kbd>Ctrl+↑/↓</kbd> atau <kbd>PgUp/PgDn</kbd> pilih baris <kbd>+</kbd><kbd>−</kbd> jumlah <kbd>Del</kbd> hapus baris <kbd>=</kbd> uang pas di Diskon: <kbd>%</kbd> / <kbd>R</kbd> ganti tipe</div>
  </section>
</main>
<script>
const BARANG    = <?= json_encode($barang) ?>;
const CART_AWAL = <?= json_encode($data ? $data['items'] : []) ?>;
const MODE_LIHAT = <?= $lihat ? 'true' : 'false' ?>;
const MODE_EDIT  = <?= $edit ? 'true' : 'false' ?>;
const ADALAH_SPV = <?= adalahSpv() ? 'true' : 'false' ?>;
</script>
<?php akhiriHalaman(['kasir.js']); ?>
