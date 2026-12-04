<?php
// Riwayat perubahan data, dibaca dari view v_log_perubahan (sumbernya tabel log_perubahan, kolom JSONB).
function logDaftarTabel(): array
{
    return ['pesanan' => 'Pesanan', 'menu' => 'Menu', 'kategori' => 'Kategori', 'pembeli' => 'Pembeli', 'admin' => 'Admin'];
}

function logDaftarAksi(): array
{
    return ['INSERT' => 'Tambah', 'UPDATE' => 'Ubah', 'DELETE' => 'Hapus'];
}

// nama kolom kunci tiap tabel (sama dengan argumen fn_audit(...) di trigger)
function logKolomKunci(string $tabel): ?string
{
    $peta = ['pesanan' => 'id_pesanan', 'menu' => 'id_menu', 'kategori' => 'id_kategori', 'pembeli' => 'id_pembeli', 'admin' => 'id_admin'];
    return $peta[$tabel] ?? null;
}

// Hasil: ['baris' => [...], 'total' => jumlah seluruh baris yang cocok filter]
function logCari(PDO $pdo, string $tabel, string $aksi, ?string $awal, ?string $akhir, ?int $idData, int $batas, int $mulai): array
{
    $where  = ' WHERE 1 = 1';
    $params = [];

    if ($tabel !== '') {
        $where .= ' AND nama_tabel = :tabel';
        $params[':tabel'] = $tabel;
    }
    if ($aksi !== '') {
        $where .= ' AND aksi = :aksi';
        $params[':aksi'] = $aksi;
    }
    if ($awal !== null) {
        $where .= ' AND waktu >= CAST(:awal AS date)';
        $params[':awal'] = $awal;
    }
    if ($akhir !== null) {
        $where .= ' AND waktu < CAST(:akhir AS date) + 1';   // tanggal akhir ikut tercakup
        $params[':akhir'] = $akhir;
    }
    $kolom = logKolomKunci($tabel);
    if ($idData !== null && $kolom !== null) {
        // pencarian JSONB: id_data memuat pasangan {"id_menu": 3}
        $where .= ' AND id_data @> CAST(:kunci AS jsonb)';
        $params[':kunci'] = json_encode([$kolom => $idData]);
    }

    $hitung = $pdo->prepare('SELECT COUNT(*) FROM v_log_perubahan' . $where);
    $hitung->execute($params);
    $total = (int) $hitung->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT id_log, waktu, nama_tabel, aksi, id_ref, nama_admin, ringkasan
         FROM v_log_perubahan' . $where . '
         ORDER BY waktu DESC, id_log DESC
         LIMIT :batas OFFSET :mulai'
    );
    foreach ($params as $nama => $nilai) {
        $stmt->bindValue($nama, $nilai);
    }
    $stmt->bindValue(':batas', $batas, PDO::PARAM_INT);
    $stmt->bindValue(':mulai', $mulai, PDO::PARAM_INT);
    $stmt->execute();

    return ['baris' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
}