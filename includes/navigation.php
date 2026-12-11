<?php
$menuAktif = $menuAktif ?? '';
?>
<nav class="main-nav" aria-label="Navigasi utama">
    <a class="nav-brand" href="<?= e(BASE_URL) ?>/dashboard.php">
        <span class="nav-logo">L</span>
        <span>LaundryKu<small>LAYANAN LAUNDRY</small></span>
    </a>
    <div class="nav-menu">
        <a class="<?= $menuAktif === 'dashboard' ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/dashboard.php">Dashboard</a>
        <a class="<?= $menuAktif === 'data' ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/transaksi/index.php">Data Pesanan</a>
        <a class="<?= $menuAktif === 'pelanggan' ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/transaksi/pelanggan.php">Customer</a>
        <a class="<?= $menuAktif === 'laporan' ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/transaksi/riwayat_tanggal.php">Laporan</a>
        <a class="<?= $menuAktif === 'layanan' ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/transaksi/layanan.php">Layanan</a>
        <a class="<?= $menuAktif === 'profil' ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/auth/profil.php">Profil Admin</a>
        <a class="nav-add-order" href="<?= e(BASE_URL) ?>/transaksi/tambah.php">＋ Tambah Pesanan</a>
        <form action="<?= e(BASE_URL) ?>/auth/logout.php" method="POST">
            <?php csrf_input(); ?>
            <button type="submit" class="nav-logout">Keluar</button>
        </form>
    </div>
</nav>
