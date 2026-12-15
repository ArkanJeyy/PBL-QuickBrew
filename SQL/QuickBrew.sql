-- =====================================================================
--  QuickBrew - Skema Database (PostgreSQL 11+)
--  Skema database QuickBrew (16 tabel):
--  kategori, menu, meja, pengguna, pemesanan,
--  detail_pemesanan, pembayaran, pembatasan_laju,
--  bahan_baku, resep_menu, resep_addon, stok_opname,
--  detail_stok_opname, mutasi_stok_bahan,
--  grup_kustomisasi, opsi_kustomisasi.
--
--  Alur status_pemesanan:
--    menunggu_pembayaran -> dibayar -> diproses -> siap -> selesai
--                        \-> batal
--  Alur status_pembayaran (mengikuti apply_payment di model/config.php):
--    pending -> paid | deny | cancel | expire | failure
-- =====================================================================

BEGIN;

-- Pastikan ekstensi spasial PostGIS tersedia untuk geofencing lokasi kafe
CREATE EXTENSION IF NOT EXISTS postgis;

-- Hapus objek lama agar script bisa dieksekusi berulang tanpa error
DROP VIEW     IF EXISTS v_rekap_harian, v_rekap_menu_harian;
DROP TABLE IF EXISTS
    lokasi_cafe,
    opsi_kustomisasi,
    grup_kustomisasi,
    mutasi_stok_bahan,
    detail_stok_opname,
    stok_opname,
    resep_addon,
    resep_menu,
    bahan_baku,
    pembatasan_laju,
    pembayaran,
    detail_pemesanan,
    pemesanan,
    pengguna,
    meja,
    menu,
    kategori
CASCADE;
DROP FUNCTION IF EXISTS set_diperbarui_pada() CASCADE;

-- ---------------------------------------------------------------------
-- 1. kategori
-- ---------------------------------------------------------------------
CREATE TABLE kategori (
    id            SERIAL PRIMARY KEY,
    nama_kategori VARCHAR(100) NOT NULL UNIQUE
);

-- ---------------------------------------------------------------------
-- 2. menu
--    aktif = FALSE untuk menyembunyikan menu tanpa menghapusnya
--    (menu yang sudah pernah dipesan tidak bisa dihapus karena FK).
-- ---------------------------------------------------------------------
CREATE TABLE menu (
    id          SERIAL PRIMARY KEY,
    kategori_id INT          NOT NULL,
    nama_menu   VARCHAR(150) NOT NULL,
    harga       INT          NOT NULL CHECK (harga >= 0),
    gambar      VARCHAR(255),
    deskripsi   TEXT,
    stok        INT          NOT NULL DEFAULT 0 CHECK (stok >= 0),
    aktif       BOOLEAN      NOT NULL DEFAULT TRUE,
    FOREIGN KEY (kategori_id) REFERENCES kategori(id) ON UPDATE CASCADE ON DELETE RESTRICT
);

-- ---------------------------------------------------------------------
-- Grup dan opsi kustomisasi menu
-- ---------------------------------------------------------------------

CREATE TABLE grup_kustomisasi (
    kode VARCHAR(30) PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    layout VARCHAR(20) NOT NULL
        CHECK (layout IN ('spread', 'level', 'multiple')),
    urutan INTEGER NOT NULL DEFAULT 0
        CHECK (urutan >= 0)
);

CREATE TABLE opsi_kustomisasi (
    id VARCHAR(50) PRIMARY KEY,
    grup_kode VARCHAR(30) NOT NULL,
    nilai VARCHAR(100) NOT NULL,
    label VARCHAR(100) NOT NULL,
    harga_tambahan INTEGER NOT NULL DEFAULT 0
        CHECK (harga_tambahan >= 0),
    aktif BOOLEAN NOT NULL DEFAULT TRUE,
    urutan INTEGER NOT NULL DEFAULT 0
        CHECK (urutan >= 0),

    UNIQUE (grup_kode, nilai),

    FOREIGN KEY (grup_kode)
        REFERENCES grup_kustomisasi(kode)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT
);

CREATE INDEX idx_opsi_kustomisasi_grup
    ON opsi_kustomisasi (grup_kode, urutan);

-- ---------------------------------------------------------------------
-- 3. meja
--    kode_qr dipakai di URL QR (?meja=<kode_qr>). Untuk produksi,
--    sebaiknya gunakan string acak agar tidak mudah ditebak.
-- ---------------------------------------------------------------------
CREATE TABLE meja (
    id      SERIAL PRIMARY KEY,
    no_meja VARCHAR(20) NOT NULL UNIQUE,
    kode_qr VARCHAR(64) NOT NULL UNIQUE
);

-- ---------------------------------------------------------------------
-- 4. pengguna (staf: admin / kasir)
-- ---------------------------------------------------------------------
CREATE TABLE pengguna (
    id       SERIAL PRIMARY KEY,
    nama     VARCHAR(100) NOT NULL,
    username VARCHAR(50)  NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,              -- hash dari password_hash()
    role     VARCHAR(20)  NOT NULL DEFAULT 'kasir'
             CHECK (role IN ('admin', 'kasir'))
);

-- ---------------------------------------------------------------------
-- 5. pemesanan
--    pengguna_id = kasir yang memproses pesanan (NULL sebelum diproses)
--    diperbarui_pada otomatis di-update oleh trigger, dipakai untuk
--    polling real-time status di halaman pelanggan & dashboard kasir.
-- ---------------------------------------------------------------------
CREATE TABLE pemesanan (
    id               SERIAL PRIMARY KEY,
    meja_id          INT          NOT NULL,
    nama_pelanggan   VARCHAR(100) NOT NULL,
    email_pelanggan  VARCHAR(150) NOT NULL,
    catatan          TEXT,
    total_harga      INT          NOT NULL CHECK (total_harga >= 0),
    status_pemesanan VARCHAR(30)  NOT NULL DEFAULT 'menunggu_pembayaran'
                     CHECK (status_pemesanan IN (
                         'menunggu_pembayaran', 'dibayar', 'diproses',
                         'siap', 'selesai', 'batal'
                     )),
    waktu_pemesanan  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    invoice_email_sent_at TIMESTAMP NULL,
    FOREIGN KEY (meja_id)     REFERENCES meja(id)     ON UPDATE CASCADE ON DELETE RESTRICT
);

-- ---------------------------------------------------------------------
-- 6. detail_pemesanan
--    harga = snapshot harga menu saat dipesan (tidak ikut berubah
--    walau harga menu diubah kemudian).
--    catatan = kustomisasi pelanggan (mis. "Less sugar, Ice, Extra shot").
-- catatan_item = catatan tambahan per item.
-- ---------------------------------------------------------------------
CREATE TABLE detail_pemesanan (
    id           SERIAL PRIMARY KEY,
    menu_id      INT NOT NULL,
    pemesanan_id INT NOT NULL,
    harga        INT NOT NULL CHECK (harga >= 0),
    jumlah       INT NOT NULL CHECK (jumlah > 0),
    subtotal     INT NOT NULL,
    catatan      VARCHAR(255),
    catatan_item VARCHAR(150),
    kustomisasi_snapshot JSONB,
    CHECK (subtotal = harga * jumlah),
    FOREIGN KEY (menu_id)      REFERENCES menu(id)      ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (pemesanan_id) REFERENCES pemesanan(id) ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- 7. pembayaran (relasi 1:1 dengan pemesanan sesuai ERD)
--    snap_token disimpan agar pelanggan bisa membuka ulang popup
--    pembayaran Midtrans tanpa membuat transaksi baru.
-- ---------------------------------------------------------------------
CREATE TABLE pembayaran (
    id                SERIAL PRIMARY KEY,
    pemesanan_id      INT          NOT NULL UNIQUE,
    pengguna_id       INT          NULL,
    midtrans_order_id VARCHAR(64)  UNIQUE,
    snap_token        VARCHAR(255),
    qris_data         TEXT         NULL, -- JSON {"qr_string":"...","qr_url":"..."}
    waktu_pembayaran  TIMESTAMP    NULL,
    status_pembayaran VARCHAR(30)  NOT NULL DEFAULT 'pending'
                      CHECK (status_pembayaran IN (
                          'pending', 'paid', 'deny', 'cancel', 'expire', 'failure'
                      )),
    metode_pembayaran VARCHAR(50),
    total_bayar       INT          NOT NULL CHECK (total_bayar >= 0),
    -- Pembayaran yang lunas wajib punya waktu pembayaran
    CHECK (status_pembayaran <> 'paid' OR waktu_pembayaran IS NOT NULL),
    FOREIGN KEY (pemesanan_id) REFERENCES pemesanan(id) ON DELETE CASCADE,
    FOREIGN KEY (pengguna_id)  REFERENCES pengguna(id)  ON UPDATE CASCADE ON DELETE SET NULL
);

-- ---------------------------------------------------------------------
-- 8. pembatasan_laju (rate limiting checkout, login, status-json)
-- ---------------------------------------------------------------------
CREATE TABLE pembatasan_laju (
    id    SERIAL PRIMARY KEY,
    kunci VARCHAR(120) NOT NULL,
    waktu TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ---------------------------------------------------------------------
-- 9. bahan_baku, resep_menu, resep_addon, stok_opname, detail_stok_opname, mutasi_stok_bahan
-- ---------------------------------------------------------------------
CREATE TABLE bahan_baku (
    id              SERIAL PRIMARY KEY,
    nama_bahan      VARCHAR(120)   NOT NULL UNIQUE,
    satuan          VARCHAR(20)    NOT NULL,
    stok            NUMERIC(12, 2) NOT NULL DEFAULT 0 CHECK (stok >= 0),
    stok_minimum    NUMERIC(12, 2) NOT NULL DEFAULT 0 CHECK (stok_minimum >= 0),
    aktif           BOOLEAN        NOT NULL DEFAULT TRUE,
    diperbarui_pada TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE resep_menu (
    id            SERIAL PRIMARY KEY,
    menu_id       INT            NOT NULL,
    bahan_baku_id INT            NOT NULL,
    takaran       NUMERIC(10, 2) NOT NULL CHECK (takaran > 0),
    UNIQUE (menu_id, bahan_baku_id),
    FOREIGN KEY (menu_id)       REFERENCES menu(id)       ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (bahan_baku_id) REFERENCES bahan_baku(id) ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE resep_addon (
    id            SERIAL PRIMARY KEY,
    addon_id      VARCHAR(50)    NOT NULL,
    bahan_baku_id INT            NOT NULL,
    takaran       NUMERIC(10, 2) NOT NULL CHECK (takaran > 0),
    UNIQUE (addon_id, bahan_baku_id),
    FOREIGN KEY (bahan_baku_id) REFERENCES bahan_baku(id) ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE stok_opname (
    id                SERIAL PRIMARY KEY,
    tanggal_opname    DATE        NOT NULL DEFAULT CURRENT_DATE,
    pengguna_id       INT         NOT NULL,
    status            VARCHAR(20) NOT NULL DEFAULT 'draft'
                      CHECK (status IN ('draft', 'selesai', 'batal')),
    catatan           TEXT,
    dibuat_pada       TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diselesaikan_pada TIMESTAMP   NULL,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE detail_stok_opname (
    id             SERIAL PRIMARY KEY,
    stok_opname_id INT            NOT NULL,
    bahan_baku_id  INT            NOT NULL,
    stok_sistem    NUMERIC(12, 2) NOT NULL CHECK (stok_sistem >= 0),
    stok_fisik     NUMERIC(12, 2) NULL CHECK (stok_fisik IS NULL OR stok_fisik >= 0),
    selisih        NUMERIC(12, 2) NULL,
    keterangan     VARCHAR(255),
    UNIQUE (stok_opname_id, bahan_baku_id),
    FOREIGN KEY (stok_opname_id) REFERENCES stok_opname(id) ON DELETE CASCADE,
    FOREIGN KEY (bahan_baku_id)  REFERENCES bahan_baku(id)  ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE mutasi_stok_bahan (
    id             SERIAL PRIMARY KEY,
    bahan_baku_id  INT            NOT NULL,
    jenis          VARCHAR(30)    NOT NULL
                   CHECK (jenis IN ('masuk', 'keluar_penjualan', 'opname', 'koreksi', 'rusak')),
    perubahan      NUMERIC(12, 2) NOT NULL,
    stok_sebelum   NUMERIC(12, 2) NOT NULL CHECK (stok_sebelum >= 0),
    stok_sesudah   NUMERIC(12, 2) NOT NULL CHECK (stok_sesudah >= 0),
    pemesanan_id   INT            NULL,
    stok_opname_id INT            NULL,
    pengguna_id    INT            NULL,
    catatan        VARCHAR(255),
    waktu          TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (bahan_baku_id)  REFERENCES bahan_baku(id)  ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (pemesanan_id)   REFERENCES pemesanan(id)   ON DELETE SET NULL,
    FOREIGN KEY (stok_opname_id) REFERENCES stok_opname(id) ON DELETE SET NULL,
    FOREIGN KEY (pengguna_id)    REFERENCES pengguna(id)    ON UPDATE CASCADE ON DELETE SET NULL
);

CREATE TABLE lokasi_cafe (
    id              SERIAL PRIMARY KEY,
    nama_lokasi     VARCHAR(120)   NOT NULL,
    koordinat       GEOGRAPHY(Point, 4326) NOT NULL,
    radius_meter    NUMERIC(8, 2)  NOT NULL DEFAULT 50.00 CHECK (radius_meter > 0),
    aktif           BOOLEAN        NOT NULL DEFAULT TRUE,
    diperbarui_oleh INT            NULL,
    diperbarui_pada TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (diperbarui_oleh) REFERENCES pengguna(id) ON DELETE SET NULL
);

-- ---------------------------------------------------------------------
-- Index untuk query yang sering dipakai
-- ---------------------------------------------------------------------
CREATE INDEX idx_menu_kategori          ON menu (kategori_id);
CREATE INDEX idx_pemesanan_status_waktu ON pemesanan (status_pemesanan, waktu_pemesanan); -- dashboard kasir
CREATE INDEX idx_pemesanan_meja         ON pemesanan (meja_id);
CREATE INDEX idx_detail_pemesanan       ON detail_pemesanan (pemesanan_id);
CREATE INDEX idx_detail_menu            ON detail_pemesanan (menu_id);
CREATE INDEX idx_pembayaran_status      ON pembayaran (status_pembayaran, waktu_pembayaran); -- rekap harian
CREATE INDEX idx_pembayaran_paid_waktu  ON pembayaran (waktu_pembayaran) INCLUDE (pemesanan_id, total_bayar, metode_pembayaran) WHERE status_pembayaran = 'paid';
CREATE INDEX idx_pembatasan_laju_kunci_waktu ON pembatasan_laju (kunci, waktu);
CREATE INDEX idx_resep_menu_bahan       ON resep_menu (bahan_baku_id);
CREATE INDEX idx_resep_addon_id         ON resep_addon (addon_id);
CREATE INDEX idx_mutasi_bahan_waktu     ON mutasi_stok_bahan (bahan_baku_id, waktu DESC);
CREATE INDEX idx_opname_tanggal_status  ON stok_opname (tanggal_opname DESC, status);
CREATE INDEX idx_lokasi_cafe_koordinat_gist ON lokasi_cafe USING GIST (koordinat);

-- ---------------------------------------------------------------------
-- Trigger: isi otomatis pemesanan.diperbarui_pada setiap ada UPDATE
-- ---------------------------------------------------------------------
CREATE FUNCTION set_diperbarui_pada() RETURNS TRIGGER AS $$
BEGIN
    NEW.diperbarui_pada := CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_pemesanan_diperbarui
    BEFORE UPDATE ON pemesanan
    FOR EACH ROW EXECUTE FUNCTION set_diperbarui_pada();

CREATE TRIGGER trg_bahan_baku_diperbarui
    BEFORE UPDATE ON bahan_baku
    FOR EACH ROW EXECUTE FUNCTION set_diperbarui_pada();

CREATE TRIGGER trg_lokasi_cafe_diperbarui
    BEFORE UPDATE ON lokasi_cafe
    FOR EACH ROW EXECUTE FUNCTION set_diperbarui_pada();

-- ---------------------------------------------------------------------
-- View rekap penjualan (hanya pembayaran yang sudah 'paid')
-- ---------------------------------------------------------------------
-- Rekap total per hari
CREATE VIEW v_rekap_harian AS
SELECT
    p.waktu_pembayaran::date AS tanggal,
    COUNT(*)                 AS jumlah_transaksi,
    SUM(p.total_bayar)       AS total_pendapatan
FROM pembayaran p
WHERE p.status_pembayaran = 'paid'
GROUP BY p.waktu_pembayaran::date;

-- Rekap per menu per hari (menu terlaris)
CREATE VIEW v_rekap_menu_harian AS
SELECT
    p.waktu_pembayaran::date AS tanggal,
    m.id                     AS menu_id,
    m.nama_menu,
    SUM(d.jumlah)            AS total_terjual,
    SUM(d.subtotal)          AS total_pendapatan
FROM pembayaran p
JOIN detail_pemesanan d ON d.pemesanan_id = p.pemesanan_id
JOIN menu m             ON m.id = d.menu_id
WHERE p.status_pembayaran = 'paid'
GROUP BY p.waktu_pembayaran::date, m.id, m.nama_menu;

-- =====================================================================
--  DATA AWAL (SEED)
-- =====================================================================

-- 1. Insert Data Kategori
INSERT INTO kategori (nama_kategori) VALUES
('Minuman'),
('Makanan'),
('Dessert');

-- 2. Insert Data Menu
--    gambar = nama file di public/assets/images/menu/ (NULL -> otomatis memakai logo)
INSERT INTO menu (kategori_id, nama_menu, harga, gambar, deskripsi, stok) VALUES
-- --- KATEGORI MINUMAN ---
(1, 'Americano', 20000, 'americano.png', 'Espresso dengan air dan es, memiliki rasa kopi yang ringan dan menyegarkan.', 50),
(1, 'Hazelnut Latte', 26000, 'hazelnut-latte.png', 'Latte creamy dengan tambahan sirup hazelnut yang harum dan manis.', 50),
(1, 'Matcha Latte', 24000, 'matcha-latte.png', 'Matcha lembut yang dipadukan dengan susu creamy dan sedikit rasa earthy.', 50),
(1, 'Thai Tea Original', 19000, 'thai-tea-original.png', 'Teh Thailand dengan susu yang creamy, manis, dan aroma teh yang khas.', 50),
(1, 'Strawberry Milk', 26000, 'strawberry-milk.png', 'Susu creamy dengan perpaduan rasa strawberry yang manis dan fruity.', 50),
(1, 'Mocha Latte', 26000, 'mocha-latte.png', 'Perpaduan espresso, cokelat, dan susu dengan rasa manis yang seimbang.', 50),
(1, 'Choco Latte', 24000, 'choco-latte.png', 'Cokelat creamy dan susu dengan rasa manis yang cocok untuk segala suasana.', 50),
(1, 'Caramel Frappe', 24000, 'caramel-frappe.png', 'Minuman blended dingin perpaduan kopi, susu, dan saus karamel yang manis.', 50),
(1, 'Caramel Macchiato', 20000, 'caramel-macchiato.png', 'Espresso dan susu dengan sentuhan manis serta aroma karamel.', 50),
(1, 'Caffè Latte', 26000, 'caffe-latte.png', 'Espresso dengan susu steamed yang creamy dan lembut.', 50),
(1, 'Cappuccino', 24000, 'cappuccino.png', 'Perpaduan espresso, susu steamed, dan foam lembut dengan rasa creamy.', 50),
(1, 'Peach Tea', 19000, 'peach-tea.png', 'Teh dingin dengan perpaduan rasa peach yang manis dan menyegarkan.', 50),
(1, 'Lychee Tea', 20000, 'lychee-tea.png', 'Teh segar dengan rasa leci yang manis dan aroma buah yang menyegarkan.', 50),

-- --- KATEGORI MAKANAN ---
(2, 'French Fries', 26000, 'french-fries.png', 'Kentang goreng renyah dengan rasa gurih, cocok sebagai teman minuman.', 50),
(2, 'Spaghetti Carbonara', 24000, 'spaghetti-carbonara.png', 'Spaghetti al dente dengan saus krim gurih dan taburan keju.', 50),
(2, 'Chicken Pasta', 19000, 'chicken-pasta.png', 'Pasta dengan potongan ayam panggang saus gurih kaya rasa.', 50),
(2, 'Chicken Croffle', 20000, 'chicken-croffle.png', 'Croffle renyah dengan potongan ayam gurih dan saus yang creamy.', 50),
(2, 'Beef Toast', 26000, 'beef-toast.png', 'Roti panggang dengan irisan daging sapi gurih dan saus khas.', 50),
(2, 'Chicken Sandwich', 19000, 'chicken-sandwich.png', 'Roti lembut berisi ayam gurih, sayuran segar, dan saus creamy.', 50),
(2, 'Croissant Butter', 24000, 'croissant-butter.png', 'Croissant renyah di luar dengan tekstur lembut dan buttery di dalam.', 50),

-- --- KATEGORI DESSERT ---
(3, 'Waffle Berry', 24000, 'waffle-berry.png', 'Waffle hangat dengan saus berry manis dan topping yang segar.', 50),
(3, 'Tiramisu', 19000, 'tiramisu.png', 'Dessert lembut dengan perpaduan mascarpone, kopi, dan cocoa.', 50),
(3, 'Brownies', 20000, 'brownies.png', 'Brownie cokelat dengan tekstur fudgy dan rasa cokelat yang pekat.', 50),
(3, 'Banana Pancake', 26000, 'banana-pancake.png', 'Pancake lembut dengan potongan pisang dan sirup manis.', 50),
(3, 'Cheesecake', 19000, 'cheesecake.png', 'Cheesecake lembut dengan rasa keju creamy dan tekstur yang ringan.', 50),
(3, 'Red Velvet Cake', 20000, 'red-velvet-cake.png', 'Cake red velvet lembut dengan cream cheese yang creamy dan sedikit tangy.', 50),
(3, 'Choco Waffle', 26000, 'choco-waffle.png', 'Waffle hangat dengan saus cokelat dan topping krim yang manis.', 50),
(3, 'Choco Cake', 24000, 'choco-cake.png', 'Cake cokelat lembut dengan rasa cokelat yang rich dan manis.', 50);

-- 3. Insert Data Meja & Pengguna
INSERT INTO meja (no_meja, kode_qr) VALUES
('1', 'MEJA01'), ('2', 'MEJA02'), ('3', 'MEJA03'), ('4', 'MEJA04'), ('5', 'MEJA05');

-- Password default kedua akun: "password" (WAJIB diganti sebelum production)
INSERT INTO pengguna (nama, username, password, role) VALUES
('Admin',   'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
('Kasir 1', 'kasir', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'kasir');

-- 4. Insert Data Bahan Baku Mentah, Resep 28 Menu, & Resep Add-on
INSERT INTO bahan_baku (nama_bahan, satuan, stok, stok_minimum) VALUES
('Biji Kopi Espresso',     'gram',   3000.00, 200.00),
('Susu UHT Full Cream',    'ml',    15000.00, 1500.00),
('Bubuk Matcha',           'gram',   1000.00, 100.00),
('Daun Teh Hitam',         'gram',   1000.00, 100.00),
('Sirup Hazelnut',         'ml',     1500.00, 150.00),
('Saus Karamel',           'ml',     1800.00, 150.00),
('Saus Cokelat',           'ml',     2000.00, 200.00),
('Sirup Strawberry',       'ml',     2000.00, 150.00),
('Sirup Peach',            'ml',     1800.00, 150.00),
('Sirup Lychee & Buah',    'ml',     2000.00, 150.00),
('Susu Kental Manis',      'ml',     2000.00, 200.00),
('Cup Gelas L + Lid',      'pcs',     500.00, 50.00),
('Topping Grass Jelly',    'gram',   2500.00, 150.00),
('Topping Boba',           'gram',   2500.00, 150.00),
('Kentang Beku',           'gram',   8000.00, 600.00),
('Pasta Kering',           'gram',   6000.00, 500.00),
('Daging Ayam Olahan',     'gram',   5000.00, 500.00),
('Daging Sapi Iris',       'gram',   4000.00, 300.00),
('Roti Tawar / Sandwich',  'pcs',     120.00, 15.00),
('Croissant Mentah',       'pcs',      80.00, 10.00),
('Adonan Waffle / Pancake','gram',   7000.00, 800.00),
('Saus Berry & Pisang',    'gram',   3500.00, 250.00),
('Loyang Tiramisu',        'loyang',   10.00, 2.00),
('Loyang Brownies',        'loyang',   10.00, 2.00),
('Loyang Cheesecake',      'loyang',   10.00, 2.00),
('Loyang Red Velvet Cake', 'loyang',   10.00, 2.00),
('Loyang Choco Cake',      'loyang',   10.00, 2.00);

INSERT INTO resep_menu (menu_id, bahan_baku_id, takaran)
SELECT m.id, b.id, v.takaran
FROM (VALUES
    ('Americano',          'Biji Kopi Espresso',      18.00),
    ('Americano',          'Cup Gelas L + Lid',        1.00),
    ('Hazelnut Latte',     'Biji Kopi Espresso',      18.00),
    ('Hazelnut Latte',     'Susu UHT Full Cream',    180.00),
    ('Hazelnut Latte',     'Sirup Hazelnut',          25.00),
    ('Hazelnut Latte',     'Cup Gelas L + Lid',        1.00),
    ('Matcha Latte',       'Bubuk Matcha',            12.00),
    ('Matcha Latte',       'Susu UHT Full Cream',    200.00),
    ('Matcha Latte',       'Cup Gelas L + Lid',        1.00),
    ('Thai Tea Original',  'Daun Teh Hitam',          10.00),
    ('Thai Tea Original',  'Susu Kental Manis',       35.00),
    ('Thai Tea Original',  'Susu UHT Full Cream',    120.00),
    ('Thai Tea Original',  'Cup Gelas L + Lid',        1.00),
    ('Strawberry Milk',    'Sirup Strawberry',        35.00),
    ('Strawberry Milk',    'Susu UHT Full Cream',    200.00),
    ('Strawberry Milk',    'Cup Gelas L + Lid',        1.00),
    ('Mocha Latte',        'Biji Kopi Espresso',      18.00),
    ('Mocha Latte',        'Saus Cokelat',            25.00),
    ('Mocha Latte',        'Susu UHT Full Cream',    170.00),
    ('Mocha Latte',        'Cup Gelas L + Lid',        1.00),
    ('Choco Latte',        'Saus Cokelat',            35.00),
    ('Choco Latte',        'Susu UHT Full Cream',    200.00),
    ('Choco Latte',        'Cup Gelas L + Lid',        1.00),
    ('Caramel Frappe',     'Biji Kopi Espresso',      18.00),
    ('Caramel Frappe',     'Saus Karamel',            30.00),
    ('Caramel Frappe',     'Susu UHT Full Cream',    160.00),
    ('Caramel Frappe',     'Cup Gelas L + Lid',        1.00),
    ('Caramel Macchiato',  'Biji Kopi Espresso',      18.00),
    ('Caramel Macchiato',  'Saus Karamel',            25.00),
    ('Caramel Macchiato',  'Susu UHT Full Cream',    180.00),
    ('Caramel Macchiato',  'Cup Gelas L + Lid',        1.00),
    ('Caffè Latte',        'Biji Kopi Espresso',      18.00),
    ('Caffè Latte',        'Susu UHT Full Cream',    200.00),
    ('Caffè Latte',        'Cup Gelas L + Lid',        1.00),
    ('Cappuccino',         'Biji Kopi Espresso',      18.00),
    ('Cappuccino',         'Susu UHT Full Cream',    170.00),
    ('Cappuccino',         'Cup Gelas L + Lid',        1.00),
    ('Peach Tea',          'Daun Teh Hitam',           8.00),
    ('Peach Tea',          'Sirup Peach',             30.00),
    ('Peach Tea',          'Cup Gelas L + Lid',        1.00),
    ('Lychee Tea',         'Daun Teh Hitam',           8.00),
    ('Lychee Tea',         'Sirup Lychee & Buah',     35.00),
    ('Lychee Tea',         'Cup Gelas L + Lid',        1.00),
    ('French Fries',       'Kentang Beku',           150.00),
    ('Spaghetti Carbonara','Pasta Kering',           110.00),
    ('Spaghetti Carbonara','Susu UHT Full Cream',    100.00),
    ('Chicken Pasta',      'Pasta Kering',           110.00),
    ('Chicken Pasta',      'Daging Ayam Olahan',      80.00),
    ('Chicken Croffle',    'Adonan Waffle / Pancake', 90.00),
    ('Chicken Croffle',    'Daging Ayam Olahan',      70.00),
    ('Beef Toast',         'Roti Tawar / Sandwich',    2.00),
    ('Beef Toast',         'Daging Sapi Iris',        70.00),
    ('Chicken Sandwich',   'Roti Tawar / Sandwich',    2.00),
    ('Chicken Sandwich',   'Daging Ayam Olahan',      80.00),
    ('Croissant Butter',   'Croissant Mentah',         1.00),
    ('Waffle Berry',       'Adonan Waffle / Pancake',120.00),
    ('Waffle Berry',       'Saus Berry & Pisang',     40.00),
    ('Banana Pancake',     'Adonan Waffle / Pancake',120.00),
    ('Banana Pancake',     'Saus Berry & Pisang',     60.00),
    ('Choco Waffle',       'Adonan Waffle / Pancake',120.00),
    ('Choco Waffle',       'Saus Cokelat',            35.00),
    ('Tiramisu',           'Loyang Tiramisu',          0.20),
    ('Brownies',           'Loyang Brownies',          0.20),
    ('Cheesecake',         'Loyang Cheesecake',        0.20),
    ('Red Velvet Cake',    'Loyang Red Velvet Cake',   0.20),
    ('Choco Cake',         'Loyang Choco Cake',        0.20)
) AS v(nama_menu, nama_bahan, takaran)
JOIN menu m ON m.nama_menu = v.nama_menu
JOIN bahan_baku b ON b.nama_bahan = v.nama_bahan;

INSERT INTO resep_addon (addon_id, bahan_baku_id, takaran)
SELECT v.addon_id, b.id, v.takaran
FROM (VALUES
    ('extra-shot',  'Biji Kopi Espresso',   9.00),
    ('grass-jelly', 'Topping Grass Jelly', 40.00),
    ('boba',        'Topping Boba',        45.00)
) AS v(addon_id, nama_bahan, takaran)
JOIN bahan_baku b ON b.nama_bahan = v.nama_bahan;

-- Lokasi Kafe (PostGIS): Gedung Teknik Sipil Polinema (ST_MakePoint(lng, lat))
INSERT INTO lokasi_cafe (nama_lokasi, koordinat, radius_meter, aktif) VALUES
('QuickBrew — Gedung Teknik Sipil Polinema', ST_SetSRID(ST_MakePoint(112.614585, -7.943972), 4326)::geography, 50.00, TRUE);

-- ---------------------------------------------------------------------
-- Seed grup kustomisasi
-- ---------------------------------------------------------------------

INSERT INTO grup_kustomisasi
    (kode, label, layout, urutan)
VALUES
    ('size',   'Ukuran',          'spread',   1),
    ('type',   'Tipe Minuman',    'spread',   2),
    ('sugar',  'Level Gula',      'level',    3),
    ('ice',    'Level Ice',       'level',    4),
    ('addons', 'Add-on / Topping','multiple', 5);

-- ---------------------------------------------------------------------
-- Seed opsi kustomisasi
-- ---------------------------------------------------------------------

INSERT INTO opsi_kustomisasi
    (id, grup_kode, nilai, label,
     harga_tambahan, aktif, urutan)
VALUES
    -- Ukuran
    ('size-s', 'size', 'S', 'S',
        0, TRUE, 1),

    ('size-m', 'size', 'M', 'M',
        3000, TRUE, 2),

    ('size-l', 'size', 'L', 'L',
        5000, TRUE, 3),

    -- Tipe minuman
    ('type-hot', 'type', 'Hot', 'Hot',
        0, TRUE, 1),

    ('type-ice', 'type', 'Ice', 'Ice',
        0, TRUE, 2),

    -- Level gula
    ('sugar-normal', 'sugar',
        'Normal Sugar', 'Normal Sugar',
        0, TRUE, 1),

    ('sugar-less', 'sugar',
        'Less Sugar', 'Less Sugar',
        0, TRUE, 2),

    ('sugar-extra', 'sugar',
        'Extra Sugar', 'Extra Sugar',
        0, TRUE, 3),

    -- Level es
    ('ice-normal', 'ice',
        'Normal Ice', 'Normal Ice',
        0, TRUE, 1),

    ('ice-less', 'ice',
        'Less Ice', 'Less Ice',
        0, TRUE, 2),

    ('ice-extra', 'ice',
        'Extra Ice', 'Extra Ice',
        0, TRUE, 3),

    -- Add-on
    ('extra-shot', 'addons',
        'extra-shot', 'Extra Shot',
        4000, TRUE, 1),

    ('grass-jelly', 'addons',
        'grass-jelly', 'Grass Jelly',
        3000, TRUE, 2),

    ('boba', 'addons',
        'boba', 'Boba',
        3000, TRUE, 3);

COMMIT;