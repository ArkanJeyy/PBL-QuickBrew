# Dokumentasi API QuickBrew (Bahasa Indonesia)

**Base URL**: `http://localhost:8000/public/api`

Dokumentasi ini menjelaskan semua endpoint API yang tersedia. 

---

## 1. Endpoint Menu

### URL
`GET /pelanggan/menu.php`

### Deskripsi
Mengembalikan data menu *aktif* dalam format JSON. Mendukung filter berdasarkan **ID** atau **kategori**.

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
| `405` | Metode selain GET | ```json {"success":false,"message":"Method tidak diizinkan.","data":null}``` |
| `500` | Kesalahan server (mis. DB tidak terhubung) | ```json {"success":false,"message":"Terjadi kesalahan pada server.","data":null}``` |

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

**Base URL**: `http://localhost:8000/public/api/admin/menu.php`

Endpoint ini digunakan untuk operasi CRUD manajemen data menu oleh **Admin**. Seluruh endpoint dilindungi oleh guard `wajib_admin_api()` yang mewajibkan sesi login staf aktif dengan role `admin` (melalui `POST /auth.php?action=login`) atau header `Authorization: Bearer <token>`.

> Jika diakses tanpa autentikasi atau oleh akun selain `admin` (misalnya `kasir`), server akan menolak permintaan dengan status **403 Forbidden**:
> ```json
> {
>   "success": false,
>   "message": "Akses ditolak. Hanya admin yang dapat mengakses endpoint ini.",
>   "data": null
> }
> ```

---

### 5.1 Daftar Semua Menu

#### URL
`GET /admin/menu.php`

#### Deskripsi
Mengembalikan seluruh daftar menu yang tersimpan di database untuk keperluan pengelolaan admin.

#### Contoh Request
```bash
curl -X GET "http://localhost:8000/public/api/admin/menu.php" \
  -b "PHPSESSID=<session_id_admin>"
```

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
      "description": "Espresso dengan air dan es, memiliki rasa kopi yang ringan dan menyegarkan.",
      "status": "available",
      "stock": 50,
      "active": true,
      "category": "minuman",
      "image": "images/menu/americano.png",
      "dim": false,
      "customizable": true
    }
  ]
}
```

#### Respons Error
| Kode | Kondisi | Contoh Body |
|---|---|---|
| `403` | Bukan role `admin` atau belum login | `{"success": false, "message": "Akses ditolak. Hanya admin yang dapat mengakses endpoint ini.", "data": null}` |
| `500` | Kesalahan server | `{"success": false, "message": "Terjadi kesalahan pada server.", "data": null}` |

---

### 5.2 Detail Satu Menu

#### URL
`GET /admin/menu.php?action=show&id={id}`

#### Deskripsi
Mengembalikan detail satu item menu berdasarkan ID menu.

#### Parameter Query
| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `action` | string | ✅ | Harus bernilai `show` |
| `id` | integer | ✅ | ID menu yang ingin dilihat |

#### Contoh Request
```bash
curl -X GET "http://localhost:8000/public/api/admin/menu.php?action=show&id=1" \
  -b "PHPSESSID=<session_id_admin>"
```

#### Respons Berhasil (200 OK)
```json
{
  "success": true,
  "message": "Detail menu berhasil diambil.",
  "data": {
    "id": 1,
    "name": "Americano",
    "price": 20000,
    "description": "Espresso dengan air dan es, memiliki rasa kopi yang ringan dan menyegarkan.",
    "status": "available",
    "stock": 50,
    "active": true,
    "category": "minuman",
    "image": "images/menu/americano.png",
    "dim": false,
    "customizable": true
  }
}
```

#### Respons Error
| Kode | Kondisi | Contoh Body |
|---|---|---|
| `400` | Parameter `id` tidak valid | `{"success": false, "message": "Parameter id tidak valid.", "data": null}` |
| `403` | Bukan role `admin` atau belum login | `{"success": false, "message": "Akses ditolak. Hanya admin yang dapat mengakses endpoint ini.", "data": null}` |
| `404` | Menu tidak ditemukan | `{"success": false, "message": "Menu tidak ditemukan.", "data": null}` |
| `500` | Kesalahan server | `{"success": false, "message": "Terjadi kesalahan pada server.", "data": null}` |

---

### 5.3 Tambah Menu Baru

#### URL
`POST /admin/menu.php?action=store`

#### Deskripsi
Menambahkan item menu baru ke database.

#### Parameter Query
| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `action` | string | ✅ | Harus bernilai `store` |

#### Request Body (JSON)
| Field | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `name` | string | ✅ | Nama menu |
| `price` | integer | ✅ | Harga menu dalam Rupiah |
| `category` | string | ✅ | Slug atau nama kategori (`minuman`, `makanan`, `dessert`) |
| `description` | string | ❌ | Deskripsi singkat menu |
| `image` | string | ❌ | Nama file gambar menu (misal: `"kopi-hitam.png"`) |
| `stock` | integer | ❌ | Jumlah stok awal (default: `0`) |
| `active` | boolean | ❌ | Status ketersediaan menu (default: `true`) |

#### Contoh Request
```bash
curl -X POST "http://localhost:8000/public/api/admin/menu.php?action=store" \
  -H "Content-Type: application/json" \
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

#### Respons Error
| Kode | Kondisi | Contoh Body |
|---|---|---|
| `400` | Kategori tidak ditemukan | `{"success": false, "message": "Kategori 'snack' tidak ditemukan.", "data": null}` |
| `403` | Bukan role `admin` atau belum login | `{"success": false, "message": "Akses ditolak. Hanya admin yang dapat mengakses endpoint ini.", "data": null}` |
| `405` | Method bukan POST | `{"success": false, "message": "Method tidak diizinkan, gunakan POST.", "data": null}` |
| `422` | Field wajib (`name`, `price`, `category`) kosong | `{"success": false, "message": "Field 'name' wajib diisi.", "data": null}` |
| `500` | Kesalahan server | `{"success": false, "message": "Terjadi kesalahan pada server.", "data": null}` |

---

### 5.4 Perbarui Data Menu

#### URL
`PUT /admin/menu.php?action=update&id={id}`  
*(atau `PATCH /admin/menu.php?action=update&id={id}`)*

#### Deskripsi
Memperbarui sebagian atau seluruh data menu yang sudah ada berdasarkan ID menu.

#### Parameter Query
| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `action` | string | ✅ | Harus bernilai `update` |
| `id` | integer | ✅ | ID menu yang akan diperbarui |

#### Request Body (JSON — Opsional/Parsial)
| Field | Tipe | Keterangan |
|---|---|---|
| `name` | string | Nama menu baru |
| `price` | integer | Harga menu baru |
| `category` | string | Slug kategori baru (`minuman`, `makanan`, `dessert`) |
| `description` | string | Deskripsi menu baru |
| `image` | string | Nama file gambar baru |
| `stock` | integer | Jumlah stok terbaru |
| `active` | boolean | Status aktif menu (`true` / `false`) |

#### Contoh Request
```bash
curl -X PUT "http://localhost:8000/public/api/admin/menu.php?action=update&id=29" \
  -H "Content-Type: application/json" \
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

#### Respons Error
| Kode | Kondisi | Contoh Body |
|---|---|---|
| `400` | Parameter `id` tidak valid / kategori tidak ditemukan | `{"success": false, "message": "Parameter id tidak valid.", "data": null}` |
| `403` | Bukan role `admin` atau belum login | `{"success": false, "message": "Akses ditolak. Hanya admin yang dapat mengakses endpoint ini.", "data": null}` |
| `405` | Method bukan PUT/PATCH | `{"success": false, "message": "Method tidak diizinkan, gunakan PUT/PATCH.", "data": null}` |
| `422` | Body kosong atau tidak ada field valid | `{"success": false, "message": "Tidak ada data untuk diupdate.", "data": null}` |
| `500` | Kesalahan server | `{"success": false, "message": "Terjadi kesalahan pada server.", "data": null}` |

---

### 5.5 Hapus Menu

#### URL
`DELETE /admin/menu.php?action=delete&id={id}`

#### Deskripsi
Menghapus item menu dari database berdasarkan ID menu.

#### Parameter Query
| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `action` | string | ✅ | Harus bernilai `delete` |
| `id` | integer | ✅ | ID menu yang akan dihapus |

#### Contoh Request
```bash
curl -X DELETE "http://localhost:8000/public/api/admin/menu.php?action=delete&id=29" \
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

#### Respons Error
| Kode | Kondisi | Contoh Body |
|---|---|---|
| `400` | Parameter `id` tidak valid | `{"success": false, "message": "Parameter id tidak valid.", "data": null}` |
| `403` | Bukan role `admin` atau belum login | `{"success": false, "message": "Akses ditolak. Hanya admin yang dapat mengakses endpoint ini.", "data": null}` |
| `405` | Method bukan DELETE | `{"success": false, "message": "Method tidak diizinkan, gunakan DELETE.", "data": null}` |
| `500` | Kesalahan server (misal menu masih terikat relasi pesanan) | `{"success": false, "message": "Terjadi kesalahan pada server.", "data": null}` |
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
