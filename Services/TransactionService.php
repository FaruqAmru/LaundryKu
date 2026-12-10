<?php

namespace LaundryKu\Backend\Services;

use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

/** Aturan bisnis dan perubahan data untuk pesanan laundry (skema 3NF). */
final class TransactionService
{
    public const STATUS = [
        'Diterima', 'Menunggu', 'Di Proses', 'Selesai', 'Diambil',
    ];

    /** Ambil semua layanan aktif dari tabel layanan. */
    public static function getActiveServices(PDO $pdo): array
    {
        return $pdo->query(
            "SELECT id_layanan, nama_layanan, jenis_layanan, harga, satuan, status_aktif
             FROM layanan
             WHERE status_aktif = 1
             ORDER BY FIELD(jenis_layanan, 'Kiloan', 'Satuan'), id_layanan ASC"
        )->fetchAll();
    }

    /** Ambil daftar layanan untuk halaman edit pesanan (termasuk layanan lama yang sudah nonaktif). */
    public static function getEditableServices(PDO $pdo, int $idPesanan): array
    {
        $stmt = $pdo->prepare(
            "SELECT DISTINCT l.id_layanan, l.nama_layanan, l.jenis_layanan, l.harga, l.satuan, l.status_aktif
             FROM layanan l
             LEFT JOIN detail_pesanan dp ON dp.id_layanan = l.id_layanan AND dp.id_pesanan = ?
             WHERE l.status_aktif = 1 OR dp.id_detail IS NOT NULL
             ORDER BY FIELD(l.jenis_layanan, 'Kiloan', 'Satuan'), l.id_layanan ASC"
        );
        $stmt->execute([$idPesanan]);
        return $stmt->fetchAll();
    }

    /** Validasi dan simpan pesanan beserta rincian layanan secara atomik. */
    public static function create(PDO $pdo, array $input, int $userId): string
    {
        $estimasi = self::parseEstimasi($input['estimasi_selesai'] ?? '');
        $services = self::getActiveServices($pdo);
        [$details, $total] = self::buildDetails($services, $input);

        $kode = 'LDY' . date('YmdHis') . random_int(100, 999);
        $token = bin2hex(random_bytes(32));

        try {
            $pdo->beginTransaction();
            $idPelanggan = self::resolveCustomerId($pdo, $input);

            $stmt = $pdo->prepare(
                "INSERT INTO pesanan
                 (kode_transaksi, token_tracking, id_pelanggan, id_user, estimasi_selesai, total_harga, status_pengerjaan)
                 VALUES (?, ?, ?, ?, ?, ?, 'Diterima')"
            );
            $stmt->execute([$kode, $token, $idPelanggan, $userId, $estimasi, $total]);
            $idPesanan = (int) $pdo->lastInsertId();

            self::insertDetails($pdo, $idPesanan, $details);

            $pdo->commit();
            return $kode;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /** Perbarui pelanggan, estimasi, dan rincian layanan pesanan secara atomik. */
    public static function updateOrder(PDO $pdo, int $idPesanan, array $input): void
    {
        $estimasi = self::parseEstimasi($input['estimasi_selesai'] ?? '');
        $services = self::getEditableServices($pdo, $idPesanan);
        [$details, $total] = self::buildDetails($services, $input);

        try {
            $pdo->beginTransaction();
            $cek = $pdo->prepare('SELECT id_pesanan FROM pesanan WHERE id_pesanan = ? FOR UPDATE');
            $cek->execute([$idPesanan]);
            if ($cek->fetchColumn() === false) {
                throw new RuntimeException('Pesanan tidak ditemukan.');
            }

            $idPelanggan = self::resolveCustomerId($pdo, $input);

            $update = $pdo->prepare(
                'UPDATE pesanan SET id_pelanggan = ?, estimasi_selesai = ?, total_harga = ? WHERE id_pesanan = ?'
            );
            $update->execute([$idPelanggan, $estimasi, $total, $idPesanan]);

            $pdo->prepare('DELETE FROM detail_pesanan WHERE id_pesanan = ?')->execute([$idPesanan]);
            self::insertDetails($pdo, $idPesanan, $details);

            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /** Perbarui status pengerjaan pesanan secara atomik. */
    public static function updateStatus(PDO $pdo, int $idPesanan, string $status): void
    {
        if (!in_array($status, self::STATUS, true)) {
            throw new RuntimeException('Status pengerjaan tidak valid.');
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT status_pengerjaan FROM pesanan WHERE id_pesanan = ? FOR UPDATE');
            $stmt->execute([$idPesanan]);
            $statusLama = $stmt->fetchColumn();
            if ($statusLama === false) {
                throw new RuntimeException('Pesanan tidak ditemukan.');
            }
            if ($statusLama === 'Diambil') {
                throw new RuntimeException('Status pesanan sudah Diambil dan tidak dapat diubah lagi.');
            }
            if ($statusLama === $status) {
                throw new RuntimeException('Pilih status yang berbeda dari status saat ini sebelum menyimpan.');
            }

            $update = $pdo->prepare('UPDATE pesanan SET status_pengerjaan = ? WHERE id_pesanan = ?');
            $update->execute([$status, $idPesanan]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /** Hapus pesanan (detail_pesanan ikut terhapus via ON DELETE CASCADE). */
    public static function deleteOrder(PDO $pdo, int $idPesanan): string
    {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT kode_transaksi FROM pesanan WHERE id_pesanan = ? FOR UPDATE');
            $stmt->execute([$idPesanan]);
            $kode = $stmt->fetchColumn();
            if ($kode === false) {
                throw new RuntimeException('Pesanan sudah tidak ditemukan.');
            }

            $hapus = $pdo->prepare('DELETE FROM pesanan WHERE id_pesanan = ?');
            $hapus->execute([$idPesanan]);
            $pdo->commit();
            return (string) $kode;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    private static function resolveCustomerId(PDO $pdo, array $input): int
    {
        $mode = $input['customer_mode'] ?? '';
        $idPelangganInput = filter_var($input['id_pelanggan'] ?? null, FILTER_VALIDATE_INT);

        if ($mode === 'existing' || ($mode === '' && $idPelangganInput && $idPelangganInput > 0)) {
            if (!$idPelangganInput || $idPelangganInput < 1) {
                throw new RuntimeException('Pilih pelanggan yang valid.');
            }
            $cek = $pdo->prepare('SELECT id_pelanggan FROM pelanggan WHERE id_pelanggan = ? LIMIT 1');
            $cek->execute([$idPelangganInput]);
            $found = $cek->fetchColumn();
            if ($found === false) {
                throw new RuntimeException('Data pelanggan yang dipilih tidak ditemukan.');
            }
            return (int) $found;
        }

        $nama = trim((string) ($input['nama_customer'] ?? $input['nama'] ?? ''));
        $noHpInput = trim((string) ($input['no_hp'] ?? ''));
        $alamatInput = trim((string) ($input['alamat'] ?? ''));
        $noHp = null;

        if ($noHpInput !== '') {
            $normalized = function_exists('normalisasi_nomor_wa') ? normalisasi_nomor_wa($noHpInput) : '';
            if ($normalized === '') {
                throw new RuntimeException('Nomor HP / WhatsApp belum valid. Gunakan format Indonesia, misalnya 081234567890.');
            }
            $noHp = $normalized;
        }

        if ($nama === '' || strlen($nama) > 100) {
            throw new RuntimeException('Nama pelanggan wajib diisi (maksimal 100 karakter).');
        }

        $alamat = $alamatInput !== '' ? $alamatInput : null;

        if ($noHp !== null) {
            $existing = $pdo->prepare('SELECT id_pelanggan FROM pelanggan WHERE no_hp = ? LIMIT 1');
            $existing->execute([$noHp]);
            $existingId = $existing->fetchColumn();
            if ($existingId !== false) {
                $upd = $pdo->prepare(
                    'UPDATE pelanggan SET nama = ?, alamat = COALESCE(?, alamat) WHERE id_pelanggan = ?'
                );
                $upd->execute([$nama, $alamat, (int) $existingId]);
                return (int) $existingId;
            }
        }

        $ins = $pdo->prepare('INSERT INTO pelanggan (nama, no_hp, alamat) VALUES (?, ?, ?)');
        $ins->execute([$nama, $noHp, $alamat]);
        return (int) $pdo->lastInsertId();
    }

    private static function buildDetails(array $services, array $input): array
    {
        $selectedMap = is_array($input['layanan_pilih'] ?? null) ? $input['layanan_pilih'] : null;
        $qtyMap = is_array($input['layanan_qty'] ?? null) ? $input['layanan_qty'] : [];

        $details = [];
        $total = 0.0;

        foreach ($services as $service) {
            $id = (int) $service['id_layanan'];
            $rawQty = $qtyMap[$id] ?? null;

            $isSelected = $selectedMap !== null
                ? isset($selectedMap[$id])
                : ($rawQty !== null && (float) $rawQty > 0);

            if (!$isSelected) {
                continue;
            }

            if ($service['jenis_layanan'] === 'Kiloan') {
                $qty = filter_var($rawQty, FILTER_VALIDATE_FLOAT);
                if ($qty === false || $qty <= 0 || !is_finite((float) $qty)) {
                    throw new RuntimeException(
                        'Jumlah untuk layanan ' . $service['nama_layanan'] . ' harus lebih dari 0 ' . $service['satuan'] . '.'
                    );
                }
                $qty = round((float) $qty, 2);
            } else {
                $qty = filter_var($rawQty, FILTER_VALIDATE_INT);
                if ($qty === false || $qty < 1) {
                    throw new RuntimeException(
                        'Jumlah untuk layanan ' . $service['nama_layanan'] . ' harus bilangan bulat minimal 1 ' . $service['satuan'] . '.'
                    );
                }
                $qty = (int) $qty;
            }

            $hargaSatuan = (float) $service['harga'];
            $subtotal = round($qty * $hargaSatuan, 2);
            $details[] = [
                'id_layanan' => $id,
                'jumlah' => $qty,
                'harga_satuan' => $hargaSatuan,
                'subtotal' => $subtotal,
            ];
            $total += $subtotal;
        }

        if (!$details) {
            throw new RuntimeException('Pilih minimal satu layanan dan isi jumlahnya.');
        }

        return [$details, round($total, 2)];
    }

    private static function insertDetails(PDO $pdo, int $idPesanan, array $details): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO detail_pesanan (id_pesanan, id_layanan, jumlah, harga_satuan, subtotal) VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($details as $item) {
            $stmt->execute([
                $idPesanan,
                $item['id_layanan'],
                $item['jumlah'],
                $item['harga_satuan'],
                $item['subtotal'],
            ]);
        }
    }

    private static function parseEstimasi(string $raw): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }
        foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $fmt) {
            $dt = DateTimeImmutable::createFromFormat($fmt, $trimmed);
            if ($dt instanceof DateTimeImmutable) {
                return $dt->format('Y-m-d H:i:s');
            }
        }
        throw new RuntimeException('Format estimasi selesai tidak valid.');
    }
}
