-- =====================================================================
--  Migrasi 008: PostGIS Geofencing Lokasi Kafe (Radius 50 Meter)
--  (Aman dijalankan berulang kali / idempoten)
-- =====================================================================

BEGIN;

CREATE EXTENSION IF NOT EXISTS postgis;

CREATE OR REPLACE FUNCTION set_diperbarui_pada() RETURNS TRIGGER AS $$
BEGIN
    NEW.diperbarui_pada := CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TABLE IF NOT EXISTS lokasi_cafe (
    id              SERIAL PRIMARY KEY,
    nama_lokasi     VARCHAR(120)   NOT NULL,
    koordinat       GEOGRAPHY(Point, 4326) NOT NULL,
    radius_meter    NUMERIC(8, 2)  NOT NULL DEFAULT 50.00 CHECK (radius_meter > 0),
    aktif           BOOLEAN        NOT NULL DEFAULT TRUE,
    diperbarui_oleh INT            NULL REFERENCES pengguna(id) ON DELETE SET NULL,
    diperbarui_pada TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_lokasi_cafe_koordinat_gist
    ON lokasi_cafe USING GIST (koordinat);

DROP TRIGGER IF EXISTS trg_lokasi_cafe_diperbarui ON lokasi_cafe;
CREATE TRIGGER trg_lokasi_cafe_diperbarui
    BEFORE UPDATE ON lokasi_cafe
    FOR EACH ROW EXECUTE FUNCTION set_diperbarui_pada();

-- Seed awal lokasi demo: Gedung Perkuliahan Jurusan Teknik Sipil Polinema
-- Urutan ST_MakePoint wajib (longitude, latitude) -> (112.614585, -7.943972)
INSERT INTO lokasi_cafe (nama_lokasi, koordinat, radius_meter, aktif)
SELECT
    'QuickBrew — Gedung Teknik Sipil Polinema',
    ST_SetSRID(ST_MakePoint(112.614585, -7.943972), 4326)::geography,
    50.00,
    TRUE
WHERE NOT EXISTS (SELECT 1 FROM lokasi_cafe);

COMMIT;
