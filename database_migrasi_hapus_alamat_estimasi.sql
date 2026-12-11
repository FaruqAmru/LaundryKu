-- Jalankan satu kali pada database laundryku yang sudah memakai skema Tester.
-- Perubahan ini menghapus nilai alamat customer dan estimasi selesai sesuai revisi UI.
USE laundryku;

SET @drop_alamat_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'pelanggan' AND column_name = 'alamat'
    ),
    'ALTER TABLE pelanggan DROP COLUMN alamat',
    'SELECT 1'
);
PREPARE drop_alamat_stmt FROM @drop_alamat_sql;
EXECUTE drop_alamat_stmt;
DEALLOCATE PREPARE drop_alamat_stmt;

SET @drop_estimasi_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'pesanan' AND column_name = 'estimasi_selesai'
    ),
    'ALTER TABLE pesanan DROP COLUMN estimasi_selesai',
    'SELECT 1'
);
PREPARE drop_estimasi_stmt FROM @drop_estimasi_sql;
EXECUTE drop_estimasi_stmt;
DEALLOCATE PREPARE drop_estimasi_stmt;
