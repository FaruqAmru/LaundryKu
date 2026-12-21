USE laundryku;

ALTER TABLE pesanan
    MODIFY status_pengerjaan ENUM(
        'Diterima',
        'Menunggu',
        'Di Proses',
        'Diproses',
        'Selesai',
        'Diambil'
    ) NOT NULL DEFAULT 'Diterima';

UPDATE pesanan
SET status_pengerjaan = 'Diproses'
WHERE status_pengerjaan = 'Di Proses';

ALTER TABLE pesanan
    MODIFY status_pengerjaan ENUM(
        'Diterima',
        'Menunggu',
        'Diproses',
        'Selesai',
        'Diambil'
    ) NOT NULL DEFAULT 'Diterima';
