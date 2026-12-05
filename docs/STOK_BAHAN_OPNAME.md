# Dokumentasi Backend & Kontrak Tim: Bahan Baku Mentah, Resep, & Stok Opname

Dokumen ini menjelaskan implementasi backend dan database untuk manajemen **stok bahan baku mentah**, **resep per serving (+ add-on)**, **pengurangan ganda stok barang jadi & mentah**, **penanganan race condition / stok habis saat bayar**, serta **stok opname pasca-*closed order* 21.30 WIB**.

---

## 1. Skema Database (`SQL/migrations/005_bahan_baku_resep_opname.sql`)

Enam tabel baru ditambahkan (sudah termasuk di `SQL/QuickBrew.sql`):

| Tabel | Fungsi Utama | Kolom Kunci |
|---|---|---|
| `bahan_baku` | Master bahan mentah | `id`, `nama_bahan` (unik), `satuan`, `stok` (`NUMERIC(12,2) >= 0`), `stok_minimum`, `aktif`, `diperbarui_pada` |
| `resep_menu` | Takaran dasar per 1 serving menu (standar ukuran `L`; cake dessert `0.20 loyang`) | `menu_id`, `bahan_baku_id`, `takaran` (`NUMERIC(10,2) > 0`), `UNIQUE (menu_id, bahan_baku_id)` |
| `resep_addon` | Takaran tambahan add-on minuman (`extra-shot`, `grass-jelly`, `boba`) | `addon_id`, `bahan_baku_id`, `takaran` (`NUMERIC(10,2) > 0`), `UNIQUE (addon_id, bahan_baku_id)` |
| `stok_opname` | Header sesi stok opname (pasca-*closed order* 21.30 WIB) | `tanggal_opname`, `pengguna_id`, `status` (`draft \| selesai \| batal`), `catatan`, `dibuat_pada`, `diselesaikan_pada` |
| `detail_stok_opname` | Snapshot stok sistem & input hitung fisik per bahan | `stok_opname_id`, `bahan_baku_id`, `stok_sistem`, `stok_fisik`, `selisih`, `keterangan` |
| `mutasi_stok_bahan` | Audit trail setiap perubahan stok bahan | `bahan_baku_id`, `jenis` (`masuk \| keluar_penjualan \| opname \| koreksi \| rusak`), `perubahan`, `stok_sebelum`, `stok_sesudah`, `pemesanan_id`, `stok_opname_id`, `pengguna_id`, `catatan`, `waktu` |

---

## 2. Aturan Bisnis yang Berlaku

1. **Stok Efektif Menu (`MenuModel`):**
   - `stock` = `LEAST(menu.stok, MIN(FLOOR(bahan_baku.stok / resep_menu.takaran)))` (`0` bila ada bahan aktif = `false` atau habis).
   - `finished_stock` = nilai asli `menu.stok` (disediakan untuk tampilan perbandingan di halaman kasir).
   - Bila salah satu bahan di `resep_menu` habis (`stok < takaran`), maka `status` otomatis menjadi `'soldout'` (tampilan kartu pelanggan abu-abu / tidak bisa dipesan).
2. **Takaran Kustomisasi Minuman:**
   - Takaran bahan dasar di `resep_menu` sama untuk semua ukuran (`S`, `M`, `L` — mengacu ukuran `L`).
   - Pemilihan add-on (`extra-shot` = `9.00 g` Kopi, `grass-jelly` = `40.00 g`, `boba` = `45.00 g`) ikut dihitung di `PemesananModel::price()` dan dipotong saat pelunasan.
3. **Anti-Race-Condition & Stok Habis Saat Pembayaran:**
   - **Checkout (`PemesananModel::price()`):** menjumlahkan kebutuhan tiap bahan baku lintas seluruh item keranjang (dasar + add-on) dan menolak checkout bila tidak cukup.
   - **Tunai (`PemesananModel::bayarTunai()`):** memeriksa ulang `cekKetersediaanStokPesanan($id)` sebelum memanggil `tandaiLunas()`. Bila habis, mengembalikan `['ok' => false, 'kode' => 'stok_habis', 'pesan' => '...']`.
   - **QRIS sebelum lunas (`PelangganController::pembayaran()` & `statusJson()`):** setelah `sinkron()` selesai dan pesanan masih `menunggu_pembayaran`, jika `cekKetersediaanStokPesanan($id)` bernilai `false`, sistem membatalkan pesanan ke Midtrans (`/cancel`), menyetel `batal`/`cancel`, dan mengembalikan `stok_habis => true` + pesan `pesan` pada JSON atau redirect `?alasan=stok_habis`.
   - **QRIS terlanjur transfer di detik bersamaan (`PembayaranService::tandaiLunas()`):** pengurangan `menu.stok` dan `bahan_baku.stok` berjalan dalam 1 transaksi `FOR UPDATE` berurutan (`ORDER BY menu_id`, `ORDER BY bahan_baku_id`) untuk mencegah *lost update* dan *deadlock*. Bila bahan tetap kurang di detik tersebut, stok bahan di-*clamp* ke `0.00`, kekurangan dicatat di `mutasi_stok_bahan` & `error_log`, dan pelunasan tetap berhasil.
4. **Stok Opname Pasca-*Closed Order* (`21:30` WIB):**
   - `StokOpnameModel::selesaikan()` menyetel `bahan_baku.stok = stok_fisik` (setelah toko *closed order*) dan mencatat mutasi jenis `'opname'` hanya untuk bahan yang memiliki selisih (`stok_fisik != stok_sebelum`).

5. **Batas Restok Harian (`BahanBakuModel`):**
   - Batas restok berlaku per bahan baku berdasarkan satuan:

     | Satuan | Batas Restok Harian |
     |---|---:|
     | `gram` | 5000 |
     | `ml` | 5000 |
     | `pcs` | 200 |
     | `loyang` | 10 |

   - Kuota dihitung berdasarkan akumulasi mutasi jenis `masuk` dengan perubahan positif pada hari berjalan (WIB).
   - Stok awal bahan baku baru termasuk dalam kuota restok harian.
   - Kuota kembali penuh pada pergantian tanggal dan tidak diakumulasikan ke hari berikutnya.
   - Batas restok harian bukan batas maksimum penyimpanan stok.
   - Pengurangan stok akibat penjualan tidak mengembalikan kuota restok.
   - Mutasi opname dan koreksi tidak dihitung sebagai restok.
   - Satuan bahan baku yang sudah terdaftar tidak dapat diubah.
   - Validasi kuota dilakukan setelah penguncian baris bahan baku menggunakan `SELECT FOR UPDATE`.
   - Restok yang melebihi sisa kuota ditolak tanpa mengubah stok maupun riwayat mutasi.
   - Tidak diperlukan tabel atau migration tambahan karena perhitungan menggunakan tabel `mutasi_stok_bahan`.

---

## 3. Ringkasan Kontrak Method Backend


### `BahanBakuModel` (`app/Models/BahanBakuModel.php`)

- `BATAS_RESTOK_HARIAN` → konstanta batas restok berdasarkan satuan.
- `batasRestokHarian(string $satuan): float`
- `totalRestokHariIni(int $bahanId): float`
- `all(bool $hanyaAktif = false): array`
- `find(int $id): ?array`
- `findByIds(array $ids): array`
- `create(array $data, ?int $penggunaId = null): int`
- `update(int $id, array $data): bool`
- `restok(int $bahanId, float $jumlahTambah, ?int $penggunaId = null, ?string $catatan = null): array`
- `koreksi(int $bahanId, float $perubahan, string $jenis = 'koreksi', ?int $penggunaId = null, ?string $catatan = null): array`
- `ringkasan(): array` → `['total', 'tersedia', 'menipis', 'habis']`
- `mutasiTerbaru(?int $bahanId = null, int $limit = 50): array`

Method `all()` dan `find()` menyediakan informasi tambahan:

| Field | Keterangan |
|---|---|
| `batas_restok_harian` | Batas restok berdasarkan satuan |
| `restok_hari_ini` | Akumulasi restok pada hari berjalan |
| `sisa_restok_harian` | Sisa kuota restok hari ini |

Method `findByIds()` tetap mempertahankan struktur data sebelumnya
untuk kebutuhan internal resep, checkout, dan pembayaran.

Method `koreksi()` tersedia pada model, tetapi belum diekspos
melalui endpoint API bahan baku.

### `ResepMenuModel` (`app/Models/ResepMenuModel.php`)
- `untukMenu(int $menuId): array` / `semuaResepMenu(): array`
- `simpanResepMenu(int $menuId, array $items): void`
- `semuaAddon(): array` / `simpanResepAddon(string $addonId, array $items): void`
- `ketersediaanAddon(): array` → `[addon_id => bool]`
- `hitungKebutuhanPesanan(array $lines): array`
- `cekKetersediaanUntukLines(array $lines): array`

### `StokOpnameModel` (`app/Models/StokOpnameModel.php`)
- `daftar(int $limit = 30): array`
- `detail(int $opnameId): ?array`
- `buatDraft(int $penggunaId, ?string $catatan = null, ?string $tanggal = null): int`
- `simpanHitungFisik(int $opnameId, array $entries): array`
- `batalkan(int $opnameId): bool`
- `selesaikan(int $opnameId, int $penggunaId): array`

---

## 4. Panduan untuk Rekan API & Front-End

- **Guard Akses (`kasir` dan `admin`):** gunakan `wajib_role_api(['kasir', 'admin'])` pada seluruh endpoint API stok/resep/opname, dan `wajib_staf(['kasir', 'admin'])` pada route web.

- **Endpoint API (`public/api/kasir/`):**

  1. **Bahan Baku & Restok — Sudah Diimplementasikan**

     | Method | Endpoint | Fungsi |
     |---|---|---|
     | GET | `/api/kasir/bahan.php?action=dashboard` | Dashboard bahan baku |
     | GET | `/api/kasir/bahan.php?action=list` | Daftar bahan baku |
     | GET | `/api/kasir/bahan.php?action=show&id=...` | Detail bahan baku |
     | GET | `/api/kasir/bahan.php?action=ringkasan` | Ringkasan stok |
     | GET | `/api/kasir/bahan.php?action=mutasi` | Riwayat mutasi |
     | POST | `/api/kasir/bahan.php?action=create` | Tambah bahan baku |
     | PATCH | `/api/kasir/bahan.php?action=update&id=...` | Update metadata |
     | POST | `/api/kasir/bahan.php?action=restok&id=...` | Restok bahan baku |

     - Dapat diakses oleh role `kasir` dan `admin`.
     - Request POST dan PATCH wajib menggunakan `Content-Type: application/json`.
     - Request POST dan PATCH wajib menyertakan header `X-CSRF-Token`.
     - Token diperoleh dari `data.csrf_token` pada respons dashboard.
     - Frontend dapat menggunakan informasi kuota restok untuk menampilkan batas input.
     - Validasi backend tetap menjadi sumber keputusan akhir.
     - Endpoint koreksi stok belum diimplementasikan.

     Dokumentasi lengkap tersedia pada [api_documentation.md](api_documentation.md#9-endpoint-bahan-baku-dan-restok-kasir--admin).

  2. **Resep Menu & Add-on — Rencana Implementasi**
     - `GET|PUT /api/kasir/resep.php?menu_id=...`
     - Baca dan simpan `resep_menu` serta `resep_addon`.

  3. **Stok Opname — Rencana Implementasi**
     - `GET|POST /api/kasir/opname.php`
     - Daftar sesi opname, buat draft (`buatDraft`), simpan hitung fisik (`simpanHitungFisik`), batalkan, dan finalisasi (`selesaikan`).

- **Front-End Pelanggan (`pembayaran.js` / `status.php`):**
  - Jika respons `?page=status-json` memuat `data.stok_habis === true` (atau URL status membawa `?alasan=stok_habis`), sembunyikan QRIS dan tampilkan `data.pesan` (*"Maaf, stok menu atau bahan yang Anda pesan baru saja habis. Silakan pesan menu lain."*) beserta tombol kembali ke `?page=menu`.
- **Front-End Kasir (`app/Views/kasir/stok.php`):**
  - Pada tab barang jadi, `stock` sudah merefleksikan `stok_efektif` dan `finished_stock` menyimpan `menu.stok` mentah dari tabel `menu`.
