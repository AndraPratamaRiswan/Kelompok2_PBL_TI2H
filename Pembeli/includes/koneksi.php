<?php
$host = getenv('PGHOST')     ?: 'localhost';
$port = getenv('PGPORT')     ?: '5433';
$db   = getenv('PGDATABASE') ?: 'sikat_db';
$user = getenv('PGUSER')     ?: 'postgres';
$pass = getenv('PGPASSWORD') ?: 'postgres';
$ssl  = getenv('PGSSLMODE')  ?: 'prefer';

try {
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$db;sslmode=$ssl", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    error_log('Koneksi database gagal: ' . $e->getMessage());
    die('Koneksi database gagal. Coba lagi nanti.');
}