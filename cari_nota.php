<?php
/* Pencarian nota untuk kolom No. Nota di halaman Kasir (hasil JSON, maksimal 10 baris) */
require 'fungsi.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$u = $_SESSION['user'] ?? null;
if (!$u || !jalan($db, "SELECT 1 FROM pengguna WHERE username=?", 's', [$u['username']])->num_rows) { http_response_code(401); echo '[]'; exit; }

$q = trim($_GET['q'] ?? '');
$dasar = "SELECT j.no_nota nota, DATE_FORMAT(j.tgl,'%d/%m/%Y') tgl, COALESCE(p.nama,'-') nama, COALESCE(j.grand_total, t.hrg, 0) total, j.status_nota status
          FROM penjualan_master j
          LEFT JOIN pelanggan p ON p.kode_pelanggan=j.kode_pelanggan
          LEFT JOIN (SELECT no_nota, SUM(jumlah*harga) hrg FROM penjualan_detil GROUP BY no_nota) t ON t.no_nota=j.no_nota";
if (isset($_GET['persis']))  $r = jalan($db, "$dasar WHERE j.no_nota=?", 's', [$q]);
elseif ($q === '')           $r = $db->query("$dasar ORDER BY j.tgl DESC, j.no_nota DESC LIMIT 10");
else {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $r = jalan($db, "$dasar WHERE j.no_nota LIKE ? OR p.nama LIKE ? ORDER BY j.tgl DESC, j.no_nota DESC LIMIT 10", 'ss', [$like, $like]);
}
$out = $r->fetch_all(MYSQLI_ASSOC);
foreach ($out as &$o) $o['total'] = (float)$o['total'];
echo json_encode($out);
