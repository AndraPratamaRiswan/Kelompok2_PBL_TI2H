const formKeranjang = document.getElementById('form-keranjang');

if (formKeranjang) {

    // Kirim perubahan qty dan perbarui tampilan keranjang.
    async function updateQty(id, aksi, jumlah = null) {
        const formData = new FormData(formKeranjang);
        formData.set('aksi', aksi + '_' + id);
        formData.set('ajax', '1');

        if (jumlah !== null) {
            formData.set('qty', jumlah);
        }

        const response = await fetch(formKeranjang.action, {
            method: 'POST',
            body: formData
        });
        const hasil = await response.json();

        if (!response.ok || !hasil.success || !hasil.items[id]) {
            throw new Error('Gagal memperbarui keranjang.');
        }

        const item = hasil.items[id];
        const kartu = document.querySelector('[data-cart-item="' + id + '"]');
        const ringkasan = document.querySelector('[data-summary-item="' + id + '"]');

        kartu.querySelector('[data-quantity]').value = item.kuantitas;
        kartu.querySelector('[data-subtotal]').textContent = item.subtotal;
        ringkasan.querySelector('[data-summary-quantity]').textContent = item.kuantitas;
        ringkasan.querySelector('[data-summary-subtotal]').textContent = item.subtotal;
        document.getElementById('total-harga').textContent = hasil.total;

        const badge = document.getElementById('jumlah-keranjang');
        if (badge) badge.textContent = hasil.totalBox;
    }

    // Tombol - dan +.
    formKeranjang.addEventListener('click', async function (event) {
        const tombol = event.target.closest('[data-cart-action]');
        if (!tombol) return;

        tombol.disabled = true;
        try {
            await updateQty(tombol.dataset.id, tombol.dataset.cartAction);
        } catch (error) {
            alert(error.message);
            console.error(error);
        } finally {
            tombol.disabled = false;
        }
    });

    // Input keyboard: simpan saat selesai mengedit (mis. tekan Tab).
    formKeranjang.addEventListener('focusin', function (event) {
        if (event.target.matches('[data-quantity]')) {
            event.target.dataset.previousValue = event.target.value;
        }
    });

    formKeranjang.addEventListener('change', async function (event) {
        const input = event.target;
        if (!input.matches('[data-quantity]')) return;

        const jumlah = parseInt(input.value, 10);
        if (!Number.isInteger(jumlah)) {
            input.value = input.dataset.previousValue;
            return;
        }

        try {
            await updateQty(input.dataset.id, 'set', Math.min(10000, jumlah));
        } catch (error) {
            input.value = input.dataset.previousValue;
            alert(error.message);
            console.error(error);
        }
    });
}
