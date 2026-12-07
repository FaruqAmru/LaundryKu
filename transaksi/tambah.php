<?php
require '../config/koneksi.php';
require '../config/auth.php';
wajib_login();

$jenisItem = [
    'kaos' => ['Kaos / T-shirt', 10000],
    'kemeja' => ['Kemeja / Blouse / Polo', 15000],
    'celana' => ['Celana panjang / pendek', 15000],
    'batik' => ['Batik / Sweater / Hoodie', 25000],
    'jaket' => ['Jaket / Jas / Blazer', 35000],
    'handuk' => ['Handuk', 15000],
    'sprei' => ['Sprei', 25000],
    'bed_cover' => ['Bed cover', 50000],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Transaksi</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261207-transaction-actions">
</head>
<body>
<?php $menuAktif = 'transaksi'; include '../includes/navigation.php'; ?>
<main class="container">
    <header class="page-heading"><div><span class="eyebrow">PESANAN BARU</span><h1>Tambah transaksi</h1><p>Isi data pelanggan dan pilih layanan laundry.</p></div></header>
    <form action="simpan.php" method="POST" id="form-transaksi">
        <?php csrf_input(); ?>
        <label for="nama_customer">Nama customer</label>
        <input id="nama_customer" type="text" name="nama_customer" maxlength="100" required>

        <label for="no_hp">Nomor HP / WhatsApp <span class="optional-label">(opsional)</span></label>
        <input id="no_hp" type="tel" name="no_hp" inputmode="tel" autocomplete="tel" maxlength="20" placeholder="Contoh: 081234567890">

        <fieldset class="service-choice">
            <legend>Pilih layanan (bisa keduanya)</legend>
            <label class="service-toggle" for="pilih-kiloan"><input type="checkbox" id="pilih-kiloan" name="pakai_kiloan" value="1"><span>Kiloan — Rp7.000/kg</span></label>
            <div id="form-kiloan" hidden><label for="berat">Berat kiloan (kg)</label><input id="berat" type="number" name="berat" min="0.1" step="0.1" value="1"></div>
            <label class="service-toggle" for="pilih-satuan"><input type="checkbox" id="pilih-satuan" name="pakai_satuan" value="1"><span>Satuan — harga per item</span></label>
            <div id="form-satuan" hidden>
                <?php foreach ($jenisItem as $kode => [$nama, $harga]): ?>
                    <label for="item-<?= e($kode) ?>"><?= e($nama) ?> — Rp<?= number_format($harga, 0, ',', '.') ?>/pcs</label>
                    <input id="item-<?= e($kode) ?>" type="number" name="item_satuan[<?= e($kode) ?>]" min="0" step="1" value="0">
                <?php endforeach; ?>
            </div>
        </fieldset>

        <p id="service-error" class="service-error" role="alert" hidden>Pilih minimal satu layanan untuk melanjutkan.</p>
        <p id="total-preview"><strong>Perkiraan total: Rp0</strong></p>
        <div class="transaction-form-actions">
            <button type="submit">Simpan Transaksi</button>
            <a class="back-link" href="../dashboard.php">← Kembali</a>
        </div>
    </form>
</main>
<script>
const pilihKiloan = document.getElementById('pilih-kiloan');
const pilihSatuan = document.getElementById('pilih-satuan');
const berat = document.getElementById('berat');
const formKiloan = document.getElementById('form-kiloan');
const formSatuan = document.getElementById('form-satuan');
const totalPreview = document.getElementById('total-preview');
const rupiah = angka => new Intl.NumberFormat('id-ID').format(angka);

function hitungPreview() {
    let total = pilihKiloan.checked ? (Number(berat.value) || 0) * 7000 : 0;
    formSatuan.querySelectorAll('input[type=number]').forEach(input => total += (Number(input.value) || 0) * Number(input.dataset.harga || 0));
    totalPreview.innerHTML = `<strong>Perkiraan total: Rp${rupiah(Math.round(total))}</strong>`;
}

function ubahLayanan() {
    formKiloan.hidden = !pilihKiloan.checked;
    formSatuan.hidden = !pilihSatuan.checked;
    berat.required = pilihKiloan.checked;
    formSatuan.querySelectorAll('input[type=number]').forEach(input => {
        input.dataset.harga = input.previousElementSibling.textContent.match(/Rp([\d.]+)/)[1].replace(/\./g, '');
    });
    hitungPreview();
}

pilihKiloan.addEventListener('change', ubahLayanan);
pilihSatuan.addEventListener('change', ubahLayanan);
formSatuan.addEventListener('input', hitungPreview);
berat.addEventListener('input', hitungPreview);
document.getElementById('form-transaksi').addEventListener('submit', event => {
    const adaLayanan = pilihKiloan.checked || pilihSatuan.checked;
    const error = document.getElementById('service-error');
    const adaItemSatuan = [...formSatuan.querySelectorAll('input[type=number]')].some(input => Number(input.value) > 0);
    let pesan = '';
    if (!adaLayanan) {
        pesan = 'Pilih minimal satu layanan: Kiloan atau Satuan.';
    } else if (pilihSatuan.checked && !adaItemSatuan) {
        pesan = 'Layanan Satuan dipilih, tetapi jenis/jumlah item masih kosong. Isi minimal satu item.';
    }
    error.textContent = pesan;
    error.hidden = pesan === '';
    if (pesan) {
        event.preventDefault();
        (adaLayanan ? formSatuan.querySelector('input[type=number]') : document.getElementById('pilih-kiloan')).focus();
    }
});
ubahLayanan();
</script>
</body>
</html>
