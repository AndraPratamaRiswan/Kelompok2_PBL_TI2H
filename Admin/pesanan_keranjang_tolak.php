<?php
require_once __DIR__ . '/includes/koneksi.php';   // samakan dengan baris pembuka pesanan_hapus.php

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: pesanan_tambah.php');
    exit;
}

$id = filter_input(INPUT_POST, 'id_pesanan', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    header('Location: pesanan_tambah.php?keranjang=1&pesan=sudah_diproses');
    exit;
}

try {
    // hanya pesanan yang masih menunggu konfirmasi; pesanan yang sudah berjalan tidak bisa terhapus lewat sini
    $stmt = $pdo->prepare("DELETE FROM pesanan WHERE id_pesanan = :id AND status_pesanan = 'Belum Dikonfirmasi'");
    $stmt->execute([':id' => $id]);
    $pesan = $stmt->rowCount() > 0 ? 'ditolak' : 'sudah_diproses';
} catch (Throwable $e) {
    error_log('Hapus pesanan keranjang gagal: ' . $e->getMessage());
    $pesan = 'gagal';
}

header('Location: pesanan_tambah.php?keranjang=1&pesan=' . $pesan);
exit;