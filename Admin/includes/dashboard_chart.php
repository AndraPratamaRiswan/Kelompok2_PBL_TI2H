
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
Chart.defaults.color = '#64758a';

// satu warna per hari (Sen sampai Ming), dipakai juga untuk menu terlaris
const warnaHari = ['#6c5ce7', '#3b82f6', '#06b6d4', '#10b981', '#f59e0b', '#f97316', '#ec4899'];

// ===== Tren pesanan mingguan =====
const labelHari   = <?= json_encode(array_column($trenPesanan, 'hari')) ?>;
const jumlahPesan = <?= json_encode(array_column($trenPesanan, 'jumlah')) ?>;
const tanggalIndo = <?= json_encode(array_map(fn($d) => psnTanggalIndo($d['tanggal']), $trenPesanan)) ?>;

// sumbu Y kelipatan 4 supaya angkanya selalu bulat
const maksPesan = Math.max(0, ...jumlahPesan);
const skalaY    = Math.max(4, Math.ceil(maksPesan / 4) * 4);

// batang abu-abu di belakang tiap batang berwarna, seperti di desain
const latarBatang = {
    id: 'latarBatang',
    beforeDatasetsDraw(chart) {
        const { ctx, chartArea } = chart;
        ctx.save();
        ctx.fillStyle = '#e8eaf1';
        chart.getDatasetMeta(0).data.forEach((bar) => {
            ctx.beginPath();
            ctx.roundRect(bar.x - bar.width / 2, chartArea.top, bar.width, chartArea.bottom - chartArea.top, 6);
            ctx.fill();
        });
        ctx.restore();
    }
};

new Chart(document.getElementById('grafikMingguan'), {
    type: 'line',
    data: {
        labels: labelHari,
        datasets: [{
            label: 'Jumlah pesanan',
            data: jumlahPesan,
            borderWidth: 3,
            borderColor: '#6c5ce7',
            // tiap ruas garis mengikuti warna harinya (Sen sampai Ming)
            segment: { borderColor: (c) => warnaHari[c.p0DataIndex] },
            // titik per hari berwarna beda
            pointBackgroundColor: warnaHari,
            pointBorderColor: '#fff',
            pointBorderWidth: 2,
            pointRadius: 6,
            pointHoverRadius: 8,
            tension: 0.35,
            fill: true,
            backgroundColor: 'rgba(108, 92, 231, 0.10)'
        }]
    },
    options: {
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { display: false },
            tooltip: { callbacks: { title: (items) => tanggalIndo[items[0].dataIndex] } }
        },
        scales: {
            x: { offset: true, grid: { display: false }, border: { display: false } },
            y: {
                min: 0,
                max: skalaY,
                ticks: { stepSize: skalaY / 4, precision: 0 },
                grid: { color: '#e8eaf1' },
                border: { display: false }
            }
        }
    }
});

// ===== Menu terlaris =====
// ===== Menu terlaris =====
const kanvasMenu = document.getElementById('grafikMenu');
if (kanvasMenu) {
    const JUMLAH_BARIS = 5;   // samakan dengan dashMenuTerlaris($pdo, 5)
    const namaMenu = <?= json_encode(array_column($menuTerlaris, 'nama'), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const totalBox = <?= json_encode(array_map(fn($m) => (int) $m['total_box'], $menuTerlaris)) ?>;

    // lengkapi sampai 5 baris kosong supaya jarak antar baris selalu rata
    while (namaMenu.length < JUMLAH_BARIS) { namaMenu.push(''); totalBox.push(null); }

    // potong nama yang terlalu panjang supaya tidak menabrak angka di kanan
    const potong = (ctx, teks, lebarMaks) => {
        if (ctx.measureText(teks).width <= lebarMaks) return teks;
        while (teks.length > 1 && ctx.measureText(teks + '…').width > lebarMaks) teks = teks.slice(0, -1);
        return teks + '…';
    };

    // nama menu rata kiri di atas batang, jumlah box rata kanan
    const labelDiAtas = {
        id: 'labelDiAtas',
        afterDatasetsDraw(chart) {
            const { ctx, chartArea } = chart;
            ctx.save();
            ctx.font = '600 12px ' + Chart.defaults.font.family;
            ctx.fillStyle = '#2c3a4b';
            ctx.textBaseline = 'bottom';
            chart.getDatasetMeta(0).data.forEach((bar, i) => {
                if (!namaMenu[i]) return;
                const y     = bar.y - bar.height / 2 - 5;
                const nilai = totalBox[i] + ' box';
                const lebarNilai = ctx.measureText(nilai).width;

                ctx.textAlign = 'right';
                ctx.fillText(nilai, chartArea.right, y);

                ctx.textAlign = 'left';
                const teks = (i + 1) + '. ' + namaMenu[i];
                ctx.fillText(potong(ctx, teks, chartArea.right - chartArea.left - lebarNilai - 10), chartArea.left, y);
            });
            ctx.restore();
        }
    };

    new Chart(kanvasMenu, {
        type: 'bar',
        data: {
            labels: namaMenu,
            datasets: [{
                label: 'Total box',
                data: totalBox,
                backgroundColor: namaMenu.map((_, i) => warnaHari[i % warnaHari.length]),
                borderRadius: 6,
                borderSkipped: false,
                maxBarThickness: 18
            }]
        },
        options: {
            indexAxis: 'y',
            maintainAspectRatio: false,
            layout: { padding: { top: 6, bottom: 6 } },
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { title: (items) => namaMenu[items[0].dataIndex], label: (c) => c.parsed.x + ' box' } }
            },
            scales: {
                x: { display: false, beginAtZero: true },
                y: { display: false }
            }
        },
        plugins: [labelDiAtas]
    });
}
</script>