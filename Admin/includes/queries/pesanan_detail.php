
<?php
function psnAmbil(PDO $pdo, int $idPesanan): array|false
{
    $sql = "SELECT p.*, pb.no_hp
            FROM pesanan p
            JOIN pembeli pb ON pb.id_pembeli = p.id_pembeli
            WHERE p.id_pesanan = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $idPesanan]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function psnItems(PDO $pdo, int $idPesanan): array
{
    $sql = "SELECT nama_menu, jumlah, harga_satuan, subtotal
            FROM v_data_pesanan
            WHERE id_pesanan = :id
            ORDER BY nama_menu";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $idPesanan]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}