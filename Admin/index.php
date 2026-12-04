<?php
// Dashboard admin: semua angka, grafik, dan daftar pesanan dibaca langsung dari database.
require_once __DIR__ . '/includes/koneksi.php';
require_once __DIR__ . '/includes/queries/dashboard.php';
require_once __DIR__ . '/includes/pesanan_helper.php';

date_default_timezone_set('Asia/Jakarta');

$errorDashboard = '';
$statistik      = [];
$trenPesanan    = [];
$menuTerlaris   = [];
$daftarPesanan  = [];
$errorPesanan   = '';

// kartu statistik, tren pesanan mingguan, dan menu terlaris
try {
    $ikon = [
    'selesai' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.8 2.8L16 9.8"/></svg>',
    'pesanan' => '<svg viewBox="0 0 24 24"><path d="M12 3 4 7v10l8 4 8-4V7z"/><path d="m4 7 8 4 8-4M12 11v10"/></svg>',
    'uang'    => '<svg viewBox="0 0 24 24"><path d="M4 4v16h16"/><path d="m8 14 3-3 3 2 5-6"/></svg>',
];
    $angka = dashStatistik($pdo);
    $statistik = [
        ['label' => 'Pesanan Selesai',  'nilai' => number_format((int) $angka['pesanan_selesai'], 0, ',', '.'), 'warna' => 'ungu',   'ikon' => $ikon['selesai']],
        ['label' => 'Total Pesanan',    'nilai' => number_format((int) $angka['total_pesanan'], 0, ',', '.'),   'warna' => 'kuning', 'ikon' => $ikon['pesanan']],
        ['label' => 'Total Pendapatan', 'nilai' => psnRupiah($angka['total_pendapatan']),                       'warna' => 'hijau',  'ikon' => $ikon['uang']],
    ];
    $trenPesanan  = dashTrenMingguan($pdo);
    $menuTerlaris = dashMenuTerlaris($pdo, 5);
} catch (PDOException $e) {
    $errorDashboard = 'Data dashboard gagal dibaca. Detail: ' . $e->getMessage();
}

// daftar pesanan: hanya yang belum selesai
try {
    foreach (dashPesananBelumSelesai($pdo) as $baris) {
        $daftarPesanan[] = [
            'id' => (int) $baris['id_pesanan'],
            'kode' => psnKode((int) $baris['id_pesanan']),
            'nomor' => $baris['no_hp'],
            'nama' => $baris['nama_pembeli'],
            'ringkasan_menu' => $baris['ringkasan_menu'],
            'status_pesanan' => $baris['status_pesanan'],
            'status_pembayaran' => $baris['status_pembayaran'],
            'tanggal' => psnTanggalHari($baris['tanggal_pengiriman'], 'panjang'),
        ];
    }
} catch (PDOException $e) {
    $errorPesanan = 'Data pesanan gagal dibaca. Detail: ' . $e->getMessage();
}

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<!-- bagian judul halaman, dan tombol cetak laporan -->
<section class="page-heading">
    <div>
        <h1>Dashboard</h1>
        <p class="page-description">Pantau pesanan dan aktivitas SIKAT hari ini.</p>
    </div>
    <a class="button button-report" href="pesanan_laporan.php">Cetak Laporan</a>
</section>

<?php if ($errorDashboard !== ''): ?>
    <div class="form-message form-message--error"><?= psnE($errorDashboard) ?></div>
<?php endif; ?>

<section class="dash-layout">
    <div class="dash-main">
        <div class="dash-stats" aria-label="Ringkasan statistik">
            <?php foreach ($statistik as $stat): ?>
                <article class="dash-card dash-stat">
                    <div>
                        <p><?= psnE($stat['label']) ?></p>
                        <strong><?= psnE($stat['nilai']) ?></strong>
                    </div>
                    <span class="dash-stat__icon dash-stat__icon--<?= psnE($stat['warna']) ?>"><?= $stat['ikon'] ?></span>
                </article>
            <?php endforeach; ?>
        </div>

        <article class="dash-card">
            <h2>Grafik Tren Pesanan</h2>
            <?php if (!empty($trenPesanan)): ?>
                <p class="dash-sub">Jumlah pesanan masuk <?= psnE(psnTanggalIndo($trenPesanan[0]['tanggal'])) ?> – <?= psnE(psnTanggalIndo($trenPesanan[6]['tanggal'])) ?></p>
            <?php endif; ?>
            <div class="chart-wrap"><canvas id="grafikMingguan"></canvas></div>
        </article>
    </div>

    <article class="dash-card dash-side">
        <h2>Menu Terlaris</h2>
        <?php if (empty($menuTerlaris)): ?>
            <p class="dash-sub">Belum ada data pesanan.</p>
        <?php else: ?>
            <div class="chart-wrap chart-wrap--fill"><canvas id="grafikMenu"></canvas></div>
        <?php endif; ?>
    </article>
</section>

<!-- daftar pesanan dari database, hanya yang belum selesai -->
<section class="dash-card dash-orders">
    <div class="dash-orders__head">
        <div>
            <h2>Daftar Pesanan Belum Selesai</h2>
            <p class="dash-sub">Pesanan yang belum selesai (<?= count($daftarPesanan) ?>)</p>
        </div>
        <div class="dash-orders__actions">
            <a class="dash-action dash-action--tambah" href="pesanan_tambah.php">+ Tambah</a>
            <a class="dash-action dash-action--semua" href="pesanan_daftar.php">Lihat Semua</a>
        </div>
    </div>

    <?php if ($errorPesanan !== ''): ?>
        <div class="form-message form-message--error"><?= psnE($errorPesanan) ?></div>
    <?php elseif (empty($daftarPesanan)): ?>
        <p class="empty-state">Tidak ada pesanan yang belum selesai.</p>
    <?php else: ?>
        <div class="dash-table-wrap">
            <table class="dash-table">
                <thead>
                    <tr>
                        <th>Id</th>
                        <th>No. Handphone</th>
                        <th>Atas Nama</th>
                        <th>Tanggal Kirim</th>
                        <th>Status Pembayaran</th>
                        <th>Status Pesanan</th>
                        <th>Tombol</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftarPesanan as $pesanan): ?>
                        <tr>
                            <td><?= psnE($pesanan['kode']) ?></td>
                            <td><?= psnE($pesanan['nomor']) ?></td>
                            <td>
                                <?= psnE($pesanan['nama']) ?>
                                
                            </td>
                            <td><?= psnE($pesanan['tanggal']) ?></td>
                            <td><span class="status-pill <?= psnKelasBayar((string) $pesanan['status_pembayaran']) ?>"><?= psnE($pesanan['status_pembayaran']) ?></span></td>
                            <td><span class="status-pill <?= psnKelasStatus((string) $pesanan['status_pesanan']) ?>"><?= psnE($pesanan['status_pesanan']) ?></span></td>
                            <td>
                                <div class="dash-btn-group">
                                    <a class="dash-btn" href="pesanan_detail.php?id=<?= (int) $pesanan['id'] ?>&amp;asal=dashboard">Info</a>
                                    <a class="dash-btn" href="pesanan_ubah.php?id=<?= (int) $pesanan['id'] ?>&amp;asal=dashboard">Edit</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<div class="dash-footer-aksi">
    <a class="dash-action dash-action--semua" href="riwayat_perubahan.php">Riwayat Perubahan Data</a>
</div>

<?php require __DIR__ . '/../includes/dashboard_chart.php'; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>