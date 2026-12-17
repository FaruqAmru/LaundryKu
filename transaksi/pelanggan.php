<?php
require '../config/koneksi.php';
require '../config/auth.php';
require '../config/whatsapp.php';

wajib_login();

$flash = $_SESSION['flash_pelanggan'] ?? null;
unset($_SESSION['flash_pelanggan']);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'create' || $aksi === 'update') {
        $idEdit = filter_input(INPUT_POST, 'id_pelanggan', FILTER_VALIDATE_INT);
        $nama = trim($_POST['nama'] ?? '');
        $noHpInput = trim($_POST['no_hp'] ?? '');
        $alamatInput = trim($_POST['alamat'] ?? '');
        $noHp = null;

        if ($noHpInput !== '') {
            $noHp = normalisasi_nomor_wa($noHpInput);
            if ($noHp === '') {
                $error = 'Nomor HP / WhatsApp tidak valid. Gunakan format Indonesia, misalnya 081234567890.';
            }
        }

        if ($error === '' && ($nama === '' || strlen($nama) > 100)) {
            $error = 'Nama pelanggan wajib diisi (maksimal 100 karakter).';
        }

        $alamat = $alamatInput !== '' ? $alamatInput : null;

        if ($error === '') {
            try {
                if ($aksi === 'create') {
                    $stmt = $pdo->prepare('INSERT INTO pelanggan (nama, no_hp, alamat) VALUES (?, ?, ?)');
                    $stmt->execute([$nama, $noHp, $alamat]);
                    $_SESSION['flash_pelanggan'] = ['type' => 'success', 'message' => 'Pelanggan "' . $nama . '" berhasil ditambahkan.'];
                } else {
                    if (!$idEdit || $idEdit < 1) {
                        throw new RuntimeException('ID pelanggan tidak valid.');
                    }
                    $stmt = $pdo->prepare('UPDATE pelanggan SET nama = ?, no_hp = ?, alamat = ? WHERE id_pelanggan = ?');
                    $stmt->execute([$nama, $noHp, $alamat, $idEdit]);
                    $_SESSION['flash_pelanggan'] = ['type' => 'success', 'message' => 'Data pelanggan "' . $nama . '" berhasil diperbarui.'];
                }
                header('Location: pelanggan.php');
                exit;
            } catch (Throwable $e) {
                error_log($e->getMessage());
                $error = $e instanceof RuntimeException ? $e->getMessage() : 'Data pelanggan gagal disimpan.';
            }
        }
    } elseif ($aksi === 'delete') {
        $idHapus = filter_input(INPUT_POST, 'id_pelanggan', FILTER_VALIDATE_INT);
        if (!$idHapus || $idHapus < 1) {
            $_SESSION['flash_pelanggan'] = ['type' => 'error', 'message' => 'ID pelanggan tidak valid.'];
        } else {
            try {
                $cek = $pdo->prepare('SELECT COUNT(*) FROM pesanan WHERE id_pelanggan = ?');
                $cek->execute([$idHapus]);
                if ((int) $cek->fetchColumn() > 0) {
                    $_SESSION['flash_pelanggan'] = [
                        'type' => 'error',
                        'message' => 'Pelanggan tidak dapat dihapus karena masih memiliki riwayat pesanan (integritas relasi).'
                    ];
                } else {
                    $hapus = $pdo->prepare('DELETE FROM pelanggan WHERE id_pelanggan = ?');
                    $hapus->execute([$idHapus]);
                    $_SESSION['flash_pelanggan'] = ['type' => 'success', 'message' => 'Data pelanggan berhasil dihapus.'];
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $_SESSION['flash_pelanggan'] = [
                    'type' => 'error',
                    'message' => 'Pelanggan tidak dapat dihapus karena masih terhubung dengan pesanan.'
                ];
            }
        }
        header('Location: pelanggan.php');
        exit;
    }
}

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$dataEdit = null;
if ($editId && $editId > 0) {
    $stmtEdit = $pdo->prepare('SELECT id_pelanggan, nama, no_hp, alamat FROM pelanggan WHERE id_pelanggan = ?');
    $stmtEdit->execute([$editId]);
    $dataEdit = $stmtEdit->fetch() ?: null;
}

$cari = trim($_GET['q'] ?? '');
if ($cari !== '') {
    $cariNomor = preg_replace('/\D+/', '', $cari);
    if (strpos($cariNomor, '0') === 0) {
        $cariNomor = '62' . substr($cariNomor, 1);
    }
    $pencarianNomor = $cariNomor !== '' ? $cariNomor : $cari;
    $stmt = $pdo->prepare(
        "SELECT p.id_pelanggan, p.nama, p.no_hp, p.alamat, p.diperbarui_pada,
                COUNT(ps.id_pesanan) AS total_pesanan, MAX(ps.tanggal_masuk) AS pesanan_terakhir
         FROM pelanggan p
         LEFT JOIN pesanan ps ON ps.id_pelanggan = p.id_pelanggan
         WHERE p.nama LIKE ? OR p.no_hp LIKE ?
         GROUP BY p.id_pelanggan, p.nama, p.no_hp, p.alamat, p.diperbarui_pada
         ORDER BY p.nama ASC, p.id_pelanggan DESC"
    );
    $stmt->execute(['%' . $cari . '%', '%' . $pencarianNomor . '%']);
} else {
    $stmt = $pdo->query(
        "SELECT p.id_pelanggan, p.nama, p.no_hp, p.alamat, p.diperbarui_pada,
                COUNT(ps.id_pesanan) AS total_pesanan, MAX(ps.tanggal_masuk) AS pesanan_terakhir
         FROM pelanggan p
         LEFT JOIN pesanan ps ON ps.id_pelanggan = p.id_pelanggan
         GROUP BY p.id_pelanggan, p.nama, p.no_hp, p.alamat, p.diperbarui_pada
         ORDER BY p.nama ASC, p.id_pelanggan DESC"
    );
}
$pelanggan = $stmt->fetchAll();

$formNama = $_POST['nama'] ?? ($dataEdit['nama'] ?? '');
$formNoHp = $_POST['no_hp'] ?? ($dataEdit ? format_nomor_wa_lokal($dataEdit['no_hp'] ?? '') : '');
$formAlamat = $_POST['alamat'] ?? ($dataEdit['alamat'] ?? '');
$modeEdit = $dataEdit !== null || (($_POST['aksi'] ?? '') === 'update');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<<<<<<< Updated upstream
    <title>Data Pelanggan - LaundryKu</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261209-tester-responsive">
=======
    <title>Customer - LaundryKu</title>
    <link rel="stylesheet" href="../assets/style.css?v=20261217-customer-actions">
>>>>>>> Stashed changes
</head>
<body>
<?php $menuAktif = 'pelanggan'; include '../includes/navigation.php'; ?>
<main class="container">
    <header class="page-heading">
        <div>
            <span class="eyebrow">MASTER DATA</span>
            <h1>Data pelanggan</h1>
            <p>Kelola data pelanggan yang terhubung langsung dengan pesanan laundry.</p>
        </div>
        <span class="count-badge"><?= count($pelanggan) ?> pelanggan</span>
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
            <div><strong>Data belum tersimpan</strong><p><?= e($error) ?></p></div>
        </div>
    <?php endif; ?>

    <section class="crud-card">
        <h2><?= $modeEdit ? 'Edit pelanggan' : 'Tambah pelanggan baru' ?></h2>
        <form method="POST" action="pelanggan.php<?= $dataEdit ? '?edit=' . (int) $dataEdit['id_pelanggan'] : '' ?>" class="crud-form">
            <?php csrf_input(); ?>
            <input type="hidden" name="aksi" value="<?= $modeEdit ? 'update' : 'create' ?>">
            <?php if ($modeEdit): ?>
                <input type="hidden" name="id_pelanggan" value="<?= (int) ($dataEdit['id_pelanggan'] ?? ($_POST['id_pelanggan'] ?? 0)) ?>">
            <?php endif; ?>

            <div class="crud-form-grid">
                <div>
                    <label for="nama">Nama pelanggan</label>
                    <input id="nama" type="text" name="nama" maxlength="100" value="<?= e($formNama) ?>" required>
                </div>
                <div>
                    <label for="no_hp">Nomor HP / WhatsApp <span class="optional-label">(opsional)</span></label>
                    <input id="no_hp" type="tel" name="no_hp" inputmode="tel" maxlength="20" value="<?= e($formNoHp) ?>" placeholder="081234567890">
                </div>
            </div>
            <label for="alamat">Alamat <span class="optional-label">(opsional)</span></label>
            <textarea id="alamat" name="alamat" rows="2" placeholder="Alamat domisili pelanggan"><?= e($formAlamat) ?></textarea>
            <div class="transaction-form-actions">
                <button type="submit"><?= $modeEdit ? 'Simpan perubahan' : 'Tambah pelanggan' ?></button>
                <?php if ($modeEdit): ?>
                    <a class="back-link" href="pelanggan.php">Batal edit</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <form class="customer-search" method="GET" action="pelanggan.php">
        <label for="q">Cari nama atau nomor WhatsApp</label>
        <input id="q" type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari nama atau nomor HP (contoh: Julia atau 0812…)">
        <button type="submit">Cari pelanggan</button>
        <?php if ($cari !== ''): ?><a class="clear-filter" href="pelanggan.php">Hapus pencarian</a><?php endif; ?>
    </form>

    <div class="customer-grid">
        <?php foreach ($pelanggan as $orang): ?>
            <?php
            $wa = $orang['no_hp']
                ? tautan_whatsapp($orang['no_hp'], 'Halo ' . $orang['nama'] . ', kami dari LaundryKu ingin menghubungi Anda terkait pesanan laundry.')
                : '';
            ?>
            <article class="customer-card">
                <div class="customer-avatar"><?= e(strtoupper(substr($orang['nama'], 0, 1))) ?></div>
                <div class="customer-info">
                    <h2><?= e($orang['nama']) ?></h2>
                    <p class="customer-phone"><?= $orang['no_hp'] ? e(format_nomor_wa_lokal($orang['no_hp'])) : 'Nomor HP belum diisi' ?></p>
                    <?php if (!empty($orang['alamat'])): ?>
                        <p class="customer-address"><?= e($orang['alamat']) ?></p>
                    <?php endif; ?>
                    <small><?= (int) $orang['total_pesanan'] ?> pesanan<?= $orang['pesanan_terakhir'] ? ' · terakhir ' . e($orang['pesanan_terakhir']) : '' ?></small>
                </div>
                <div class="card-actions">
                    <?php if ($wa): ?>
                        <a class="whatsapp-link action-box" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer" aria-label="Hubungi <?= e($orang['nama']) ?> lewat WhatsApp">WhatsApp ↗</a>
                    <?php endif; ?>
                    <a class="action-box" href="pelanggan.php?edit=<?= (int) $orang['id_pelanggan'] ?>">Edit</a>
                    <?php if ((int) $orang['total_pesanan'] === 0): ?>
                        <form class="delete-order-form" method="POST" action="pelanggan.php" data-confirm="Hapus pelanggan <?= e($orang['nama']) ?>?">
                            <?php csrf_input(); ?>
                            <input type="hidden" name="aksi" value="delete">
                            <input type="hidden" name="id_pelanggan" value="<?= (int) $orang['id_pelanggan'] ?>">
                            <button type="submit" class="delete-order-button action-delete">Hapus</button>
                        </form>
                    <?php else: ?>
                        <span class="muted-cell" title="Memiliki pesanan tersimpan">Terkunci</span>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
        <?php if (!$pelanggan): ?>
            <div class="customer-empty">
                <span>♡</span>
                <h2>Belum ada data pelanggan</h2>
                <p>Tambahkan pelanggan melalui formulir di atas atau langsung saat mencatat pesanan baru.</p>
            </div>
        <?php endif; ?>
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
