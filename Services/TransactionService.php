<?php

namespace LaundryKu\Backend\Services;

use PDO;
use RuntimeException;
use Throwable;

/** Aturan bisnis dan perubahan data untuk pesanan laundry. */
final class TransactionService
{
    private const ITEM_SATUAN = [
        'kaos' => ['Kaos / T-shirt', 10000],
        'kemeja' => ['Kemeja / Blouse / Polo', 15000],
        'celana' => ['Celana panjang / pendek', 15000],
        'batik' => ['Batik / Sweater / Hoodie', 25000],
        'jaket' => ['Jaket / Jas / Blazer', 35000],
        'handuk' => ['Handuk', 15000],
        'sprei' => ['Sprei', 25000],
        'bed_cover' => ['Bed cover', 50000],
    ];

    private const STATUS = [
        'Diterima', 'Menunggu', 'Di Proses', 'Selesai', 'Diambil',
    ];

    /** Validasi dan simpan pesanan beserta riwayat awalnya. */
    public static function create(PDO $pdo, array $input, int $userId): string
    {
        $nama = trim($input['nama_customer'] ?? '');
        $noHpInput = trim($input['no_hp'] ?? '');
        $noHp = $noHpInput === '' ? '' : (function_exists('normalisasi_nomor_wa') ? normalisasi_nomor_wa($noHpInput) : '');
        $pakaiKiloan = ($input['pakai_kiloan'] ?? '') === '1';
        $pakaiSatuan = ($input['pakai_satuan'] ?? '') === '1';
        $berat = $pakaiKiloan ? filter_var($input['berat'] ?? null, FILTER_VALIDATE_FLOAT) : 0;
        $items = [];
        $total = 0;
        if ($pakaiSatuan) {
            $inputItems = is_array($input['item_satuan'] ?? null) ? $input['item_satuan'] : [];
            foreach ($inputItems as $kode => $qtyInput) {
                if (!isset(self::ITEM_SATUAN[$kode])) continue;
                $qty = filter_var($qtyInput, FILTER_VALIDATE_INT);
                if ($qty === false || $qty < 0) throw new RuntimeException('Jumlah item satuan harus bilangan bulat nol atau lebih.');
                if ($qty > 0) {
                    [$label, $hargaItem] = self::ITEM_SATUAN[$kode];
                    $items[] = ['kode' => $kode, 'nama' => $label, 'jumlah' => $qty, 'harga' => $hargaItem];
                    $total += $qty * $hargaItem;
                }
            }
        }
        if ($nama === '' || strlen($nama) > 100 || ($noHpInput !== '' && $noHp === ''))
            throw new RuntimeException('Nama pelanggan atau nomor HP belum valid. Periksa kembali datanya.');
        if (!$pakaiKiloan && !$pakaiSatuan)
            throw new RuntimeException('Pilihan layanan masih kosong. Pilih Kiloan, Satuan, atau keduanya.');
        if ($pakaiKiloan && ($berat === false || $berat <= 0 || !is_finite((float) $berat)))
            throw new RuntimeException('Berat kiloan belum valid. Masukkan berat lebih dari 0 kg.');
        if ($pakaiSatuan && !$items)
            throw new RuntimeException('Layanan Satuan dipilih, tetapi jenis/jumlah item masih kosong. Isi minimal satu item.');
        if ($pakaiKiloan) $total += (float) $berat * 7000;
        $labelLayanan = [];
        if ($pakaiKiloan) $labelLayanan[] = 'Laundry Kiloan';
        if ($pakaiSatuan) $labelLayanan[] = 'Laundry Satuan';
        $layananTersimpan = implode(' + ', $labelLayanan);
        $jumlahRingkas = $pakaiKiloan ? (float) $berat : array_sum(array_column($items, 'jumlah'));
        $hargaRingkas = $pakaiKiloan && !$pakaiSatuan ? 7000 : 0;
        $kode = 'LDY' . date('YmdHis') . random_int(100, 999);
        $token = bin2hex(random_bytes(32));

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "INSERT INTO transaksi
                (kode_transaksi, token_tracking, nama_customer, no_hp, layanan, berat,
                 harga_per_kg, total_harga, status_laundry, dibuat_oleh)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Diterima', ?)"
            );
            $stmt->execute([$kode, $token, $nama, $noHp, $layananTersimpan, $jumlahRingkas, $hargaRingkas, $total, $userId]);
            $id = $pdo->lastInsertId();

            $detail = $pdo->prepare('INSERT INTO transaksi_detail (transaksi_id, layanan, nama_item, jumlah, satuan, harga_satuan, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?)');
            if ($pakaiKiloan) $detail->execute([$id, 'Laundry Kiloan', 'Laundry Kiloan', $berat, 'kg', 7000, round((float) $berat * 7000, 2)]);
            foreach ($items as $item) $detail->execute([$id, 'Laundry Satuan', $item['nama'], $item['jumlah'], 'pcs', $item['harga'], $item['jumlah'] * $item['harga']]);

            $riwayat = $pdo->prepare(
                "INSERT INTO status_riwayat (transaksi_id, status, catatan, diubah_oleh)
                 VALUES (?, 'Diterima', 'Pakaian diterima oleh laundry', ?)"
            );
            $riwayat->execute([$id, $userId]);

            if ($noHp !== '') {
                $pelanggan = $pdo->prepare(
                    'INSERT INTO pelanggan (no_hp, nama_customer) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE nama_customer = VALUES(nama_customer), diperbarui_pada = CURRENT_TIMESTAMP'
                );
                $pelanggan->execute([$noHp, $nama]);
            }

            $pdo->commit();
            return $kode;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /** Perbarui status secara atomik dan catat siapa yang mengubahnya. */
    public static function updateStatus(PDO $pdo, int $id, string $status, string $catatan, int $userId): void
    {
        if (!in_array($status, self::STATUS, true) || strlen($catatan) > 255) {
            throw new RuntimeException('Data status atau catatan tidak valid. Silakan periksa kembali.');
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT status_laundry FROM transaksi WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $statusLama = $stmt->fetchColumn();
            if ($statusLama === false) {
                throw new RuntimeException('Transaksi tidak ditemukan.');
            }
            if ($statusLama === 'Diambil') {
                throw new RuntimeException('Status pesanan sudah Diambil dan tidak dapat diubah lagi.');
            }
            if ($statusLama === $status) {
                throw new RuntimeException('Pilih status yang berbeda dari status saat ini sebelum menyimpan.');
            }

            $update = $pdo->prepare('UPDATE transaksi SET status_laundry = ? WHERE id = ?');
            $update->execute([$status, $id]);
            $riwayat = $pdo->prepare(
                'INSERT INTO status_riwayat (transaksi_id, status, catatan, diubah_oleh) VALUES (?, ?, ?, ?)'
            );
            $riwayat->execute([$id, $status, $catatan !== '' ? $catatan : 'Status laundry diperbarui', $userId]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}
