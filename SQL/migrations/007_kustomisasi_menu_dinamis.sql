-- Migrasi 007: Kustomisasi Menu Dinamis
-- QuickBrew

BEGIN;

-- =====================================================
-- 1. Grup kustomisasi
-- =====================================================

CREATE TABLE IF NOT EXISTS grup_kustomisasi (
    kode VARCHAR(30) PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    layout VARCHAR(20) NOT NULL
        CHECK (layout IN ('spread', 'level', 'multiple')),
    urutan INTEGER NOT NULL DEFAULT 0
        CHECK (urutan >= 0)
);

-- =====================================================
-- 2. Opsi kustomisasi
-- =====================================================

CREATE TABLE IF NOT EXISTS opsi_kustomisasi (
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

CREATE INDEX IF NOT EXISTS idx_opsi_kustomisasi_grup
    ON opsi_kustomisasi (grup_kode, urutan);

-- =====================================================
-- 3. Seed grup kustomisasi
-- =====================================================

INSERT INTO grup_kustomisasi
    (kode, label, layout, urutan)
VALUES
    ('size',   'Ukuran',          'spread',   1),
    ('type',   'Tipe Minuman',     'spread',   2),
    ('sugar',  'Level Gula',       'level',    3),
    ('ice',    'Level Ice',        'level',    4),
    ('addons', 'Add-on / Topping', 'multiple', 5)
ON CONFLICT (kode) DO NOTHING;

-- =====================================================
-- 4. Seed opsi kustomisasi
-- =====================================================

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

    -- Add-on: pertahankan ID resep yang sudah ada
    ('extra-shot', 'addons',
        'extra-shot', 'Extra Shot',
        4000, TRUE, 1),

    ('grass-jelly', 'addons',
        'grass-jelly', 'Grass Jelly',
        3000, TRUE, 2),

    ('boba', 'addons',
        'boba', 'Boba',
        3000, TRUE, 3)

ON CONFLICT (id) DO NOTHING;

-- =====================================================
-- 5. Snapshot kustomisasi pesanan
-- =====================================================

ALTER TABLE detail_pemesanan
    ADD COLUMN IF NOT EXISTS kustomisasi_snapshot JSONB;

COMMIT;