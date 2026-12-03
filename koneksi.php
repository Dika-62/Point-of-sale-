<?php
// Koneksi ke database pos_db (default XAMPP: user root, tanpa password)
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
date_default_timezone_set('Asia/Jakarta');

try {
    $db = new mysqli('127.0.0.1', 'root', '', 'pos_db');
    $db->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    die('Koneksi database gagal: ' . htmlspecialchars($e->getMessage()));
}
