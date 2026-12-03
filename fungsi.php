<?php
/* Dipakai semua halaman: sesi, koneksi, login, CSRF, dan fungsi bantu */
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();
require __DIR__ . '/koneksi.php';

function e($s)  { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rp($n) { return number_format((float)$n, 0, ',', '.'); }
function kembali($pesan, $ke = 'index.php') { $_SESSION['pesan'] = $pesan; header("Location: $ke"); exit; }
function jalan($db, $sql, $t = '', $p = []) {
    $s = $db->prepare($sql);
    if ($p) $s->bind_param($t, ...$p);
    $s->execute();
    return $s->get_result();
}

/* ---------- Pastikan migrasi_v3.sql sudah dijalankan ---------- */
$cek = (int)$db->query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND (
          (TABLE_NAME='penjualan_master' AND COLUMN_NAME IN ('grand_total','kasir','diubah_oleh'))
       OR (TABLE_NAME='barang' AND COLUMN_NAME IN ('foto','harga_dasar','stok','stok_minimal'))
       OR (TABLE_NAME='pengguna' AND COLUMN_NAME IN ('id','peran'))
       OR (TABLE_NAME='penjualan_detil' AND COLUMN_NAME IN ('harga_pokok','diskon'))
       OR (TABLE_NAME='supplier' AND COLUMN_NAME='kode_supplier')
       OR (TABLE_NAME='pembelian_master' AND COLUMN_NAME IN ('no_beli','kode_supplier'))
       OR (TABLE_NAME='pembelian_detil' AND COLUMN_NAME='no_beli'))")->fetch_assoc()['c'];
if ($cek < 15) die('Database belum diperbarui. Jalankan migrasi_v3.sql sampai migrasi_v6.sql (yang belum) di phpMyAdmin (database pos_db), lalu muat ulang halaman.');

/* ---------- Login & CSRF ---------- */
function pengguna() { return $_SESSION['user'] ?? null; }
/* Cek login dan muat ulang peran dari database di setiap halaman (perubahan peran langsung berlaku) */
function wajibLogin() {
    global $db;
    $u = $_SESSION['user'] ?? null;
    if ($u) {
        $r = jalan($db, "SELECT username, nama, peran FROM pengguna WHERE username=?", 's', [$u['username']])->fetch_assoc();
        if ($r) { $_SESSION['user'] = $r; return; }
        $_SESSION = [];                                   // akun sudah tidak ada
    }
    header('Location: login.php'); exit;
}
function adalahSpv() { return (pengguna()['peran'] ?? '') === 'spv'; }
function wajibSpv() { if (!adalahSpv()) kembali('Halaman ini hanya untuk supervisor (SPV).'); }
function peranLabel($p) { return $p === 'spv' ? 'Supervisor' : 'Kasir'; }
function csrfField() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}
function cekCsrf() {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        die('Sesi tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

/* Token sekali pakai di setiap formulir simpan: mencegah penyimpanan ganda (stok tidak berubah dua kali) */
function tokenForm() {
    $t = bin2hex(random_bytes(12));
    $_SESSION['tokens'] = array_slice(($_SESSION['tokens'] ?? []) + [$t => time()], -30, null, true);
    return '<input type="hidden" name="token" value="' . $t . '">';
}
function pakaiToken() {
    $t = (string)($_POST['token'] ?? '');
    if ($t === '' || !isset($_SESSION['tokens'][$t])) return false;
    unset($_SESSION['tokens'][$t]);
    return true;
}

require_once __DIR__ . '/lib_ekspor.php';

/* ---------- Pagination & URL ---------- */
function urlQuery($ubah = []) {                      // URL halaman ini dengan filter yang sama
    $p = $_GET; unset($p['lihat'], $p['hapus'], $p['edit'], $p['ubah']);
    $p = array_filter(array_merge($p, $ubah), fn($v) => $v !== '' && $v !== null);
    return '?' . http_build_query($p);
}
function halAktif($total, $per) { return min(max(1, (int)ceil($total / $per)), max(1, (int)($_GET['hal'] ?? 1))); }
function pager($total, $hal, $per) {
    $max = max(1, (int)ceil($total / $per));
    $a = $total ? ($hal - 1) * $per + 1 : 0;
    $h = '<div class="pager"><span>Menampilkan ' . $a . ' - ' . min($total, $hal * $per) . ' dari ' . $total . ' data</span><span>';
    if ($hal > 1) $h .= '<a data-prev href="' . e(urlQuery(['hal' => $hal - 1])) . '" aria-label="Sebelumnya">‹</a>';
    for ($i = max(1, $hal - 2); $i <= min($max, $hal + 2); $i++)
        $h .= '<a class="' . ($i === $hal ? 'on' : '') . '" href="' . e(urlQuery(['hal' => $i])) . '">' . $i . '</a>';
    if ($hal < $max) $h .= '<a data-next href="' . e(urlQuery(['hal' => $hal + 1])) . '" aria-label="Berikutnya">›</a>';
    return $h . '</span></div>';
}

/* ---------- Perhitungan nota ---------- */
function hitungTotal($hrg, $dsk, $tipe) {            // [subtotal, potongan, grand total]; selalu dihitung di server
    $pot = $tipe === '%' ? $hrg * min($dsk, 100) / 100 : min($dsk, $hrg);
    return [$hrg, $pot, round($hrg - $pot)];
}
function pecahan($n) {
    $n = (int)round($n); $out = [];
    foreach ([100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100] as $d) {
        $c = intdiv($n, $d);
        if ($c) { $out[] = [$d, $c]; $n -= $c * $d; }
    }
    return [$out, $n];
}
function teksPecahan($n) {
    [$o, $sisa] = pecahan($n);
    if (!$o) return '-';
    $t = array_map(fn($x) => $x[1] . ' ' . ($x[0] >= 1000 ? 'lembar' : 'keping') . ' Rp' . rp($x[0]), $o);
    return implode(', ', $t) . ($sisa > 0 ? " (sisa Rp$sisa dibulatkan)" : '');
}
function nomorBerikut($db, $tabel, $kolom, $awal) {      // nomor berikutnya mengikuti format nomor terakhir (awalan + angka)
    $r = $db->query("SELECT $kolom k FROM $tabel ORDER BY LENGTH($kolom) DESC, $kolom DESC LIMIT 1")->fetch_assoc();
    if (!$r || !preg_match('/^(.*?)(\d+)$/', $r['k'], $m)) return $awal;
    return $m[1] . str_pad((string)((int)$m[2] + 1), strlen($m[2]), '0', STR_PAD_LEFT);
}
function notaBaru($db) { return nomorBerikut($db, 'penjualan_master', 'no_nota', 'N0001'); }
/* Jumlah barang yang stoknya sudah di batas minimal atau di bawahnya (harus kulakan) */
function jumlahKulakan($db) { return (int)$db->query("SELECT COUNT(*) c FROM barang WHERE stok <= stok_minimal")->fetch_assoc()['c']; }
function ambilTrx($db, $nota) {
    $h = jalan($db, "SELECT j.no_nota, j.tgl AS tanggal, j.kode_pelanggan, p.nama,
                            j.subtotal, j.tipe_diskon, j.diskon, j.potongan, j.grand_total, j.total_bayar, j.kembalian,
                            j.status_nota, j.jumlah_edit, j.diubah_pada, j.alasan_ubah, j.kasir, j.diubah_oleh
                     FROM penjualan_master j LEFT JOIN pelanggan p ON p.kode_pelanggan=j.kode_pelanggan
                     WHERE j.no_nota=?", 's', [$nota])->fetch_assoc();
    if (!$h) return null;
    $h['items'] = jalan($db, "SELECT d.kode_barang kode, b.nama_barang nama, d.harga, d.jumlah qty, d.harga_pokok, d.diskon
                              FROM penjualan_detil d LEFT JOIN barang b ON b.kode_barang=d.kode_barang WHERE d.no_nota=?", 's', [$nota])->fetch_all(MYSQLI_ASSOC);
    $hrg = 0;
    foreach ($h['items'] as &$i) { $i['harga'] = (float)$i['harga']; $i['qty'] = (float)$i['qty']; $i['diskon'] = (float)$i['diskon']; $hrg += $i['qty'] * $i['harga'] - $i['diskon']; }
    unset($i);
    $h['total_harga'] = $hrg;
    if ($h['grand_total'] === null) {                 // nota lama tanpa data pembayaran
        [$h['subtotal'], $h['potongan'], $h['grand_total']] = hitungTotal($hrg, 0, '%');
        $h['tipe_diskon'] = '%'; $h['diskon'] = 0; $h['total_bayar'] = 0; $h['kembalian'] = 0;
    }
    foreach (['subtotal', 'diskon', 'potongan', 'grand_total', 'total_bayar', 'kembalian'] as $k) $h[$k] = (float)$h[$k];
    return $h;
}
