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
   - Takaran awal add-on berdasarkan data seed adalah `extra-shot` = `9.00 g` Kopi, `grass-jelly` = `40.00 g`, dan `boba` = `45.00 g`.
   - Komposisi dan takaran resep dapat diperbarui melalui API resep menu dan add-on.
   - Perhitungan kebutuhan bahan menggunakan komposisi resep yang tersimpan pada database.
   - Pemilihan add-on ikut dihitung di `PemesananModel::price()` dan dipotong saat pelunasan.
3. **Anti-Race-Condition & Stok Habis Saat Pembayaran:**
   - **Checkout (`PemesananModel::price()`):** menjumlahkan kebutuhan tiap bahan baku lintas seluruh item keranjang (dasar + add-on) dan menolak checkout bila tidak cukup.
   - **Tunai (`PemesananModel::bayarTunai()`):** memeriksa ulang `cekKetersediaanStokPesanan($id)` sebelum memanggil `tandaiLunas()`. Bila habis, mengembalikan `['ok' => false, 'kode' => 'stok_habis', 'pesan' => '...']`.
   - **QRIS sebelum lunas (`PelangganController::pembayaran()` & `statusJson()`):** setelah `sinkron()` selesai dan pesanan masih `menunggu_pembayaran`, jika `cekKetersediaanStokPesanan($id)` bernilai `false`, sistem membatalkan pesanan ke Midtrans (`/cancel`), menyetel `batal`/`cancel`, dan mengembalikan `stok_habis => true` + pesan `pesan` pada JSON atau redirect `?alasan=stok_habis`.
   - **QRIS terlanjur transfer di detik bersamaan (`PembayaranService::tandaiLunas()`):** pengurangan `menu.stok` dan `bahan_baku.stok` berjalan dalam 1 transaksi `FOR UPDATE` berurutan (`ORDER BY menu_id`, `ORDER BY bahan_baku_id`) untuk mencegah *lost update* dan *deadlock*. Bila bahan tetap kurang di detik tersebut, stok bahan di-*clamp* ke `0.00`, kekurangan dicatat di `mutasi_stok_bahan` & `error_log`, dan pelunasan tetap berhasil.
4. **Stok Opname Pasca-*Closed Order* (`21:30` WIB):**
   - Jam 21.30 WIB merupakan ketentuan operasional, bukan pembatasan waktu pada API.
   - Hanya satu sesi draft yang dapat aktif dalam satu waktu.
   - Draft mengambil snapshot stok seluruh bahan baku aktif.
   - Hasil hitung fisik dapat disimpan secara parsial tanpa mengubah stok aktual.
   - Stok fisik bernilai null jika belum dihitung, sedangkan angka 0 merupakan hasil hitung yang valid.
   - Finalisasi hanya dapat dilakukan jika seluruh bahan sudah dihitung.
   - Finalisasi ditolak jika stok aktual berbeda dari snapshot draft.
   - `StokOpnameModel::selesaikan()` menyetel `bahan_baku.stok = stok_fisik` dan mencatat mutasi jenis `opname` hanya untuk bahan yang memiliki selisih.
   - Mutasi opname tidak memengaruhi kuota restok harian.
   - Pembatalan tidak mengubah stok aktual maupun menghasilkan mutasi.
   - Sesi selesai atau batal tidak dapat diubah kembali.
   - Tidak diperlukan tabel atau migration tambahan.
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
6. **Pengelolaan Resep Menu & Add-on (`ResepMenuModel`):**
   - Resep menu dan add-on menggunakan satuan yang terdaftar pada master bahan baku.
   - Takaran merupakan kebutuhan bahan baku per satu porsi.
   - Takaran wajib bernilai positif dengan maksimal dua angka desimal.
   - Batas teknis takaran adalah `99999999.99`, sesuai tipe data `NUMERIC(10,2)`.
   - Batas teknis tersebut bukan batas operasional penggunaan bahan per porsi.
   - Bahan baku tidak boleh duplikat dalam satu komposisi resep.
   - Seluruh ID bahan baku pada resep harus terdaftar dalam tabel `bahan_baku`.
   - Penyimpanan resep menggunakan mekanisme penggantian seluruh komposisi (`DELETE` dan `INSERT`) dalam satu transaksi.
   - Komponen lama yang tidak disertakan dalam request akan dihapus.
   - ID baris komponen resep dapat berubah setelah penyimpanan.
   - API menolak komposisi resep kosong untuk mencegah penghapusan seluruh resep secara tidak sengaja.
   - Model tetap mendukung komposisi kosong untuk kebutuhan internal dan kompatibilitas implementasi sebelumnya.
   - Menu tanpa resep tetap dapat ditampilkan pada API.
   - Add-on tanpa resep mengikuti perilaku model sebelumnya, yaitu dianggap tersedia.
   - Bahan baku tidak aktif dapat tercatat dalam resep, tetapi menyebabkan kebutuhan bahan tersebut tidak dapat dipenuhi.
   - Perubahan resep tidak langsung mengurangi stok barang jadi maupun stok bahan baku.
   - Perubahan resep tidak menghasilkan catatan mutasi stok bahan baku.
   - Penyimpanan resep menu menggunakan penguncian baris menu (`SELECT FOR UPDATE`).
   - Penyimpanan resep add-on menggunakan transaction-level advisory lock PostgreSQL berdasarkan ID add-on.
   - Penguncian tersebut digunakan untuk menyerialisasi penyimpanan resep pada menu atau add-on yang sama.
   - Jika validasi gagal, komposisi resep sebelumnya tetap dipertahankan.
   - Tidak diperlukan tabel atau migration tambahan.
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

- `untukMenu(int $menuId): array`
- `semuaResepMenu(): array`
- `simpanResepMenu(int $menuId, array $items): void`
- `semuaAddon(): array`
- `simpanResepAddon(string $addonId, array $items): void`
- `ketersediaanAddon(): array` → `[addon_id => bool]`
- `ekstrakAddonIds(?string $catatan): array`
- `hitungKebutuhanPesanan(array $lines): array`
- `cekKetersediaanUntukLines(array $lines): array`

#### Kontrak Penyimpanan Resep

Method `simpanResepMenu()` dan `simpanResepAddon()` menerima
daftar komponen bahan baku dengan struktur berikut:

```php
$items = [
    [
        'bahan_baku_id' => 1,
        'takaran' => 18.00,
    ],
    [
        'bahan_baku_id' => 2,
        'takaran' => 150.50,
    ],
];
```

Ketentuan:

- ID bahan baku harus berupa integer positif yang valid.
- Takaran harus bernilai positif.
- Takaran maksimal memiliki dua angka desimal.
- Batas teknis takaran adalah `99999999.99`.
- Nilai takaran non-finite seperti `INF` dan `NAN` ditolak.
- Bahan baku duplikat dalam satu resep ditolak.
- Bahan baku yang tidak terdaftar ditolak.
- ID add-on harus terdaftar pada `customization_options()`.
- Penyimpanan mengganti seluruh komposisi sebelumnya.
- Model tetap mendukung komposisi kosong, sedangkan API
  mewajibkan minimal satu komponen bahan baku.

Validasi internal dilakukan melalui method private
`normalisasiDaftarTakaran()`.

API menerapkan validasi tipe JSON yang lebih ketat:

- `bahan_baku_id` wajib berupa integer.
- `takaran` wajib berupa angka, bukan string atau boolean.

#### Mekanisme Transaksi dan Penguncian

Penyimpanan resep menu menggunakan penguncian baris menu
melalui `SELECT FOR UPDATE`.

Penyimpanan resep add-on menggunakan transaction-level
advisory lock PostgreSQL:

```sql
SELECT pg_advisory_xact_lock(
    71001,
    hashtext(CAST(? AS text))
);
```

Parameter query merupakan ID add-on yang akan diperbarui.

Penguncian digunakan untuk menyerialisasi perubahan resep
pada add-on yang sama dan dilepas ketika transaksi berakhir.

Apabila model dipanggil di dalam transaksi yang sudah aktif,
model menggunakan transaksi tersebut. Pemanggil bertanggung
jawab terhadap commit atau rollback transaksi luar.

Mekanisme penyimpanan menggunakan prinsip last writer wins
untuk perubahan resep yang dilakukan secara berurutan.

#### Integrasi Kebutuhan Bahan Baku

Method `hitungKebutuhanPesanan()` menggabungkan kebutuhan
bahan dari resep dasar menu dan resep add-on berdasarkan
jumlah item pesanan.

Contoh perhitungan:

| Komponen | Takaran | Jumlah Pesanan | Total |
|---|---:|---:|---:|
| Resep dasar | 20 gram | 2 | 40 gram |
| Extra Shot | 10.50 gram | 2 | 21 gram |
| Total kebutuhan | | | 61 gram |

Apabila bahan yang sama digunakan pada resep dasar dan
add-on, kebutuhan bahan tersebut dijumlahkan.

Method `cekKetersediaanUntukLines()` memeriksa kebutuhan
tersebut terhadap stok bahan baku yang tersedia.

Method `ketersediaanAddon()` menghasilkan status
ketersediaan setiap add-on berdasarkan stok dan status
aktif seluruh komponen resepnya.

Perubahan komposisi resep tidak langsung mengubah stok
maupun menghasilkan mutasi stok bahan baku.

#### Pengujian

Automated test terkait:

- `tests/resep_menu_api_test.php`
- `tests/bahan_baku_opname_test.php`

Pengujian mencakup penyimpanan resep, penggantian komposisi,
validasi takaran, integritas stok, ketersediaan add-on,
dan agregasi kebutuhan bahan baku.

Pengujian konkurensi dengan dua koneksi database terpisah
belum tercakup.


### `StokOpnameModel` (`app/Models/StokOpnameModel.php`)

- `JAM_CLOSED_ORDER` → konstanta jam tutup pesanan (`21:30`).
- `daftar(int $limit = 30): array`
- `detail(int $opnameId): ?array`
- `draftAktif(): ?array`
- `buatDraft(int $penggunaId, ?string $catatan = null, ?string $tanggal = null): int`
- `simpanHitungFisik(int $opnameId, array $entries, ?string $catatan = null, bool $ubahCatatan = false): array`
- `batalkan(int $opnameId): bool`
- `selesaikan(int $opnameId, int $penggunaId): array`

#### Mekanisme Transaksi dan Penguncian

- Pembuatan draft menggunakan transaction-level advisory lock PostgreSQL dengan key `71002` untuk mencegah pembuatan draft ganda melalui model.
- Penyimpanan hasil hitung dan finalisasi menggunakan penguncian baris sesi (`SELECT FOR UPDATE`).
- Finalisasi mengunci baris bahan baku berdasarkan urutan ID.
- Stok aktual dibandingkan dengan snapshot sebelum penyesuaian.
- Jika terjadi konflik, transaksi finalisasi dibatalkan.
- Jika model dipanggil dalam transaksi yang sudah aktif, pemanggil bertanggung jawab terhadap commit atau rollback transaksi tersebut.

Pemeriksaan konflik membandingkan nilai stok aktual dengan
snapshot. Perubahan stok yang kembali ke nilai awal tidak
terdeteksi sebagai konflik.

#### Kontrak Exception

| Exception | Kondisi |
|---|---|
| `InvalidArgumentException` | Input tidak valid atau penghitungan belum lengkap |
| `DomainException` | Konflik draft, status sesi, atau perubahan stok |
| `RuntimeException` | Sesi tidak ditemukan atau kegagalan operasional lainnya |

#### Pengujian

Automated test terkait:

- `tests/stok_opname_api_test.php`
- `tests/bahan_baku_opname_test.php`

Pengujian mencakup siklus draft, validasi, finalisasi,
pembatalan, mutasi, konflik stok, dan keamanan API.

Pengujian konkurensi dua koneksi database belum tercakup.
Pengujian rollback konflik menggunakan SAVEPOINT pada
transaksi testing, bukan transaksi mandiri model.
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

    2. **Resep Menu & Add-on — Sudah Diimplementasikan**

     | Method | Endpoint | Fungsi |
     |---|---|---|
     | GET | `/api/kasir/resep.php?action=dashboard` | Dashboard resep |
     | GET | `/api/kasir/resep.php?action=list_menu` | Daftar resep menu |
     | GET | `/api/kasir/resep.php?action=show_menu&menu_id=...` | Detail resep menu |
     | GET | `/api/kasir/resep.php?action=list_addon` | Daftar resep add-on |
     | GET | `/api/kasir/resep.php?action=show_addon&addon_id=...` | Detail resep add-on |
     | PUT | `/api/kasir/resep.php?action=update_menu&menu_id=...` | Perbarui resep menu |
     | PUT | `/api/kasir/resep.php?action=update_addon&addon_id=...` | Perbarui resep add-on |

     - Dapat diakses oleh role `kasir` dan `admin`.
     - Action default untuk GET adalah `dashboard`.
     - Request PUT wajib menentukan action secara eksplisit.
     - Request PUT wajib menggunakan `Content-Type: application/json`.
     - Request PUT wajib menyertakan header `X-CSRF-Token`.
     - Token diperoleh dari `data.csrf_token` pada respons dashboard.
     - Dashboard menyediakan resep menu, resep add-on, dan master bahan baku.
     - Daftar resep menu mencakup menu yang belum memiliki komposisi resep.
     - Frontend wajib mengirim seluruh komposisi resep pada request PUT.
     - Komposisi resep kosong dan bahan baku duplikat ditolak.
     - Takaran wajib positif dengan maksimal dua angka desimal.
     - Perubahan resep tidak langsung mengurangi stok bahan baku.
     - Frontend perlu memperbarui informasi resep dan ketersediaan setelah penyimpanan.
     - Validasi backend tetap menjadi sumber keputusan akhir.

     Dokumentasi lengkap tersedia pada [api_documentation.md](api_documentation.md#10-endpoint-resep-menu-dan-add-on-kasir--admin).

  3. **Stok Opname — Sudah Diimplementasikan**

     - Endpoint: `/api/kasir/opname.php`.
     - GET: `dashboard`, `list`, `show`.
     - POST: `create`, `save`, `cancel`, `complete`.
     - Dapat diakses oleh role `kasir` dan `admin`.
     - Request POST wajib menggunakan JSON dan header `X-CSRF-Token`.
     - Frontend dapat melanjutkan sesi melalui `draft_aktif` pada dashboard.
     - Hasil hitung harus disimpan sebelum finalisasi.
     - Frontend harus membedakan stok fisik null dengan angka 0.
     - Jika terjadi konflik stok, pengguna perlu membatalkan draft dan melakukan penghitungan ulang.
     - Setelah finalisasi, frontend perlu memperbarui informasi stok bahan baku, mutasi, dan stok efektif menu.

     Dokumentasi lengkap tersedia pada [api_documentation.md](api_documentation.md#11-api-stok-opname).

- **Front-End Pelanggan (`pembayaran.js` / `status.php`):**
  - Jika respons `?page=status-json` memuat `data.stok_habis === true` (atau URL status membawa `?alasan=stok_habis`), sembunyikan QRIS dan tampilkan `data.pesan` (*"Maaf, stok menu atau bahan yang Anda pesan baru saja habis. Silakan pesan menu lain."*) beserta tombol kembali ke `?page=menu`.
- **Front-End Kasir (`app/Views/kasir/stok.php`):**
  - Pada tab barang jadi, `stock` sudah merefleksikan `stok_efektif` dan `finished_stock` menyimpan `menu.stok` mentah dari tabel `menu`.
