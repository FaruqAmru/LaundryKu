<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';
require __DIR__ . '/../Services/TransactionService.php';

use LaundryKu\Backend\Services\TransactionService;

wajib_login();

$daftarPelanggan = $pdo->query(
    'SELECT id_pelanggan, nama, no_hp, alamat FROM pelanggan ORDER BY nama ASC, id_pelanggan DESC'
)->fetchAll();

$daftarLayanan = TransactionService::getActiveServices($pdo);
$layananKiloan = array_values(array_filter($daftarLayanan, static fn($l) => $l['jenis_layanan'] === 'Kiloan'));
$layananSatuan = array_values(array_filter($daftarLayanan, static fn($l) => $l['jenis_layanan'] === 'Satuan'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Transaksi</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261209-tester-responsive">
</head>
<body>
<?php $menuAktif = 'transaksi'; include '../includes/navigation.php'; ?>
<main class="container">
    <header class="page-heading"><div><span class="eyebrow">PESANAN BARU</span><h1>Tambah transaksi</h1><p>Pilih pelanggan dan layanan laundry dari master data.</p></div></header>

    <?php if (!$daftarLayanan): ?>
        <div class="notice notice-error" role="alert">
            <span class="notice-icon">!</span>
            <div><strong>Belum ada layanan aktif</strong><p>Tambahkan atau aktifkan layanan terlebih dahulu di halaman <a href="layanan.php">Data Layanan</a>.</p></div>
        </div>
    <?php endif; ?>

    <form action="simpan.php" method="POST" id="form-transaksi">
        <?php csrf_input(); ?>

        <fieldset class="service-choice">
            <legend>Data pelanggan</legend>
            <div class="customer-mode-switch">
                <label><input type="radio" name="customer_mode" value="new" <?= !$daftarPelanggan ? 'checked' : 'checked' ?>> Pelanggan baru / otomatis</label>
                <?php if ($daftarPelanggan): ?>
                    <label><input type="radio" name="customer_mode" value="existing"> Pilih pelanggan terdaftar</label>
                <?php endif; ?>
            </div>

            <div id="panel-pelanggan-baru">
                <label for="nama_customer">Nama customer</label>
                <input id="nama_customer" type="text" name="nama_customer" maxlength="100" required>

                <label for="no_hp">Nomor HP / WhatsApp <span class="optional-label">(opsional)</span></label>
                <input id="no_hp" type="tel" name="no_hp" inputmode="tel" autocomplete="tel" maxlength="20" placeholder="Contoh: 081234567890">

                <label for="alamat">Alamat <span class="optional-label">(opsional)</span></label>
                <input id="alamat" type="text" name="alamat" placeholder="Contoh: Jl. Kenari No. 44">
            </div>

            <?php if ($daftarPelanggan): ?>
            <div id="panel-pelanggan-lama" hidden>
                <label for="id_pelanggan">Pilih pelanggan</label>
                <select id="id_pelanggan" name="id_pelanggan">
                    <option value="">-- Pilih pelanggan --</option>
                    <?php foreach ($daftarPelanggan as $pl): ?>
                        <?php $hpTampil = $pl['no_hp'] ? format_nomor_wa_lokal($pl['no_hp']) : 'Tanpa no. HP'; ?>
                        <option value="<?= (int) $pl['id_pelanggan'] ?>"><?= e($pl['nama']) ?> (<?= e($hpTampil) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        </fieldset>

        <label for="estimasi_selesai">Estimasi selesai <span class="optional-label">(opsional)</span></label>
        <input id="estimasi_selesai" type="datetime-local" name="estimasi_selesai">

        <fieldset class="service-choice">
            <legend>Pilih layanan (bisa gabungan kiloan &amp; satuan)</legend>

            <?php if ($layananKiloan): ?>
                <h3>Layanan Kiloan</h3>
                <?php foreach ($layananKiloan as $srv): ?>
                    <div class="service-item-row">
                        <label class="service-toggle" for="srv-<?= (int) $srv['id_layanan'] ?>">
                            <input type="checkbox" class="srv-check" id="srv-<?= (int) $srv['id_layanan'] ?>" name="layanan_pilih[<?= (int) $srv['id_layanan'] ?>]" value="1" data-id="<?= (int) $srv['id_layanan'] ?>">
                            <span><?= e($srv['nama_layanan']) ?> — Rp<?= number_format((float) $srv['harga'], 0, ',', '.') ?>/<?= e($srv['satuan']) ?></span>
                        </label>
                        <input type="number" class="srv-qty" id="qty-<?= (int) $srv['id_layanan'] ?>" name="layanan_qty[<?= (int) $srv['id_layanan'] ?>]" min="0.1" step="0.1" value="1" data-id="<?= (int) $srv['id_layanan'] ?>" data-harga="<?= e((string) (float) $srv['harga']) ?>" disabled>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($layananSatuan): ?>
                <h3>Layanan Satuan</h3>
                <?php foreach ($layananSatuan as $srv): ?>
                    <div class="service-item-row">
                        <label class="service-toggle" for="srv-<?= (int) $srv['id_layanan'] ?>">
                            <input type="checkbox" class="srv-check" id="srv-<?= (int) $srv['id_layanan'] ?>" name="layanan_pilih[<?= (int) $srv['id_layanan'] ?>]" value="1" data-id="<?= (int) $srv['id_layanan'] ?>">
                            <span><?= e($srv['nama_layanan']) ?> — Rp<?= number_format((float) $srv['harga'], 0, ',', '.') ?>/<?= e($srv['satuan']) ?></span>
                        </label>
                        <input type="number" class="srv-qty" id="qty-<?= (int) $srv['id_layanan'] ?>" name="layanan_qty[<?= (int) $srv['id_layanan'] ?>]" min="1" step="1" value="1" data-id="<?= (int) $srv['id_layanan'] ?>" data-harga="<?= e((string) (float) $srv['harga']) ?>" disabled>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </fieldset>

        <p id="service-error" class="service-error" role="alert" hidden>Pilih minimal satu layanan untuk melanjutkan.</p>
        <p id="total-preview"><strong>Perkiraan total: Rp0</strong></p>
        <div class="transaction-form-actions">
            <button type="submit" <?= !$daftarLayanan ? 'disabled' : '' ?>>Simpan Transaksi</button>
            <a class="back-link" href="../dashboard.php">← Kembali</a>
        </div>
    </form>
</main>
<script>
const modeRadios = document.querySelectorAll('input[name="customer_mode"]');
const panelBaru = document.getElementById('panel-pelanggan-baru');
const panelLama = document.getElementById('panel-pelanggan-lama');
const namaInput = document.getElementById('nama_customer');
const selectPelanggan = document.getElementById('id_pelanggan');

function sinkronModePelanggan() {
    const dipilih = document.querySelector('input[name="customer_mode"]:checked')?.value || 'new';
    const pakaiLama = dipilih === 'existing' && panelLama !== null;
    panelBaru.hidden = pakaiLama;
    namaInput.required = !pakaiLama;
    if (panelLama) {
        panelLama.hidden = !pakaiLama;
        selectPelanggan.required = pakaiLama;
    }
}
modeRadios.forEach(r => r.addEventListener('change', sinkronModePelanggan));
sinkronModePelanggan();

const checks = document.querySelectorAll('.srv-check');
const totalPreview = document.getElementById('total-preview');
const rupiah = angka => new Intl.NumberFormat('id-ID').format(Math.round(angka));

function hitungPreview() {
    let total = 0;
    checks.forEach(cb => {
        const qtyInput = document.getElementById('qty-' + cb.dataset.id);
        qtyInput.disabled = !cb.checked;
        qtyInput.required = cb.checked;
        if (cb.checked) {
            total += (Number(qtyInput.value) || 0) * Number(qtyInput.dataset.harga || 0);
        }
    });
    totalPreview.innerHTML = `<strong>Perkiraan total: Rp${rupiah(total)}</strong>`;
}

checks.forEach(cb => cb.addEventListener('change', hitungPreview));
document.querySelectorAll('.srv-qty').forEach(inp => inp.addEventListener('input', hitungPreview));

document.getElementById('form-transaksi').addEventListener('submit', event => {
    const adaLayanan = [...checks].some(cb => cb.checked);
    const error = document.getElementById('service-error');
    if (!adaLayanan) {
        event.preventDefault();
        error.textContent = 'Pilih minimal satu layanan untuk melanjutkan.';
        error.hidden = false;
        if (checks[0]) checks[0].focus();
    } else {
        error.hidden = true;
    }
});

hitungPreview();
</script>
</body>
</html>
