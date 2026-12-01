<?php
require_once __DIR__ . '/includes/koneksi.php';   // otomatis wajib login
require_once __DIR__ . '/includes/queries/kategori.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metode tidak diizinkan.']);
    exit;
}

$id = filter_input(INPUT_POST, 'id_kategori', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    echo json_encode(['ok' => false, 'error' => 'Kategori tidak valid.']);
    exit;
}

try {
    $hapus = $pdo->prepare('DELETE FROM kategori WHERE id_kategori = :id');
    $hapus->execute([':id' => $id]);

    // tidak ada baris yang terhapus = id tidak ada (misalnya sudah dihapus dari tab lain)
    if ($hapus->rowCount() === 0) {
        echo json_encode(['ok' => false, 'error' => 'Kategori tidak ditemukan.']);
        exit;
    }

    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => 'Kategori belum berhasil dihapus. Detail: ' . $e->getMessage()]);
}