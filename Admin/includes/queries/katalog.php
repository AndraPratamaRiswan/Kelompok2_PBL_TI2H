<?php
function ambilKatalogMenu(PDO $pdo, string $q = '', int $idKategori = 0): array
{
    $sql = "SELECT * FROM v_tampil_menu_catalog v";
    $where = [];
    $params = [];

    if ($q !== '') {
        // dikurung supaya OR di sini tidak bercampur dengan filter kategori di bawahnya
        $where[] = "(v.id_menu IN (SELECT menu_id FROM fn_cari_menu(:q))
          OR v.daftar_kategori ILIKE :kategori_teks)";
        $params[':q']             = $q;
        $params[':kategori_teks'] = '%' . $q . '%';
    }

    if ($idKategori > 0) {
        $where[] = "EXISTS (SELECT 1 FROM kategori_menu km
                            WHERE km.id_menu = v.id_menu AND km.id_kategori = :id_kategori)";
        $params[':id_kategori'] = $idKategori;
    }

    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }

    $sql .= " ORDER BY v.id_menu DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


function ambilKategori(PDO $pdo): array
{
    return $pdo->query('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori')->fetchAll();
}

require_once __DIR__ . '/../gambar_upload.php';

function gambarMenuLokal(?string $gambarUrl): string
{
    $upload = namaFileGambarUpload($gambarUrl);
    if ($upload !== null && is_file(gambarUploadDirFisik() . '/' . $upload)) {
        return '../Admin/assets/img/' . GAMBAR_UPLOAD_FOLDER . '/' . $upload;
    }

    // file hilang / belum ada: tampilkan placeholder netral
    return '../Admin/assets/img/placeholder.jpg';
}

function mnuUbahStatus(PDO $pdo, int $idMenu, bool $tersedia): bool
{
    $stmt = $pdo->prepare('SELECT fn_ubah_status_menu(:id, CAST(:tersedia AS boolean))');
    $stmt->execute([':id' => $idMenu, ':tersedia' => $tersedia ? 'true' : 'false']);
    return filter_var($stmt->fetchColumn(), FILTER_VALIDATE_BOOLEAN);
}
