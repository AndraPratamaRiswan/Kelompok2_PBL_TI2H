<?php
// File ini hanya berisi fungsi. Tidak ada echo dan tidak ada HTML.
// Laporan transaksi = pesanan berstatus "Selesai", dikelompokkan per bulan
// berdasarkan tanggal_dipesan (sama dengan view v_cetak_laporan_admin).

// Daftar bulan ('YYYY-MM') yang punya pesanan selesai, terbaru dulu.
function lapPeriodeTersedia(PDO $pdo): array
{
    $sql = "SELECT DISTINCT TO_CHAR(tanggal_dipesan, 'YYYY-MM') AS periode
            FROM pesanan
            WHERE status_pesanan = 'Selesai'
            ORDER BY periode DESC";
    return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
}

// Satu baris per menu per pesanan selesai pada bulan $periode ('YYYY-MM').
function lapTransaksi(PDO $pdo, DateTimeImmutable $awal, DateTimeImmutable $akhir): array
{
    $batas = $akhir->modify('+1 day');   // tanggal akhir ikut tercakup

    $sql = "SELECT p.id_pesanan, p.tanggal_dipesan, m.nama_menu,
                   dp.jumlah, dp.harga_satuan, dp.subtotal
            FROM pesanan p
            JOIN detail_pesanan dp ON dp.id_pesanan = p.id_pesanan
            JOIN menu m ON m.id_menu = dp.id_menu
            WHERE p.status_pesanan = 'Selesai'
              AND p.tanggal_dipesan >= CAST(:awal AS date)
              AND p.tanggal_dipesan <  CAST(:batas AS date)
            ORDER BY p.tanggal_dipesan, p.id_pesanan, m.nama_menu";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':awal'  => $awal->format('Y-m-d'),
        ':batas' => $batas->format('Y-m-d'),
    ]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function lapParseTanggal(?string $nilai): ?DateTimeImmutable
{
    if ($nilai === null || $nilai === '') {
        return null;
    }
    $t = DateTimeImmutable::createFromFormat('!Y-m-d', $nilai);
    // PHP bisa "membetulkan" 2026-02-31 jadi 3 Maret, jadi cek balik formatnya sama
    if (!$t || $t->format('Y-m-d') !== $nilai) {
        return null;
    }
    return $t;
}

// Nama pembeli per pesanan: hasilnya [id_pesanan => nama_pembeli]
function lapNamaPembeli(PDO $pdo, array $idPesanan): array
{
    if (empty($idPesanan)) {
        return [];
    }
    $placeholder = implode(',', array_fill(0, count($idPesanan), '?'));
    $stmt = $pdo->prepare("SELECT id_pesanan, nama_pembeli FROM pesanan WHERE id_pesanan IN ($placeholder)");
    $stmt->execute(array_values($idPesanan));
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}