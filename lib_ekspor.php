<?php
/* Pustaka ekspor (XLSX, PDF) dan baca file impor (XLSX, CSV). Tanpa library tambahan. */

function kolomHuruf($i) { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; }
function kolomIndeks($huruf) { $n = 0; foreach (str_split($huruf) as $c) $n = $n * 26 + ord($c) - 64; return $n - 1; }
function xmlTeks($s) { return htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
function formatAngka($v) { return number_format((float)$v, floor((float)$v) == (float)$v ? 0 : 2, ',', '.'); }

/* ---------- XLSX ---------- */
function xlsxBytes($judul, $info, $kolom, $baris, $polos = false) {
    $semua = []; if (!$polos) { $semua[] = [$judul]; foreach ($info as $i) $semua[] = [$i]; $semua[] = []; }   // polos: judul kolom di baris 1 (untuk templat impor)
    $hdr = count($semua); $semua[] = $kolom;
    foreach ($baris as $b) $semua[] = $b;
    $lebar = [];
    foreach (array_merge([$kolom], $baris) as $r) foreach ($r as $j => $v) $lebar[$j] = max($lebar[$j] ?? 8, min(50, mb_strlen((string)$v) + 3));
    $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>';
    foreach ($lebar as $j => $w) $x .= '<col min="' . ($j + 1) . '" max="' . ($j + 1) . '" width="' . $w . '" customWidth="1"/>';
    $x .= '</cols><sheetData>';
    foreach ($semua as $n => $r) {
        $x .= '<row r="' . ($n + 1) . '">';
        foreach ($r as $j => $v) {
            $ref = kolomHuruf($j) . ($n + 1); $gaya = ($n === $hdr || (!$polos && $n === 0)) ? ' s="1"' : '';
            if (is_int($v) || is_float($v)) $x .= '<c r="' . $ref . '"' . $gaya . '><v>' . $v . '</v></c>';
            else $x .= '<c r="' . $ref . '"' . $gaya . ' t="inlineStr"><is><t xml:space="preserve">' . xmlTeks($v) . '</t></is></c>';
        }
        $x .= '</row>';
    }
    $x .= '</sheetData></worksheet>';
    $nama = preg_replace('/[\[\]:*?\/\\\\]/', '', mb_substr($judul, 0, 31)) ?: 'Data';
    $berkas = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . xmlTeks($nama) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        'xl/worksheets/sheet1.xml' => $x,
    ];
    $tmp = tempnam(sys_get_temp_dir(), 'xls'); $z = new ZipArchive();
    $z->open($tmp, ZipArchive::OVERWRITE);
    foreach ($berkas as $n => $isi) $z->addFromString($n, $isi);
    $z->close(); $out = file_get_contents($tmp); unlink($tmp);
    return $out;
}
/* Cadangan kalau ekstensi zip PHP tidak aktif: tabel HTML yang bisa dibuka Excel */
function xlsHtml($judul, $info, $kolom, $baris) {
    $h = '<html><head><meta charset="UTF-8"></head><body><table border="1"><tr><td colspan="' . count($kolom) . '"><b>' . xmlTeks($judul) . '</b></td></tr>';
    foreach ($info as $i) $h .= '<tr><td colspan="' . count($kolom) . '">' . xmlTeks($i) . '</td></tr>';
    $h .= '<tr>' . implode('', array_map(fn($k) => '<th>' . xmlTeks($k) . '</th>', $kolom)) . '</tr>';
    foreach ($baris as $r) $h .= '<tr>' . implode('', array_map(fn($v) => '<td>' . xmlTeks($v) . '</td>', $r)) . '</tr>';
    return $h . '</table></body></html>';
}

/* ---------- PDF (tabel teks sederhana, font Helvetica) ---------- */
function lebarTeks($s, $fs, $tebal = false) {
    $w = 0;
    foreach (preg_split('//u', (string)$s, -1, PREG_SPLIT_NO_EMPTY) as $c) {
        if (ctype_digit($c)) $w += .556; elseif ($c === ' ' || $c === '.' || $c === ',' || $c === ':' || $c === ';') $w += .278;
        elseif (strpos("iljtfI|!'", $c) !== false) $w += .26; elseif (strpos('mwMW', $c) !== false) $w += .85;
        elseif (ctype_upper($c)) $w += .68; else $w += .52;
    }
    return $w * $fs * ($tebal ? 1.06 : 1);
}
function pdfTeks($s) {
    $s = strtr((string)$s, ['★' => '*', '✕' => 'x', '✓' => 'v', '⚠' => '!', '‹' => '<', '›' => '>', '–' => '-', '—' => '-', '×' => 'x']);
    $t = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
    return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $t === false ? $s : $t);
}
function pdfBytes($judul, $info, $kolom, $baris, $oleh = '') {
    $fs = 9; $m = 36; $tinggiBaris = 15;
    $n = count($kolom); $angka = array_fill(0, $n, true);
    $teks = [];
    foreach ($baris as $i => $r) foreach ($kolom as $j => $_) {
        $v = $r[$j] ?? ''; if (!(is_int($v) || is_float($v))) $angka[$j] = false;
        $teks[$i][$j] = (is_int($v) || is_float($v)) ? formatAngka($v) : (string)$v;
    }
    $pref = [];
    foreach ($kolom as $j => $k) { $w = lebarTeks($k, $fs, true); foreach ($teks as $r) $w = max($w, lebarTeks($r[$j], $fs)); $pref[$j] = min(230, $w + 10); }
    $lebarHal = array_sum($pref) + 2 * $m > 595 ? 842 : 595; $tinggiHal = $lebarHal === 842 ? 595 : 842;
    $pakai = $lebarHal - 2 * $m;
    if (array_sum($pref) > $pakai) { $f = $pakai / array_sum($pref); foreach ($pref as $j => $w) $pref[$j] = max(28, $w * $f); }
    $x0 = []; $x = $m; foreach ($pref as $j => $w) { $x0[$j] = $x; $x += $w; }
    $xAkhir = $x;
    $potong = function ($s, $lebar, $tebal = false) use ($fs) {
        $s = (string)$s; if (lebarTeks($s, $fs, $tebal) <= $lebar - 8) return $s;
        while ($s !== '' && lebarTeks($s . '...', $fs, $tebal) > $lebar - 8) $s = mb_substr($s, 0, -1);
        return $s . '...';
    };
    $halaman = []; $cur = ''; $y = $tinggiHal - $m;
    $tulis = function ($x, $y, $t, $font = 'F1', $ukuran = null) use (&$cur, $fs) { $cur .= sprintf("BT /%s %.1f Tf %.2f %.2f Td (%s) Tj ET\n", $font, $ukuran ?? $fs, $x, $y, pdfTeks($t)); };
    $garis = function ($x1, $y, $x2, $abu = 0) use (&$cur) { $cur .= sprintf("%.2f G %.2f %.2f m %.2f %.2f l S\n", $abu, $x1, $y, $x2, $y); };
    $header = function () use (&$y, &$cur, $kolom, $pref, $x0, $angka, $tulis, $garis, $potong, $xAkhir, $m, $tinggiBaris, $fs) {
        foreach ($kolom as $j => $k) {
            $t = $potong($k, $pref[$j], true);
            $tulis($angka[$j] ? $x0[$j] + $pref[$j] - 4 - lebarTeks($t, $fs, true) : $x0[$j] + 4, $y - 10, $t, 'F2');
        }
        $garis($m, $y - 13, $xAkhir, 0); $y -= $tinggiBaris + 2;
    };
    $tulis($m, $y - 14, $judul, 'F2', 14); $y -= 24;
    foreach ($info as $l) { $tulis($m, $y - 9, $l); $y -= 13; }
    $y -= 8; $header();
    foreach ($baris as $i => $_) {
        if ($y < $m + 30) { $halaman[] = $cur; $cur = ''; $y = $tinggiHal - $m; $header(); }
        foreach ($kolom as $j => $__) {
            $t = $potong($teks[$i][$j], $pref[$j]);
            $tulis($angka[$j] ? $x0[$j] + $pref[$j] - 4 - lebarTeks($t, $fs) : $x0[$j] + 4, $y - 10, $t);
        }
        $garis($m, $y - 13, $xAkhir, .85); $y -= $tinggiBaris;
    }
    if (!$baris) { $tulis($m + 4, $y - 10, 'Tidak ada data.'); }
    $halaman[] = $cur; $N = count($halaman);
    $obj = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>', 4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
    $kids = [];
    foreach ($halaman as $i => $isi) {
        $kaki = sprintf("BT /F1 8 Tf %.2f %.2f Td (%s) Tj ET\n", $m, 20, pdfTeks('Dicetak ' . date('d/m/Y H:i') . ($oleh ? ' oleh ' . $oleh : '') . '   Halaman ' . ($i + 1) . ' dari ' . $N));
        $isi .= $kaki; $p = 5 + $i * 2; $kids[] = "$p 0 R";
        $obj[$p] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $lebarHal $tinggiHal] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents " . ($p + 1) . " 0 R >>";
        $obj[$p + 1] = "<< /Length " . strlen($isi) . " >>\nstream\n$isi" . "endstream";
    }
    $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $N . ' >>';
    ksort($obj);
    $out = "%PDF-1.4\n"; $off = [];
    foreach ($obj as $no => $isi) { $off[$no] = strlen($out); $out .= "$no 0 obj\n$isi\nendobj\n"; }
    $xref = strlen($out); $maks = max(array_keys($obj));
    $out .= "xref\n0 " . ($maks + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= $maks; $i++) $out .= sprintf("%010d 00000 n \n", $off[$i]);
    return $out . "trailer\n<< /Size " . ($maks + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
}

/* Kirim file ekspor ke browser lalu hentikan halaman */
function kirimEkspor($format, $namaFile, $judul, $info, $kolom, $baris, $polos = false) {
    $dasar = preg_replace('/[^A-Za-z0-9_-]+/', '_', $namaFile) . '_' . date('Ymd_His');
    header('Cache-Control: no-store');
    if ($format === 'pdf') {
        header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="' . $dasar . '.pdf"');
        echo pdfBytes($judul, $info, $kolom, $baris, pengguna()['nama'] ?? ''); exit;
    }
    if (class_exists('ZipArchive')) {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); header('Content-Disposition: attachment; filename="' . $dasar . '.xlsx"');
        echo xlsxBytes($judul, $info, $kolom, $baris, $polos); exit;
    }
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8'); header('Content-Disposition: attachment; filename="' . $dasar . '.xls"');
    echo xlsHtml($judul, $info, $kolom, $baris); exit;
}
function adaEkspor() { return in_array($_GET['ekspor'] ?? '', ['xlsx', 'pdf'], true) ? $_GET['ekspor'] : null; }
function tautEkspor() {
    return '<span class="ekspor">Export: <a class="btn b-out b-sm" href="' . e(urlQuery(['ekspor' => 'xlsx'])) . '">XLS</a> <a class="btn b-out b-sm" href="' . e(urlQuery(['ekspor' => 'pdf'])) . '">PDF</a></span>';
}

/* ---------- Baca file impor (XLSX atau CSV) menjadi baris-baris teks ---------- */
function bacaTabel($path, $namaAsli, &$err) {
    $ext = strtolower(pathinfo($namaAsli, PATHINFO_EXTENSION));
    if ($ext === 'csv') {
        $f = fopen($path, 'r'); $baris = [];
        $kepala = fgets($f); rewind($f);
        $sep = substr_count($kepala, ';') > substr_count($kepala, ',') ? ';' : ',';
        while (($r = fgetcsv($f, 0, $sep)) !== false) { if ($r === [null]) continue; $baris[] = array_map(fn($v) => trim((string)$v), $r); }
        fclose($f);
        if ($baris) $baris[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', $baris[0][0]);
        return $baris;
    }
    if ($ext !== 'xlsx') { $err = 'Format file harus .xlsx atau .csv.'; return null; }
    if (!class_exists('ZipArchive') || !function_exists('simplexml_load_string')) { $err = 'Ekstensi PHP zip atau simplexml belum aktif, jadi file .xlsx belum bisa dibaca. Gunakan file .csv, atau aktifkan ekstensinya di php.ini.'; return null; }
    $z = new ZipArchive();
    if ($z->open($path) !== true) { $err = 'File Excel tidak bisa dibuka (rusak atau bukan .xlsx).'; return null; }
    $ss = [];
    if (($sx = $z->getFromName('xl/sharedStrings.xml')) !== false && ($d = simplexml_load_string($sx, 'SimpleXMLElement', LIBXML_NONET))) {
        foreach ($d->si as $si) { $t = ''; if (isset($si->t)) $t = (string)$si->t; else foreach ($si->r as $r) $t .= (string)$r->t; $ss[] = $t; }
    }
    $lembar = $z->getFromName('xl/worksheets/sheet1.xml');
    if ($lembar === false) { for ($i = 0; $i < $z->numFiles; $i++) if (preg_match('~^xl/worksheets/[^/]+\.xml$~', $z->getNameIndex($i))) { $lembar = $z->getFromIndex($i); break; } }
    if ($lembar === false || !($d = simplexml_load_string($lembar, 'SimpleXMLElement', LIBXML_NONET))) { $err = 'Lembar kerja pertama tidak ditemukan di file Excel.'; return null; }
    $baris = [];
    foreach ($d->sheetData->row as $row) {
        $r = [];
        foreach ($row->c as $c) {
            preg_match('/^([A-Z]+)/', (string)$c['r'], $m); $j = kolomIndeks($m[1]); $t = (string)$c['t'];
            $v = $t === 's' ? ($ss[(int)$c->v] ?? '') : ($t === 'inlineStr' ? (string)$c->is->t : (string)$c->v);
            $r[$j] = trim($v);
        }
        if ($r) { $maks = max(array_keys($r)); $isi = []; for ($j = 0; $j <= $maks; $j++) $isi[] = $r[$j] ?? ''; $baris[] = $isi; }
    }
    return $baris;
}
