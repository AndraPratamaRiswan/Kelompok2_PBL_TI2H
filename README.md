# SIKAT – Catering Nasi Kotak Malang by Tya

Sistem informasi katalog dan pemesanan nasi kotak (Kelompok 2, kelas 2H, D-IV Teknik Informatika, Polinema – PBL TI-2H).

## Teknologi
PHP native, PostgreSQL (Supabase), Bootstrap 5.3, Chart.js, Docker.

## Fitur
- Pembeli: lihat katalog menu, keranjang, pesan lewat WhatsApp, cek pesanan.
- Admin: login, kelola menu dan kategori, ubah status pesanan, dashboard, cetak laporan.

## Cara menjalankan
1. Pasang PHP 8.3 dengan ekstensi pdo_pgsql dan PostgreSQL.
2. Buat database lalu jalankan skrip SQL di folder [nama folder database].
3. Atur variabel lingkungan: PGHOST, PGPORT, PGDATABASE, PGUSER, PGPASSWORD.
4. Jalankan: `php -S localhost:8000` di folder [root proyek], lalu buka http://localhost:8000.
   (Alternatif: `docker build -t sikat . && docker run -p 3000:3000 sikat`.)

## Situs yang sudah di-deploy
https://kelompok2-pbl-ti2h.ethiodeploy.xyz

## Akun uji
- Admin: Admin1 / 12345678

## Tim
Lembah Manah (PM, frontend pembeli), Andra (frontend admin), Kanaya (UI/UX), Yunus (backend PHP), Hajid (database).
