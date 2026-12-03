-- Menambahkan catatan tambahan pelanggan pada setiap item pesanan.
-- Kolom catatan yang lama tetap digunakan untuk kustomisasi.

ALTER TABLE detail_pemesanan
ADD COLUMN IF NOT EXISTS catatan_item VARCHAR(150);