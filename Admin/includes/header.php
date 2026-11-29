<?php
// Judul dan menu aktif bisa diganti dari halaman yang memanggil header ini.
$pageTitle = $pageTitle ?? 'Dashboard';
$activeNav = $activeNav ?? 'dashboard';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?> | SIKAT Admin</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<!-- Navbar -->
<header class="topbar">
    <a class="brand" href="index.php">
        <span class="brand__name">SIKAT</span>
        <span class="brand__subtitle">Panel Admin</span>
    </a>

        <nav class="topnav" aria-label="Navigasi utama">
        <div class="topnav__menu">
            <a class="topnav__link <?= $activeNav === 'dashboard' ? 'is-active' : '' ?>" href="index.php">Dashboard</a>
            <a class="topnav__link <?= $activeNav === 'katalog' ? 'is-active' : '' ?>" href="katalog.php">Katalog Menu</a>
        </div>

        <div class="topnav__akun">
            <span class="akun-chip">
                <!-- Ikon profil -->
                <span class="profile-icon" aria-label="Profil admin">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="8" r="3.5"></circle>
                        <path d="M5 20c.5-3.6 3.1-5.5 7-5.5s6.5 1.9 7 5.5"></path>
                    </svg>
                </span>
                <?php $namaAdmin = $_SESSION['nama_admin'] ?? 'Admin'; ?>
                <span class="akun-chip__nama" title="<?= htmlspecialchars($namaAdmin) ?>"><?= htmlspecialchars($namaAdmin) ?></span>
            </span>
            <a class="topnav__keluar" href="logout.php" aria-label="Keluar" title="Keluar">
                <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M9 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h4"></path>
                    <path d="M16 8l4 4-4 4"></path>
                    <path d="M20 12H9"></path>
                </svg>
            </a>
        </div>
    </nav>
</header>

<main class="main-content">
