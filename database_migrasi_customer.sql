-- Jalankan satu kali pada database laundryku lama untuk mengganti nama tabel/kolom.
-- Data customer dan relasi pesanan tetap dipertahankan.
USE laundryku;

ALTER TABLE pesanan DROP FOREIGN KEY fk_pesanan_pelanggan;
ALTER TABLE pesanan CHANGE id_pelanggan id_customer INT UNSIGNED NOT NULL;
RENAME TABLE pelanggan TO customer;
ALTER TABLE customer CHANGE id_pelanggan id_customer INT UNSIGNED NOT NULL AUTO_INCREMENT;
ALTER TABLE customer RENAME INDEX idx_pelanggan_nama_hp TO idx_customer_nama_hp;
ALTER TABLE pesanan
    ADD CONSTRAINT fk_pesanan_customer
    FOREIGN KEY (id_customer) REFERENCES customer(id_customer) ON DELETE RESTRICT;