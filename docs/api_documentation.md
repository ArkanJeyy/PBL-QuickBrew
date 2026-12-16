# Dokumentasi API QuickBrew (Bahasa Indonesia)

**Base URL**: `http://localhost:8000/public/api`

Dokumentasi ini menjelaskan semua endpoint API yang tersedia. 

---

## 1. Endpoint Menu

### URL
`GET /pelanggan/menu.php`

### Deskripsi
Mengembalikan data menu *aktif* dalam format JSON. Mendukung filter berdasarkan **ID** atau **kategori**.
Jika geofencing aktif, pelanggan harus memiliki sesi verifikasi lokasi yang valid sebelum mengakses API menu. Jika belum terverifikasi, API mengembalikan HTTP 403 dengan `data.kode` bernilai `lokasi_belum_terverifikasi`. Lihat bagian 13.

### Parameter Query
| Parameter | Tipe | Wajib | Keterangan |
|-----------|------|-------|------------|
| `id` | integer | opsional (mutual exclusive dengan `category`) | ID unik menu yang ingin diambil. |
| `category` | string | opsional (mutual exclusive dengan `id`) | Slug kategori (lower‑case, tanpa spasi). Contoh: `minuman`, `makanan`, `dessert`. |

> Jika tidak ada parameter, akan mengembalikan seluruh menu.

### Contoh Request
```bash
# Semua menu
curl -X GET "http://localhost:8000/public/api/pelanggan/menu.php"

# Menu dengan ID = 12
curl -X GET "http://localhost:8000/public/api/pelanggan/menu.php?id=12"

# Menu kategori "minuman"
curl -X GET "http://localhost:8000/public/api/pelanggan/menu.php?category=minuman"
```

### Respons Berhasil (200 OK)
```json
{
  "success": true,
  "message": "Data menu berhasil diambil.",
  "data": [
    {
      "id": 1,
      "name": "Americano",
      "price": 20000,
      "description": "Espresso dengan air dan es, memiliki rasa kopi yang ringan dan menyegarkan.",
      "status": "available",
      "stock": 50,
      "category": "minuman",
      "image": "images/menu/americano.png",
      "dim": false,
      "customizable": true
    }
    // … item lain
  ]
}
```

- Bila dipanggil dengan `id`, **array `data` hanya berisi satu objek** (atau kosong bila ID tidak ada).
- Bila dipanggil dengan `category`, `data` berisi semua menu yang cocok dengan slug kategori.

### Respons Error
| Kode | Kondisi | Contoh Body |
|------|----------|-------------|
| `403` | Sesi verifikasi lokasi tidak valid | `data.kode: lokasi_belum_terverifikasi` |
| `405` | Metode selain GET | ```json {"success":false,"message":"Method tidak diizinkan.","data":null}``` |
| `500` | Kesalahan server (mis. DB tidak terhubung) | ```json {"success":false,"message":"Terjadi kesalahan pada server.","data":null}``` |

### Kustomisasi Menu Dinamis

Respons API menu juga menyediakan field `customization_options` yang berisi pilihan ukuran, tipe minuman, level gula, level es, dan add-on aktif beserta harga tambahannya.

Data kustomisasi bersumber dari database dan dapat dikelola melalui API Admin Kustomisasi Menu (bagian 12). Struktur `data` menu tetap dipertahankan.

---

## 2. Endpoint Pemesanan

**Base URL endpoint ini**: `http://localhost:8000/public/api/pelanggan/pemesanan.php`

---

> **Catatan:** Endpoint ini khusus untuk **pelanggan** (tanpa login, diamankan dengan token `t`).
> `GET /pelanggan/pemesanan.php` tanpa `action=show` sudah tidak tersedia dan dibalas `405`.
> Daftar semua pesanan untuk kasir/admin ada di **bagian 6**.


### 2.1 Buat Pesanan Baru

#### URL
`POST /pelanggan/pemesanan.php`

#### Deskripsi
Membuat pesanan baru dari keranjang pelanggan. Dipakai halaman Checkout (`checkout.js`) lewat `fetch`. Server akan menghitung ulang harga & memvalidasi stok secara server-side (tidak percaya data harga dari client). Setiap item pesanan dapat memiliki catatan tambahan (`catatan_item`) yang bersifat opsional. Catatan ini digunakan untuk menyampaikan permintaan khusus pelanggan di luar pilihan kustomisasi menu dan tidak memengaruhi perhitungan harga pesanan.

Aturan yang sama dengan checkout form (`CheckoutService::proses()`):
- Wajib `csrf_token` dari halaman Checkout (sesi yang sama).
- Maksimal `CHECKOUT_RATE_MAX` (default 10) percobaan per 10 menit per IP.
- Mengirim ulang `csrf_token` yang sudah berhasil tidak membuat pesanan baru (dibalas pesanan yang sama, `200`).
- Pesanan baru ditolak (`409`) selama masih ada pesanan di sesi ini yang belum dibayar.
- Metode `qris` langsung membuat transaksi QRIS Midtrans; bila gagal, pesanan ditandai batal (`502`).
- Koordinat GPS diteruskan ke `CheckoutService` untuk verifikasi geofencing. Penolakan lokasi dikembalikan melalui HTTP 403 dan `errors.form`. Lihat bagian 13.

#### Request Body (JSON)
| Field | Tipe | Wajib | Keterangan |
|-------|------|-------|------------|
| `csrf_token` | string | ✅ | Token CSRF dari form Checkout (`input[name="csrf_token"]`) |
| `meja` | string | ❌ | Kode QR meja, hanya dipakai bila session belum punya meja dari scan QR (`?meja=MEJA01`) |
| `nama` | string | ❌ | Nama yang dicantumkan pada invoice, jika diisi (maks. 100 karakter) |
| `email` | string | ❌ | Alamat tujuan invoice, jika diisi (maks. 150 karakter dan harus valid) |
| `metode` | string | ✅ | Metode pembayaran: `"tunai"` atau `"qris"` |
| `catatan` | string | ❌ | Catatan umum pesanan (maks. 150 karakter) |
| `items` | array | ✅ | Array item pesanan (lihat tabel di bawah) |
| `latitude` | number | Kondisional | Latitude GPS pelanggan untuk verifikasi lokasi |
| `longitude` | number | Kondisional | Longitude GPS pelanggan untuk verifikasi lokasi |

#### Struktur tiap objek dalam `items`
| Field | Tipe | Wajib | Keterangan |
|-------|------|-------|------------|
| `id` | integer | ✅ | ID menu (dari endpoint `/pelanggan/menu.php`) |
| `quantity` | integer | ✅ | Jumlah (1 – 99) |
| `size` | string | ✅ hanya minuman | Ukuran: `"S"`, `"M"` (+Rp 3.000), `"L"` (+Rp 5.000) |
| `type` | string | ✅ hanya minuman | Tipe: `"Hot"` atau `"Ice"` |
| `sugar` | string | ✅ hanya minuman | Level gula: `"Normal Sugar"`, `"Less Sugar"`, `"Extra Sugar"` |
| `ice` | string | ✅ hanya minuman | Level es: `"Normal Ice"`, `"Less Ice"`, `"Extra Ice"` |
| `addons` | array | ✅ hanya minuman | Add-on: `[]`, `["extra-shot"]` (+Rp 4.000), `["grass-jelly"]` (+Rp 3.000), `["boba"]` (+Rp 3.000) |
| `catatan_item` | string / null | ❌ | Catatan tambahan pelanggan untuk setiap item menu (maks. 150 karakter). |

> `size`, `type`, `sugar`, `ice`, `addons` **hanya berlaku untuk menu kategori Minuman** (`customizable: true`). Untuk Makanan & Dessert, field-field ini diabaikan — boleh tidak diisi.
> `catatan_item` berlaku untuk seluruh kategori menu (Minuman, Makanan, dan Dessert).
> Field ini bersifat opsional dan tidak memengaruhi harga pesanan.
> Jika tidak dikirim, bernilai `null`, atau berupa string kosong, catatan disimpan sebagai `NULL`.
> Catatan per item berbeda dari `catatan` pada request utama yang digunakan sebagai catatan umum pesanan.
> Menu yang sama dengan catatan berbeda harus dikirim sebagai objek item terpisah.

#### Contoh Request

**Minuman (dengan kustomisasi):**
```json
{
  "csrf_token": "9f1c...e2",
  "nama": "Budi Santoso",
  "email": "budi@email.com",
  "metode": "tunai",
  "catatan": "Tolong antar bersamaan",
  "items": [
    {
      "id": 1,
      "quantity": 2,
      "size": "M",
      "type": "Ice",
      "sugar": "Normal Sugar",
      "ice": "Normal Ice",
      "addons": [],
      "catatan_item": "Es batu dipisah"
    }
  ]
}
```

**Makanan/Dessert (tanpa kustomisasi):**
```json
{
  "csrf_token": "9f1c...e2",
  "meja": "MEJA02",
  "nama": "Siti",
  "email": "siti@email.com",
  "metode": "qris",
  "catatan": "",
  "items": [
    {
      "id": 14,
      "quantity": 1,
      "catatan_item": "Jangan terlalu pedas"
    }
  ]
}
```

#### Respons Berhasil (201 Created, atau 200 bila `csrf_token` sudah pernah berhasil)
```json
{
  "success": true,
  "message": "Pesanan berhasil dibuat.",
  "data": {
    "id"              : 1,
    "nomor"           : "#A0001",
    "token"           : "abc123def456789a",
    "metode"          : "tunai",
    "total"           : 50600,
    "status_pemesanan": "menunggu_pembayaran",
    "redirect"        : "/public/?page=pembayaran&id=1&t=abc123def456789a"
  }
}
```

> **Simpan `id` dan `token`** dari respons ini — keduanya dibutuhkan untuk memanggil endpoint detail pesanan (2.2).
> Halaman Checkout langsung membuka URL `redirect` (halaman pembayaran).

#### Respons Error
| Kode | Kondisi | Keterangan |
|------|---------|------------|
| `400` | Meja belum diketahui | Session belum scan QR dan `meja` tidak dikirim / tidak ditemukan |
| `403` | `csrf_token` tidak valid | Sesi formulir kedaluwarsa — muat ulang halaman Checkout |
| `405` | Method bukan POST | Method tidak diizinkan |
| `409` | Ada pesanan belum dibayar | Selesaikan pembayaran pesanan sebelumnya di sesi ini |
| `422` | Validasi gagal | Field tidak lengkap / tidak valid — lihat field `errors` |
| `422` | Item tidak valid | Keranjang kosong, stok habis, menu nonaktif, pilihan kustomisasi salah |
| `422` | Catatan per item tidak valid | `catatan_item` bukan string maupun null, mengandung karakter tidak valid, atau melebihi 150 karakter |
| `429` | Terlalu banyak percobaan | Melebihi batas checkout per IP |
| `502` | QRIS Midtrans gagal | Pesanan ditandai batal; coba lagi atau pilih Tunai |
| `500` | Kesalahan server | Lihat `errors.form` |

Semua respons gagal memuat `errors`: kunci `nama`, `email`, `metode`, `catatan` untuk error per field, dan `form` untuk pesan umum.

**Contoh respons validasi gagal (422):**
```json
{
  "success": false,
  "message": "Periksa kembali data pesanan.",
  "errors": {
    "nama" : "Masukkan nama maksimal 100 karakter.",
    "email": "Masukkan alamat email yang valid."
  },
  "data": null
}
```

---

### 2.2 Detail Satu Pesanan

#### URL
`GET /pelanggan/pemesanan.php?action=show&id={id}&t={token}`

#### Deskripsi
Mengembalikan detail lengkap satu pesanan beserta daftar item yang dipesan. Memerlukan **token** dari respons endpoint 2.1 untuk keamanan (mencegah akses pesanan orang lain). Setiap objek dalam `data.items` memuat field `catatan_item` yang berisi catatan tambahan pelanggan pada item tersebut. Field bernilai `null` apabila pelanggan tidak memberikan catatan tambahan.

#### Parameter Query
| Parameter | Tipe | Wajib | Keterangan |
|-----------|------|-------|------------|
| `action` | string | ✅ | Harus bernilai `show` |
| `id` | integer | ✅ | ID pesanan (dari field `data.id` respons POST) |
| `t` | string | ✅ | Token pesanan (dari field `data.token` respons POST) |

#### Contoh Request
```bash
GET http://localhost:8000/public/api/pelanggan/pemesanan.php?action=show&id=1&t=abc123def456789a
```

#### Respons Berhasil (200 OK)
```json
{
  "success": true,
  "message": "Detail pesanan berhasil diambil.",
  "data": {
    "id"               : 1,
    "nomor"            : "#A0001",
    "nama_pelanggan"   : "Budi Santoso",
    "email_pelanggan"  : "budi@email.com",
    "no_meja"          : "1",
    "catatan"          : "Minta gula sedikit",
    "subtotal"         : 46000,
    "pajak"            : 4600,
    "total_harga"      : 50600,
    "status_pemesanan" : "menunggu_pembayaran",
    "status_pembayaran": "pending",
    "metode_pembayaran": "tunai",
    "waktu_pemesanan"  : "2026-11-11 08:12:30",
    "waktu_pembayaran" : null,
    "batas_bayar"      : "08.42",
    "items": [
      {
        "nama_menu": "Americano",
        "gambar": "images/menu/americano.png",
        "harga": 23000,
        "jumlah": 2,
        "subtotal": 46000,
        "catatan": "M, Ice, Normal Sugar, Normal Ice",
        "catatan_item": "Es batu dipisah",
        "options": {
          "size": "M",
          "variants": [
            "Ice",
            "Normal Sugar",
            "Normal Ice"
          ],
          "addons": [],
          "raw": null
        }
      }
    ]
  }
}
```

**Keterangan field catatan:**

| Field | Tipe | Keterangan |
|-------|------|------------|
| `data.catatan` | string / null | Catatan umum untuk keseluruhan pesanan. |
| `data.items[].catatan` | string / null | Ringkasan kustomisasi setiap item menu. |
| `data.items[].catatan_item` | string / null | Catatan tambahan pelanggan untuk setiap item menu (maks. 150 karakter). |

#### Respons Error
| Kode | Kondisi |
|------|---------|
| `403` | Token tidak valid atau tidak cocok dengan ID |
| `404` | Pesanan dengan ID tersebut tidak ditemukan |
| `405` | Method bukan GET, atau `GET` tanpa `action=show` |
| `500` | Kesalahan server |

---

## 3. Endpoint Status Pesanan

**Base URL**: `http://localhost:8000/public/api/pelanggan/status.php`

### URL
`GET /pelanggan/status.php?id={id}&t={token}`

### Deskripsi
Mengembalikan status terkini pesanan beserta data tahapan/stepper (unpaid, progress, done, cancel). Dirancang ringan untuk dipanggil berkala (polling) oleh halaman pelanggan.

Halaman **Status Pesanan** (`status.js`) memanggil endpoint ini setiap 10 detik selama pesanan belum selesai/batal, lalu memperbarui kartu status, stepper, estimasi, dan tombol tanpa memuat ulang halaman. Respons dikirim dengan `Cache-Control: no-store`.

### Parameter Query
| Parameter | Tipe | Wajib | Keterangan |
|-----------|------|-------|------------|
| `id` | integer | ✅ | ID pesanan |
| `t` | string | ✅ | Token rahasia pesanan (didapat saat checkout/POST pemesanan) |

### Contoh Request
```bash
GET http://localhost:8000/public/api/pelanggan/status.php?id=1&t=091778a481317fdb
```

### Respons Berhasil (200 OK)
```json
{
  "success": true,
  "message": "Status pesanan berhasil diambil.",
  "data": {
    "id": 1,
    "nomor": "#A0001",
    "no_meja": "1",
    "status_pemesanan": "menunggu_pembayaran",
    "status_pembayaran": "pending",
    "diperbarui_pada": "2026-11-11 08:13:55.889171",
    "view": {
      "state": "unpaid",
      "title": "Menunggu Pembayaran",
      "desc": "Pesanan belum diproses. Silakan selesaikan pembayaran.",
      "steps": [
        { "label": "Pesanan Diterima", "icon": "order", "status": "done", "time": "08.13" },
        { "label": "Menunggu Pembayaran", "icon": "pay", "status": "current", "time": "" },
        { "label": "Diproses", "icon": "process", "status": "todo", "time": "" },
        { "label": "Selesai", "icon": "done", "status": "todo", "time": "" }
      ],
      "estimate": "10 - 15 menit"
    }
  }
}
```

### Respons Error
| Kode | Kondisi | Keterangan |
|------|---------|------------|
| `403` | `id`/`t` tidak cocok | Akses ditolak. Token tidak valid |
| `404` | Pesanan tidak ditemukan | — |
| `405` | Method bukan GET | Method tidak diizinkan |
| `429` | Terlalu banyak permintaan | Maksimal 30 permintaan / 60 detik per (IP + ID pesanan) |
| `500` | Kesalahan server | — |

---

## 4. Endpoint Autentikasi Staf (Kasir & Admin)

**Base URL**: `http://localhost:8000/public/api/auth.php`

Endpoint ini digunakan untuk autentikasi staf (kasir dan admin/owner) berbasis sesi (PHP Session).

---

### 4.1 Login Staf

#### URL
`POST /auth.php?action=login`  
*(atau tanpa query param: `POST /auth.php`)*

#### Deskripsi
Memverifikasi kredensial username dan password staf, lalu membuat sesi login.

#### Request Body (JSON)
| Field | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `username` | string | ✅ | Username akun staf (misal: `"kasir"` atau `"admin"`) |
| `password` | string | ✅ | Password akun staf |

#### Contoh Request
```bash
curl -X POST "http://localhost:8000/public/api/auth.php?action=login" \
  -H "Content-Type: application/json" \
  -d '{
    "username": "kasir",
    "password": "password"
  }'
```

#### Respons Berhasil (200 OK)
```json
{
  "success": true,
  "message": "Login berhasil.",
  "data": {
    "id": 2,
    "nama": "Kasir 1",
    "username": "kasir",
    "role": "kasir"
  }
}
```

#### Respons Error
| Kode | Kondisi | Contoh Body |
|---|---|---|
| `405` | Method selain POST | `{"success": false, "message": "Method tidak diizinkan. Gunakan POST.", "data": null}` |
| `422` | Username atau password kosong | `{"success": false, "message": "Username dan password wajib diisi.", "data": null}` |
| `401` | Username atau password salah | `{"success": false, "message": "Username atau password salah.", "data": null}` |
| `429` | Terlalu banyak percobaan login gagal (rate limit) | `{"success": false, "message": "Terlalu banyak percobaan login yang gagal. Silakan coba lagi dalam 15 menit.", "data": null}` |
| `500` | Kesalahan server | `{"success": false, "message": "Terjadi kesalahan pada server.", "data": null}` |

---

### 4.2 Cek Sesi Staf Aktif

#### URL
`GET /auth.php?action=me`

#### Deskripsi
Mengembalikan informasi akun staf yang sedang login saat ini (berdasarkan cookie session). Berguna untuk proteksi halaman / guard di frontend.

#### Contoh Request
```bash
curl -X GET "http://localhost:8000/public/api/auth.php?action=me"
```

#### Respons Berhasil (200 OK)
```json
{
  "success": true,
  "message": "Sesi aktif.",
  "data": {
    "id": 2,
    "nama": "Kasir 1",
    "username": "kasir",
    "role": "kasir"
  }
}
```

#### Respons Error
| Kode | Kondisi | Contoh Body |
|---|---|---|
| `401` | Belum login atau sesi telah kedaluwarsa | `{"success": false, "message": "Belum login atau sesi telah berakhir.", "data": null}` |

---

### 4.3 Logout Staf

#### URL
`POST /auth.php?action=logout`

#### Deskripsi
Menghapus sesi login staf dan menghancurkan sesi di server.

#### Contoh Request
```bash
curl -X POST "http://localhost:8000/public/api/auth.php?action=logout"
```

#### Respons Berhasil (200 OK)
```json
{
  "success": true,
  "message": "Logout berhasil. Sesi telah dihapus.",
  "data": null
}
```

#### Respons Error
| Kode | Kondisi | Contoh Body |
|---|---|---|
| `405` | Method selain POST | `{"success": false, "message": "Method tidak diizinkan. Gunakan POST.", "data": null}` |

---

## 5. Endpoint Manajemen Menu (Admin)

**Base URL:** `http://localhost:8000/public/api/admin/menu.php`

Endpoint ini digunakan untuk mengelola data menu oleh admin.

### Autentikasi

- Wajib login menggunakan akun dengan role `admin`.
- Menggunakan cookie sesi `PHPSESSID`.
- Method POST, PUT, PATCH, dan DELETE wajib menyertakan header `X-CSRF-Token`.
- Request tambah dan update menggunakan `Content-Type: application/json`.

---

### 5.1 Daftar Semua Menu

`GET /admin/menu.php`

Mengembalikan seluruh menu aktif, nonaktif, dan menu dengan stok habis tanpa menggunakan data fallback.

#### Respons Berhasil (200 OK)

```json
{
  "success": true,
  "message": "Daftar menu berhasil diambil.",
  "data": [
    {
      "id": 1,
      "name": "Americano",
      "price": 20000,
      "description": "Espresso dengan air dan es.",
      "status": "available",
      "stock": 40,
      "finished_stock": 50,
      "active": true,
      "category": "minuman",
      "image": "images/menu/americano.png",
      "dim": false,
      "customizable": true
    }
  ]
}
```

#### Keterangan Field

| Field | Tipe | Keterangan |
|-------|------|------------|
| `active` | boolean | Status keaktifan menu |
| `stock` | integer | Stok efektif berdasarkan stok jadi dan ketersediaan bahan baku |
| `finished_stock` | integer | Stok jadi yang tersimpan di database |
| `status` | string | `available` atau `soldout` |
| `customizable` | boolean | Apakah menu mendukung kustomisasi |

Frontend menggunakan `finished_stock` sebagai nilai awal pada form edit stok.

---

### 5.2 Detail Satu Menu

`GET /admin/menu.php?action=show&id={id}`

Mengembalikan detail menu berdasarkan ID, termasuk menu nonaktif.

#### Parameter Query

| Parameter | Tipe | Wajib | Keterangan |
|-----------|------|-------|------------|
| `action` | string | Ya | `show` |
| `id` | integer | Ya | ID menu |

#### Respons Berhasil (200 OK)

```json
{
  "success": true,
  "message": "Detail menu berhasil diambil.",
  "data": {
    "id": 1,
    "name": "Americano",
    "price": 20000,
    "description": "Espresso dengan air dan es.",
    "status": "available",
    "stock": 40,
    "finished_stock": 50,
    "active": true,
    "category": "minuman",
    "image": "images/menu/americano.png",
    "dim": false,
    "customizable": true
  }
}
```

---

### 5.3 Tambah Menu Baru

`POST /admin/menu.php?action=store`

Menambahkan menu baru ke database.

#### Request Body (JSON)

| Field | Tipe | Wajib | Keterangan |
|-------|------|-------|------------|
| `name` | string | Ya | Nama menu |
| `price` | integer | Ya | Harga dalam Rupiah |
| `category` | string | Ya | Kategori menu |
| `description` | string | Tidak | Deskripsi menu |
| `image` | string | Tidak | Nama file gambar menu |
| `stock` | integer | Tidak | Stok jadi awal, default `0` |
| `active` | boolean | Tidak | Status aktif, default `true` |

#### Contoh Request

```bash
curl -X POST "http://localhost:8000/public/api/admin/menu.php?action=store" \
  -H "Content-Type: application/json" \
  -H "X-CSRF-Token: <csrf_token>" \
  -b "PHPSESSID=<session_id_admin>" \
  -d '{
    "name": "Kopi Hitam",
    "price": 15000,
    "category": "minuman",
    "description": "Kopi hitam tanpa gula",
    "image": "kopi-hitam.png",
    "stock": 20,
    "active": true
  }'
```

#### Respons Berhasil (201 Created)

```json
{
  "success": true,
  "message": "Menu berhasil dibuat.",
  "data": {
    "id": 29
  }
}
```

---

### 5.4 Perbarui Data Menu

`PUT /admin/menu.php?action=update&id={id}`

atau

`PATCH /admin/menu.php?action=update&id={id}`

Memperbarui sebagian atau seluruh data menu berdasarkan ID.

#### Request Body (JSON)

Seluruh field bersifat opsional, tetapi minimal satu field harus dikirim.

| Field | Tipe | Keterangan |
|-------|------|------------|
| `name` | string | Nama menu baru |
| `price` | integer | Harga menu baru |
| `category` | string | Kategori menu baru |
| `description` | string | Deskripsi menu baru |
| `image` | string | Nama file gambar baru |
| `stock` | integer | Jumlah stok jadi terbaru |
| `active` | boolean | Status keaktifan menu |

#### Contoh Request

```bash
curl -X PATCH "http://localhost:8000/public/api/admin/menu.php?action=update&id=29" \
  -H "Content-Type: application/json" \
  -H "X-CSRF-Token: <csrf_token>" \
  -b "PHPSESSID=<session_id_admin>" \
  -d '{
    "price": 18000,
    "stock": 35
  }'
```

#### Respons Berhasil (200 OK)

```json
{
  "success": true,
  "message": "Menu berhasil diupdate.",
  "data": {
    "id": 29
  }
}
```

#### Menonaktifkan Menu

Gunakan endpoint update dengan request body berikut:

```json
{
  "active": false
}
```

Menu nonaktif tetap ditampilkan pada daftar admin, tetapi tidak ditampilkan pada katalog pelanggan.

---

### 5.5 Hapus Menu

`DELETE /admin/menu.php?action=delete&id={id}`

Menghapus menu berdasarkan ID.

Menu yang masih memiliki relasi data yang membatasi penghapusan tidak dapat dihapus. Admin dapat menonaktifkan menu sebagai alternatif.

#### Contoh Request

```bash
curl -X DELETE "http://localhost:8000/public/api/admin/menu.php?action=delete&id=29" \
  -H "X-CSRF-Token: <csrf_token>" \
  -b "PHPSESSID=<session_id_admin>"
```

#### Respons Berhasil (200 OK)

```json
{
  "success": true,
  "message": "Menu berhasil dihapus.",
  "data": {
    "id": 29
  }
}
```

#### Respons Konflik (409 Conflict)

Terjadi ketika menu masih memiliki data terkait yang membatasi penghapusan, misalnya riwayat transaksi.

---

### 5.6 Pengambilan Token CSRF

`GET /admin/menu.php?action=csrf`

Mengambil token CSRF untuk request tambah, update, dan hapus menu.

#### Respons Berhasil (200 OK)

```json
{
  "success": true,
  "message": "Token CSRF berhasil diambil.",
  "data": {
    "csrf_token": "<csrf_token>"
  }
}
```

Gunakan token tersebut pada header request:

```http
X-CSRF-Token: <csrf_token>
```

---

### 5.7 Upload Foto Menu

`POST /admin/menu.php?action=upload`

Mengunggah foto menu ke direktori `public/assets/images/menu/` tanpa langsung mengubah data menu pada database.

#### Header

| Header | Nilai |
|--------|-------|
| `Content-Type` | `multipart/form-data` |
| `X-CSRF-Token` | Token CSRF dari endpoint `action=csrf` |

#### Request Body (Form Data)

| Field | Tipe | Wajib | Keterangan |
|-------|------|-------|------------|
| `image` | file | Ya | Foto JPG, JPEG, PNG, atau WEBP, maksimal 2 MB |

#### Contoh Request

```bash
curl -X POST "http://localhost:8000/public/api/admin/menu.php?action=upload" \
  -b "PHPSESSID=SESSION_ID" \
  -H "X-CSRF-Token: TOKEN_CSRF" \
  -F "image=@foto-menu.png"
```

#### Respons Berhasil (201 Created)

```json
{
  "success": true,
  "message": "Foto menu berhasil diunggah.",
  "data": {
    "filename": "menu-a1b2c3d4e5f678901234567890abcdef.png",
    "image": "images/menu/menu-a1b2c3d4e5f678901234567890abcdef.png",
    "mime": "image/png",
    "size": 125840
  }
}
```

| Field Respons | Keterangan |
|---------------|------------|
| `filename` | Nama file untuk field `image` pada request tambah atau update menu |
| `image` | Path gambar relatif terhadap `public/assets/` |
| `mime` | MIME type gambar berdasarkan isi file |
| `size` | Ukuran file dalam byte |

#### Ketentuan Upload

- Hanya dapat diakses oleh admin dengan sesi dan token CSRF yang valid.
- Ukuran maksimal foto adalah 2 MB (2.097.152 byte).
- Format gambar divalidasi berdasarkan MIME dan struktur file.
- Nama file dibuat secara unik oleh server.
- Upload tidak langsung mengubah data menu.
- Gunakan `data.filename` pada request tambah atau update menu.
- Foto lama dan foto yang tidak digunakan belum dihapus secara otomatis.
- Frontend yang menggunakan FormData tidak perlu mengatur header Content-Type secara manual.

---

### 5.8 Respons Error dan Validasi

| Kode | Kondisi |
|------|---------|
| `400` | Action, ID, JSON, kategori, atau file upload tidak valid |
| `401` | Belum login atau sesi berakhir |
| `403` | Role bukan admin atau token CSRF tidak valid |
| `404` | Menu tidak ditemukan |
| `405` | HTTP method tidak sesuai action |
| `409` | Menu tidak dapat dihapus karena memiliki data terkait |
| `413` | Ukuran foto melebihi batas 2 MB yang diperiksa API |
| `415` | Content-Type atau format gambar tidak didukung |
| `422` | Validasi input menu gagal |
| `500` | Kesalahan internal server |

Format umum respons error:

```json
{
  "success": false,
  "message": "Menu tidak ditemukan.",
  "data": null
}
```

---

### 5.9 Ketentuan Manajemen Menu

- Menu aktif, nonaktif, dan stok habis tersedia pada daftar admin.
- Menu nonaktif tidak ditampilkan pada katalog pelanggan.
- Field `price` dan `stock` harus berupa integer.
- Field `active` harus berupa boolean.
- Field `stock` pada request perubahan menu merupakan stok jadi, bukan stok efektif.
- Endpoint tidak menggunakan CORS wildcard.
- Frontend menggunakan `credentials: 'same-origin'` untuk mengirim cookie sesi.

Pengujian otomatis tersedia pada `tests/admin_menu_api_test.php`.

---

## 6. Endpoint Kasir / Staf (Pemesanan)

**Base URL endpoint ini**: `http://localhost:8000/public/api/kasir/pemesanan.php`

### Autentikasi

Endpoint ini **wajib login** dengan role `kasir` atau `admin`.

1. Login lewat endpoint **4.1** (`POST /auth.php`).
2. Kirim cookie sesi pada request berikutnya (Postman otomatis menyimpannya; pada `fetch` gunakan `credentials: 'same-origin'`).

Respons error umum untuk semua endpoint di bagian ini:

| Kode | Kondisi |
|------|---------|
| `401` | Belum login atau sesi berakhir |
| `403` | Sudah login, tetapi role bukan `kasir` / `admin` |
| `405` | Method atau `action` tidak diizinkan |
| `500` | Kesalahan server (`{"success":false,"message":"Terjadi kesalahan pada server.","data":null}`) |

---

### 6.1 Daftar Pesanan

#### URL
`GET /kasir/pemesanan.php`

#### Deskripsi
Mengembalikan daftar pesanan, diurutkan dari yang terbaru, lengkap dengan ringkasan item dan data pembayaran. Cocok untuk dashboard kasir.

#### Parameter Query (opsional)
| Parameter | Tipe | Default | Keterangan |
|-----------|------|---------|------------|
| `status` | string | semua | Filter status: `menunggu_pembayaran`, `diproses`, `siap`, `selesai`, `batal` |
| `limit` | integer | `50` | Jumlah data per halaman (maks. `200`) |
| `offset` | integer | `0` | Lewati sejumlah data awal (untuk halaman berikutnya) |
| `tanggal` | string | Tidak | YYYY-MM-DD atau `semua`. Default semua tanggal. |

#### Contoh Request
```bash
# Semua pesanan (50 terbaru)
GET http://localhost:8000/public/api/kasir/pemesanan.php

# Pesanan yang sedang diproses
GET http://localhost:8000/public/api/kasir/pemesanan.php?status=diproses

# Halaman kedua (data ke-51 dst.)
GET http://localhost:8000/public/api/kasir/pemesanan.php?limit=50&offset=50
```

#### Respons Berhasil (200 OK)
```json
{
  "success": true,
  "message": "Daftar pesanan berhasil diambil.",
  "data": [
    {
      "id": 1,
      "nomor": "#A0001",
      "no_meja": "1",
      "nama_pelanggan": "Budi Santoso",
      "catatan": "Minta gula sedikit",
      "total_harga": 50600,
      "status_pemesanan": "menunggu_pembayaran",
      "label_status": "Menunggu pembayaran",
      "metode_pembayaran": "tunai",
      "status_pembayaran": "pending",
      "waktu_pembayaran": null,
      "waktu_pemesanan": "2026-11-11 08:13:55.889171",
      "diperbarui_pada": "2026-11-11 08:13:55.889171",
      "pengguna_id": null,
      "nama_kasir": null,
      "ringkasan_item": "Americano",
      "jumlah_item": 2,
      "menit_sejak_dipesan": 15149
    }
  ]
}
```

#### Respons Error (tambahan)
| Kode | Kondisi |
|------|---------|
| `422` | Nilai `status` tidak valid |

---

### 6.2 Detail Satu Pesanan

#### URL
`GET /kasir/pemesanan.php?action=show&id={id}`

#### Deskripsi
Mengembalikan detail lengkap satu pesanan: data pelanggan, rincian item beserta kustomisasi dan catatan tambahan per item, informasi pembayaran, dan kasir yang memproses. Tidak memerlukan token `t` karena diamankan dengan login staf.

#### Parameter Query
| Parameter | Tipe | Wajib | Keterangan |
|-----------|------|-------|------------|
| `action` | string | ✅ | Harus bernilai `show` |
| `id` | integer | ✅ | ID pesanan |

#### Contoh Request
```bash
GET http://localhost:8000/public/api/kasir/pemesanan.php?action=show&id=1
```

#### Isi `data` (respons 200 OK)
Nama field mengikuti `PemesananModel::detail()`:

| Field | Keterangan |
|-------|------------|
| `id`, `number`, `no_meja` | Identitas pesanan dan nomor meja |
| `nama_pelanggan`, `email_pelanggan`, `catatan` | Data pelanggan dan catatan pesanan |
| `subtotal`, `tax`, `total_harga` | Rincian biaya |
| `status_pemesanan`, `label_status` | Status pesanan dan labelnya |
| `label_pembayaran`, `lunas` | Status pembayaran (label dan boolean) |
| `waktu_pemesanan`, `diperbarui_pada`, `deadline` | Waktu terkait pesanan |
| `items[]` | Daftar item: nama menu, harga, jumlah, subtotal, catatan kustomisasi, `catatan_item`, dan `options` (ukuran, varian, add-on) |
| `pengguna_id`, `nama_kasir` | Kasir yang memproses (dapat `null`) |
| `pembayaran_id`, `total_bayar`, `kasir_pembayaran_id` | Data pembayaran |

#### Keterangan Catatan Pesanan

| Field | Tipe | Keterangan |
|-------|------|------------|
| `data.catatan` | string / null | Catatan umum untuk keseluruhan pesanan. |
| `data.items[].catatan` | string / null | Ringkasan kustomisasi setiap item menu. |
| `data.items[].catatan_item` | string / null | Catatan tambahan pelanggan untuk setiap item menu (maks. 150 karakter). |

#### Contoh Respons Item (200 OK)

Contoh potongan `data.items` pada respons detail pesanan:

```json
[
  {
    "jumlah": 1,
    "harga": 23000,
    "subtotal": 23000,
    "catatan": "M, Ice, Less Sugar, Normal Ice",
    "catatan_item": "Es batu dipisah",
    "nama_menu": "Americano",
    "gambar": "americano.png",
    "image": "images/menu/americano.png",
    "options": {
      "size": "M",
      "variants": ["Ice", "Less Sugar", "Normal Ice"],
      "addons": [],
      "raw": null
    }
  },
  {
    "jumlah": 1,
    "harga": 26000,
    "subtotal": 26000,
    "catatan": null,
    "catatan_item": "Jangan terlalu pedas",
    "nama_menu": "French Fries",
    "gambar": "french-fries.png",
    "image": "images/menu/french-fries.png",
    "options": {
      "size": "",
      "variants": [],
      "addons": [],
      "raw": null
    }
  }
]
```

> Frontend kasir dapat menampilkan `catatan_item` secara terpisah dari kustomisasi menu. Jika nilainya `null`, bagian catatan tambahan tidak perlu ditampilkan. Catatan harus ditampilkan sebagai teks biasa, bukan HTML.

#### Respons Error (tambahan)
| Kode | Kondisi |
|------|---------|
| `400` | Parameter `id` tidak valid |
| `404` | Pesanan tidak ditemukan |

---

### 6.3 Ubah Status Pesanan

#### URL
`PATCH /kasir/pemesanan.php?action=update&id={id}`  (`PUT` juga diterima)

#### Deskripsi
Mengubah status pesanan sesuai alur resmi. Aturan transisi ditentukan di `PemesananModel::PETA_TRANSISI`; siapa yang mengubah (id staf dari sesi) dicatat di log audit.

#### Header
| Header | Nilai |
|--------|-------|
| `Content-Type` | `application/json` (wajib) |

#### Body (JSON)
```json
{ "status": "siap" }
```

#### Transisi status yang diizinkan
| Dari | Ke |
|------|----|
| `menunggu_pembayaran` | `batal` |
| `diproses` | `siap` |
| `siap` | `selesai` |

Pesanan yang sudah lunas (`diproses`, `siap`, `selesai`) tidak dapat dibatalkan. Perpindahan dari `menunggu_pembayaran` ke `diproses` terjadi saat pembayaran lunas (QRIS otomatis, tunai dikonfirmasi kasir), bukan lewat endpoint ini.

#### Contoh Request
```bash
PATCH http://localhost:8000/public/api/kasir/pemesanan.php?action=update&id=1
Content-Type: application/json

{ "status": "siap" }
```

#### Respons Berhasil (200 OK)
```json
{
  "success": true,
  "message": "Status pesanan berhasil diperbarui.",
  "data": { "id": 1, "status": "siap" }
}
```

#### Respons Error (tambahan)
| Kode | Kondisi | Contoh Pesan |
|------|---------|--------------|
| `400` | Parameter `id` tidak valid | `Parameter id tidak valid.` |
| `404` | Pesanan tidak ditemukan | `Pesanan tidak ditemukan.` |
| `409` | Transisi tidak diizinkan dari status saat ini | `Perubahan status tidak diizinkan dari status saat ini.` |
| `415` | `Content-Type` bukan JSON | `Content-Type harus application/json` |
| `422` | Field `status` kosong atau nilainya tidak valid | `Nilai status tidak valid.` |

---

### 6.4 Daftar Histori Pesanan dengan Pagination

**URL:** `GET /public/api/kasir/pemesanan.php?action=list`

**Deskripsi:** Mengambil daftar pesanan berdasarkan tanggal,
status, dan pencarian dengan pagination di PostgreSQL.

**Autentikasi:** Session login kasir atau admin.

#### Parameter Query

| Parameter | Default | Keterangan |
|-----------|---------|------------|
| `tanggal` | Hari ini | YYYY-MM-DD atau `semua` |
| `status` | `semua` | semua, menunggu, diproses, siap, selesai, batal |
| `q` | Kosong | Pencarian nomor pesanan, meja, pelanggan, atau menu (maks. 100 karakter) |
| `hal` | 1 | Nomor halaman |
| `per` | 10 | Jumlah data per halaman (1-100) |

#### Contoh Request

```http
GET /public/api/kasir/pemesanan.php?action=list&tanggal=2026-12-08
GET /public/api/kasir/pemesanan.php?action=list&tanggal=semua&hal=2&per=10
```

#### Struktur Respons (200 OK)

| Field dalam `data` | Keterangan |
|-------------------|------------|
| `tanggal` | Tanggal terpilih |
| `status` | Status terpilih |
| `q` | Kata pencarian |
| `hal` | Halaman aktif |
| `per` | Jumlah data per halaman |
| `tabCounts` | Jumlah pesanan setiap status |
| `paginasi` | items, total, halaman, per_halaman, total_halaman, dari, sampai |

#### Ketentuan

- Filter tanggal berdasarkan `waktu_pemesanan` dalam WIB.
- Tanggal masa depan tidak diperbolehkan.
- Status `dibayar` digabungkan ke tab `diproses`.
- Hitungan tab berdasarkan tanggal tanpa filter pencarian.
- Pagination tidak dibatasi pada 100 pesanan terbaru.
- Data kosong tetap mengembalikan HTTP 200.
- Endpoint lama tetap kompatibel.

#### Respons Error

| HTTP Status | Keterangan |
|-------------|------------|
| 400 | Parameter tidak valid |
| 401 | Belum login |
| 403 | Role tidak diizinkan |
| 405 | Method atau action tidak sesuai |
| 422 | Status tidak valid |
| 500 | Kesalahan internal server |

#### Pengujian

Automated test: `tests/filter_tanggal_pesanan_test.php`.

Hasil pengujian lokal: 72 lulus, 0 gagal.
---

## 7. Endpoint Admin Pengguna

**Base URL endpoint:** `http://localhost:8000/public/api/admin/pengguna.php`

> Endpoint ini ditujukan untuk pengelolaan akun staf (`admin` dan `kasir`) dan memerlukan sesi login dengan role `admin`. Akses tanpa sesi login ditolak (`401`), sedangkan staf dengan role selain admin ditolak (`403`), sesuai helper otorisasi yang digunakan.

### 7.1 Daftar Pengguna

#### URL
`GET /admin/pengguna.php`

#### Deskripsi
Mengambil seluruh pengguna. Password tidak disertakan dalam data respons.

#### Contoh Request
```bash
curl -X GET "http://localhost:8000/public/api/admin/pengguna.php"
```

#### Respons Berhasil (200 OK)
```json
{
  "success": true,
  "message": "Daftar pengguna berhasil diambil.",
  "data": [
    {"id": 1, "nama": "Admin", "username": "admin", "role": "admin"},
    {"id": 2, "nama": "Kasir", "username": "kasir", "role": "kasir"}
  ]
}
```

### 7.2 Detail Pengguna

#### URL
`GET /admin/pengguna.php?action=show&id={id}`

#### Deskripsi
Mengambil data satu pengguna berdasarkan ID. Password tidak disertakan.

#### Contoh Request
```bash
curl -X GET "http://localhost:8000/public/api/admin/pengguna.php?action=show&id=2"
```

#### Respons Berhasil (200 OK)
```json
{
  "success": true,
  "message": "Detail pengguna berhasil diambil.",
  "data": {"id": 2, "nama": "Kasir", "username": "kasir", "role": "kasir"}
}
```

### 7.3 Tambah Pengguna

#### URL
`POST /admin/pengguna.php`

#### Deskripsi
Menambahkan akun pengguna baru. Password di-hash di server. Role yang diterima adalah `admin` atau `kasir`.

#### Header
| Header | Nilai |
|-------|-------|
| `Content-Type` | `application/json` |

#### Request Body (JSON)
| Field | Tipe | Wajib | Keterangan |
|-------|------|-------|------------|
| `nama` | string | Ya | Nama (2–100 karakter) |
| `username` | string | Ya | Username (3–50 karakter; huruf, angka, titik, underscore, atau tanda hubung) |
| `password` | string | Ya | Password minimal 8 karakter |
| `role` | string | Ya | `admin` atau `kasir` |

#### Contoh Request
```bash
curl -X POST "http://localhost:8000/public/api/admin/pengguna.php" \
  -H "Content-Type: application/json" \
  -d '{"nama":"Kasir Baru","username":"kasirbaru","password":"password123","role":"kasir"}'
```

#### Respons Berhasil (201 Created)
```json
{"success":true,"message":"Pengguna berhasil dibuat.","data":{"id":3}}
```

### 7.4 Perbarui Pengguna

#### URL
`PUT /admin/pengguna.php?action=update&id={id}`

#### Deskripsi
Memperbarui nama, username, role, dan opsional password. Password tidak diubah jika field password tidak dikirim atau berupa string kosong.

#### Header
| Header | Nilai |
|-------|-------|
| `Content-Type` | `application/json` |

#### Request Body (JSON)
| Field | Tipe | Wajib | Keterangan |
|-------|------|-------|------------|
| `nama` | string | Tidak | Nama (2–100 karakter) |
| `username` | string | Tidak | Username (3–50 karakter; huruf, angka, titik, underscore, atau tanda hubung) |
| `role` | string | Tidak | `admin` atau `kasir` |
| `password` | string | Tidak | Jika diisi, minimal 8 karakter dan akan di-hash |

#### Contoh Request
```bash
curl -X PUT "http://localhost:8000/public/api/admin/pengguna.php?action=update&id=2" \
  -H "Content-Type: application/json" \
  -d '{"nama":"Kasir Updated","username":"kasirbaru","role":"kasir"}'
```

#### Respons Berhasil (200 OK)
```json
{"success":true,"message":"Pengguna berhasil diperbarui.","data":{"id":2}}
```

### 7.5 Hapus Pengguna

#### URL
`DELETE /admin/pengguna.php?action=delete&id={id}`

#### Deskripsi
Menghapus akun pengguna berdasarkan ID.

#### Contoh Request
```bash
curl -X DELETE "http://localhost:8000/public/api/admin/pengguna.php?action=delete&id=2"
```

#### Respons Berhasil (200 OK)
```json
{"success":true,"message":"Pengguna berhasil dihapus.","data":{"id":2}}
```

### 7.6 Respons Error dan Validasi

| Kode | Kondisi |
|------|---------|
| `400` | Parameter ID tidak valid atau action tidak sesuai |
| `401` | Belum login |
| `403` | Role bukan admin; admin tidak dapat menghapus akun sendiri, menurunkan role dirinya, atau menghapus admin terakhir |
| `404` | Pengguna tidak ditemukan |
| `409` | Username sudah digunakan |
| `422` | Validasi input gagal |
| `500` | Kesalahan server |
---

## 8. Endpoint Admin Laporan Penjualan

**Base URL endpoint:** `http://localhost:8000/public/api/admin/laporan.php`

### Autentikasi

Endpoint ini wajib menggunakan sesi login dengan role `admin`.

1. Login melalui endpoint autentikasi (bagian 4.1).
2. Kirim cookie sesi `PHPSESSID` pada request berikutnya.
3. Untuk frontend yang menggunakan `fetch`, gunakan `credentials: 'same-origin'`.

Akses tanpa login ditolak dengan HTTP `401`, sedangkan akses menggunakan role selain admin ditolak dengan HTTP `403`.

### URL

`GET /admin/laporan.php`

### Deskripsi

Mengambil laporan penjualan berdasarkan periode tanggal tertentu untuk kebutuhan dashboard admin. Endpoint bersifat read-only dan menggunakan `LaporanModel` untuk pengolahan data.

Laporan hanya menghitung transaksi dengan `status_pembayaran = 'paid'` berdasarkan `waktu_pembayaran`, bukan waktu pembuatan pesanan.

### Parameter Query

| Parameter | Tipe | Wajib | Default | Keterangan |
|-----------|------|-------|---------|------------|
| `action` | string | Tidak | `dashboard` | Jenis laporan yang ingin diambil |
| `dari` | string | Ya | - | Tanggal awal dengan format `YYYY-MM-DD` |
| `sampai` | string | Ya | - | Tanggal akhir dengan format `YYYY-MM-DD` |
| `limit` | integer | Tidak | `10` | Jumlah maksimal menu terlaris (1–100) |
| `kategori_id` | integer | Tidak | - | Filter menu berdasarkan ID kategori positif |

### Daftar Action

| Action | Deskripsi |
|--------|-----------|
| `ringkasan` | Ringkasan pendapatan, transaksi, item terjual, dan rata-rata nilai transaksi |
| `harian` | Rekap penjualan setiap tanggal dalam periode |
| `menu_terlaris` | Peringkat menu berdasarkan jumlah terjual dan pendapatan |
| `per_jam` | Rekap transaksi dan pendapatan berdasarkan jam pembayaran |
| `per_metode` | Rekap penjualan berdasarkan metode pembayaran |
| `per_kategori` | Rekap penjualan berdasarkan kategori menu |
| `dashboard` | Menggabungkan seluruh enam jenis laporan |

### Ketentuan Laporan

- Format tanggal wajib `YYYY-MM-DD` dan harus merupakan tanggal kalender yang valid.
- Tanggal awal tidak boleh melebihi tanggal akhir.
- Rentang periode maksimal 366 hari, termasuk tanggal awal dan akhir.
- Perhitungan tanggal dan jam menggunakan zona waktu WIB.
- Parameter `limit` dan `kategori_id` hanya berlaku pada action `menu_terlaris` dan bagian menu terlaris pada action `dashboard`.
- Seluruh nilai nominal menggunakan satuan rupiah.
- Total pendapatan menggunakan `pembayaran.total_bayar`, termasuk pajak 10%.
- Pendapatan menu dan kategori menggunakan subtotal item sebelum pajak.
- Pendapatan tidak sama dengan laba atau keuntungan bersih.

---

### 8.1 Ringkasan Penjualan

#### URL

`GET /admin/laporan.php?action=ringkasan&dari={tanggal}&sampai={tanggal}`

#### Deskripsi

Mengembalikan ringkasan penjualan pada periode yang dipilih beserta perbandingan terhadap periode sebelumnya dengan durasi yang sama.

#### Contoh Request

```bash
curl -X GET "http://localhost:8000/public/api/admin/laporan.php?action=ringkasan&dari=2026-12-01&sampai=2026-12-05" \
  -b "PHPSESSID=<session_id_admin>"
```

#### Respons Berhasil (200 OK)

```json
{
  "success": true,
  "message": "Laporan penjualan berhasil diambil.",
  "data": {
    "periode": {
      "dari": "2026-12-01",
      "sampai": "2026-12-05",
      "jumlah_hari": 5
    },
    "total_pendapatan": 88000,
    "jumlah_transaksi": 1,
    "item_terjual": 3,
    "rata_rata_nilai": 88000,
    "periode_sebelumnya": {
      "dari": "2026-11-26",
      "sampai": "2026-11-30",
      "total_pendapatan": 193600,
      "jumlah_transaksi": 4,
      "item_terjual": 7,
      "rata_rata_nilai": 48400
    },
    "perbandingan": {
      "total_pendapatan": {
        "selisih": -105600,
        "persen": -54.5
      },
      "jumlah_transaksi": {
        "selisih": -3,
        "persen": -75
      },
      "item_terjual": {
        "selisih": -4,
        "persen": -57.1
      },
      "rata_rata_nilai": {
        "selisih": 39600,
        "persen": 81.8
      }
    }
  }
}
```

#### Keterangan Field

| Field | Tipe | Keterangan |
|-------|------|------------|
| `periode` | object | Informasi rentang tanggal laporan |
| `total_pendapatan` | integer | Total pembayaran lunas termasuk pajak |
| `jumlah_transaksi` | integer | Jumlah transaksi lunas |
| `item_terjual` | integer | Total kuantitas item terjual |
| `rata_rata_nilai` | number | Rata-rata nilai per transaksi |
| `periode_sebelumnya` | object | Ringkasan periode pembanding |
| `perbandingan` | object | Selisih dan persentase perubahan setiap indikator |

> Jika nilai periode sebelumnya dan periode sekarang sama-sama nol, persentase bernilai `0`. Jika nilai sebelumnya nol tetapi nilai sekarang positif, persentase bernilai `null`.

---

### 8.2 Penjualan Harian

#### URL

`GET /admin/laporan.php?action=harian&dari={tanggal}&sampai={tanggal}`

#### Deskripsi

Mengembalikan rekap penjualan untuk setiap tanggal dalam periode. Tanggal tanpa transaksi tetap ditampilkan dengan nilai nol.

Cocok untuk grafik tren penjualan harian.

#### Contoh Request

```bash
curl -X GET "http://localhost:8000/public/api/admin/laporan.php?action=harian&dari=2026-12-01&sampai=2026-12-05" \
  -b "PHPSESSID=<session_id_admin>"
```

#### Struktur Data Respons (200 OK)

`data` berupa array objek dengan field berikut:

| Field | Tipe | Keterangan |
|-------|------|------------|
| `tanggal` | string | Tanggal penjualan (`YYYY-MM-DD`) |
| `jumlah_transaksi` | integer | Jumlah transaksi lunas |
| `item_terjual` | integer | Total kuantitas item terjual |
| `total_pendapatan` | integer | Total pembayaran lunas |

#### Contoh Respons

Contoh ilustrasi periode satu hari:

```json
{
  "success": true,
  "message": "Laporan penjualan berhasil diambil.",
  "data": [
    {
      "tanggal": "2026-12-01",
      "jumlah_transaksi": 1,
      "item_terjual": 3,
      "total_pendapatan": 88000
    }
  ]
}
```

---

### 8.3 Menu Terlaris

#### URL

`GET /admin/laporan.php?action=menu_terlaris&dari={tanggal}&sampai={tanggal}`

#### Deskripsi

Mengembalikan peringkat menu berdasarkan jumlah item terjual, kemudian berdasarkan pendapatan menu.

Menu dengan jumlah terjual dan pendapatan yang sama dapat memiliki peringkat yang sama.

#### Parameter Tambahan

| Parameter | Tipe | Default | Keterangan |
|-----------|------|---------|------------|
| `limit` | integer | `10` | Maksimal jumlah menu (1–100) |
| `kategori_id` | integer | - | Filter berdasarkan ID kategori |

#### Contoh Request

```bash
# Top 5 menu terlaris
curl -X GET "http://localhost:8000/public/api/admin/laporan.php?action=menu_terlaris&dari=2026-12-01&sampai=2026-12-05&limit=5" \
  -b "PHPSESSID=<session_id_admin>"

# Top 5 menu terlaris pada kategori ID 1
curl -X GET "http://localhost:8000/public/api/admin/laporan.php?action=menu_terlaris&dari=2026-12-01&sampai=2026-12-05&limit=5&kategori_id=1" \
  -b "PHPSESSID=<session_id_admin>"
```

#### Struktur Data Respons (200 OK)

`data` berupa array objek dengan field berikut:

| Field | Tipe | Keterangan |
|-------|------|------------|
| `menu_id` | integer | ID menu |
| `nama_menu` | string | Nama menu |
| `kategori` | string | Nama kategori |
| `total_terjual` | integer | Total kuantitas menu terjual |
| `pendapatan_menu` | integer | Total subtotal menu sebelum pajak |
| `peringkat` | integer | Peringkat menu |

#### Contoh Respons

```json
{
  "success": true,
  "message": "Laporan penjualan berhasil diambil.",
  "data": [
    {
      "menu_id": 1,
      "nama_menu": "Americano",
      "kategori": "Minuman",
      "total_terjual": 3,
      "pendapatan_menu": 60000,
      "peringkat": 1
    }
  ]
}
```

> Jika tidak terdapat penjualan yang sesuai dengan filter, `data` berupa array kosong.

---

### 8.4 Penjualan Per Jam

#### URL

`GET /admin/laporan.php?action=per_jam&dari={tanggal}&sampai={tanggal}`

#### Deskripsi

Mengembalikan rekap transaksi berdasarkan jam pembayaran selama periode yang dipilih.

Selalu menghasilkan 24 baris, mulai pukul 00:00 sampai 23:00, termasuk jam tanpa transaksi.

Cocok untuk mengetahui jam ramai penjualan.

#### Contoh Request

```bash
curl -X GET "http://localhost:8000/public/api/admin/laporan.php?action=per_jam&dari=2026-12-01&sampai=2026-12-05" \
  -b "PHPSESSID=<session_id_admin>"
```

#### Struktur Data Respons (200 OK)

| Field | Tipe | Keterangan |
|-------|------|------------|
| `jam` | integer | Jam pembayaran (0–23) |
| `label` | string | Label jam (`HH:00`) |
| `jumlah_transaksi` | integer | Jumlah transaksi lunas |
| `total_pendapatan` | integer | Total pembayaran lunas |

Contoh satu objek dalam array `data`:

```json
{
  "jam": 10,
  "label": "10:00",
  "jumlah_transaksi": 1,
  "total_pendapatan": 88000
}
```

---

### 8.5 Penjualan Per Metode Pembayaran

#### URL

`GET /admin/laporan.php?action=per_metode&dari={tanggal}&sampai={tanggal}`

#### Deskripsi

Mengembalikan rekap transaksi berdasarkan metode pembayaran, seperti tunai dan QRIS, beserta persentase kontribusinya.

#### Contoh Request

```bash
curl -X GET "http://localhost:8000/public/api/admin/laporan.php?action=per_metode&dari=2026-12-01&sampai=2026-12-05" \
  -b "PHPSESSID=<session_id_admin>"
```

#### Struktur Data Respons (200 OK)

| Field | Tipe | Keterangan |
|-------|------|------------|
| `metode` | string | Metode pembayaran (`tunai` atau `qris`) |
| `jumlah_transaksi` | integer | Jumlah transaksi lunas |
| `total_pendapatan` | integer | Total pembayaran lunas |
| `persen_transaksi` | number | Persentase jumlah transaksi |
| `persen_pendapatan` | number | Persentase pendapatan |

#### Contoh Respons

```json
{
  "success": true,
  "message": "Laporan penjualan berhasil diambil.",
  "data": [
    {
      "metode": "tunai",
      "jumlah_transaksi": 1,
      "total_pendapatan": 88000,
      "persen_transaksi": 100,
      "persen_pendapatan": 100
    }
  ]
}
```

> Metode tanpa transaksi lunas tidak ditampilkan. Jika tidak ada transaksi lunas, `data` berupa array kosong.

---

### 8.6 Penjualan Per Kategori

#### URL

`GET /admin/laporan.php?action=per_kategori&dari={tanggal}&sampai={tanggal}`

#### Deskripsi

Mengembalikan rekap penjualan berdasarkan kategori menu. Seluruh kategori tetap ditampilkan, termasuk kategori tanpa penjualan.

#### Contoh Request

```bash
curl -X GET "http://localhost:8000/public/api/admin/laporan.php?action=per_kategori&dari=2026-12-01&sampai=2026-12-05" \
  -b "PHPSESSID=<session_id_admin>"
```

#### Struktur Data Respons (200 OK)

| Field | Tipe | Keterangan |
|-------|------|------------|
| `kategori_id` | integer | ID kategori |
| `kategori` | string | Nama kategori |
| `item_terjual` | integer | Total kuantitas item terjual |
| `pendapatan_menu` | integer | Total subtotal item sebelum pajak |
| `persen_pendapatan` | number | Persentase pendapatan kategori terhadap total subtotal item |

Contoh satu objek dalam array `data`:

```json
{
  "kategori_id": 1,
  "kategori": "Minuman",
  "item_terjual": 3,
  "pendapatan_menu": 80000,
  "persen_pendapatan": 100
}
```

---

### 8.7 Dashboard Laporan

#### URL

`GET /admin/laporan.php?action=dashboard&dari={tanggal}&sampai={tanggal}`

#### Deskripsi

Mengembalikan seluruh jenis laporan penjualan dalam satu request. Direkomendasikan untuk pemuatan awal halaman dashboard laporan admin.

Action `dashboard` digunakan secara otomatis jika parameter `action` tidak dikirim.

#### Contoh Request

```bash
curl -X GET "http://localhost:8000/public/api/admin/laporan.php?action=dashboard&dari=2026-12-01&sampai=2026-12-05&limit=5" \
  -b "PHPSESSID=<session_id_admin>"
```

#### Struktur Data Respons (200 OK)

| Field | Tipe | Keterangan |
|-------|------|------------|
| `data.ringkasan` | object | Ringkasan penjualan (bagian 8.1) |
| `data.harian` | array | Penjualan harian (bagian 8.2) |
| `data.menu_terlaris` | array | Menu terlaris (bagian 8.3) |
| `data.per_jam` | array | Penjualan per jam (bagian 8.4) |
| `data.per_metode` | array | Penjualan per metode (bagian 8.5) |
| `data.per_kategori` | array | Penjualan per kategori (bagian 8.6) |

#### Contoh Integrasi Frontend

```javascript
async function ambilLaporan(dari, sampai) {
    const params = new URLSearchParams({
        action: 'dashboard',
        dari: dari,
        sampai: sampai,
        limit: '5'
    });

    const response = await fetch(
        `/public/api/admin/laporan.php?${params}`,
        {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json'
            }
        }
    );

    const result = await response.json();

    if (!response.ok || !result.success) {
        throw new Error(result.message);
    }

    return result.data;
}
```

---

### 8.8 Respons Error dan Validasi

| Kode | Kondisi |
|------|---------|
| `400` | Parameter tanggal kosong, format salah, tanggal tidak valid, rentang tanggal terbalik, rentang melebihi 366 hari, action tidak valid, limit tidak valid, atau kategori ID tidak valid |
| `401` | Belum login atau sesi berakhir |
| `403` | Role pengguna bukan admin |
| `405` | HTTP method selain GET |
| `500` | Kesalahan internal server |

#### Contoh Respons Error (400 Bad Request)

```json
{
  "success": false,
  "message": "Parameter dari dan sampai wajib diisi.",
  "data": null
}
```

#### Contoh Respons Error (405 Method Not Allowed)

```json
{
  "success": false,
  "message": "Method tidak diizinkan, gunakan GET.",
  "data": null
}
```

> Periode tanpa transaksi bukan merupakan error. Endpoint tetap mengembalikan HTTP `200` dengan nilai nol atau array kosong sesuai jenis laporan.

---

### 8.9 Pengujian API Laporan

Automated test tersedia pada:

- `tests/laporan_api_test.php`
- `tests/laporan_model_test.php`

Pengujian mencakup autentikasi, otorisasi role, action laporan, konsistensi respons, validasi parameter, HTTP method, dan filter laporan.

Jalankan pengujian menggunakan database khusus `quickbrew_test`.

PowerShell:

```powershell
$env:DB_NAME = "quickbrew_test"
php tests/laporan_api_test.php
php tests/jalankan_semua.php
Remove-Item Env:DB_NAME
```

Dokumentasi teknis pengolahan data laporan tersedia pada [LAPORAN_MODEL.md](LAPORAN_MODEL.md).

---

## 9. Endpoint Bahan Baku dan Restok (Kasir & Admin)

### Autentikasi

Endpoint hanya dapat diakses oleh staf dengan role `kasir` atau `admin`
yang memiliki session login aktif.

Request POST dan PATCH wajib menyertakan header:

- `Content-Type: application/json`
- `X-CSRF-Token: <token_csrf>`

Token CSRF diperoleh melalui action `dashboard` dan harus digunakan
dengan session login yang sama.

### URL

`/kasir/bahan.php`

Contoh base URL lokal:

`http://localhost:8000/public/api/kasir/bahan.php`

### Deskripsi

Endpoint untuk mengelola master bahan baku, memantau ketersediaan stok,
melakukan restok, dan melihat riwayat mutasi stok.

### Daftar Action

| Method | Action | Keterangan |
|--------|--------|------------|
| GET | `dashboard` | Mengambil seluruh data dashboard |
| GET | `list` | Mengambil daftar bahan baku |
| GET | `show` | Mengambil detail bahan baku |
| GET | `ringkasan` | Mengambil ringkasan status stok |
| GET | `mutasi` | Mengambil riwayat mutasi stok |
| POST | `create` | Menambahkan bahan baku |
| PATCH | `update` | Memperbarui metadata bahan baku |
| POST | `restok` | Menambahkan stok bahan baku |

Action default:

- GET: `dashboard`
- POST: `create`
- PATCH: `update`

### Ketentuan Batas Restok Harian

Batas restok berlaku untuk setiap bahan baku berdasarkan satuannya.

| Satuan | Batas Restok per Hari |
|--------|----------------------|
| `gram` | 5000 |
| `ml` | 5000 |
| `pcs` | 200 |
| `loyang` | 10 |

Ketentuan:

- Kuota dihitung berdasarkan akumulasi mutasi stok masuk pada hari berjalan.
- Perhitungan tanggal menggunakan zona waktu Asia/Jakarta (WIB).
- Stok awal bahan baku baru termasuk dalam kuota restok harian.
- Kuota kembali penuh pada pergantian tanggal.
- Sisa kuota tidak diakumulasikan ke hari berikutnya.
- Batas restok harian bukan batas maksimum penyimpanan stok.
- Pengurangan stok akibat penjualan tidak mengembalikan kuota restok.
- Mutasi opname dan koreksi tidak dihitung sebagai restok.
- Satuan bahan baku yang sudah terdaftar tidak dapat diubah.
- Stok tidak dapat diubah langsung melalui action update.
- Restok yang melebihi sisa kuota ditolak dengan HTTP 400.
- Perubahan stok dan pencatatan mutasi dilakukan dalam satu transaksi.
- Penguncian baris bahan baku menggunakan SELECT FOR UPDATE.

### Struktur Data Bahan Baku

| Field | Tipe | Keterangan |
|-------|------|------------|
| `id` | integer | ID bahan baku |
| `nama_bahan` | string | Nama bahan baku |
| `satuan` | string | gram, ml, pcs, atau loyang |
| `stok` | number | Stok saat ini |
| `stok_minimum` | number | Batas minimum stok |
| `aktif` | boolean | Status aktif bahan baku |
| `status` | string | tersedia, menipis, atau habis |
| `diperbarui_pada` | string | Waktu pembaruan terakhir |
| `batas_restok_harian` | number | Batas restok berdasarkan satuan |
| `restok_hari_ini` | number | Total stok masuk hari ini |
| `sisa_restok_harian` | number | Sisa kuota restok hari ini |

Ketentuan status stok:

- `tersedia`: bahan aktif dan stok lebih besar dari stok minimum.
- `menipis`: bahan aktif, stok lebih besar dari nol, dan stok kurang
  dari atau sama dengan stok minimum.
- `habis`: stok nol atau bahan tidak aktif.

---

### 9.1 Dashboard Bahan Baku

#### URL

`GET /kasir/bahan.php?action=dashboard`

#### Parameter Query

| Parameter | Tipe | Wajib | Keterangan |
|-----------|------|-------|------------|
| `hanya_aktif` | boolean | Tidak | Filter daftar bahan aktif, default false |
| `limit` | integer | Tidak | Jumlah mutasi terbaru, 1-200, default 50 |

Parameter hanya_aktif menerima nilai true, false, 1, atau 0.

Filter hanya_aktif hanya memengaruhi daftar bahan baku,
bukan ringkasan dan riwayat mutasi.

#### Struktur Respons (200 OK)

| Field | Tipe | Keterangan |
|-------|------|------------|
| `data.bahan_baku` | array | Daftar bahan baku |
| `data.ringkasan` | object | Ringkasan status stok |
| `data.mutasi` | array | Riwayat mutasi terbaru |
| `data.csrf_token` | string | Token CSRF untuk POST dan PATCH |

#### Contoh Respons

```json
{
  "success": true,
  "message": "Dashboard bahan baku berhasil diambil.",
  "data": {
    "bahan_baku": [
      {
        "id": 1,
        "nama_bahan": "Espresso Beans",
        "satuan": "gram",
        "stok": 3000,
        "stok_minimum": 200,
        "aktif": true,
        "status": "tersedia",
        "diperbarui_pada": "2026-12-05 10:00:00",
        "batas_restok_harian": 5000,
        "restok_hari_ini": 0,
        "sisa_restok_harian": 5000
      }
    ],
    "ringkasan": {
      "total": 1,
      "tersedia": 1,
      "menipis": 0,
      "habis": 0
    },
    "mutasi": [],
    "csrf_token": "<token_csrf>"
  }
}
```

Contoh di atas menggunakan data ilustrasi.

---

### 9.2 Daftar Bahan Baku

#### URL

`GET /kasir/bahan.php?action=list`

#### Parameter Query

| Parameter | Tipe | Wajib | Keterangan |
|-----------|------|-------|------------|
| `hanya_aktif` | boolean | Tidak | Filter bahan aktif, default false |

#### Contoh Request

```text
GET /kasir/bahan.php?action=list&hanya_aktif=true
```

#### Respons Berhasil (200 OK)

Field `data` berisi array bahan baku yang diurutkan berdasarkan nama.

---

### 9.3 Detail Bahan Baku

#### URL

`GET /kasir/bahan.php?action=show&id={id}`

#### Parameter Query

| Parameter | Tipe | Wajib | Keterangan |
|-----------|------|-------|------------|
| `id` | integer | Ya | ID bahan baku |

#### Contoh Respons (200 OK)

```json
{
  "success": true,
  "message": "Detail bahan baku berhasil diambil.",
  "data": {
    "id": 1,
    "nama_bahan": "Espresso Beans",
    "satuan": "gram",
    "stok": 3000,
    "stok_minimum": 200,
    "aktif": true,
    "status": "tersedia",
    "diperbarui_pada": "2026-12-05 10:00:00",
    "batas_restok_harian": 5000,
    "restok_hari_ini": 0,
    "sisa_restok_harian": 5000
  }
}
```

Jika bahan baku tidak ditemukan, endpoint mengembalikan HTTP 404.

---

### 9.4 Ringkasan Bahan Baku

#### URL

`GET /kasir/bahan.php?action=ringkasan`

#### Contoh Respons (200 OK)

```json
{
  "success": true,
  "message": "Ringkasan bahan baku berhasil diambil.",
  "data": {
    "total": 27,
    "tersedia": 25,
    "menipis": 1,
    "habis": 1
  }
}
```

Ringkasan mencakup seluruh bahan baku, termasuk bahan tidak aktif.

---

### 9.5 Riwayat Mutasi Stok

#### URL

`GET /kasir/bahan.php?action=mutasi`

#### Parameter Query

| Parameter | Tipe | Wajib | Keterangan |
|-----------|------|-------|------------|
| `id` | integer | Tidak | Filter ID bahan baku |
| `limit` | integer | Tidak | Jumlah data, 1-200, default 50 |

#### Contoh Request

```text
GET /kasir/bahan.php?action=mutasi&id=1&limit=10
```

#### Contoh Respons (200 OK)

```json
{
  "success": true,
  "message": "Riwayat mutasi berhasil diambil.",
  "data": [
    {
      "id": 1,
      "bahan_baku_id": 1,
      "nama_bahan": "Espresso Beans",
      "satuan": "gram",
      "jenis": "masuk",
      "perubahan": 1000,
      "stok_sebelum": 3000,
      "stok_sesudah": 4000,
      "pemesanan_id": null,
      "stok_opname_id": null,
      "pengguna_id": 1,
      "nama_pengguna": "Admin",
      "catatan": "Restok bahan masuk",
      "waktu": "2026-12-05 10:00:00"
    }
  ]
}
```

Jenis mutasi:

- `masuk`
- `keluar_penjualan`
- `opname`
- `koreksi`
- `rusak`

Riwayat diurutkan dari mutasi terbaru.

---

### 9.6 Tambah Bahan Baku

#### URL

`POST /kasir/bahan.php?action=create`

#### Request Body

| Field | Tipe | Wajib | Keterangan |
|-------|------|-------|------------|
| `nama_bahan` | string | Ya | Nama unik, maksimal 120 karakter |
| `satuan` | string | Ya | gram, ml, pcs, atau loyang |
| `stok` | number | Tidak | Stok awal, default 0 |
| `stok_minimum` | number | Tidak | Batas minimum, default 0 |
| `aktif` | boolean | Tidak | Status aktif, default true |

Stok awal dan stok minimum tidak boleh negatif.
Nilai stok maksimal memiliki dua angka desimal.

#### Contoh Request Body

```json
{
  "nama_bahan": "Bubuk Cokelat",
  "satuan": "gram",
  "stok": 1000,
  "stok_minimum": 200,
  "aktif": true
}
```

#### Contoh Respons (201 Created)

```json
{
  "success": true,
  "message": "Bahan baku berhasil ditambahkan.",
  "data": {
    "id": 28,
    "nama_bahan": "Bubuk Cokelat",
    "satuan": "gram",
    "stok": 1000,
    "stok_minimum": 200,
    "aktif": true,
    "status": "tersedia",
    "diperbarui_pada": "2026-12-05 10:00:00",
    "batas_restok_harian": 5000,
    "restok_hari_ini": 1000,
    "sisa_restok_harian": 4000
  }
}
```

Stok awal positif dicatat sebagai mutasi masuk.
Nama bahan baku duplikat ditolak dengan HTTP 409.

---

### 9.7 Perbarui Metadata Bahan Baku

#### URL

`PATCH /kasir/bahan.php?action=update&id={id}`

#### Request Body

| Field | Tipe | Wajib | Keterangan |
|-------|------|-------|------------|
| `nama_bahan` | string | Tidak | Nama unik, maksimal 120 karakter |
| `stok_minimum` | number | Tidak | Batas minimum stok |
| `aktif` | boolean | Tidak | Status aktif bahan baku |

Minimal satu field metadata harus dikirimkan.

Field satuan dapat dikirimkan jika nilainya sama dengan satuan
yang sudah tersimpan. Perubahan satuan tidak diizinkan.

Field stok tidak boleh dikirimkan melalui action update.

#### Contoh Request Body

```json
{
  "nama_bahan": "Bubuk Cokelat Premium",
  "stok_minimum": 300
}
```

#### Respons Berhasil (200 OK)

Field `data` berisi objek bahan baku terbaru.

Pesan respons:

`Bahan baku berhasil diperbarui.`

---

### 9.8 Restok Bahan Baku

#### URL

`POST /kasir/bahan.php?action=restok&id={id}`

#### Request Body

| Field | Tipe | Wajib | Keterangan |
|-------|------|-------|------------|
| `jumlah_tambah` | number | Ya | Lebih besar dari nol, maksimal dua desimal |
| `catatan` | string | Tidak | Maksimal 255 karakter, boleh null |

#### Contoh Request Body

```json
{
  "jumlah_tambah": 2500,
  "catatan": "Restok bahan dari supplier"
}
```

#### Contoh Respons (200 OK)

```json
{
  "success": true,
  "message": "Restok bahan baku berhasil.",
  "data": {
    "id": 28,
    "nama_bahan": "Bubuk Cokelat Premium",
    "satuan": "gram",
    "stok": 3500,
    "stok_minimum": 300,
    "aktif": true,
    "status": "tersedia",
    "diperbarui_pada": "2026-12-05 11:00:00",
    "batas_restok_harian": 5000,
    "restok_hari_ini": 3500,
    "sisa_restok_harian": 1500
  }
}
```

#### Contoh Restok Melebihi Kuota (400 Bad Request)

```json
{
  "success": false,
  "message": "Restok melebihi batas harian. Batas: 5000.00 gram, restok hari ini: 3500.00 gram, sisa kuota: 1500.00 gram.",
  "data": null
}
```

Request restok yang ditolak karena kuota tidak mencukupi
tidak mengubah stok dan tidak menghasilkan mutasi baru.

Setiap request restok yang berhasil merupakan transaksi baru.
Frontend tidak boleh mengirim ulang request secara otomatis
tanpa memastikan hasil transaksi sebelumnya.

---

### 9.9 Respons Error dan Validasi

| Kode | Kondisi |
|------|---------|
| `400` | Action, parameter, JSON, satuan, atau nilai input tidak valid; kuota restok tidak mencukupi |
| `401` | Belum login atau sesi berakhir |
| `403` | Role tidak diizinkan atau token CSRF tidak valid |
| `404` | Bahan baku tidak ditemukan |
| `405` | HTTP method tidak diizinkan atau method tidak sesuai dengan action perubahan data |
| `409` | Nama bahan baku sudah digunakan |
| `415` | Content-Type bukan application/json pada POST/PATCH |
| `500` | Kesalahan internal server |

#### Contoh Respons Error CSRF (403 Forbidden)

```json
{
  "success": false,
  "message": "Token CSRF tidak valid atau tidak tersedia.",
  "data": null
}
```

#### Contoh Respons Error Duplikat (409 Conflict)

```json
{
  "success": false,
  "message": "Nama bahan baku sudah digunakan.",
  "data": null
}
```

---

### 9.10 Contoh Integrasi Frontend

```javascript
const bahanApi = '/public/api/kasir/bahan.php';

let csrfToken = null;

async function ambilDashboardBahan() {
    const response = await fetch(
        `${bahanApi}?action=dashboard`,
        {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json'
            }
        }
    );

    const result = await response.json();

    if (!response.ok || !result.success) {
        throw new Error(result.message);
    }

    csrfToken = result.data.csrf_token;

    return result.data;
}

async function requestBahan(action, method, body, id = null) {
    if (!csrfToken) {
        await ambilDashboardBahan();
    }

    const params = new URLSearchParams({ action });

    if (id !== null) {
        params.set('id', String(id));
    }

    const response = await fetch(
        `${bahanApi}?${params}`,
        {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify(body)
        }
    );

    const result = await response.json();

    if (!response.ok || !result.success) {
        throw new Error(result.message);
    }

    return result.data;
}

// Tambah bahan baku.
async function tambahBahan(data) {
    return requestBahan('create', 'POST', data);
}

// Perbarui metadata bahan baku.
async function updateBahan(id, data) {
    return requestBahan('update', 'PATCH', data, id);
}

// Restok bahan baku.
async function restokBahan(id, jumlah, catatan = null) {
    return requestBahan(
        'restok',
        'POST',
        {
            jumlah_tambah: jumlah,
            catatan
        },
        id
    );
}
```

Frontend disarankan menampilkan informasi:

- Stok bahan baku saat ini.
- Status ketersediaan bahan baku.
- Batas restok harian.
- Total restok hari ini.
- Sisa kuota restok harian.
- Pesan validasi dari backend.

Jika sisa kuota nol, tombol restok dapat dinonaktifkan sampai
kuota tersedia kembali.

Informasi kuota perlu diperbarui setelah create atau restok.
Validasi backend tetap menjadi sumber keputusan akhir karena
kuota dapat berubah akibat transaksi staf lain.

---

### 9.11 Pengujian API Bahan Baku

Automated test tersedia pada:

- `tests/bahan_baku_api_test.php`
- `tests/bahan_baku_opname_test.php`

Pengujian mencakup:

- Autentikasi dan otorisasi.
- Validasi satuan bahan baku.
- Pembuatan bahan baku dan stok awal.
- Perubahan metadata.
- Akumulasi batas restok harian.
- Integritas riwayat mutasi.
- Endpoint GET.
- Validasi parameter dan HTTP method.
- Validasi token CSRF.
- Simulasi pergantian tanggal.

Jalankan pengujian menggunakan database khusus quickbrew_test.

PowerShell:

```powershell
$env:DB_NAME = "quickbrew_test"
php tests/bahan_baku_api_test.php
php tests/jalankan_semua.php
Remove-Item Env:DB_NAME
```

Hasil pengujian lokal (5 Desember 2026):

| Pengujian | Lulus | Gagal |
|-----------|-------|-------|
| API Bahan Baku | 65 | 0 |
| Regression Testing | 389 | 0 |

Regression testing mencakup 14 file pengujian dengan durasi
69,97 detik pada PHP 8.2.12.

Pengujian request POST dan PATCH dengan JSON valid juga dilakukan
secara manual melalui Postman. Pengujian konkurensi dengan dua
koneksi database terpisah belum tercakup.

Dokumentasi teknis model bahan baku dan stok opname tersedia pada
[STOK_BAHAN_OPNAME.md](STOK_BAHAN_OPNAME.md).
---

## 10. Endpoint Resep Menu dan Add-on (Kasir & Admin)

### Autentikasi

- Memerlukan session login staf yang valid.
- Dapat diakses oleh role `kasir` dan `admin`.
- Request PUT wajib menyertakan token CSRF melalui header
  `X-CSRF-Token`.
- Token CSRF dapat diperoleh melalui action `dashboard`.
- Request PUT menggunakan Content-Type `application/json`.

### URL

```text
/public/api/kasir/resep.php
```

### Deskripsi

Endpoint ini digunakan untuk melihat dan mengelola komposisi
bahan baku pada resep menu dan add-on.

Resep menentukan kebutuhan bahan baku per porsi yang digunakan
dalam perhitungan ketersediaan stok dan pemrosesan pesanan.

### Daftar Action

| Method | Action | Parameter Query | Deskripsi |
|--------|--------|-----------------|-----------|
| GET | `dashboard` | - | Dashboard resep lengkap |
| GET | `list_menu` | - | Daftar seluruh resep menu |
| GET | `show_menu` | `menu_id` | Detail resep satu menu |
| GET | `list_addon` | - | Daftar seluruh resep add-on |
| GET | `show_addon` | `addon_id` | Detail resep satu add-on |
| PUT | `update_menu` | `menu_id` | Mengganti komposisi resep menu |
| PUT | `update_addon` | `addon_id` | Mengganti komposisi resep add-on |

Action default untuk GET adalah `dashboard`.

Request PUT wajib menentukan action secara eksplisit.

### Ketentuan Pengelolaan Resep

1. Takaran resep menggunakan satuan dari master bahan baku.
2. Resep menu menggunakan takaran standar per porsi.
3. Ukuran S, M, dan L menggunakan resep dasar yang sama.
4. Kebutuhan bahan add-on dihitung secara terpisah dari
   resep dasar menu.
5. Request PUT mengganti seluruh komposisi resep sebelumnya.
6. Komposisi resep pada request PUT tidak boleh kosong.
7. Bahan baku tidak boleh duplikat dalam satu resep.
8. ID bahan baku harus berupa integer positif dan terdaftar
   pada master bahan baku.
9. Takaran harus berupa angka positif dengan maksimal
   dua angka desimal.
10. Batas teknis takaran adalah 99999999.99, sesuai tipe
    data NUMERIC(10,2) pada database.
11. Perubahan resep tidak langsung mengurangi stok bahan baku.
12. Perubahan resep tidak menghasilkan mutasi stok.
13. Bahan baku tidak aktif tetap dapat tercatat dalam resep,
    tetapi memengaruhi ketersediaan menu atau add-on.
14. Penyimpanan resep dilakukan secara transaksional.
15. Penyimpanan resep menu menggunakan row-level lock.
16. Penyimpanan resep add-on menggunakan transaction-level
    advisory lock untuk add-on yang sama.

Batas teknis takaran bukan batas operasional penggunaan bahan
baku per porsi.

### Struktur Data Resep Menu

| Field | Tipe | Deskripsi |
|-------|------|-----------|
| `menu_id` | integer | ID menu |
| `nama_menu` | string | Nama menu |
| `jumlah_bahan` | integer | Jumlah komponen bahan |
| `memiliki_resep` | boolean | Status keberadaan resep |
| `items` | array | Daftar komponen resep |

### Struktur Data Resep Add-on

| Field | Tipe | Deskripsi |
|-------|------|-----------|
| `addon_id` | string | ID add-on |
| `label` | string | Nama add-on |
| `price` | integer | Harga add-on |
| `tersedia` | boolean | Status ketersediaan add-on |
| `jumlah_bahan` | integer | Jumlah komponen bahan |
| `memiliki_resep` | boolean | Status keberadaan resep |
| `items` | array | Daftar komponen resep |

### Struktur Komponen Resep

| Field | Tipe | Deskripsi |
|-------|------|-----------|
| `id` | integer | ID baris komponen resep |
| `menu_id` | integer | ID menu, khusus resep menu |
| `addon_id` | string | ID add-on, khusus resep add-on |
| `label` | string | Nama add-on, khusus resep add-on |
| `price` | integer | Harga add-on, khusus resep add-on |
| `bahan_baku_id` | integer | ID bahan baku |
| `nama_bahan` | string | Nama bahan baku |
| `satuan` | string | Satuan bahan baku |
| `stok` | number | Stok bahan baku saat ini |
| `takaran` | number | Kebutuhan bahan per porsi |
| `aktif` | boolean | Status aktif bahan baku |

Seluruh ID, nama, stok, harga, dan takaran pada contoh respons
berikut merupakan ilustrasi. Nilai aktual mengikuti database
dan konfigurasi sistem.

---

### 10.1 Dashboard Resep

Menampilkan seluruh resep menu, resep add-on, master bahan
baku, dan token CSRF dalam satu request.

#### Request

```http
GET /public/api/kasir/resep.php?action=dashboard
```

#### Response (200 OK)

Contoh struktur respons yang disingkat:

```json
{
  "success": true,
  "message": "Dashboard resep berhasil diambil.",
  "data": {
    "resep_menu": [],
    "resep_addon": [],
    "bahan_baku": [],
    "csrf_token": "<csrf_token>"
  }
}
```

Keterangan:

- `resep_menu`: daftar menu beserta komposisi resep.
- `resep_addon`: daftar add-on beserta komposisi resep.
- `bahan_baku`: daftar master bahan baku.
- `csrf_token`: token untuk request perubahan data.

Struktur `bahan_baku` mengikuti struktur data pada endpoint
bahan baku dan restok.

Array pada contoh disingkat untuk memperlihatkan struktur
respons dashboard.

---

### 10.2 Daftar Resep Menu

Menampilkan seluruh menu, termasuk menu yang belum memiliki
komposisi resep.

#### Request

```http
GET /public/api/kasir/resep.php?action=list_menu
```

#### Response (200 OK)

```json
{
  "success": true,
  "message": "Daftar resep menu berhasil diambil.",
  "data": [
    {
      "menu_id": 1,
      "nama_menu": "Americano",
      "jumlah_bahan": 1,
      "memiliki_resep": true,
      "items": [
        {
          "id": 1,
          "menu_id": 1,
          "bahan_baku_id": 1,
          "nama_bahan": "Espresso Beans",
          "satuan": "gram",
          "stok": 3000,
          "takaran": 18,
          "aktif": true
        }
      ]
    }
  ]
}
```

Menu tanpa resep tetap ditampilkan dengan:

- `jumlah_bahan`: 0
- `memiliki_resep`: false
- `items`: []

---

### 10.3 Detail Resep Menu

Menampilkan komposisi resep berdasarkan ID menu.

#### Request

```http
GET /public/api/kasir/resep.php?action=show_menu&menu_id=1
```

#### Parameter Query

| Parameter | Tipe | Wajib | Deskripsi |
|-----------|------|-------|-----------|
| `menu_id` | integer | Ya | ID menu yang ingin ditampilkan |

#### Response (200 OK)

```json
{
  "success": true,
  "message": "Detail resep menu berhasil diambil.",
  "data": {
    "menu_id": 1,
    "nama_menu": "Americano",
    "jumlah_bahan": 1,
    "memiliki_resep": true,
    "items": [
      {
        "id": 1,
        "menu_id": 1,
        "bahan_baku_id": 1,
        "nama_bahan": "Espresso Beans",
        "satuan": "gram",
        "stok": 3000,
        "takaran": 18,
        "aktif": true
      }
    ]
  }
}
```

Jika menu tidak ditemukan, API mengembalikan HTTP 404.

---

### 10.4 Daftar Resep Add-on

Menampilkan seluruh add-on yang terdaftar pada konfigurasi
sistem beserta komposisi dan status ketersediaannya.

#### Request

```http
GET /public/api/kasir/resep.php?action=list_addon
```

#### Daftar ID Add-on

| ID | Nama |
|----|------|
| `extra-shot` | Extra Shot |
| `grass-jelly` | Grass Jelly |
| `boba` | Boba |

Daftar ID add-on mengikuti konfigurasi `customization_options()`.

#### Response (200 OK)

Contoh respons yang menampilkan satu add-on:

```json
{
  "success": true,
  "message": "Daftar resep add-on berhasil diambil.",
  "data": [
    {
      "addon_id": "extra-shot",
      "label": "Extra Shot",
      "price": 5000,
      "tersedia": true,
      "jumlah_bahan": 1,
      "memiliki_resep": true,
      "items": [
        {
          "id": 1,
          "addon_id": "extra-shot",
          "label": "Extra Shot",
          "price": 5000,
          "bahan_baku_id": 1,
          "nama_bahan": "Espresso Beans",
          "satuan": "gram",
          "stok": 3000,
          "takaran": 9,
          "aktif": true
        }
      ]
    }
  ]
}
```

Add-on dinyatakan tersedia apabila seluruh bahan pada
resepnya aktif dan stok setiap bahan mencukupi kebutuhan
satu porsi add-on.

Add-on tanpa komposisi resep mengikuti perilaku model yang
sudah ada, yaitu dianggap tersedia.

---

### 10.5 Detail Resep Add-on

Menampilkan komposisi resep berdasarkan ID add-on.

#### Request

```http
GET /public/api/kasir/resep.php?action=show_addon&addon_id=extra-shot
```

#### Parameter Query

| Parameter | Tipe | Wajib | Deskripsi |
|-----------|------|-------|-----------|
| `addon_id` | string | Ya | ID add-on pada konfigurasi sistem |

#### Response (200 OK)

```json
{
  "success": true,
  "message": "Detail resep add-on berhasil diambil.",
  "data": {
    "addon_id": "extra-shot",
    "label": "Extra Shot",
    "price": 5000,
    "tersedia": true,
    "jumlah_bahan": 1,
    "memiliki_resep": true,
    "items": [
      {
        "id": 1,
        "addon_id": "extra-shot",
        "label": "Extra Shot",
        "price": 5000,
        "bahan_baku_id": 1,
        "nama_bahan": "Espresso Beans",
        "satuan": "gram",
        "stok": 3000,
        "takaran": 9,
        "aktif": true
      }
    ]
  }
}
```

Jika ID add-on tidak terdaftar pada konfigurasi sistem,
API mengembalikan HTTP 400.

---

### 10.6 Perbarui Resep Menu

Mengganti seluruh komposisi resep pada menu tertentu.

#### Request

```http
PUT /public/api/kasir/resep.php?action=update_menu&menu_id=1
Content-Type: application/json
Accept: application/json
X-CSRF-Token: <csrf_token>
```

#### Request Body

```json
{
  "items": [
    {
      "bahan_baku_id": 1,
      "takaran": 20
    }
  ]
}
```

#### Parameter Body

| Field | Tipe | Wajib | Deskripsi |
|-------|------|-------|-----------|
| `items` | array | Ya | Seluruh komposisi resep baru |
| `items[].bahan_baku_id` | integer | Ya | ID bahan baku |
| `items[].takaran` | number | Ya | Takaran bahan per porsi |

#### Response (200 OK)

```json
{
  "success": true,
  "message": "Resep menu berhasil diperbarui.",
  "data": {
    "menu_id": 1,
    "nama_menu": "Americano",
    "jumlah_bahan": 1,
    "memiliki_resep": true,
    "items": [
      {
        "id": 101,
        "menu_id": 1,
        "bahan_baku_id": 1,
        "nama_bahan": "Espresso Beans",
        "satuan": "gram",
        "stok": 3000,
        "takaran": 20,
        "aktif": true
      }
    ]
  }
}
```

#### Ketentuan

- Request harus menyertakan seluruh komposisi resep.
- Komponen lama yang tidak disertakan akan dihapus.
- ID baris komponen resep dapat berubah setelah penyimpanan.
- Gunakan `bahan_baku_id` sebagai identitas bahan.
- Penyimpanan tidak mengubah stok bahan baku.
- Penyimpanan tidak mencatat mutasi stok.
- Jika validasi gagal, komposisi sebelumnya tidak berubah.

---

### 10.7 Perbarui Resep Add-on

Mengganti seluruh komposisi resep pada add-on tertentu.

#### Request

```http
PUT /public/api/kasir/resep.php?action=update_addon&addon_id=extra-shot
Content-Type: application/json
Accept: application/json
X-CSRF-Token: <csrf_token>
```

#### Request Body

```json
{
  "items": [
    {
      "bahan_baku_id": 1,
      "takaran": 10.5
    }
  ]
}
```

#### Parameter Body

| Field | Tipe | Wajib | Deskripsi |
|-------|------|-------|-----------|
| `items` | array | Ya | Seluruh komposisi resep add-on |
| `items[].bahan_baku_id` | integer | Ya | ID bahan baku |
| `items[].takaran` | number | Ya | Takaran bahan per porsi add-on |

#### Response (200 OK)

```json
{
  "success": true,
  "message": "Resep add-on berhasil diperbarui.",
  "data": {
    "addon_id": "extra-shot",
    "label": "Extra Shot",
    "price": 5000,
    "tersedia": true,
    "jumlah_bahan": 1,
    "memiliki_resep": true,
    "items": [
      {
        "id": 102,
        "addon_id": "extra-shot",
        "label": "Extra Shot",
        "price": 5000,
        "bahan_baku_id": 1,
        "nama_bahan": "Espresso Beans",
        "satuan": "gram",
        "stok": 3000,
        "takaran": 10.5,
        "aktif": true
      }
    ]
  }
}
```

#### Ketentuan

- ID add-on harus terdaftar pada konfigurasi sistem.
- Request mengganti seluruh komposisi resep add-on.
- Harga dan nama add-on tidak dapat diubah melalui endpoint ini.
- Perubahan resep tidak langsung mengurangi stok.
- Status ketersediaan dihitung berdasarkan komposisi terbaru.
- Penyimpanan resep add-on yang sama diserialisasi menggunakan
  transaction-level advisory lock PostgreSQL.

---

### 10.8 Respons Error dan Validasi

| Kode | Kondisi |
|------|---------|
| `400` | Action, parameter, ID, JSON, atau takaran tidak valid |
| `401` | Belum login atau sesi berakhir |
| `403` | Role tidak diizinkan atau token CSRF tidak valid |
| `404` | Menu tidak ditemukan |
| `405` | HTTP method tidak diizinkan atau tidak sesuai action |
| `409` | Konflik referensi data menu atau bahan baku |
| `415` | Content-Type bukan application/json pada PUT |
| `500` | Kesalahan internal server |

#### Contoh Error Komposisi Kosong (400 Bad Request)

```json
{
  "success": false,
  "message": "Items wajib berupa array dan minimal berisi satu bahan baku.",
  "data": null
}
```

#### Contoh Error Bahan Duplikat (400 Bad Request)

```json
{
  "success": false,
  "message": "Bahan baku tidak boleh duplikat dalam satu resep.",
  "data": null
}
```

#### Contoh Error Takaran (400 Bad Request)

```json
{
  "success": false,
  "message": "Takaran bahan baku maksimal dua angka desimal.",
  "data": null
}
```

#### Contoh Error CSRF (403 Forbidden)

```json
{
  "success": false,
  "message": "Token CSRF tidak valid atau tidak tersedia.",
  "data": null
}
```

#### Contoh Error Menu Tidak Ditemukan (404 Not Found)

```json
{
  "success": false,
  "message": "Menu tidak ditemukan.",
  "data": null
}
```

---

### 10.9 Contoh Integrasi Frontend

```javascript
const resepApi = '/public/api/kasir/resep.php';

let csrfTokenResep = null;

async function requestGetResep(action, params = {}) {
    const query = new URLSearchParams({
        action,
        ...params
    });

    const response = await fetch(
        `${resepApi}?${query}`,
        {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json'
            }
        }
    );

    const result = await response.json();

    if (!response.ok || !result.success) {
        throw new Error(result.message);
    }

    return result.data;
}

async function ambilDashboardResep() {
    const data = await requestGetResep('dashboard');

    csrfTokenResep = data.csrf_token;

    return data;
}

async function ambilDaftarResepMenu() {
    return requestGetResep('list_menu');
}

async function ambilDetailResepMenu(menuId) {
    return requestGetResep('show_menu', {
        menu_id: String(menuId)
    });
}

async function ambilDaftarResepAddon() {
    return requestGetResep('list_addon');
}

async function ambilDetailResepAddon(addonId) {
    return requestGetResep('show_addon', {
        addon_id: addonId
    });
}

async function simpanResep(action, params, items) {
    if (!csrfTokenResep) {
        await ambilDashboardResep();
    }

    const query = new URLSearchParams({
        action,
        ...params
    });

    const response = await fetch(
        `${resepApi}?${query}`,
        {
            method: 'PUT',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfTokenResep
            },
            body: JSON.stringify({
                items
            })
        }
    );

    const result = await response.json();

    if (!response.ok || !result.success) {
        throw new Error(result.message);
    }

    return result.data;
}

async function updateResepMenu(menuId, items) {
    return simpanResep(
        'update_menu',
        {
            menu_id: String(menuId)
        },
        items
    );
}

async function updateResepAddon(addonId, items) {
    return simpanResep(
        'update_addon',
        {
            addon_id: addonId
        },
        items
    );
}
```

#### Contoh Penggunaan

```javascript
// Mengambil dashboard.
const dashboard = await ambilDashboardResep();

// Mengambil detail resep menu.
const resepMenu = await ambilDetailResepMenu(1);

// Menyiapkan seluruh komposisi resep.
const items = resepMenu.items.map(item => ({
    bahan_baku_id: item.bahan_baku_id,
    takaran: item.takaran
}));

// Mengubah takaran salah satu komponen.
if (items.length > 0) {
    items[0].takaran = 20;

    // Menyimpan seluruh komposisi.
    await updateResepMenu(1, items);
}

// Memperbarui tampilan dashboard.
await ambilDashboardResep();
```

#### Rekomendasi Integrasi UI

Frontend disarankan menyediakan:

- Daftar menu dan add-on.
- Indikator menu yang belum memiliki resep.
- Daftar komposisi bahan baku.
- Pilihan bahan baku dari master bahan.
- Input takaran sesuai satuan bahan.
- Informasi stok bahan saat ini.
- Status ketersediaan add-on.
- Tombol tambah dan hapus komponen resep.
- Tombol simpan seluruh komposisi.
- Pesan validasi dari backend.

Frontend perlu mencegah pemilihan bahan yang sama lebih dari
satu kali dan menolak penyimpanan komposisi kosong.

Karena PUT mengganti seluruh komposisi, frontend harus
mengirim seluruh daftar bahan, bukan hanya bahan yang berubah.

Informasi resep dan ketersediaan perlu diperbarui setelah
penyimpanan berhasil.

Validasi backend tetap menjadi sumber keputusan akhir.

---

### 10.10 Pengujian API Resep Menu dan Add-on

Automated test tersedia pada:

- `tests/resep_menu_api_test.php`
- `tests/bahan_baku_opname_test.php`

Pengujian mencakup:

- Autentikasi dan otorisasi.
- Penyimpanan resep menu.
- Penggantian seluruh komposisi resep.
- Penyimpanan resep add-on.
- Validasi ID bahan baku.
- Validasi takaran.
- Penolakan bahan baku duplikat.
- Seluruh action GET.
- Validasi parameter dan HTTP method.
- Validasi Content-Type.
- Validasi token CSRF.
- Integritas stok bahan baku.
- Integritas riwayat mutasi.
- Agregasi kebutuhan bahan menu dan add-on.
- Ketersediaan bahan aktif dan tidak aktif.

Jalankan pengujian menggunakan database khusus quickbrew_test.

PowerShell:

```powershell
$env:DB_NAME = "quickbrew_test"
php tests/resep_menu_api_test.php
php tests/jalankan_semua.php
Remove-Item Env:DB_NAME -ErrorAction SilentlyContinue
```

Hasil pengujian lokal (6 Desember 2026):

| Pengujian | Hasil |
|-----------|-------|
| Automated Testing API Resep Menu dan Add-on | Lulus seluruhnya |
| Regression Testing | Lulus seluruhnya |

Pengujian manual melalui Postman mencakup request GET dan PUT,
validasi input, keamanan, serta integritas data.

Automated testing menggunakan transaksi rollback untuk
mengembalikan perubahan data pengujian.

Pengujian request PUT dengan JSON valid dilakukan secara
manual melalui Postman, sedangkan penyimpanan komposisi
pada automated testing diuji melalui model.

Pengujian konkurensi advisory lock dengan dua koneksi
database terpisah belum tercakup.

Dokumentasi teknis model bahan baku, resep, dan stok opname
tersedia pada [STOK_BAHAN_OPNAME.md](STOK_BAHAN_OPNAME.md).

---

## 11. API Stok Opname

API untuk membuat sesi opname, menyimpan hasil penghitungan
fisik, membatalkan sesi, dan menyesuaikan stok bahan baku.

- **Base endpoint:** `/public/api/kasir/opname.php`
- **Role:** Kasir dan Admin.
- **Autentikasi:** Session login staf.
- **Format:** JSON.
- **Header POST:** `Content-Type: application/json` dan
  `X-CSRF-Token`.

### Daftar Endpoint

| Method | Action | Parameter Query | Deskripsi |
|--------|--------|-----------------|-----------|
| GET | `dashboard` | `limit` (opsional) | Dashboard opname |
| GET | `list` | `limit` (opsional) | Riwayat sesi |
| GET | `show` | `id` | Detail sesi |
| POST | `create` | - | Membuat draft |
| POST | `save` | `id` | Menyimpan hasil hitung |
| POST | `cancel` | `id` | Membatalkan draft |
| POST | `complete` | `id` | Finalisasi opname |

Default action GET adalah `dashboard`.
Parameter `limit` memiliki nilai default 30 dengan rentang 1-100.

### 11.1 Dashboard Stok Opname

```http
GET /public/api/kasir/opname.php?action=dashboard
```

**Response (200 OK):**

```json
{
  "success": true,
  "message": "Dashboard stok opname berhasil diambil.",
  "data": {
    "draft_aktif": null,
    "riwayat": [],
    "jam_closed_order": "21:30",
    "csrf_token": "<csrf_token>"
  }
}
```

`draft_aktif` berisi detail sesi yang sedang berjalan atau null.
Token CSRF digunakan untuk seluruh request POST.

### 11.2 Daftar Sesi Stok Opname

```http
GET /public/api/kasir/opname.php?action=list&limit=30
```

**Response (200 OK):**

```json
{
  "success": true,
  "message": "Daftar stok opname berhasil diambil.",
  "data": [
    {
      "id": 1,
      "tanggal_opname": "2026-12-07",
      "pengguna_id": 2,
      "nama_pengguna": "Kasir",
      "status": "selesai",
      "catatan": "Opname akhir operasional",
      "dibuat_pada": "2026-12-07 21:30:00",
      "diselesaikan_pada": "2026-12-07 21:45:00",
      "jumlah_item": 27,
      "jumlah_terisi": 27,
      "jumlah_selisih": 1
    }
  ]
}
```

Status sesi terdiri dari `draft`, `selesai`, dan `batal`.

### 11.3 Detail Sesi Stok Opname

```http
GET /public/api/kasir/opname.php?action=show&id=1
```

**Response (200 OK):**

```json
{
  "success": true,
  "message": "Detail stok opname berhasil diambil.",
  "data": {
    "id": 1,
    "tanggal_opname": "2026-12-07",
    "pengguna_id": 2,
    "nama_pengguna": "Kasir",
    "status": "draft",
    "catatan": "Opname akhir operasional",
    "dibuat_pada": "2026-12-07 21:30:00",
    "diselesaikan_pada": null,
    "items": [
      {
        "id": 1,
        "stok_opname_id": 1,
        "bahan_baku_id": 1,
        "nama_bahan": "Espresso Beans",
        "satuan": "gram",
        "stok_sistem": 3000,
        "stok_fisik": 2900,
        "selisih": -100,
        "keterangan": "Selisih penghitungan"
      }
    ]
  }
}
```

Contoh respons disingkat menjadi satu item bahan.

`stok_fisik` dan `selisih` bernilai null jika bahan belum
dihitung. Nilai 0 merupakan hasil penghitungan yang valid.

### 11.4 Membuat Draft Stok Opname

```http
POST /public/api/kasir/opname.php?action=create
```

**Request Body:**

```json
{
  "catatan": "Opname akhir operasional",
  "tanggal_opname": "2026-12-07"
}
```

| Field | Tipe | Wajib | Keterangan |
|-------|------|-------|------------|
| `catatan` | string/null | Tidak | Maksimal 1000 karakter |
| `tanggal_opname` | string/null | Tidak | YYYY-MM-DD, default hari ini |

**Response (201 Created):**

Mengembalikan detail sesi dengan status `draft` dan
snapshot seluruh bahan baku aktif.

Struktur data mengikuti endpoint `show`.

**Ketentuan:**

- Request body `{}` diperbolehkan.
- Tanggal masa depan tidak diperbolehkan.
- Hanya satu draft yang dapat aktif dalam satu waktu.
- Pengguna pembuat sesi diambil dari session login.

### 11.5 Menyimpan Hasil Hitung Fisik

```http
POST /public/api/kasir/opname.php?action=save&id=1
```

**Request Body:**

```json
{
  "catatan": "Penghitungan tahap pertama",
  "items": [
    {
      "bahan_baku_id": 1,
      "stok_fisik": 2900.50,
      "keterangan": "Selisih penghitungan"
    }
  ]
}
```

| Field | Tipe | Wajib | Keterangan |
|-------|------|-------|------------|
| `catatan` | string/null | Tidak | Maksimal 1000 karakter |
| `items` | array | Kondisional | Daftar bahan yang diperbarui |
| `items[].bahan_baku_id` | integer | Ya | ID bahan dalam snapshot |
| `items[].stok_fisik` | number/null | Ya | Hasil penghitungan fisik |
| `items[].keterangan` | string/null | Tidak | Maksimal 255 karakter |

**Response (200 OK):**

Mengembalikan detail sesi terbaru dengan struktur
yang sama seperti endpoint `show`.

**Ketentuan:**

- Sesi harus berstatus draft.
- Minimal mengirim satu item atau field catatan.
- Penyimpanan dapat dilakukan secara parsial.
- ID bahan tidak boleh duplikat.
- Stok fisik berupa angka nonnegatif, maksimal dua desimal
  dan tidak melebihi 9999999999.99.
- Nilai null digunakan untuk mengosongkan hasil hitung.
- Catatan sesi yang tidak dikirim tetap dipertahankan.
- Keterangan item yang tidak dikirim pada item yang
  diperbarui akan menjadi null.
- Stok aktual dan mutasi belum berubah.

### 11.6 Membatalkan Stok Opname

```http
POST /public/api/kasir/opname.php?action=cancel&id=1
```

**Request Body:**

```json
{}
```

**Response (200 OK):**

Mengembalikan detail sesi dengan status `batal`.

Pembatalan hanya berlaku untuk sesi draft dan tidak
mengubah stok aktual maupun riwayat mutasi.

### 11.7 Menyelesaikan Stok Opname

```http
POST /public/api/kasir/opname.php?action=complete&id=1
```

**Request Body:**

```json
{}
```

**Response (200 OK):**

```json
{
  "success": true,
  "message": "Stok opname berhasil diselesaikan.",
  "data": {
    "ringkasan": {
      "opname_id": 1,
      "status": "selesai",
      "total_item": 27,
      "item_disesuaikan": 1
    },
    "opname": {}
  }
}
```

Objek `opname` pada contoh disingkat. Struktur aktual
mengikuti endpoint `show` dengan status `selesai`.

**Ketentuan:**

- Seluruh hasil hitung fisik harus sudah disimpan.
- Finalisasi ditolak jika stok aktual berbeda dari snapshot.
- Stok aktual disesuaikan dengan stok fisik.
- Mutasi jenis `opname` dibuat untuk bahan yang memiliki selisih.
- Mutasi opname tidak memengaruhi kuota restok harian.
- Sesi selesai atau batal tidak dapat diubah kembali.

### 11.8 Respons Error

| HTTP Status | Keterangan |
|-------------|------------|
| 400 | Parameter, JSON, atau input tidak valid |
| 401 | Belum login |
| 403 | Role atau token CSRF tidak valid |
| 404 | Sesi tidak ditemukan |
| 405 | HTTP method tidak sesuai |
| 409 | Konflik status, draft ganda, atau perubahan stok |
| 415 | Content-Type tidak sesuai |
| 500 | Kesalahan internal server |

Contoh konflik draft:

```json
{
  "success": false,
  "message": "Masih terdapat sesi stok opname berstatus draft.",
  "data": null
}
```

Jika terjadi konflik perubahan stok, pengguna perlu
membatalkan draft dan melakukan penghitungan ulang.

### 11.9 Pengujian

Automated testing:

- `tests/stok_opname_api_test.php`
- `tests/bahan_baku_opname_test.php`

Pengujian menggunakan database `quickbrew_test`.

Dokumentasi aturan bisnis, transaksi, dan mekanisme
stok opname tersedia pada
[STOK_BAHAN_OPNAME.md](STOK_BAHAN_OPNAME.md).

---

## 12. Endpoint Kustomisasi Menu (Admin)

### Autentikasi

- Menggunakan session login admin (`PHPSESSID`).
- Request PATCH wajib menyertakan header `X-CSRF-Token`.
- Content-Type untuk PATCH: `application/json`.

### URL

`/public/api/admin/kustomisasi.php`

### 12.1 Daftar Endpoint

| Method | Action | Parameter | Deskripsi |
|---|---|---|---|
| GET | list | - | Daftar seluruh grup dan opsi kustomisasi |
| GET | show | id | Detail opsi kustomisasi |
| GET | csrf | - | Mengambil token CSRF |
| PATCH | update | id | Mengubah harga atau status opsi |

Action default adalah `list`.

### 12.2 Grup Kustomisasi

| Grup | Pilihan Awal | Harga Tambahan Awal |
|---|---|---|
| size | S, M, L | Rp0, Rp3.000, Rp5.000 |
| type | Hot, Ice | Rp0 |
| sugar | Normal, Less, Extra Sugar | Rp0 |
| ice | Normal, Less, Extra Ice | Rp0 |
| addons | Extra Shot, Grass Jelly, Boba | Rp4.000, Rp3.000, Rp3.000 |

Harga dan status opsi disimpan di database.

### 12.3 Daftar dan Detail Kustomisasi

```http
GET /public/api/admin/kustomisasi.php?action=list
GET /public/api/admin/kustomisasi.php?action=show&id=size-m
```

Daftar admin mencakup opsi aktif dan nonaktif.

Contoh respons detail:

```json
{
  "success": true,
  "data": {
    "id": "size-m",
    "grup_kode": "size",
    "nilai": "M",
    "label": "M",
    "harga_tambahan": 3000,
    "aktif": true,
    "urutan": 2
  }
}
```

### 12.4 Perbarui Kustomisasi

```http
PATCH /public/api/admin/kustomisasi.php?action=update&id=size-m
Content-Type: application/json
X-CSRF-Token: TOKEN_CSRF
```

Contoh request body:

```json
{
  "harga_tambahan": 4500,
  "aktif": true
}
```

| Field | Tipe | Ketentuan |
|---|---|---|
| harga_tambahan | integer | Minimal 0 |
| aktif | boolean | true atau false |

Minimal satu field harus dikirim.

Harga tambahan hanya dapat diubah untuk ukuran dan add-on.
Grup size, type, sugar, dan ice wajib memiliki minimal satu opsi aktif.

### 12.5 Pengambilan Token CSRF

```http
GET /public/api/admin/kustomisasi.php?action=csrf
```

Token tersedia pada `data.csrf_token`.

### 12.6 Integrasi Pelanggan dan Checkout

- API menu pelanggan menyediakan `customization_options` pada respons.
- Hanya opsi aktif yang ditampilkan kepada pelanggan.
- Harga tambahan dihitung ulang oleh backend berdasarkan database.
- Checkout menolak opsi kustomisasi yang tidak aktif.
- Snapshot kustomisasi disimpan pada detail pesanan untuk menjaga histori harga.
- Resep add-on tetap dapat digunakan untuk transaksi yang sudah dibuat meskipun opsi dinonaktifkan.
- Kustomisasi berlaku secara global untuk kategori minuman.

### 12.7 Respons Error

| HTTP Status | Keterangan |
|---|---|
| 400 | Parameter atau JSON tidak valid |
| 401 | Belum login |
| 403 | Role tidak diizinkan atau CSRF tidak valid |
| 404 | Opsi tidak ditemukan |
| 405 | HTTP method tidak sesuai |
| 415 | Content-Type tidak didukung |
| 422 | Validasi data gagal |
| 500 | Kesalahan internal server |

### 12.8 Migrasi dan Pengujian

Migrasi database:

`SQL/migrations/007_kustomisasi_menu_dinamis.sql`

Pengujian otomatis:

`tests/kustomisasi_api_test.php`

Mencakup autentikasi, otorisasi, CSRF, validasi input, perubahan harga, penonaktifan opsi, perhitungan checkout, pembentukan snapshot, dan kebutuhan bahan baku.

---

## 13. Endpoint PostGIS Geofencing

Geofencing membatasi akses menu dan pembuatan pesanan berdasarkan lokasi pelanggan menggunakan PostGIS.

### 13.1 Daftar Endpoint

| Method | Endpoint | Akses | Fungsi |
|--------|----------|-------|--------|
| GET | `/pelanggan/lokasi.php` | Publik | Status verifikasi lokasi |
| POST | `/pelanggan/lokasi.php` | Publik | Verifikasi koordinat pelanggan |
| GET | `/admin/lokasi.php` | Admin | Pengaturan lokasi kafe |
| PUT | `/admin/lokasi.php` | Admin + CSRF | Perbarui lokasi kafe |

### 13.2 Status Verifikasi Lokasi

`GET /pelanggan/lokasi.php`

Field respons `data` berdasarkan kontrak backend:

| Field | Tipe | Keterangan |
|-------|------|------------|
| `geofence_enabled` | boolean | Status fitur geofencing |
| `verified` | boolean | Status verifikasi pelanggan |
| `nama_lokasi` | string | Nama lokasi kafe |
| `radius_meter` | number | Radius pemesanan |
| `jarak_meter` | number/null | Jarak pelanggan dari kafe |
| `redirect` | string/null | Tujuan redirect internal |

### 13.3 Verifikasi Lokasi Pelanggan

`POST /pelanggan/lokasi.php`

Header: `Content-Type: application/json`

Request body:

```json
{
  "latitude": -7.943972,
  "longitude": 112.614585
}
```

Respons berhasil (200):

```json
{
  "success": true,
  "message": "Lokasi berhasil diverifikasi.",
  "data": {
    "verified": true,
    "jarak_meter": 0,
    "radius_meter": 50,
    "nama_lokasi": "QuickBrew",
    "redirect": null
  }
}
```

Jika pelanggan berada di luar radius, API mengembalikan HTTP 403 dengan `data.kode` bernilai `diluar_radius`.

Ketentuan:

- Latitude: -90 sampai 90.
- Longitude: -180 sampai 180.
- Koordinat dikirim sebagai JSON number.
- Masa berlaku verifikasi: 30 menit sesuai kontrak backend.
- Rate limit: 30 percobaan per 5 menit per IP.

### 13.4 Pengaturan Lokasi Kafe

`GET /admin/lokasi.php`

Mengembalikan pengaturan lokasi kafe, termasuk koordinat, radius, sumber konfigurasi (`source`), dan status penguncian (`locked_by_env`).

`PUT /admin/lokasi.php`

Header:

- `Content-Type: application/json`
- `X-CSRF-Token: <token>`

Token CSRF dapat diperoleh melalui `/admin/menu.php?action=csrf`.

Request body:

```json
{
  "nama_lokasi": "QuickBrew",
  "latitude": -7.943972,
  "longitude": 112.614585,
  "radius_meter": 50
}
```

| Field | Tipe | Validasi |
|-------|------|----------|
| `nama_lokasi` | string | Wajib, maksimal 120 karakter |
| `latitude` | number / null | Kondisional | Latitude GPS pelanggan |
| `longitude` | number / null | Kondisional | Longitude GPS pelanggan |
| `radius_meter` | number | 5–5000 meter, default 50 |

Pada mode development, admin dapat memperbarui lokasi melalui API. Pada mode production, lokasi dikunci melalui konfigurasi `.env` dan perubahan ditolak dengan HTTP 403.

### 13.5 Integrasi Menu dan Checkout

- API menu mengembalikan HTTP 403 dengan `data.kode` bernilai `lokasi_belum_terverifikasi` apabila sesi verifikasi tidak valid.
- Validasi koordinat checkout ditangani oleh `CheckoutService`.
- Jika koordinat tidak dikirim, bernilai `null`, atau string kosong, checkout menggunakan sesi lokasi yang masih valid.
- Jika koordinat dikirim, kedua koordinat harus valid dan berada dalam radius kafe.
- Jika `GEOFENCE_ENABLED=false`, pemeriksaan koordinat dan sesi lokasi dilewati.- Penolakan lokasi saat checkout dikembalikan melalui HTTP 403 dan `errors.form`.
- Akses detail pesanan dengan token valid tidak memerlukan verifikasi lokasi.
- Ketika geofencing dinonaktifkan, guard lokasi tidak membatasi akses menu.

### 13.6 Respons Error

| Status | Keterangan |
|--------|------------|
| 400 | JSON tidak valid |
| 401 | Admin belum login |
| 403 | Lokasi ditolak, sesi tidak valid, role tidak sesuai, CSRF tidak valid, atau konfigurasi terkunci |
| 405 | Method tidak diizinkan |
| 415 | Content-Type tidak sesuai |
| 422 | Input tidak valid |
| 429 | Rate limit terlampaui |
| 500 | Kesalahan internal server |

## 13.7 Migrasi dan Pengujian

Migrasi database:

`SQL/migrations/008_postgis_geofencing.sql`

Pengujian otomatis:

| File | Lulus | Gagal |
|---|---:|---:|
| `tests/geofence_api_test.php` | 74 | 0 |
| `tests/geofence_postgis_test.php` | 20 | 0 |
| **Total** | **94** | **0** |

Pengujian mencakup verifikasi lokasi, batas radius, guard menu, validasi input, autentikasi, otorisasi, CSRF, rate limit, pengaturan lokasi admin, serta checkout saat geofencing aktif dan nonaktif.

Seluruh pengujian menggunakan database `quickbrew_test`.
---

## 14. Keamanan dan Konsistensi API

### 14.1 Security Headers

Seluruh 14 endpoint API menerapkan header keamanan melalui helper `kirim_header_keamanan()`.

| Header | Nilai | Fungsi |
|--------|-------|--------|
| `X-Frame-Options` | `SAMEORIGIN` | Mengurangi risiko clickjacking. |
| `X-Content-Type-Options` | `nosniff` | Mencegah browser menebak tipe konten. |
| `Referrer-Policy` | `strict-origin-when-cross-origin` | Membatasi informasi referrer. |
| `Permissions-Policy` | `camera=(), microphone=(), geolocation=()` | Membatasi akses fitur perangkat pada respons API. |
| `Cache-Control` | `no-store` | Mencegah penyimpanan cache respons API. |

### 14.2 HTTP Method

Pembacaan `$_SERVER['REQUEST_METHOD']` menggunakan fallback `GET` untuk mencegah undefined array key ketika dijalankan di luar konteks HTTP.

### 14.3 Sinkronisasi Session Pengguna

Ketika admin berhasil memperbarui nama atau username akunnya sendiri melalui API pengguna, data `$_SESSION['staf']` ikut diperbarui tanpa memerlukan login ulang.

Perubahan akun pengguna lain atau operasi update yang gagal tidak mengubah session admin.

### 14.4 Proteksi CSRF

Operasi perubahan data berikut wajib menyertakan header `X-CSRF-Token`.

| Endpoint | Method | Role |
|----------|--------|------|
| `/admin/pengguna.php` | POST | Admin |
| `/admin/pengguna.php?action=update&id=` | PUT | Admin |
| `/admin/pengguna.php?action=delete&id=` | DELETE | Admin |
| `/kasir/pemesanan.php?action=update&id=` | PUT/PATCH | Admin, Kasir |

Token divalidasi menggunakan helper `csrf_check()` berdasarkan session aktif.

Request tanpa token atau dengan token tidak valid ditolak dengan HTTP 403 dan pesan `Token CSRF tidak valid.`

Frontend owner dan kasir menggunakan token CSRF yang tersedia pada halaman masing-masing.

### 14.5 Pengujian

File pengujian: `tests/api_hardening_test.php`.

| Skenario | Jumlah |
|----------|-------:|
| Security headers | 14 |
| Cache control | 14 |
| Sinkronisasi session pengguna | 4 |
| Proteksi CSRF | 15 |
| **Total** | **47** |

Menjalankan pengujian melalui PowerShell:

```powershell
$env:DB_NAME = "quickbrew_test"
php tests/api_hardening_test.php
php tests/jalankan_semua.php
Remove-Item Env:DB_NAME -ErrorAction SilentlyContinue
```

Pengujian menggunakan database `quickbrew_test` dan akun sementara yang dihapus setelah pengujian selesai.

---

## 15. Healthcheck API

Endpoint untuk memeriksa kesiapan aplikasi dan konektivitas database PostgreSQL.

`GET /api/health.php`

Tidak memerlukan autentikasi maupun token CSRF.

### 15.1 Respons Berhasil

HTTP 200 OK

```json
{
  "success": true,
  "message": "Service tersedia.",
  "data": {
    "status": "healthy",
    "database": "connected"
  }
}
```

### 15.2 Respons Error

| Status | Keterangan |
|--------|------------|
| 405 | HTTP method tidak didukung |
| 503 | Database tidak tersedia |

Detail kesalahan database tidak ditampilkan kepada client.

### 15.3 Deployment

Healthcheck Path pada Railway:

`/api/health.php`

### 15.4 Pengujian

File pengujian: `tests/healthcheck_api_test.php`.

| Skenario | Jumlah |
|----------|-------:|
| Database tersedia | 7 |
| Validasi HTTP method | 8 |
| Database tidak tersedia | 6 |
| **Total** | **21** |

Pengujian tidak mengubah data maupun menghentikan PostgreSQL.

---

## 16. Keamanan Session Staf

### 16.1 Validasi Pembaruan Pengguna

- Hasil `PenggunaModel::ubah()` diperiksa sebelum mengirim respons sukses.
- Jika pengguna tidak ditemukan, server mengembalikan HTTP 404.
- Session diperbarui hanya setelah perubahan database berhasil.
- Session ID diregenerasi ketika admin mengganti password akunnya sendiri.

### 16.2 Revalidasi Session

Helper `revalidasi_session_staf()` memeriksa data pengguna pada database melalui guard `wajib_staf()` dan `wajib_role_api()`.

| Kondisi | Perilaku |
|---|---|
| Akun masih valid | Akses sesuai role |
| Nama atau username berubah | Session disinkronkan |
| Role berubah | Hak akses mengikuti database |
| Akun dihapus | Session staf dibersihkan |
| Akun tidak ditemukan | HTTP 401 pada API |
| Role tidak diizinkan | HTTP 403 |
| Database bermasalah | Akses ditolak |

### 16.3 Pengujian

Pengujian revalidasi session dilakukan melalui `tests/revalidasi_session_test.php`.

```powershell
$env:DB_NAME = "quickbrew_test"
php tests/revalidasi_session_test.php
php tests/jalankan_semua.php
Remove-Item Env:DB_NAME -ErrorAction SilentlyContinue
```

Pengujian mencakup sinkronisasi data pengguna, perubahan role, manipulasi role session, dan penghapusan akun aktif.

Revalidasi belum mencabut session pada perangkat lain ketika password pengguna berubah.

---

## 17. Ekspor Laporan Penjualan Owner

Ekspor PDF dan Excel menggunakan endpoint JSON laporan Owner yang sudah tersedia.

### Endpoint

`GET /?page=owner-laporan&ajax=1`

Akses: Admin/Owner.

| Parameter | Tipe | Keterangan |
|---|---|---|
| dari | string | Tanggal awal (YYYY-MM-DD) |
| sampai | string | Tanggal akhir (YYYY-MM-DD) |
| export | string | Opsional, isi 1 untuk mengambil seluruh transaksi |

### Perilaku

- Laporan biasa menampilkan maksimal 100 transaksi.
- Mode ekspor mengambil seluruh transaksi pada periode terpilih.
- Periode ekspor maksimal 31 hari.
- Ekspor selalu mengambil data terbaru dari server.
- Struktur respons JSON tetap sama.

### HTTP Status

| Status | Keterangan |
|---|---|
| 200 | Berhasil mengambil laporan |
| 400 | Periode ekspor melebihi batas |
| 401 | Belum login |
| 403 | Role tidak diizinkan |

### Pengujian

```powershell
$env:DB_NAME = "quickbrew_test"
php tests/ekspor_laporan_test.php
Remove-Item Env:DB_NAME -ErrorAction SilentlyContinue
```

Pengujian mencakup otorisasi, kelengkapan transaksi, konsistensi ringkasan, dan batas periode ekspor.

---

## 18. Perbaikan Filter dan Paginasi Antrean Kasir

Filter tanggal, status, pencarian, dan paginasi antrean kasir dilakukan langsung melalui query database.

### Perubahan

- Filter tanggal diterapkan sebelum LIMIT dan OFFSET.
- Jumlah transaksi tidak lagi terbatas pada 100 pesanan global.
- Jumlah pesanan per status dihitung berdasarkan tanggal terpilih.
- Statistik pembayaran dan pendapatan hari ini tetap menggunakan data pembayaran hari berjalan.
- Struktur respons dan endpoint tidak berubah.

### Pengujian

Pengujian tambahan pada `tests/filter_tanggal_pesanan_test.php` mencakup 250 pesanan dummy, filter tanggal, paginasi, pencarian, status, dan konsistensi ringkasan.

---

## 19. Penyelarasan Keamanan API Auth

Keamanan autentikasi API diselaraskan dengan autentikasi halaman web.

### Perubahan

- Password default `password` ditolak pada mode production.
- Session ID dan token CSRF diperbarui setelah login berhasil.
- API logout mewajibkan token CSRF yang valid.
- Logout menghapus seluruh session dan cookie sesi.
- Endpoint `me` melakukan revalidasi akun terhadap database.

### Kontrak API

| Endpoint | Perubahan |
|---|---|
| POST `/api/auth.php?action=login` | Menambahkan `data.csrf_token` pada respons berhasil |
| POST `/api/auth.php?action=logout` | Mewajibkan header `X-CSRF-Token` |
| GET `/api/auth.php?action=me` | Mengembalikan HTTP 401 apabila akun tidak valid |

### Pengujian

Pengujian keamanan autentikasi diperbarui pada `tests/auth_staf_test.php`.

Tidak terdapat perubahan skema database maupun alur login dan logout halaman web.

---

## 20. Pembatasan Riwayat API Kasir

Akses riwayat pesanan kasir dibatasi maksimal 14 hari kalender, termasuk hari ini, berdasarkan zona waktu Asia/Jakarta.

### Ketentuan Akses

| Akses | Kasir | Owner |
|---|---|---|
| Daftar pesanan 14 hari terakhir | Diizinkan | Diizinkan |
| Daftar pesanan lebih dari 14 hari | Ditolak | Diizinkan |
| Detail pesanan lebih dari 14 hari | Ditolak | Diizinkan |
| Ubah status pesanan lebih dari 14 hari | Ditolak | Diizinkan |

### Perubahan API

- Pembatasan diterapkan pada method `index()`, `list()`, `show()`, dan `updateStatus()`.
- API mengembalikan HTTP 403 apabila kasir mengakses pesanan di luar batas riwayat.
- Parameter tanggal tidak valid atau melebihi hari ini mengembalikan HTTP 400.
- Daftar pesanan kasir tanpa parameter tanggal menggunakan tanggal hari ini.
- Owner tetap dapat mengakses seluruh riwayat pesanan.

### Pengujian

Menambahkan 16 skenario pengujian pada `tests/filter_tanggal_pesanan_test.php`.

Tidak terdapat perubahan skema database maupun endpoint baru.