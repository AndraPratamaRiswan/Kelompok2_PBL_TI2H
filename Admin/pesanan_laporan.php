<?php
// Cetak laporan transaksi: data asli dari database (pesanan berstatus "Selesai"),
// bisa dipilih per bulan, dan bisa diunduh sebagai PDF.
require_once __DIR__ . '/includes/koneksi.php';
require_once __DIR__ . '/includes/queries/laporan.php';
require_once __DIR__ . '/includes/pesanan_helper.php';

date_default_timezone_set('Asia/Jakarta');

// function laporanNamaBulan(string $periode): string
// {
//     $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
//               'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
//     [$tahun, $bln] = explode('-', $periode);
//     return $bulan[(int) $bln] . ' ' . $tahun;
// }

// ---- periode yang dipilih (format YYYY-MM) ----
$error = '';

$hariIni      = new DateTimeImmutable('today');
$awalDefault  = $hariIni->modify('first day of this month');
$akhirDefault = $hariIni->modify('last day of this month');

$awal  = lapParseTanggal($_GET['awal']  ?? null) ?? $awalDefault;
$akhir = lapParseTanggal($_GET['akhir'] ?? null) ?? $akhirDefault;

$peringatan = '';
if ($akhir < $awal) {
    $peringatan = 'Tanggal akhir tidak boleh lebih awal dari tanggal mulai. Periode dikembalikan ke bulan ini.';
    $awal  = $awalDefault;
    $akhir = $akhirDefault;
} elseif ($awal->diff($akhir)->days > 366) {
    $peringatan = 'Rentang maksimal satu tahun. Periode dikembalikan ke bulan ini.';
    $awal  = $awalDefault;
    $akhir = $akhirDefault;
}
$periodeLabel = psnTanggalHari($awal->format('Y-m-d')) . ' s.d. ' . psnTanggalHari($akhir->format('Y-m-d'));

// ---- data transaksi ----
$transaksi = [];
if ($error === '') {
    try {
        foreach (lapTransaksi($pdo, $awal, $akhir) as $r) {
            $transaksi[] = [
                'id_raw'     => (int) $r['id_pesanan'],
                'id_pesanan' => psnKode((int) $r['id_pesanan']),
                'tanggal'    => $r['tanggal_dipesan'],
                'menu'       => $r['nama_menu'],
                'qty'        => (int) $r['jumlah'],
                'harga'      => (float) $r['harga_satuan'],
                'total'      => (float) $r['subtotal'],
            ];
        }
    } catch (PDOException $e) {
        $error = 'Data laporan gagal dibaca. Detail: ' . $e->getMessage();
    }
}

// kelompokkan per pesanan (SKKT), lengkap dengan nama pembeli dan subtotal
$kelompok = [];
foreach ($transaksi as $row) {
    $id = $row['id_raw'];
    if (!isset($kelompok[$id])) {
        $kelompok[$id] = ['kode' => $row['id_pesanan'], 'tanggal' => $row['tanggal'], 'nama' => '-', 'item' => [], 'qty' => 0, 'total' => 0.0];
    }
    $kelompok[$id]['item'][]  = $row;
    $kelompok[$id]['qty']    += $row['qty'];
    $kelompok[$id]['total']  += $row['total'];
}
if ($error === '' && !empty($kelompok)) {
    try {
        foreach (lapNamaPembeli($pdo, array_keys($kelompok)) as $id => $nama) {
            $kelompok[$id]['nama'] = $nama;
        }
    } catch (PDOException $e) {
        $error = 'Nama pembeli gagal dibaca. Detail: ' . $e->getMessage();
    }
}
$jumlahPesanan = count($kelompok);

// hitung total box, pendapatan, ama jumlah jenis menu
$totalQty = 0;
$totalPendapatan = 0.0;
$daftarJenisMenu = [];

foreach ($transaksi as $row) {
    $totalQty += $row['qty'];
    $totalPendapatan += $row['total'];
    $daftarJenisMenu[$row['menu']] = true;
}

$jumlahJenisMenu = count($daftarJenisMenu);

function laporanRupiah($nilai): string
{
    return 'Rp' . number_format((float) $nilai, 0, ',', '.');
}

function laporanTanggal($tanggal): string
{
    return psnTanggalHari($tanggal, 'pendek');
}

// fungsi untuk menyiapkan teks pdf
function laporanPdfEscape(string $text): string
{
    $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
    if ($encoded !== false) {
        $text = $encoded;
    }

    return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $text);
}

function laporanPdfText(float $x, float $y, int $size, string $text, bool $bold = false, array $color = [0.16, 0.23, 0.31]): string
{
    $font = $bold ? '/F2' : '/F1';
    return sprintf(
        "%.3f %.3f %.3f rg BT %s %d Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n",
        $color[0], $color[1], $color[2], $font, $size, $x, $y, laporanPdfEscape($text)
    );
}

function laporanPdfRect(float $x, float $y, float $w, float $h, array $color): string
{
    return sprintf("%.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f\n", $color[0], $color[1], $color[2], $x, $y, $w, $h);
}

// header tabel PDF: kolom ID Pesanan di paling kiri. $y = batas bawah kotak header.
function laporanPdfHeaderTabel(float $y): string
{
    $putih = [1, 1, 1];
    $s  = laporanPdfRect(40, $y, 762, 30, [0.25, 0.37, 0.49]);
    $s .= laporanPdfText(50, $y + 11, 9, 'ID Pesanan', false, $putih);
    $s .= laporanPdfText(125, $y + 11, 10, 'Tanggal', false, $putih);
    $s .= laporanPdfText(230, $y + 11, 10, 'Menu', false, $putih);
    $s .= laporanPdfText(500, $y + 11, 10, 'Jumlah', false, $putih);
    $s .= laporanPdfText(580, $y + 11, 9, 'Harga Satuan', false, $putih);
    $s .= laporanPdfText(720, $y + 11, 10, 'Total', false, $putih);
    return $s;
}

// PDF bisa lebih dari satu halaman: data asli jumlah barisnya tidak tetap.
function laporanBuatPdf(string $periodeLabel, array $baris, int $totalQty, int $jumlahJenisMenu, float $totalPendapatan): string
{
    $halaman = [];       // isi (stream) tiap halaman
    $batasBawah = 60;    // baris baru dibuat di halaman berikutnya kalau y di bawah ini

    $stream = '';
    $stream .= laporanPdfText(40, 548, 23, 'Cetak Laporan Transaksi', true, [0.08, 0.12, 0.18]);
    $stream .= laporanPdfText(40, 523, 11, 'SIKAT - Catering Nasi Kotak Malang by Tya');
    $stream .= laporanPdfText(40, 506, 10, 'Jl. Raya Malang No. 123 | WA: 0812-3768-xxxx');
    $stream .= laporanPdfText(40, 480, 11, 'Periode: ' . $periodeLabel, true);

    // card ringkasan
    $stream .= laporanPdfRect(40, 407, 240, 55, [0.94, 0.96, 0.98]);
    $stream .= laporanPdfRect(301, 407, 240, 55, [0.94, 0.96, 0.98]);
    $stream .= laporanPdfRect(562, 407, 240, 55, [0.12, 0.19, 0.27]);
    $stream .= laporanPdfText(53, 442, 10, 'Total Box');
    $stream .= laporanPdfText(53, 420, 16, number_format($totalQty, 0, ',', '.'), true);
    $stream .= laporanPdfText(314, 442, 10, 'Jenis Menu');
    $stream .= laporanPdfText(314, 420, 16, (string) $jumlahJenisMenu, true);
    $stream .= laporanPdfText(575, 442, 10, 'Total Pendapatan', false, [1, 1, 1]);
    $stream .= laporanPdfText(575, 420, 16, laporanRupiah($totalPendapatan), true, [1, 1, 1]);

    $stream .= laporanPdfHeaderTabel(365);

    $y = 335;
    foreach ($baris as $index => $row) {
        if ($y < $batasBawah) {
            $halaman[] = $stream;
            $stream = laporanPdfHeaderTabel(530);
            $y = 500;
        }
        $warnaBaris = ($index % 2 === 0) ? [1, 1, 1] : [0.94, 0.96, 0.98];
        $stream .= laporanPdfRect(40, $y - 8, 762, 28, $warnaBaris);
        $stream .= laporanPdfText(50, $y + 1, 9, $row['id_pesanan']);
        $stream .= laporanPdfText(125, $y + 1, 9, laporanTanggal($row['tanggal']));
        $stream .= laporanPdfText(230, $y + 1, 9, mb_strimwidth($row['menu'], 0, 48, '...'));
        $stream .= laporanPdfText(500, $y + 1, 9, number_format((int) $row['qty'], 0, ',', '.') . ' Box');
        $stream .= laporanPdfText(580, $y + 1, 9, laporanRupiah($row['harga']));
        $stream .= laporanPdfText(720, $y + 1, 9, laporanRupiah($row['total']));
        $y -= 31;
    }

    // baris total
    if ($y < $batasBawah) {
        $halaman[] = $stream;
        $stream = laporanPdfHeaderTabel(530);
        $y = 500;
    }
    $stream .= laporanPdfRect(40, $y - 8, 762, 32, [0.88, 0.92, 0.96]);
    $stream .= laporanPdfText(50, $y + 3, 10, 'TOTAL KESELURUHAN', true);
    $stream .= laporanPdfText(500, $y + 3, 10, number_format($totalQty, 0, ',', '.') . ' Box', true);
    $stream .= laporanPdfText(720, $y + 3, 10, laporanRupiah($totalPendapatan), true);
    $halaman[] = $stream;

    // nomor halaman
    $jumlahHalaman = count($halaman);
    foreach ($halaman as $i => $isi) {
        $halaman[$i] = $isi . laporanPdfText(40, 25, 8, 'Halaman ' . ($i + 1) . ' dari ' . $jumlahHalaman, false, [0.4, 0.45, 0.5]);
    }

    // pembentuk file pdf: objek 1-4 tetap (katalog, daftar halaman, 2 font), lalu tiap halaman = 2 objek
    $idHalaman = [];
    for ($i = 0; $i < $jumlahHalaman; $i++) {
        $idHalaman[] = (5 + 2 * $i) . ' 0 R';
    }
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [' . implode(' ', $idHalaman) . '] /Count ' . $jumlahHalaman . ' >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
    ];
    foreach ($halaman as $i => $isi) {
        $idIsi = 6 + 2 * $i;
        $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $idIsi . ' 0 R >>';
        $objects[] = '<< /Length ' . strlen($isi) . " >>\nstream\n" . $isi . "\nendstream";
    }

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i < count($offsets); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF";

    return $pdf;
}

// pas tombol unduh dipencet, file pdf langsung dibuat dan dikirim ke browser
if (($_GET['unduh'] ?? '') === 'pdf' && $error === '' && !empty($transaksi)) {
    $pdf = laporanBuatPdf($periodeLabel, $transaksi, $totalQty, $jumlahJenisMenu, $totalPendapatan);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="laporan-transaksi-' . $awal->format('Ymd') . '-' . $akhir->format('Ymd') . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

// ---- Excel (.xlsx) tanpa library: file dirakit sendiri dengan ZipArchive (ekstensi bawaan PHP) ----
function laporanXml($teks): string
{
    // buang karakter yang dilarang XML, lalu amankan simbol < > & " '
    $bersih = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $teks);
    return htmlspecialchars($bersih ?? '', ENT_QUOTES | ENT_XML1, 'UTF-8');
}

// satu sel: angka ditulis sebagai angka, selain itu sebagai teks (tidak pernah dibaca Excel sebagai rumus)
function laporanSel(string $ref, $nilai, int $gaya = 0): string
{
    if (is_int($nilai) || is_float($nilai)) {
        return '<c r="' . $ref . '" s="' . $gaya . '"><v>' . rtrim(rtrim(sprintf('%.2F', $nilai), '0'), '.') . '</v></c>';
    }
    return '<c r="' . $ref . '" s="' . $gaya . '" t="inlineStr"><is><t xml:space="preserve">' . laporanXml($nilai) . '</t></is></c>';
}

function laporanBuatXlsx(string $periodeLabel, array $kelompok, int $jumlahPesanan, int $totalQty, int $jumlahJenisMenu, float $totalPendapatan): string
{
    $baris  = [];
    $gabung = [];
    $r      = 0;
    $tambah = function (string ...$sel) use (&$baris, &$r): void {
        $r++;
        $baris[] = '<row r="' . $r . '">' . implode('', $sel) . '</row>';
    };

    $tambah(laporanSel('A1', 'Laporan Transaksi Penjualan', 1));
    $gabung[] = 'A1:E1';
    $tambah(laporanSel('A2', 'Catering Nasi Kotak Malang by Tya', 2));
    $gabung[] = 'A2:E2';
    $tambah(laporanSel('A3', 'Periode: ' . $periodeLabel));
    $gabung[] = 'A3:E3';
    $r++;   // baris kosong
    $tambah(laporanSel('B5', 'Jumlah Pesanan :', 12), laporanSel('C5', $jumlahPesanan . ' pesanan'));
    $tambah(laporanSel('B6', 'Total Box :', 12), laporanSel('C6', number_format($totalQty, 0, ',', '.') . ' Box'));
    $tambah(laporanSel('B7', 'Jumlah Jenis Menu :', 12), laporanSel('C7', $jumlahJenisMenu . ' jenis'));
    $tambah(laporanSel('B8', 'Total Pendapatan :', 12), laporanSel('C8', laporanRupiah($totalPendapatan)));
    $r++;   // baris kosong
    $tambah(
        laporanSel('A10', 'No.', 3), laporanSel('B10', 'Menu', 3), laporanSel('C10', 'Jumlah', 3),
        laporanSel('D10', 'Harga Satuan', 3), laporanSel('E10', 'Total', 3)
    );

    $no = 0;
    foreach ($kelompok as $k) {
        $no++;
        $n = $r + 1;
        $tambah(
            laporanSel("A$n", $no . '. ' . $k['kode'] . '  |  Atas nama: ' . $k['nama'] . '  |  Tanggal: ' . laporanTanggal($k['tanggal']), 8),
            laporanSel("B$n", '', 8), laporanSel("C$n", '', 8), laporanSel("D$n", '', 8), laporanSel("E$n", '', 8)
        );
        $gabung[] = "A$n:E$n";

        foreach ($k['item'] as $i => $it) {
            $n = $r + 1;
            $tambah(
                laporanSel("A$n", $i + 1, 5),
                laporanSel("B$n", $it['menu'], 4),
                laporanSel("C$n", $it['qty'], 6),
                laporanSel("D$n", $it['harga'], 7),
                laporanSel("E$n", $it['total'], 7)
            );
        }

        $n = $r + 1;
        $tambah(
            laporanSel("A$n", 'Subtotal ' . $k['kode'], 9), laporanSel("B$n", '', 9),
            laporanSel("C$n", $k['qty'], 10), laporanSel("D$n", '', 11), laporanSel("E$n", $k['total'], 11)
        );
        $gabung[] = "A$n:B$n";
    }

    $n = $r + 1;
    $tambah(
        laporanSel("A$n", 'TOTAL KESELURUHAN', 9), laporanSel("B$n", '', 9),
        laporanSel("C$n", $totalQty, 10), laporanSel("D$n", '', 11), laporanSel("E$n", $totalPendapatan, 11)
    );
    $gabung[] = "A$n:B$n";

    $r++;   // baris kosong
    $n = $r + 1;
    $tambah(laporanSel("A$n", 'Dicetak pada ' . date('d/m/Y H:i') . ' WIB melalui sistem SIKAT.'));
    $gabung[] = "A$n:E$n";

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<sheetViews><sheetView workbookViewId="0" showGridLines="0"/></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="15"/>'
        . '<cols><col min="1" max="1" width="7" customWidth="1"/><col min="2" max="2" width="46" customWidth="1"/>'
        . '<col min="3" max="3" width="14" customWidth="1"/><col min="4" max="5" width="18" customWidth="1"/></cols>'
        . '<sheetData>' . implode('', $baris) . '</sheetData>'
        . '<mergeCells count="' . count($gabung) . '">'
        . implode('', array_map(fn($m) => '<mergeCell ref="' . $m . '"/>', $gabung))
        . '</mergeCells>'
        . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
        . '<pageSetup paperSize="9" orientation="portrait" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';

    $styles = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<numFmts count="2"><numFmt numFmtId="164" formatCode="&quot;Rp&quot;\ #,##0"/><numFmt numFmtId="165" formatCode="#,##0&quot; Box&quot;"/></numFmts>
<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts>
<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE9E9E9"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF3F3F3"/><bgColor indexed="64"/></patternFill></fill></fills>
<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color auto="1"/></left><right style="thin"><color auto="1"/></right><top style="thin"><color auto="1"/></top><bottom style="thin"><color auto="1"/></bottom><diagonal/></border></borders>
<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
<cellXfs count="13">
<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>
<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>
<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center"/></xf>
<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>
<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center"/></xf>
<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center"/></xf>
<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>
<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>
<xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right"/></xf>
<xf numFmtId="165" fontId="1" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center"/></xf>
<xf numFmtId="164" fontId="1" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>
<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="right"/></xf>
</cellXfs>
<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
</styleSheet>
XML;

    $tmp = tempnam(sys_get_temp_dir(), 'lap');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('File sementara untuk Excel tidak bisa dibuat.');
    }
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Laporan" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>');
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->close();

    $isi = file_get_contents($tmp);
    unlink($tmp);
    return $isi === false ? '' : $isi;
}

// unduh Excel: file .xlsx dibuat saat tombol ditekan lalu dikirim ke browser
if (($_GET['unduh'] ?? '') === 'xlsx' && $error === '' && !empty($kelompok)) {
    if (!class_exists('ZipArchive')) {
        $error = 'Ekstensi PHP "zip" belum aktif. Aktifkan baris extension=zip di php.ini, lalu restart Apache.';
    } else {
        try {
            $berkas = laporanBuatXlsx($periodeLabel, $kelompok, $jumlahPesanan, $totalQty, $jumlahJenisMenu, $totalPendapatan);
            while (ob_get_level() > 0) {   // buang output lain, sebab satu karakter nyasar pun merusak file zip
                ob_end_clean();
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="laporan-transaksi-' . $awal->format('Ymd') . '-' . $akhir->format('Ymd') . '.xlsx"');
            header('Content-Length: ' . strlen($berkas));
            echo $berkas;
            exit;
        } catch (Throwable $e) {
            $error = 'File Excel gagal dibuat. Detail: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Cetak Laporan';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<?php $namaPenandatangan = 'Tya'; // ganti dengan nama pemilik / penanggung jawab ?>

<section class="page-heading no-print">
    <div>
        <h1>Cetak Laporan Transaksi</h1>
        <p class="page-description">Ringkasan transaksi pesanan yang sudah selesai.</p>
    </div>
    <a class="button button-neutral" href="index.php">Kembali ke Dashboard</a>
</section>

<?php if ($error !== ''): ?>
    <div class="form-message form-message--error no-print"><?= psnE($error) ?></div>
<?php endif; ?>

<!-- panel pengaturan: tidak ikut tercetak -->
<section class="lap-kontrol no-print">
    <form method="get" class="filter-tanggal">
        <label class="tgl-field">
            <span>Dari</span>
            <input type="date" name="awal" id="awal" value="<?= psnE($awal->format('Y-m-d')) ?>"
                   onchange="this.form.requestSubmit()">
        </label>
        <span class="tgl-sep" aria-hidden="true">→</span>
        <label class="tgl-field">
            <span>Sampai</span>
            <input type="date" name="akhir" id="akhir" value="<?= psnE($akhir->format('Y-m-d')) ?>"
                   min="<?= psnE($awal->format('Y-m-d')) ?>"
                   onchange="this.form.requestSubmit()">
        </label>
    </form>

    <div class="lap-kontrol__aksi">
        <?php if (!empty($transaksi)): ?>
            <button class="button button-primary" type="button" onclick="window.print()">Cetak</button>
            <a class="button button-neutral" href="pesanan_laporan.php?unduh=xlsx&amp;awal=<?= psnE($awal->format('Y-m-d')) ?>&amp;akhir=<?= psnE($akhir->format('Y-m-d')) ?>">Unduh Excel</a>
        <?php else: ?>
            <button class="button button-primary" type="button" disabled title="Tidak ada data untuk dicetak">Cetak</button>
        <?php endif; ?>
    </div>

    <?php if ($peringatan !== ''): ?>
        <p class="lap-kontrol__peringatan"><?= psnE($peringatan) ?></p>
    <?php endif; ?>
</section>

<script>
document.getElementById('awal').addEventListener('change', function () {
    document.getElementById('akhir').min = this.value;
});
</script>

<!-- lembar laporan: inilah yang tercetak -->
<article class="lap-kertas">
    <header class="lap-kop">
        <h2>Catering Nasi Kotak Malang by Tya</h2>
        <p>Jalan Bandara Juanda III cc 23, Malang 65139 | WA: 0896-3917-8884</p>
    </header>

    <div class="lap-judul">
        <h3>Laporan Transaksi Penjualan</h3>
        <p>Periode: <?= psnE($periodeLabel) ?></p>
    </div>

    <table class="lap-ringkasan">
        <tr><td>Jumlah Pesanan</td><td>:</td><td><?= $jumlahPesanan ?> pesanan</td></tr>
        <tr><td>Total Box</td><td>:</td><td><?= number_format($totalQty, 0, ',', '.') ?> Box</td></tr>
        <tr><td>Jumlah Jenis Menu</td><td>:</td><td><?= $jumlahJenisMenu ?> jenis</td></tr>
        <tr><td>Total Pendapatan</td><td>:</td><td><?= laporanRupiah($totalPendapatan) ?></td></tr>
    </table>

    <table class="lap-tabel">
        <thead>
            <tr>
                <th style="width:7%">No.</th>
                <th>Menu</th>
                <th style="width:13%">Jumlah</th>
                <th style="width:19%">Harga Satuan</th>
                <th style="width:19%">Total</th>
            </tr>
        </thead>

        <?php if (empty($kelompok)): ?>
            <tbody>
                <tr><td colspan="5" class="rata-tengah">Belum ada pesanan selesai pada periode ini.</td></tr>
            </tbody>
        <?php endif; ?>

        <?php $noPesanan = 0; ?>
        <?php foreach ($kelompok as $k): ?>
            <tbody class="lap-grup">
                <tr class="lap-grup__judul">
                    <td colspan="5">
                        <?= ++$noPesanan ?>. <strong><?= psnE($k['kode']) ?></strong>
                        &nbsp;|&nbsp; Atas nama: <strong><?= psnE($k['nama']) ?></strong>
                        &nbsp;|&nbsp; Tanggal: <?= psnE(laporanTanggal($k['tanggal'])) ?>
                    </td>
                </tr>
                <?php foreach ($k['item'] as $i => $row): ?>
                    <tr>
                        <td class="rata-tengah"><?= $i + 1 ?></td>
                        <td><?= psnE($row['menu']) ?></td>
                        <td class="rata-tengah"><?= number_format($row['qty'], 0, ',', '.') ?> Box</td>
                        <td class="rata-kanan"><?= laporanRupiah($row['harga']) ?></td>
                        <td class="rata-kanan"><?= laporanRupiah($row['total']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="lap-grup__subtotal">
                    <td colspan="2" class="rata-kanan">Subtotal <?= psnE($k['kode']) ?></td>
                    <td class="rata-tengah"><?= number_format($k['qty'], 0, ',', '.') ?> Box</td>
                    <td></td>
                    <td class="rata-kanan"><?= laporanRupiah($k['total']) ?></td>
                </tr>
            </tbody>
        <?php endforeach; ?>

        <tfoot>
            <tr>
                <td colspan="2" class="rata-kanan">TOTAL KESELURUHAN</td>
                <td class="rata-tengah"><?= number_format($totalQty, 0, ',', '.') ?> Box</td>
                <td></td>
                <td class="rata-kanan"><?= laporanRupiah($totalPendapatan) ?></td>
            </tr>
        </tfoot>
    </table>

    <p class="lap-catatan">Dicetak pada <?= date('d/m/Y H:i') ?> WIB melalui sistem SIKAT.</p>
</article>

<?php require __DIR__ . '/includes/footer.php'; ?>
