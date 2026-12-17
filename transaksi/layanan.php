<?php
require '../config/koneksi.php';
require '../config/auth.php';

wajib_login();

$flash = $_SESSION['flash_layanan'] ?? null;
unset($_SESSION['flash_layanan']);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'create' || $aksi === 'update') {
        $idEdit = filter_input(INPUT_POST, 'id_layanan', FILTER_VALIDATE_INT);
        $nama = trim($_POST['nama_layanan'] ?? '');
        $jenis = $_POST['jenis_layanan'] ?? '';
        $harga = filter_var($_POST['harga'] ?? null, FILTER_VALIDATE_FLOAT);
        $satuan = trim($_POST['satuan'] ?? '');
        $statusAktif = isset($_POST['status_aktif']) && $_POST['status_aktif'] === '1' ? 1 : 0;

        if ($nama === '' || strlen($nama) > 100) {
            $error = 'Nama layanan wajib diisi (maksimal 100 karakter).';
        } elseif (!in_array($jenis, ['Kiloan', 'Satuan'], true)) {
            $error = 'Jenis layanan harus Kiloan atau Satuan.';
        } elseif ($harga === false || $harga <= 0 || !is_finite((float) $harga)) {
            $error = 'Harga layanan harus lebih besar dari 0.';
        } elseif ($satuan === '' || strlen($satuan) > 20) {
            $error = 'Satuan wajib diisi (misalnya kg, pcs, atau set).';
        }

        if ($error === '') {
            try {
                if ($aksi === 'create') {
                    $stmt = $pdo->prepare(
                        'INSERT INTO layanan (nama_layanan, jenis_layanan, harga, satuan, status_aktif) VALUES (?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([$nama, $jenis, round((float) $harga, 2), $satuan, $statusAktif]);
                    $_SESSION['flash_layanan'] = ['type' => 'success', 'message' => 'Layanan "' . $nama . '" berhasil ditambahkan.'];
                } else {
                    if (!$idEdit || $idEdit < 1) {
                        throw new RuntimeException('ID layanan tidak valid.');
                    }
                    $stmt = $pdo->prepare(
                        'UPDATE layanan SET nama_layanan = ?, jenis_layanan = ?, harga = ?, satuan = ?, status_aktif = ? WHERE id_layanan = ?'
                    );
                    $stmt->execute([$nama, $jenis, round((float) $harga, 2), $satuan, $statusAktif, $idEdit]);
                    $_SESSION['flash_layanan'] = ['type' => 'success', 'message' => 'Layanan "' . $nama . '" berhasil diperbarui. Transaksi lama tetap menyimpan harga historisnya.'];
                }
                header('Location: layanan.php');
                exit;
            } catch (Throwable $e) {
                error_log($e->getMessage());
                $error = $e instanceof RuntimeException ? $e->getMessage() : 'Data layanan gagal disimpan.';
            }
        }
    } elseif ($aksi === 'toggle') {
        $idToggle = filter_input(INPUT_POST, 'id_layanan', FILTER_VALIDATE_INT);
        $statusBaru = ($_POST['status_aktif'] ?? '0') === '1' ? 1 : 0;
        if ($idToggle && $idToggle > 0) {
            $upd = $pdo->prepare('UPDATE layanan SET status_aktif = ? WHERE id_layanan = ?');
            $upd->execute([$statusBaru, $idToggle]);
            $_SESSION['flash_layanan'] = [
                'type' => 'success',
                'message' => $statusBaru ? 'Layanan diaktifkan kembali.' : 'Layanan dinonaktifkan.'
            ];
        }
        header('Location: layanan.php');
        exit;
    } elseif ($aksi === 'delete') {
        $idHapus = filter_input(INPUT_POST, 'id_layanan', FILTER_VALIDATE_INT);
        if (!$idHapus || $idHapus < 1) {
            $_SESSION['flash_layanan'] = ['type' => 'error', 'message' => 'ID layanan tidak valid.'];
        } else {
            try {
                $cek = $pdo->prepare('SELECT COUNT(*) FROM detail_pesanan WHERE id_layanan = ?');
                $cek->execute([$idHapus]);
                if ((int) $cek->fetchColumn() > 0) {
                    $_SESSION['flash_layanan'] = [
                        'type' => 'error',
                        'message' => 'Layanan tidak dapat dihapus karena sudah pernah dipakai pada transaksi. Nonaktifkan saja agar tidak muncul di pesanan baru.'
                    ];
                } else {
                    $hapus = $pdo->prepare('DELETE FROM layanan WHERE id_layanan = ?');
                    $hapus->execute([$idHapus]);
                    $_SESSION['flash_layanan'] = ['type' => 'success', 'message' => 'Layanan berhasil dihapus.'];
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $_SESSION['flash_layanan'] = [
                    'type' => 'error',
                    'message' => 'Layanan tidak dapat dihapus karena masih digunakan pada riwayat pesanan.'
                ];
            }
        }
        header('Location: layanan.php');
        exit;
    }
}

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$dataEdit = null;
if ($editId && $editId > 0) {
    $stmtEdit = $pdo->prepare('SELECT id_layanan, nama_layanan, jenis_layanan, harga, satuan, status_aktif FROM layanan WHERE id_layanan = ?');
    $stmtEdit->execute([$editId]);
    $dataEdit = $stmtEdit->fetch() ?: null;
}

$layananList = $pdo->query(
    "SELECT l.id_layanan, l.nama_layanan, l.jenis_layanan, l.harga, l.satuan, l.status_aktif,
            COUNT(dp.id_detail) AS jumlah_pemakaian
     FROM layanan l
     LEFT JOIN detail_pesanan dp ON dp.id_layanan = l.id_layanan
     GROUP BY l.id_layanan, l.nama_layanan, l.jenis_layanan, l.harga, l.satuan, l.status_aktif
     ORDER BY FIELD(l.jenis_layanan, 'Kiloan', 'Satuan'), l.id_layanan ASC"
)->fetchAll();

$modeEdit = $dataEdit !== null || (($_POST['aksi'] ?? '') === 'update');
$formNama = $_POST['nama_layanan'] ?? ($dataEdit['nama_layanan'] ?? '');
$formJenis = $_POST['jenis_layanan'] ?? ($dataEdit['jenis_layanan'] ?? 'Satuan');
$formHarga = $_POST['harga'] ?? ($dataEdit ? (string) (float) $dataEdit['harga'] : '');
$formSatuan = $_POST['satuan'] ?? ($dataEdit['satuan'] ?? 'pcs');
$formAktif = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? (($_POST['status_aktif'] ?? '0') === '1')
    : ($dataEdit ? ((int) $dataEdit['status_aktif'] === 1) : true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Layanan - LaundryKu</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261217-service-action-header-position">
</head>
<body>
<?php $menuAktif = 'layanan'; include '../includes/navigation.php'; ?>
<main class="container">
    <header class="page-heading">
        <div>
            <span class="eyebrow">MASTER TARIF</span>
            <h1>Data layanan</h1>
            <p>Kelola daftar layanan kiloan & satuan beserta harga aktifnya.</p>
        </div>
        <span class="count-badge"><?= count($layananList) ?> layanan</span>
    </header>

    <?php if ($flash): ?>
        <div class="notice notice-<?= e($flash['type']) ?>" role="status">
            <span class="notice-icon"><?= $flash['type'] === 'success' ? '✓' : '!' ?></span>
            <div><p><?= e($flash['message']) ?></p></div>
        </div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="notice notice-error" role="alert">
            <span class="notice-icon">!</span>
            <div><strong>Layanan belum tersimpan</strong><p><?= e($error) ?></p></div>
        </div>
    <?php endif; ?>

    <section class="crud-card">
        <h2><?= $modeEdit ? 'Edit layanan' : 'Tambah layanan baru' ?></h2>
        <form method="POST" action="layanan.php<?= $dataEdit ? '?edit=' . (int) $dataEdit['id_layanan'] : '' ?>" class="crud-form">
            <?php csrf_input(); ?>
            <input type="hidden" name="aksi" value="<?= $modeEdit ? 'update' : 'create' ?>">
            <?php if ($modeEdit): ?>
                <input type="hidden" name="id_layanan" value="<?= (int) ($dataEdit['id_layanan'] ?? ($_POST['id_layanan'] ?? 0)) ?>">
            <?php endif; ?>

            <div class="crud-form-grid">
                <div>
                    <label for="nama_layanan">Nama layanan</label>
                    <input id="nama_layanan" type="text" name="nama_layanan" maxlength="100" value="<?= e($formNama) ?>" placeholder="Contoh: Bed cover jumbo" required>
                </div>
                <div>
                    <label for="jenis_layanan">Jenis layanan</label>
                    <select id="jenis_layanan" name="jenis_layanan" required>
                        <option value="Kiloan" <?= $formJenis === 'Kiloan' ? 'selected' : '' ?>>Kiloan</option>
                        <option value="Satuan" <?= $formJenis === 'Satuan' ? 'selected' : '' ?>>Satuan</option>
                    </select>
                </div>
                <div>
                    <label for="harga">Harga per satuan (Rp)</label>
                    <input id="harga" type="number" name="harga" min="1" step="1" value="<?= e($formHarga) ?>" required>
                </div>
                <div>
                    <label for="satuan">Satuan</label>
                    <input id="satuan" type="text" name="satuan" maxlength="20" value="<?= e($formSatuan) ?>" placeholder="kg / pcs / set" required>
                </div>
            </div>

            <label class="service-toggle checkbox-inline" for="status_aktif">
                <input id="status_aktif" type="checkbox" name="status_aktif" value="1" <?= $formAktif ? 'checked' : '' ?>>
                <span>Layanan aktif (tampil di formulir pesanan baru)</span>
            </label>

            <div class="transaction-form-actions">
                <button type="submit"><?= $modeEdit ? 'Simpan perubahan' : 'Tambah layanan' ?></button>
                <?php if ($modeEdit): ?>
                    <a class="back-link" href="layanan.php">Batal edit</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <div class="table-wrap">
        <table class="service-table">
            <thead>
                <tr>
                    <th>Nama layanan</th>
                    <th>Jenis</th>
                    <th>Harga</th>
                    <th>Satuan</th>
                    <th>Status</th>
                    <th>Dipakai</th>
                    <th><span class="service-actions-heading">Aksi</span></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($layananList as $item): ?>
                <tr>
                    <td><strong><?= e($item['nama_layanan']) ?></strong></td>
                    <td><?= e($item['jenis_layanan']) ?></td>
                    <td>Rp<?= number_format((float) $item['harga'], 0, ',', '.') ?></td>
                    <td><?= e($item['satuan']) ?></td>
                    <td>
                        <span class="order-status <?= (int) $item['status_aktif'] === 1 ? 'status-active-pill' : 'status-inactive-pill' ?>">
                            <?= (int) $item['status_aktif'] === 1 ? 'Aktif' : 'Nonaktif' ?>
                        </span>
                    </td>
                    <td><?= (int) $item['jumlah_pemakaian'] ?> item</td>
                    <td class="row-actions service-actions">
                        <a class="service-edit-button" href="layanan.php?edit=<?= (int) $item['id_layanan'] ?>">Edit</a>
                        <form class="inline-form" method="POST" action="layanan.php">
                            <?php csrf_input(); ?>
                            <input type="hidden" name="aksi" value="toggle">
                            <input type="hidden" name="id_layanan" value="<?= (int) $item['id_layanan'] ?>">
                            <input type="hidden" name="status_aktif" value="<?= (int) $item['status_aktif'] === 1 ? '0' : '1' ?>">
                            <button type="submit" class="secondary-action-button<?= (int) $item['status_aktif'] === 1 ? ' service-deactivate-button' : '' ?>">
                                <?= (int) $item['status_aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                            </button>
                        </form>
                        <?php if ((int) $item['jumlah_pemakaian'] === 0): ?>
                            <form class="delete-order-form" method="POST" action="layanan.php" data-confirm="Hapus layanan <?= e($item['nama_layanan']) ?>?">
                                <?php csrf_input(); ?>
                                <input type="hidden" name="aksi" value="delete">
                                <input type="hidden" name="id_layanan" value="<?= (int) $item['id_layanan'] ?>">
                                <button type="submit" class="delete-order-button">Hapus</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$layananList): ?>
                <tr><td colspan="7" class="empty-state">Belum ada data layanan.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
<script>
document.querySelectorAll('.delete-order-form').forEach(form => {
    form.addEventListener('submit', event => {
        if (!confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});
</script>
</body>
</html>
