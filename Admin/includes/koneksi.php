<?php
require_once __DIR__ . '/auth.php';

$host = getenv('PGHOST')     ?: 'localhost';
$port = getenv('PGPORT')     ?: '5433';
$db   = getenv('PGDATABASE') ?: 'sikat_db';
$user = getenv('PGUSER')     ?: 'postgres';
$pass = getenv('PGPASSWORD') ?: 'postgres';
$ssl  = getenv('PGSSLMODE')  ?: 'prefer';

try {
    $pdo = new PDO(
        "pgsql:host=$host;port=$port;dbname=$db;sslmode=$ssl",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    error_log('Koneksi PostgreSQL Admin gagal: ' . $e->getMessage());
    http_response_code(500);
    exit('Koneksi database gagal. Periksa pengaturan koneksi.');
}

$pdo->prepare("SELECT set_config('app.id_admin', :id, false)")
    ->execute([':id' => adminSudahLogin() ? (string) adminId() : '']);