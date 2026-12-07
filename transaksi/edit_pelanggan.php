<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';
wajib_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
}
if (!$id) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare('SELECT id, nama_customer, no_hp, kode_transaksi, layanan, berat, harga_per_kg, total_harga FROM transaksi WHERE id = ?');
$stmt->execute([$id]);
$pesanan = $stmt->fetch();
if (!$pesanan) {
    header('Location: index.php');
    exit;
}

$nama = $pesanan['nama_customer'];
$noHp = format_nomor_wa_lokal($pesanan['no_hp']);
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
$stmtRincian = $pdo->prepare('SELECT layanan, nama_item, jumlah FROM transaksi_detail WHERE transaksi_id = ? ORDER BY id');
$stmtRincian->execute([$id]);
$rincianLama = $stmtRincian->fetchAll();
$pakaiKiloan = false;
$pakaiSatuan = false;
$berat = '';
$jumlahItem = array_fill_keys(array_keys($jenisItem), 0);
foreach ($rincianLama as $rincian) {
    if ($rincian['layanan'] === 'Laundry Kiloan') {
        $pakaiKiloan = true;
        $berat = $rincian['jumlah'];
    } elseif ($rincian['layanan'] === 'Laundry Satuan') {
        $pakaiSatuan = true;
        foreach ($jenisItem as $kode => [$label]) {
            if ($rincian['nama_item'] === $label) {
                $jumlahItem[$kode] = (int) $rincian['jumlah'];
                break;
            }
        }
    }
}
if (!$rincianLama) {
    // Data pesanan versi lama belum menyimpan rincian per item.
    $pakaiKiloan = str_contains($pesanan['layanan'], 'Kiloan');
    $pakaiSatuan = str_contains($pesanan['layanan'], 'Satuan');
    if ($pakaiKiloan) {
        $berat = $pesanan['berat'];
    }
}
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $nama = trim($_POST['nama_customer'] ?? '');
    $nomorInput = trim($_POST['no_hp'] ?? '');
    $nomorBaru = $nomorInput === '' ? '' : normalisasi_nomor_wa($nomorInput);
    $noHp = format_nomor_wa_lokal($nomorInput);
    $pakaiKiloan = ($_POST['pakai_kiloan'] ?? '') === '1';
    $pakaiSatuan = ($_POST['pakai_satuan'] ?? '') === '1';
    $beratInput = $pakaiKiloan ? filter_var($_POST['berat'] ?? null, FILTER_VALIDATE_FLOAT) : 0;
    $berat = $_POST['berat'] ?? '';
    foreach ($jenisItem as $kode => $_) {
        $jumlahItem[$kode] = $_POST['item_satuan'][$kode] ?? 0;
    }
    $itemsBaru = [];
    $total = 0;

    if ($pakaiSatuan && is_array($_POST['item_satuan'] ?? null)) {
        foreach ($_POST['item_satuan'] as $kode => $jumlahInput) {
            if (!isset($jenisItem[$kode])) {
                continue;
            }
            $jumlah = filter_var($jumlahInput, FILTER_VALIDATE_INT);
            if ($jumlah === false || $jumlah < 0) {
                $error = 'Jumlah item satuan harus berupa bilangan bulat nol atau lebih.';
                break;
            }
            if ($jumlah > 0) {
                [$label, $harga] = $jenisItem[$kode];
                $itemsBaru[] = ['nama' => $label, 'jumlah' => $jumlah, 'harga' => $harga];
                $total += $jumlah * $harga;
            }
        }
    }

    if ($nama === '' || strlen($nama) > 100) {
        $error = 'Nama pelanggan wajib diisi dan maksimal 100 karakter.';
    } elseif ($nomorInput !== '' && $nomorBaru === '') {
        $error = 'Nomor tidak valid. Gunakan format Indonesia, misalnya 081234567890.';
    } elseif (!$pakaiKiloan && !$pakaiSatuan) {
        $error = 'Pilih minimal satu layanan untuk pesanan ini.';
    } elseif ($pakaiKiloan && ($beratInput === false || $beratInput <= 0 || !is_finite((float) $beratInput))) {
        $error = 'Berat kiloan harus lebih dari 0 kg.';
    } elseif ($pakaiSatuan && !$itemsBaru) {
        $error = 'Pilih minimal satu jenis dan jumlah item untuk layanan satuan.';
    }

    if ($pakaiKiloan && $beratInput !== false) {
        $total += (float) $beratInput * 7000;
    }

    if ($error === '') {
        try {
            $pdo->beginTransaction();
            $nomorLama = normalisasi_nomor_wa($pesanan['no_hp']);
            $labelLayanan = [];
            if ($pakaiKiloan) $labelLayanan[] = 'Laundry Kiloan';
            if ($pakaiSatuan) $labelLayanan[] = 'Laundry Satuan';
            $jumlahRingkas = $pakaiKiloan ? (float) $beratInput : array_sum(array_column($itemsBaru, 'jumlah'));
            $hargaRingkas = $pakaiKiloan && !$pakaiSatuan ? 7000 : 0;
            $ubah = $pdo->prepare('UPDATE transaksi SET nama_customer = ?, no_hp = ?, layanan = ?, berat = ?, harga_per_kg = ?, total_harga = ? WHERE id = ?');
            $ubah->execute([$nama, $nomorBaru, implode(' + ', $labelLayanan), $jumlahRingkas, $hargaRingkas, $total, $id]);

            $pdo->prepare('DELETE FROM transaksi_detail WHERE transaksi_id = ?')->execute([$id]);
            $simpanRincian = $pdo->prepare('INSERT INTO transaksi_detail (transaksi_id, layanan, nama_item, jumlah, satuan, harga_satuan, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?)');
            if ($pakaiKiloan) {
                $simpanRincian->execute([$id, 'Laundry Kiloan', 'Laundry Kiloan', $beratInput, 'kg', 7000, round((float) $beratInput * 7000, 2)]);
            }
            foreach ($itemsBaru as $item) {
                $simpanRincian->execute([$id, 'Laundry Satuan', $item['nama'], $item['jumlah'], 'pcs', $item['harga'], $item['jumlah'] * $item['harga']]);
            }

            // Hapus kontak lama hanya jika tak lagi dipakai pesanan lain.
            if ($nomorLama !== '' && $nomorLama !== $nomorBaru) {
                $cekNomorLama = $pdo->prepare('SELECT COUNT(*) FROM transaksi WHERE no_hp = ?');
                $cekNomorLama->execute([$nomorLama]);
                if ((int) $cekNomorLama->fetchColumn() === 0) {
                    $hapusKontakLama = $pdo->prepare('DELETE FROM pelanggan WHERE no_hp = ?');
                    $hapusKontakLama->execute([$nomorLama]);
                }
            }

            // Simpan kontak baru tanpa menimpa data pelanggan lain yang mungkin memakai nomor sama.
            if ($nomorBaru !== '') {
                $kontak = $pdo->prepare('INSERT IGNORE INTO pelanggan (no_hp, nama_customer) VALUES (?, ?)');
                $kontak->execute([$nomorBaru, $nama]);
            }
            $pdo->commit();

            $_SESSION['flash_customer'] = 'Data pelanggan dan layanan untuk pesanan ini berhasil diperbarui.';
            header('Location: detail.php?id=' . (int) $id);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $error = 'Perubahan belum tersimpan. Silakan coba lagi.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Pelanggan - LaundryKu</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261207-edit-services">
</head>
<body>
<?php $menuAktif = 'data'; include '../includes/navigation.php'; ?>
<main class="container edit-customer-page">
    <div class="breadcrumb"><a href="index.php">Data Pesanan</a><span>›</span><a href="detail.php?id=<?= (int) $id ?>">Detail <?= e($pesanan['kode_transaksi']) ?></a><span>›</span><span>Edit pelanggan</span></div>
    <a class="back-link" href="detail.php?id=<?= (int) $id ?>">← Kembali ke detail pesanan</a>
    <header class="page-heading"><div><span class="eyebrow">KOREKSI DATA</span><h1>Edit data pelanggan</h1><p>Perubahan ini hanya berlaku untuk pesanan yang sedang dibuka.</p></div></header>

    <?php if ($error !== ''): ?><div class="notice notice-error" role="alert"><span class="notice-icon">!</span><div><strong>Data belum tersimpan</strong><p><?= e($error) ?></p></div></div><?php endif; ?>

    <section class="edit-customer-card">
        <div class="edit-customer-avatar"><?= e(strtoupper(substr($pesanan['nama_customer'], 0, 1))) ?></div>
        <div class="edit-customer-context"><span class="eyebrow">PESANAN</span><strong><?= e($pesanan['kode_transaksi']) ?></strong><small>Data pesanan lain tidak ikut berubah.</small></div>
    </section>

    <form class="edit-customer-form" method="POST" action="edit_pelanggan.php?id=<?= (int) $id ?>" id="edit-pelanggan-form">
        <?php csrf_input(); ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">
        <label for="nama_customer">Nama pelanggan</label>
        <input id="nama_customer" name="nama_customer" maxlength="100" value="<?= e($nama) ?>" required>
        <label for="no_hp">Nomor WhatsApp <span class="optional-label">(boleh dikosongkan)</span></label>
        <input id="no_hp" type="tel" inputmode="tel" autocomplete="tel" name="no_hp" maxlength="20" value="<?= e($noHp) ?>" placeholder="081234567890">
        <p class="form-hint">Pastikan nomor benar agar tombol WhatsApp membuka kontak yang tepat.</p>

        <fieldset class="service-choice edit-service-choice">
            <legend>Layanan pesanan</legend>
            <label class="service-toggle" for="edit-pilih-kiloan"><input type="checkbox" id="edit-pilih-kiloan" name="pakai_kiloan" value="1" <?= $pakaiKiloan ? 'checked' : '' ?>><span>Kiloan — Rp7.000/kg</span></label>
            <div id="edit-form-kiloan" <?= $pakaiKiloan ? '' : 'hidden' ?>><label for="edit-berat">Berat kiloan (kg)</label><input id="edit-berat" type="number" name="berat" min="0.1" step="0.1" value="<?= e((string) $berat) ?>"></div>
            <label class="service-toggle" for="edit-pilih-satuan"><input type="checkbox" id="edit-pilih-satuan" name="pakai_satuan" value="1" <?= $pakaiSatuan ? 'checked' : '' ?>><span>Satuan — harga per item</span></label>
            <div id="edit-form-satuan" <?= $pakaiSatuan ? '' : 'hidden' ?>>
                <?php foreach ($jenisItem as $kode => [$label, $harga]): ?>
                    <label for="edit-item-<?= e($kode) ?>"><?= e($label) ?> — Rp<?= number_format($harga, 0, ',', '.') ?>/pcs</label>
                    <input id="edit-item-<?= e($kode) ?>" type="number" name="item_satuan[<?= e($kode) ?>]" min="0" step="1" value="<?= e((string) $jumlahItem[$kode]) ?>">
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?php if (!$rincianLama && $pakaiSatuan): ?><p class="form-hint">Pesanan satuan lama belum memiliki rincian item. Pilih ulang jenis dan jumlah item sebelum menyimpan.</p><?php endif; ?>
        <p id="edit-total-preview" class="edit-total-preview"><strong>Perkiraan total pesanan: Rp<?= number_format($pesanan['total_harga'], 0, ',', '.') ?></strong></p>
        <div class="edit-customer-actions"><button type="submit">Simpan perubahan</button><a class="back-link" href="detail.php?id=<?= (int) $id ?>">Batal</a></div>
    </form>

</main>
<script>
const editPilihKiloan = document.getElementById('edit-pilih-kiloan');
const editPilihSatuan = document.getElementById('edit-pilih-satuan');
const editBerat = document.getElementById('edit-berat');
const editFormKiloan = document.getElementById('edit-form-kiloan');
const editFormSatuan = document.getElementById('edit-form-satuan');
const editPreview = document.getElementById('edit-total-preview');
const hargaSatuan = { kaos: 10000, kemeja: 15000, celana: 15000, batik: 25000, jaket: 35000, handuk: 15000, sprei: 25000, bed_cover: 50000 };
const formatRupiah = nilai => new Intl.NumberFormat('id-ID').format(Math.round(nilai));
function perbaruiLayanan() {
    editFormKiloan.hidden = !editPilihKiloan.checked;
    editFormSatuan.hidden = !editPilihSatuan.checked;
    editBerat.required = editPilihKiloan.checked;
    let total = editPilihKiloan.checked ? (Number(editBerat.value) || 0) * 7000 : 0;
    editFormSatuan.querySelectorAll('input[type="number"]').forEach(input => {
        const cocok = input.name.match(/item_satuan\[(.+)\]/);
        if (editPilihSatuan.checked && cocok) total += (Number(input.value) || 0) * hargaSatuan[cocok[1]];
    });
    editPreview.innerHTML = '<strong>Perkiraan total pesanan: Rp' + formatRupiah(total) + '</strong>';
}
editPilihKiloan.addEventListener('change', perbaruiLayanan);
editPilihSatuan.addEventListener('change', perbaruiLayanan);
editBerat.addEventListener('input', perbaruiLayanan);
editFormSatuan.addEventListener('input', perbaruiLayanan);
perbaruiLayanan();
</script>
</body>
</html>
