# DNZ-ECOM — Sistem E-Commerce DNZ Ban & Sparepart Motor

Implementasi dari dokumen SDD kelompok **Ikhlas Digital** 
Aplikasi web e-commerce ban dan sparepart motor: PHP 8 + MySQL + HTML/CSS/JS.

**Anggota:** Muhammad Boby Ramadhani · Fadhil Abrar Faiq · Ahmad Qodhil Khusain · Aditya Wahyu Aji Pangestu · Muhammad Faiz Fahrizal
**Dosen pengampu:** Tri Listyorini

Implementasi SDD kelompok Ikhlas Digital (IFE303): PHP 8.3 (tanpa framework) + MySQL 8 + front-end responsif (HTML/CSS/JS).
Dapat dipasang di HP sebagai aplikasi (PWA) atau dibungkus menjadi APK (lihat bagian akhir).

---

## Cara menjalankan

**Kebutuhan:** XAMPP (PHP 8.1+ dan MySQL) dan Git.

1. **Clone proyek**
   ```bash
   git clone https://github.com/qodhilkhusain-lab/CV_IKHLASDIGITAL.git
   cd CV_IKHLASDIGITAL
   ```
2. **Nyalakan MySQL** di XAMPP Control Panel (klik Start pada MySQL).
3. **Impor database:** buka http://localhost/phpmyadmin → tab **Import** → pilih `database/dnzban_db.sql` → **Import**.
4. **Buat file `.env`:**
   ```bash
   cp .env.example .env
   ```
   Lalu ubah isinya menjadi:
   ```
   DB_HOST=127.0.0.1
   DB_NAME=dnzban_db
   DB_USER=root
   DB_PASS=
   JWT_SECRET=teks-acak-bebas-yang-panjang
   MIDTRANS_SERVER_KEY=
   MIDTRANS_IS_PRODUCTION=false
   ```
5. **Jalankan server** (dari folder proyek):
   ```bash
   # macOS
   /Applications/XAMPP/xamppfiles/bin/php -S 127.0.0.1:8080 -t public public/router.php
   # Windows
   C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public public/router.php
   ```
6. **Buka** http://127.0.0.1:8080

> Jika muncul "Terjadi kesalahan pada server": pastikan MySQL sudah Start dan `.env` sudah dibuat dan disimpan.

---

## Akun demo

Kata sandi semua akun: `password123`

| Peran | Email |
|---|---|
| Konsumen | `budi@mail.com` |
| Admin Toko | `admin@dnzban.com` |
| Pemilik Toko | `owner@dnzban.com` |

---

## Alur yang bisa dicek (3 menit)

1. **Konsumen** (`budi@mail.com`): cari/filter produk di katalog → **+ Keranjang** → **Keranjang** → **Checkout** → **Buat Pesanan & Bayar** → klik **Simulasikan Berhasil** (pembayaran memakai mode simulasi Midtrans).
2. **Admin Toko** (`admin@dnzban.com`): menu **Kelola Pesanan** → klik **Proses**, lalu **Kirim**. Menu **Kelola Produk** untuk tambah/ubah produk, stok, dan unggah foto.
3. **Konsumen** lagi: menu **Pesanan Saya** → klik **Pesanan Diterima** setelah status DIKIRIM.
4. **Pemilik Toko** (`owner@dnzban.com`): lihat ringkasan penjualan, klik **Simpan Laporan**, lalu unduh **CSV** atau **PDF**.

---

## Kesesuaian dengan SDD

| Bagian SDD | Lokasi di proyek |
|---|---|
| Bab IV Desain Basis Data (DDL) | `database/dnzban_db.sql` (13 tabel) |
| Bab V Layar WF-01 s.d. WF-08 | `public/assets/app.js` dan `public/assets/style.css` |
| Bab VII API Internal | `app/api.php` (endpoint `/api/v1/...`) |
| Keamanan integrasi (hash sandi, JWT, RBAC, webhook) | `app/bootstrap.php` dan `app/api.php` |
| Contoh deployment Nginx | `docs/nginx.conf` |
| Tangkapan layar hasil uji | `docs/screens/` |

**Aturan bisnis yang diterapkan:** harga satuan pesanan dikunci saat checkout · stok berkurang saat checkout dan kembali jika pesanan dibatalkan · pesanan hanya bisa DIPROSES/DIKIRIM jika pembayaran BERHASIL · status tidak bisa mundur (DIPESAN → DIPROSES → DIKIRIM → SELESAI).

**Catatan:** pembayaran berjalan di mode simulasi (tanpa Server Key Midtrans). Untuk Midtrans asli, isi `MIDTRANS_SERVER_KEY` di `.env`.

## Struktur
```
app/bootstrap.php   config .env, PDO, JWT HS256, RBAC, helper
app/api.php         seluruh endpoint REST /api/v1 + router
database/dnzban_db.sql   DDL Bab 4.4 + data contoh
public/             web root: index.html, assets/style.css, assets/app.js, storage/products/
docs/screens/       tangkapan layar WF-01 s.d. WF-08 (hasil uji)
docs/nginx.conf     contoh deployment
```

## Menjalankan (pengembangan)
```bash
mysql -u root -p < database/dnzban_db.sql
mysql -u root -p -e "CREATE USER 'dnz'@'localhost' IDENTIFIED BY 'dnzpass'; GRANT ALL ON dnzban_db.* TO 'dnz'@'localhost';"
cp .env.example .env          # ubah DB_*, JWT_SECRET
php -S 127.0.0.1:8080 -t public public/router.php
```
Buka http://127.0.0.1:8080. Butuh ekstensi PHP: pdo_mysql, fileinfo (upload foto), curl (hanya mode Midtrans asli).

**Akun demo** (sandi `password123`): `budi@mail.com` (Konsumen), `admin@dnzban.com` (Admin Toko), `owner@dnzban.com` (Pemilik Toko).

## Pembayaran Midtrans
- `MIDTRANS_SERVER_KEY` kosong → **mode simulasi**: halaman bayar menampilkan tombol "Simulasikan Berhasil/Gagal" yang memicu logika yang sama dengan webhook.
- Diisi → memanggil Core API Midtrans (`/v2/charge`) untuk QRIS/VA BCA/VA BNI. Atur *Payment Notification URL* di dashboard Midtrans ke `https://domain-anda/api/v1/payments/webhook`.
- Webhook wajib `signature_key` = SHA-512(order_id + status_code + gross_amount + ServerKey). `order_id` yang dikirim ke Midtrans adalah `payment_id`, sehingga bayar ulang membuat transaksi baru.

## Layar (SDD 5.1) → rute
| Layar | Rute | Peran |
|---|---|---|
| WF-01 Registrasi & Login | `#/auth` | semua |
| WF-02 Katalog | `#/` | publik/Konsumen |
| WF-03 Detail Produk | `#/product/{id}` | publik/Konsumen |
| WF-04 Keranjang | `#/cart` | Konsumen |
| WF-05 Checkout & Pembayaran | `#/checkout`, `#/pay/{orderId}` | Konsumen |
| WF-06 Pelacakan Pesanan | `#/orders` | Konsumen |
| WF-07 Kelola Produk & Pesanan | `#/admin/products`, `#/admin/orders` | Admin Toko |
| WF-08 Dashboard & Laporan | `#/owner` | Pemilik Toko |

## User flow (UF-01)
Katalog → filter → Detail → Tambah Keranjang → Keranjang (ubah qty) → [belum login → WF-01] → Checkout (nama, alamat, metode) → Bayar → verifikasi gateway → **BERHASIL**: bukti lunas + ID pesanan → Lacak Pesanan; **GAGAL**: pesan gagal → Coba Bayar Kembali.

## API (SDD Bab 7) — semua di `/api/v1`
Format sukses `{status:"success",message,data}`; galat `{status:"error",code,message}`.
| Method | Endpoint | Peran | Keterangan |
|---|---|---|---|
| POST | /auth/register, /auth/login; GET /auth/me | publik/semua | UC-01, UC-02 |
| GET | /products?q&brand&size&condition, /products/meta, /products/{id} | publik | UC-03, UC-04 |
| GET/POST/PUT/DELETE | /cart, /cart/items, /cart/items/{id} | Konsumen | UC-05 (cek stok, 422) |
| POST | /orders/checkout | Konsumen | UC-06 (transaksi atomik, 201/400/409/422) |
| GET | /orders, /orders/{id} | Konsumen | UC-09 |
| POST | /orders/{id}/cancel, /orders/{id}/receive | Konsumen | batal (DIPESAN) / terima (DIKIRIM→SELESAI) |
| POST | /payments/create | Konsumen | UC-07 |
| POST | /payments/webhook | Midtrans | UC-08, verifikasi signature (401) |
| POST | /payments/simulate | Konsumen | hanya mode simulasi |
| GET/POST/PUT/DELETE | /admin/products[/{id}] | Admin | UC-10 |
| PATCH | /admin/products/{id}/stock | Admin | UC-12 |
| POST | /admin/products/{id}/photos | Admin | UC-11 (JPG/PNG/WEBP, ≤2 MB) |
| GET | /admin/orders | Admin | |
| PATCH | /admin/orders/{id}/status | Admin | UC-13 (422 bila belum dibayar / transisi mundur) |
| GET | /owner/summary?start&end | Pemilik | UC-14 |
| GET/POST | /owner/reports; GET /owner/reports/{id}, /{id}/csv | Pemilik | UC-15 |

## Aturan bisnis yang diterapkan
unit_price dikunci saat checkout · stok berkurang saat checkout & dikembalikan saat batal · DIPROSES/DIKIRIM hanya jika payment BERHASIL · status tidak boleh mundur · password bcrypt cost 12 · JWT + RBAC · MIME & ukuran foto divalidasi · kunci rahasia di `.env` di luar `public/`.

## Menjadi APK
1. **Cara tercepat (PWA):** deploy via HTTPS, buka di Chrome Android → menu → *Tambahkan ke layar utama*. (Tambahkan ikon 192/512 px ke `manifest.json` agar penuh.)
2. **APK sungguhan:** `npm i @capacitor/core @capacitor/cli @capacitor/android`, `npx cap init`, atur `server.url` ke domain HTTPS Anda, `npx cap add android`, lalu build di Android Studio.
Catatan: SDD 1.2 menyebut aplikasi native di luar ruang lingkup; sebutkan ini sebagai *wrapper* web bila dikumpulkan.
