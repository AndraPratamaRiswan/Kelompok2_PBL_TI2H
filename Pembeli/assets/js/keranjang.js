const formKeranjang = document.getElementById('form-keranjang');

if (formKeranjang) {

    formKeranjang.addEventListener('click', async function (event) {

        // Cari tombol counter yang diklik.
        const tombol = event.target.closest('[data-cart-action]');

        if (!tombol) return;

        const aksi = tombol.dataset.cartAction;
        const id = tombol.dataset.id;

        // Ambil seluruh isian form agar data pemesan tetap tersimpan.
        const formData = new FormData(formKeranjang);

        formData.set('aksi', aksi + '_' + id);
        formData.set('ajax', '1');

        tombol.disabled = true;

        try {

            // Kirim permintaan ke PHP tanpa reload halaman.
            const response = await fetch(formKeranjang.action, {
                method: 'POST',
                body: formData
            });

            const hasil = await response.json();

            if (!response.ok || !hasil.success) {
                throw new Error('Gagal memperbarui keranjang.');
            }

            const item = hasil.items[id];

            if (!item) {
                throw new Error('Data menu tidak ditemukan.');
            }

            // Perbarui jumlah menu.
            const kartu = document.querySelector(
                '[data-cart-item="' + id + '"]'
            );

            kartu.querySelector('[data-quantity]').value =
                item.kuantitas;

            // Perbarui subtotal pada kartu.
            kartu.querySelector('[data-subtotal]').textContent =
                item.subtotal;

            // Perbarui jumlah pada rangkuman pesanan.
            const ringkasan = document.querySelector(
                '[data-summary-item="' + id + '"]'
            );

            ringkasan.querySelector('[data-summary-quantity]').textContent =
                item.kuantitas;

            ringkasan.querySelector('[data-summary-subtotal]').textContent =
                item.subtotal;

            // Perbarui total harga.
            document.getElementById('total-harga').textContent =
                hasil.total;

            // Perbarui badge jumlah box di navbar jika tersedia.
            const badge = document.getElementById('jumlah-keranjang');

            if (badge) {
                badge.textContent = hasil.totalBox;
            }

        } catch (error) {

            alert(error.message);
            console.error(error);

        } finally {

            tombol.disabled = false;

        }

    });

}