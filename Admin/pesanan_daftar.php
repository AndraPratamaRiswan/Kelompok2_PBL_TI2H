<?php
// READ daftar pesanan dari database + tombol Detail / Edit / Hapus.
// Tampilan baris pesanan mengikuti "Daftar Pesanan" di index.php.
require_once __DIR__ . '/includes/koneksi.php';
require_once __DIR__ . '/includes/queries/pesanan_daftar.php';
require_once __DIR__ . '/includes/pesanan_helper.php';

$bayar = trim($_GET['bayar'] ?? '');
if ($bayar !== '' && !in_array($bayar, psnDaftarStatusBayar(), true)) {
    $bayar = '';
}

$q      = trim($_GET['q'] ?? '');
$status = trim($_GET['status'] ?? '');
// filter tanggal (opsional): sama seperti di halaman laporan, tapi boleh kosong
$awal  = PesananParseTanggal($_GET['awal']  ?? null);
$akhir = PesananParseTanggal($_GET['akhir'] ?? null);
$peringatan = '';
if ($awal && $akhir && $akhir < $awal) {
    $peringatan = 'Tanggal akhir tidak boleh lebih awal dari tanggal mulai. Filter tanggal diabaikan.';
    $awal = $akhir = null;
}
if ($status !== '' && !in_array($status, psnDaftarStatusPesanan(), true)) {
    $status = '';
}

$pesanMap = [
    'ditambah'        => ['success', 'Pesanan berhasil ditambahkan.'],
    'diubah'          => ['success', 'Perubahan pesanan berhasil disimpan.'],
    'dihapus'         => ['success', 'Pesanan berhasil dihapus.'],
    'tidak_ditemukan' => ['error', 'Pesanan tidak ditemukan.'],
    'gagal_hapus'     => ['error', 'Pesanan gagal dihapus. Coba lagi.'],
];
$kodePesan = $_GET['pesan'] ?? '';
$pesan = $pesanMap[$kodePesan] ?? null;

$error = '';

try {
    $daftarPesanan = psnDaftar($pdo, $q, $status, false, $bayar, $awal?->format('Y-m-d'), $akhir?->format('Y-m-d'));
} catch (PDOException $e) {
    $daftarPesanan = [];
    $error = 'Data pesanan gagal dibaca. Periksa tabel pesanan, pembeli, dan detail_pesanan. Detail: ' . $e->getMessage();
}

// pembagian halaman: 7 pesanan per halaman
$perHalaman   = 7;
$totalPesanan = count($daftarPesanan);
$totalHalaman = max(1, (int) ceil($totalPesanan / $perHalaman));
$halaman      = min(max(1, (int) ($_GET['hal'] ?? 1)), $totalHalaman);
$offset       = ($halaman - 1) * $perHalaman;
$daftarTampil = array_slice($daftarPesanan, $offset, $perHalaman);

// alamat tiap halaman, dengan pencarian dan filter status tetap terbawa
$urlHalaman = function (int $h) use ($q, $status, $bayar, $awal, $akhir): string {
    $param = [
        'q'      => $q,
        'status' => $status,
        'bayar'  => $bayar,
        'awal'   => $awal ? $awal->format('Y-m-d') : '',
        'akhir'  => $akhir ? $akhir->format('Y-m-d') : '',
        'hal'    => $h,
    ];
    return 'pesanan_daftar.php?' . http_build_query(array_filter($param, fn($v) => $v !== ''));
};

// nomor yang ditampilkan: awal, akhir, dan sekitar halaman aktif
$nomor = [];
for ($i = 1; $i <= $totalHalaman; $i++) {
    if ($i === 1 || $i === $totalHalaman || abs($i - $halaman) <= 1) {
        $nomor[] = $i;
    } elseif (end($nomor) !== '…') {
        $nomor[] = '…';
    }
}

$pageTitle = 'Daftar Pesanan';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<section class="page-heading">
    <div>
        <h1>Daftar Pesanan</h1>
        <p class="page-description">Kelola pesanan katering SIKAT dari database.</p>
    </div>
    <div class="page-actions">
        <a class="button button-neutral" href="index.php">Kembali ke Dashboard</a>
        <a class="button button-primary" href="pesanan_tambah.php">+ Tambah Pesanan</a>
    </div>
</section>

<?php if ($pesan): ?>
    <div class="form-message form-message--<?= psnE($pesan[0]) ?>"><?= psnE($pesan[1]) ?></div>
<?php endif; ?>
<?php if ($peringatan !== ''): ?>
    <div class="form-message form-message--error"><?= psnE($peringatan) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div class="form-message form-message--error"><?= psnE($error) ?></div>
<?php endif; ?>

<section class="catalog-toolbar" style="grid-template-columns: 1fr;">
      <form method="get" action="pesanan_daftar.php" class="catalog-search">
          <input
              type="search"
              name="q"
              value="<?= psnE($q) ?>"
              placeholder="Cari nama, nomor HP, atau kode pesanan"
              aria-label="Cari pesanan"
          >

          <select
              class="simple-select"
              name="status"
              aria-label="Status pesanan"
              onchange="this.form.submit()"
          >
              <option value="">Semua status</option>
              <?php foreach (psnDaftarStatusPesanan() as $opsi): ?>
                  <option
                      value="<?= psnE($opsi) ?>"
                      <?= $status === $opsi ? 'selected' : '' ?>
                  >
                      <?= psnE($opsi) ?>
                  </option>
              <?php endforeach; ?>
          </select>

          <select
              class="simple-select"
              name="bayar"
              aria-label="Status pembayaran"
              onchange="this.form.submit()"
          >
              <option value="">Semua pembayaran</option>
              <?php foreach (psnDaftarStatusBayar() as $opsi): ?>
                  <option
                      value="<?= psnE($opsi) ?>"
                      <?= $bayar === $opsi ? 'selected' : '' ?>
                  >
                      <?= psnE($opsi) ?>
                  </option>
              <?php endforeach; ?>
          </select>

          <button class="button button-primary" type="submit">Cari</button>
      </form>

      <form method="get" action="pesanan_daftar.php" class="filter-tanggal">
          <!-- Pertahankan filter lain saat tanggal berubah -->
          <input type="hidden" name="q" value="<?= psnE($q) ?>">
          <input type="hidden" name="status" value="<?= psnE($status) ?>">
          <input type="hidden" name="bayar" value="<?= psnE($bayar) ?>">

          <label class="tgl-field">
              <span>Dari</span>
              <input
                  type="date"
                  name="awal"
                  id="awal"
                  value="<?= $awal ? psnE($awal->format('Y-m-d')) : '' ?>"
              >
          </label>

          <span class="tgl-sep" aria-hidden="true">→</span>

          <label class="tgl-field">
              <span>Sampai</span>
              <input
                  type="date"
                  name="akhir"
                  id="akhir"
                  value="<?= $akhir ? psnE($akhir->format('Y-m-d')) : '' ?>"
                  <?= $awal ? 'min="' . psnE($awal->format('Y-m-d')) . '"' : '' ?>
              >
          </label>

          <button class="button button-primary" type="submit">Terapkan</button>
      </form>
  </section>

<section class="dash-card dash-orders">
    <div class="dash-orders__head">
        <div>
            <h2>Semua Pesanan (<?= count($daftarPesanan) ?>)</h2>
            <p class="dash-sub">Kelola semua pesanan katering SIKAT</p>
        </div>
    </div>

    <?php if (empty($daftarPesanan) && $error === ''): ?>
        <p class="empty-state">Pesanan tidak ditemukan.</p>
    <?php elseif (!empty($daftarPesanan)): ?>
        <div class="dash-table-wrap dash-table-wrap--penuh">
            <table class="dash-table dash-table--besar">
                <thead>
                    <tr>
                        <th>Id</th>
                        <th>No. Handphone</th>
                        <th>Atas Nama</th>
                        <th>Tanggal Kirim</th>
                        <th>Total</th>
                        <th>Status Pembayaran</th>
                        <th>Status Pesanan</th>
                        <th>Tombol</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftarTampil as $pesananRow): ?>
                        <?php $kode = psnKode((int) $pesananRow['id_pesanan']); ?>
                        <tr>
                            <td><?= psnE($kode) ?></td>
                            <td><?= psnE($pesananRow['no_hp']) ?></td>
                            <td>
                                <?= psnE($pesananRow['nama_pembeli']) ?>
                               
                            </td>
                            <td><?= psnE(psnTanggalHari($pesananRow['tanggal_pengiriman'], 'panjang')) ?></td>
                            <td><?= psnRupiah($pesananRow['total_harga']) ?></td>
                            <td><span class="status-pill <?= psnKelasBayar((string) $pesananRow['status_pembayaran']) ?>"><?= psnE($pesananRow['status_pembayaran']) ?></span></td>
                            <td><span class="status-pill <?=  psnKelasStatus((string) $pesananRow['status_pesanan']) ?>"><?= psnE($pesananRow['status_pesanan']) ?></span></td>
                            <td>
                                <div class="dash-btn-group">
                                    <a class="dash-btn" href="pesanan_detail.php?id=<?= (int) $pesananRow['id_pesanan'] ?>&amp;asal=daftar">
                                        <svg width="14" height="14" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>Info
                                    </a>
                                    <a class="dash-btn" href="pesanan_ubah.php?id=<?= (int) $pesananRow['id_pesanan'] ?>&amp;asal=daftar">
                                        <svg width="14" height="14" viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/></svg>Edit
                                    </a>
                                    <form method="post" action="pesanan_hapus.php"
                                        onsubmit="return confirm('Hapus pesanan <?= psnE($kode) ?>? Data yang dihapus tidak bisa dikembalikan.');">
                                        <input type="hidden" name="id_pesanan" value="<?= (int) $pesananRow['id_pesanan'] ?>">
                                        <button class="dash-btn dash-btn--hapus" type="submit">
                                            <svg width="14" height="14" viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($totalHalaman > 1): ?>
    <nav class="dash-pagination" aria-label="Halaman pesanan">
        <?php if ($halaman > 1): ?>
            <a class="dash-page" href="<?= psnE($urlHalaman($halaman - 1)) ?>" aria-label="Halaman sebelumnya">‹</a>
        <?php endif; ?>

        <?php foreach ($nomor as $n): ?>
            <?php if ($n === '…'): ?>
                <span class="dash-page dash-page--gap">…</span>
            <?php else: ?>
                <a class="dash-page<?= $n === $halaman ? ' is-active' : '' ?>"
                   href="<?= psnE($urlHalaman($n)) ?>"
                   <?= $n === $halaman ? 'aria-current="page"' : '' ?>><?= $n ?></a>
            <?php endif; ?>
        <?php endforeach; ?>

        <?php if ($halaman < $totalHalaman): ?>
            <a class="dash-page" href="<?= psnE($urlHalaman($halaman + 1)) ?>" aria-label="Halaman berikutnya">›</a>
        <?php endif; ?>
    </nav>
    <p class="dash-sub" style="text-align:center;">
        Menampilkan <?= $offset + 1 ?>–<?= $offset + count($daftarTampil) ?> dari <?= $totalPesanan ?> pesanan
    </p>
<?php endif; ?>
    <?php endif; ?>
</section>


<?php require __DIR__ . '/includes/footer.php'; ?>