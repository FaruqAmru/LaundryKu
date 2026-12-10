<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';
require __DIR__ . '/../Services/TransactionService.php';

use LaundryKu\Backend\Services\TransactionService;

wajib_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
}
if (!$id) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT p.id_pesanan, p.kode_transaksi, p.id_pelanggan, p.estimasi_selesai, p.total_harga,
            pl.nama AS nama_customer, pl.no_hp, pl.alamat
     FROM pesanan p
     JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
     WHERE p.id_pesanan = ?'
);
$stmt->execute([$id]);
$pesanan = $stmt->fetch();
if (!$pesanan) {
    header('Location: index.php');
    exit;
}

$daftarPelanggan = $pdo->query(
    'SELECT id_pelanggan, nama, no_hp FROM pelanggan ORDER BY nama ASC, id_pelanggan DESC'
)->fetchAll();

$daftarLayanan = TransactionService::getEditableServices($pdo, $id);
$stmtRincian = $pdo->prepare('SELECT id_layanan, jumlah FROM detail_pesanan WHERE id_pesanan = ?');
$stmtRincian->execute([$id]);
$rincianMap = [];
foreach ($stmtRincian->fetchAll() as $row) {
    $rincianMap[(int) $row['id_layanan']] = (float) $row['jumlah'];
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    try {
        TransactionService::updateOrder($pdo, (int) $id, $_POST);
        $_SESSION['flash_customer'] = 'Data pelanggan dan rincian layanan untuk pesanan ini berhasil diperbarui.';
        header('Location: detail.php?id=' . (int) $id);
        exit;
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $error = 'Perubahan belum tersimpan. Silakan coba lagi.';
    }
}

$modePost = $_POST['customer_mode'] ?? 'existing';
$selectedPelangganId = (int) ($_POST['id_pelanggan'] ?? $pesanan['id_pelanggan']);
$estimasiValue = $_POST['estimasi_selesai'] ?? ($pesanan['estimasi_selesai'] ? date('Y-m-d\TH:i', strtotime($pesanan['estimasi_selesai'])) : '');
$layananKiloan = array_values(array_filter($daftarLayanan, static fn($l) => $l['jenis_layanan'] === 'Kiloan'));
$layananSatuan = array_values(array_filter($daftarLayanan, static fn($l) => $l['jenis_layanan'] === 'Satuan'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Pesanan - LaundryKu</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261209-tester-responsive">
</head>
<body>
<?php $menuAktif = 'data'; include '../includes/navigation.php'; ?>
<main class="container edit-customer-page">
    <div class="breadcrumb"><a href="index.php">Data Pesanan</a><span>›</span><a href="detail.php?id=<?= (int) $id ?>">Detail <?= e($pesanan['kode_transaksi']) ?></a><span>›</span><span>Edit pesanan</span></div>
    <a class="back-link" href="detail.php?id=<?= (int) $id ?>">← Kembali ke detail pesanan</a>
    <header class="page-heading"><div><span class="eyebrow">KOREKSI DATA</span><h1>Edit pelanggan &amp; layanan</h1><p>Perubahan layanan hanya berlaku untuk pesanan ini. Untuk mengubah nama/HP master pelanggan tanpa ganti pemilik, gunakan menu <a href="pelanggan.php?edit=<?= (int) $pesanan['id_pelanggan'] ?>">Data Pelanggan</a>.</p></div></header>

    <?php if ($error !== ''): ?><div class="notice notice-error" role="alert"><span class="notice-icon">!</span><div><strong>Data belum tersimpan</strong><p><?= e($error) ?></p></div></div><?php endif; ?>

    <section class="edit-customer-card">
        <div class="edit-customer-avatar"><?= e(strtoupper(substr($pesanan['nama_customer'], 0, 1))) ?></div>
        <div class="edit-customer-context"><span class="eyebrow">PESANAN</span><strong><?= e($pesanan['kode_transaksi']) ?></strong><small>Pelanggan saat ini: <?= e($pesanan['nama_customer']) ?></small></div>
    </section>

    <form class="edit-customer-form" method="POST" action="edit_pelanggan.php?id=<?= (int) $id ?>" id="edit-pelanggan-form">
        <?php csrf_input(); ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">

        <fieldset class="service-choice">
            <legend>Pelanggan pesanan</legend>
            <div class="customer-mode-switch">
                <label><input type="radio" name="customer_mode" value="existing" <?= $modePost !== 'new' ? 'checked' : '' ?>> Pilih pelanggan terdaftar</label>
                <label><input type="radio" name="customer_mode" value="new" <?= $modePost === 'new' ? 'checked' : '' ?>> Daftarkan pelanggan baru</label>
            </div>

            <div id="edit-panel-lama" <?= $modePost === 'new' ? 'hidden' : '' ?>>
                <label for="id_pelanggan">Pelanggan</label>
                <select id="id_pelanggan" name="id_pelanggan">
                    <?php foreach ($daftarPelanggan as $pl): ?>
                        <?php $hpTampil = $pl['no_hp'] ? format_nomor_wa_lokal($pl['no_hp']) : 'Tanpa no. HP'; ?>
                        <option value="<?= (int) $pl['id_pelanggan'] ?>" <?= $selectedPelangganId === (int) $pl['id_pelanggan'] ? 'selected' : '' ?>>
                            <?= e($pl['nama']) ?> (<?= e($hpTampil) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div id="edit-panel-baru" <?= $modePost === 'new' ? '' : 'hidden' ?>>
                <label for="nama_customer">Nama pelanggan baru</label>
                <input id="nama_customer" name="nama_customer" maxlength="100" value="<?= e($_POST['nama_customer'] ?? '') ?>">
                <label for="no_hp">Nomor WhatsApp <span class="optional-label">(opsional)</span></label>
                <input id="no_hp" type="tel" inputmode="tel" autocomplete="tel" name="no_hp" maxlength="20" value="<?= e($_POST['no_hp'] ?? '') ?>" placeholder="081234567890">
                <label for="alamat">Alamat <span class="optional-label">(opsional)</span></label>
                <input id="alamat" type="text" name="alamat" value="<?= e($_POST['alamat'] ?? '') ?>">
            </div>
        </fieldset>

        <label for="estimasi_selesai">Estimasi selesai <span class="optional-label">(opsional)</span></label>
        <input id="estimasi_selesai" type="datetime-local" name="estimasi_selesai" value="<?= e($estimasiValue) ?>">

        <fieldset class="service-choice edit-service-choice">
            <legend>Layanan pesanan</legend>
            <?php foreach ([$layananKiloan, $layananSatuan] as $idx => $grup): ?>
                <?php if ($grup): ?>
                    <h3><?= $idx === 0 ? 'Layanan Kiloan' : 'Layanan Satuan' ?></h3>
                    <?php foreach ($grup as $srv): ?>
                        <?php
                        $srvId = (int) $srv['id_layanan'];
                        $checked = $_SERVER['REQUEST_METHOD'] === 'POST'
                            ? isset($_POST['layanan_pilih'][$srvId])
                            : isset($rincianMap[$srvId]);
                        $qtyVal = $_SERVER['REQUEST_METHOD'] === 'POST'
                            ? ($_POST['layanan_qty'][$srvId] ?? ($srv['jenis_layanan'] === 'Kiloan' ? '1' : '1'))
                            : ($rincianMap[$srvId] ?? 1);
                        ?>
                        <div class="service-item-row">
                            <label class="service-toggle" for="edit-srv-<?= $srvId ?>">
                                <input type="checkbox" class="edit-srv-check" id="edit-srv-<?= $srvId ?>" name="layanan_pilih[<?= $srvId ?>]" value="1" data-id="<?= $srvId ?>" <?= $checked ? 'checked' : '' ?>>
                                <span><?= e($srv['nama_layanan']) ?> — Rp<?= number_format((float) $srv['harga'], 0, ',', '.') ?>/<?= e($srv['satuan']) ?><?= (int) $srv['status_aktif'] === 0 ? ' (Nonaktif)' : '' ?></span>
                            </label>
                            <input type="number" class="edit-srv-qty" id="edit-qty-<?= $srvId ?>" name="layanan_qty[<?= $srvId ?>]" min="<?= $srv['jenis_layanan'] === 'Kiloan' ? '0.1' : '1' ?>" step="<?= $srv['jenis_layanan'] === 'Kiloan' ? '0.1' : '1' ?>" value="<?= e((string) $qtyVal) ?>" data-id="<?= $srvId ?>" data-harga="<?= e((string) (float) $srv['harga']) ?>" <?= $checked ? '' : 'disabled' ?>>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endforeach; ?>
        </fieldset>

        <p id="edit-total-preview" class="edit-total-preview"><strong>Perkiraan total pesanan: Rp<?= number_format((float) $pesanan['total_harga'], 0, ',', '.') ?></strong></p>
        <div class="edit-customer-actions"><button type="submit">Simpan perubahan</button><a class="back-link" href="detail.php?id=<?= (int) $id ?>">Batal</a></div>
    </form>

</main>
<script>
const modeRadios = document.querySelectorAll('input[name="customer_mode"]');
const panelLama = document.getElementById('edit-panel-lama');
const panelBaru = document.getElementById('edit-panel-baru');
const namaBaru = document.getElementById('nama_customer');

function sinkronModeEdit() {
    const dipilih = document.querySelector('input[name="customer_mode"]:checked')?.value || 'existing';
    const baru = dipilih === 'new';
    panelLama.hidden = baru;
    panelBaru.hidden = !baru;
    namaBaru.required = baru;
}
modeRadios.forEach(r => r.addEventListener('change', sinkronModeEdit));
sinkronModeEdit();

const checks = document.querySelectorAll('.edit-srv-check');
const editPreview = document.getElementById('edit-total-preview');
const formatRupiah = nilai => new Intl.NumberFormat('id-ID').format(Math.round(nilai));

function perbaruiLayanan() {
    let total = 0;
    checks.forEach(cb => {
        const qtyInput = document.getElementById('edit-qty-' + cb.dataset.id);
        qtyInput.disabled = !cb.checked;
        qtyInput.required = cb.checked;
        if (cb.checked) {
            total += (Number(qtyInput.value) || 0) * Number(qtyInput.dataset.harga || 0);
        }
    });
    editPreview.innerHTML = '<strong>Perkiraan total pesanan: Rp' + formatRupiah(total) + '</strong>';
}
checks.forEach(cb => cb.addEventListener('change', perbaruiLayanan));
document.querySelectorAll('.edit-srv-qty').forEach(inp => inp.addEventListener('input', perbaruiLayanan));
perbaruiLayanan();
</script>
</body>
</html>
