-- =====================================================================
--  Migrasi 005: Bahan Baku Mentah, Resep per Serving (+ Add-on),
--               Stok Opname Pasca-Closed Order, & Mutasi Stok
--  (Aman dijalankan berulang kali / idempoten)
-- =====================================================================

BEGIN;

-- 1. Master Bahan Baku Mentah
CREATE TABLE IF NOT EXISTS bahan_baku (
    id              SERIAL PRIMARY KEY,
    nama_bahan      VARCHAR(120)   NOT NULL UNIQUE,
    satuan          VARCHAR(20)    NOT NULL,
    stok            NUMERIC(12, 2) NOT NULL DEFAULT 0 CHECK (stok >= 0),
    stok_minimum    NUMERIC(12, 2) NOT NULL DEFAULT 0 CHECK (stok_minimum >= 0),
    aktif           BOOLEAN        NOT NULL DEFAULT TRUE,
    diperbarui_pada TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP
);

DROP TRIGGER IF EXISTS trg_bahan_baku_diperbarui ON bahan_baku;
CREATE TRIGGER trg_bahan_baku_diperbarui
    BEFORE UPDATE ON bahan_baku
    FOR EACH ROW EXECUTE FUNCTION set_diperbarui_pada();

-- 2. Resep Dasar per 1 Serving Menu (standar ukuran L untuk minuman; cake 0.20 loyang)
CREATE TABLE IF NOT EXISTS resep_menu (
    id            SERIAL PRIMARY KEY,
    menu_id       INT            NOT NULL,
    bahan_baku_id INT            NOT NULL,
    takaran       NUMERIC(10, 2) NOT NULL CHECK (takaran > 0),
    UNIQUE (menu_id, bahan_baku_id),
    FOREIGN KEY (menu_id)       REFERENCES menu(id)       ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (bahan_baku_id) REFERENCES bahan_baku(id) ON UPDATE CASCADE ON DELETE RESTRICT
);

-- 3. Resep Tambahan Add-on Minuman
CREATE TABLE IF NOT EXISTS resep_addon (
    id            SERIAL PRIMARY KEY,
    addon_id      VARCHAR(50)    NOT NULL,
    bahan_baku_id INT            NOT NULL,
    takaran       NUMERIC(10, 2) NOT NULL CHECK (takaran > 0),
    UNIQUE (addon_id, bahan_baku_id),
    FOREIGN KEY (bahan_baku_id) REFERENCES bahan_baku(id) ON UPDATE CASCADE ON DELETE RESTRICT
);

-- 4. Header Sesi Stok Opname (setelah closed order pukul 21.30 WIB)
CREATE TABLE IF NOT EXISTS stok_opname (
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

-- 5. Detail Perhitungan Fisik vs Sistem pada Stok Opname
CREATE TABLE IF NOT EXISTS detail_stok_opname (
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

-- 6. Audit Trail Mutasi Stok Bahan Baku
CREATE TABLE IF NOT EXISTS mutasi_stok_bahan (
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

CREATE INDEX IF NOT EXISTS idx_resep_menu_bahan      ON resep_menu (bahan_baku_id);
CREATE INDEX IF NOT EXISTS idx_resep_addon_id        ON resep_addon (addon_id);
CREATE INDEX IF NOT EXISTS idx_mutasi_bahan_waktu    ON mutasi_stok_bahan (bahan_baku_id, waktu DESC);
CREATE INDEX IF NOT EXISTS idx_opname_tanggal_status ON stok_opname (tanggal_opname DESC, status);

-- =====================================================================
--  Seed Awal 27 Bahan Baku Mentah (Idempoten)
-- =====================================================================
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
    ('Loyang Choco Cake',      'loyang',   10.00, 2.00)
ON CONFLICT (nama_bahan) DO NOTHING;

-- =====================================================================
--  Seed Resep 28 Menu (Standar Ukuran L; Cake = 0.20 Loyang/Serving)
-- =====================================================================
INSERT INTO resep_menu (menu_id, bahan_baku_id, takaran)
SELECT m.id, b.id, v.takaran
FROM (VALUES
    -- Minuman (13)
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
    -- Makanan (7)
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
    -- Dessert (8; cake = 1 loyang / 5 serving = 0.20)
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
JOIN bahan_baku b ON b.nama_bahan = v.nama_bahan
ON CONFLICT (menu_id, bahan_baku_id) DO NOTHING;

-- =====================================================================
--  Seed Resep Add-on Minuman
-- =====================================================================
INSERT INTO resep_addon (addon_id, bahan_baku_id, takaran)
SELECT v.addon_id, b.id, v.takaran
FROM (VALUES
    ('extra-shot',  'Biji Kopi Espresso',   9.00),
    ('grass-jelly', 'Topping Grass Jelly', 40.00),
    ('boba',        'Topping Boba',        45.00)
) AS v(addon_id, nama_bahan, takaran)
JOIN bahan_baku b ON b.nama_bahan = v.nama_bahan
ON CONFLICT (addon_id, bahan_baku_id) DO NOTHING;

COMMIT;
