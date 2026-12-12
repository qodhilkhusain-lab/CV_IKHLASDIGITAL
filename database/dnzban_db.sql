-- DNZ-ECOM : skema sesuai SDD Bab 4.4 + data contoh
CREATE DATABASE IF NOT EXISTS dnzban_db
 CHARACTER SET utf8mb4
 COLLATE utf8mb4_unicode_ci;
USE dnzban_db;

CREATE TABLE users (
 user_id VARCHAR(20) NOT NULL,
 name VARCHAR(100) NOT NULL,
 email VARCHAR(100) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 phone VARCHAR(20) NOT NULL,
 role ENUM('KONSUMEN', 'ADMIN_TOKO', 'PEMILIK_TOKO') NOT NULL,
 PRIMARY KEY (user_id)
);
CREATE TABLE konsumen (
 user_id VARCHAR(20) NOT NULL,
 address TEXT NOT NULL,
 PRIMARY KEY (user_id),
 FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);
CREATE TABLE admin_toko (
 user_id VARCHAR(20) NOT NULL,
 staff_id VARCHAR(20) NOT NULL UNIQUE,
 PRIMARY KEY (user_id),
 FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);
CREATE TABLE pemilik_toko (
 user_id VARCHAR(20) NOT NULL,
 store_name VARCHAR(100) NOT NULL,
 PRIMARY KEY (user_id),
 FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);
CREATE TABLE products (
 product_id VARCHAR(20) NOT NULL,
 admin_user_id VARCHAR(20) NOT NULL,
 name VARCHAR(150) NOT NULL,
 brand VARCHAR(60) NOT NULL,
 size VARCHAR(40) NOT NULL,
 price DECIMAL(12,2) NOT NULL CHECK (price >= 0),
 stock INT NOT NULL DEFAULT 0 CHECK (stock >= 0),
 `condition` ENUM('BARU', 'COPOTAN') NOT NULL,
 description TEXT NULL,
 PRIMARY KEY (product_id),
 FOREIGN KEY (admin_user_id) REFERENCES admin_toko(user_id)
);
CREATE TABLE product_photos (
 photo_id VARCHAR(20) NOT NULL,
 product_id VARCHAR(20) NOT NULL,
 file_url VARCHAR(255) NOT NULL,
 uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (photo_id),
 FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
);
CREATE TABLE carts (
 cart_id VARCHAR(20) NOT NULL,
 user_id VARCHAR(20) NOT NULL UNIQUE,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
 PRIMARY KEY (cart_id),
 FOREIGN KEY (user_id) REFERENCES konsumen(user_id) ON DELETE CASCADE
);
CREATE TABLE cart_items (
 item_id VARCHAR(20) NOT NULL,
 cart_id VARCHAR(20) NOT NULL,
 product_id VARCHAR(20) NOT NULL,
 quantity INT NOT NULL CHECK (quantity > 0),
 subtotal DECIMAL(12,2) NOT NULL,
 PRIMARY KEY (item_id),
 FOREIGN KEY (cart_id) REFERENCES carts(cart_id) ON DELETE CASCADE,
 FOREIGN KEY (product_id) REFERENCES products(product_id)
);
CREATE TABLE orders (
 order_id VARCHAR(20) NOT NULL,
 konsumen_user_id VARCHAR(20) NOT NULL,
 admin_user_id VARCHAR(20) NULL,
 order_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 recipient_name VARCHAR(100) NOT NULL,
 shipping_address TEXT NOT NULL,
 total_amount DECIMAL(12,2) NOT NULL,
 status ENUM('DIPESAN', 'DIPROSES', 'DIKIRIM', 'SELESAI', 'DIBATALKAN') NOT NULL DEFAULT 'DIPESAN',
 payment_status ENUM('PENDING', 'BERHASIL', 'GAGAL') NOT NULL DEFAULT 'PENDING',
 PRIMARY KEY (order_id),
 FOREIGN KEY (konsumen_user_id) REFERENCES konsumen(user_id),
 FOREIGN KEY (admin_user_id) REFERENCES admin_toko(user_id)
);
CREATE TABLE order_items (
 order_item_id VARCHAR(20) NOT NULL,
 order_id VARCHAR(20) NOT NULL,
 product_id VARCHAR(20) NOT NULL,
 quantity INT NOT NULL CHECK (quantity > 0),
 unit_price DECIMAL(12,2) NOT NULL,
 PRIMARY KEY (order_item_id),
 FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
 FOREIGN KEY (product_id) REFERENCES products(product_id)
);
CREATE TABLE payments (
 payment_id VARCHAR(20) NOT NULL,
 order_id VARCHAR(20) NOT NULL,
 method VARCHAR(50) NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 status ENUM('PENDING', 'BERHASIL', 'GAGAL') NOT NULL DEFAULT 'PENDING',
 transaction_id VARCHAR(100) NULL UNIQUE,
 paid_at DATETIME NULL,
 PRIMARY KEY (payment_id),
 FOREIGN KEY (order_id) REFERENCES orders(order_id)
);
CREATE TABLE sales_reports (
 report_id VARCHAR(20) NOT NULL,
 pemilik_user_id VARCHAR(20) NOT NULL,
 period ENUM('HARIAN', 'BULANAN') NOT NULL,
 start_date DATETIME NOT NULL,
 end_date DATETIME NOT NULL,
 total_sales DECIMAL(14,2) NOT NULL DEFAULT 0.00,
 generated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (report_id),
 FOREIGN KEY (pemilik_user_id) REFERENCES pemilik_toko(user_id)
);
CREATE TABLE sales_report_orders (
 report_id VARCHAR(20) NOT NULL,
 order_id VARCHAR(20) NOT NULL,
 PRIMARY KEY (report_id, order_id),
 FOREIGN KEY (report_id) REFERENCES sales_reports(report_id) ON DELETE CASCADE,
 FOREIGN KEY (order_id) REFERENCES orders(order_id)
);

-- ===== DATA CONTOH (password semua akun: password123) =====
INSERT INTO users VALUES
('USR-001','Budi Santoso','budi@mail.com','$2y$12$dp7sHb6bzR/TptpdK4RF0ONYUAyvEowczrMMqc0E8EV17hSF75Er2','081234567801','KONSUMEN'),
('USR-002','Aditya Wahyu','aditya@mail.com','$2y$12$dp7sHb6bzR/TptpdK4RF0ONYUAyvEowczrMMqc0E8EV17hSF75Er2','081234567802','KONSUMEN'),
('USR-003','Admin DNZ','admin@dnzban.com','$2y$12$dp7sHb6bzR/TptpdK4RF0ONYUAyvEowczrMMqc0E8EV17hSF75Er2','081234567803','ADMIN_TOKO'),
('USR-004','Pemilik DNZ','owner@dnzban.com','$2y$12$dp7sHb6bzR/TptpdK4RF0ONYUAyvEowczrMMqc0E8EV17hSF75Er2','081234567804','PEMILIK_TOKO');
INSERT INTO konsumen VALUES
('USR-001','Jl. Bae No. 12, Kec. Bae, Kabupaten Kudus, Jawa Tengah 59327'),
('USR-002','Jl. Muria Raya No. 14, Kec. Dawe, Kab. Kudus, Jawa Tengah 59353');
INSERT INTO admin_toko VALUES ('USR-003','STF-02');
INSERT INTO pemilik_toko VALUES ('USR-004','DNZ Ban & Sparepart');
INSERT INTO products VALUES
('P-014','USR-003','FDR Sport XR Evo 90/80-14 Tubeless','FDR','90/80-14',245000,14,'BARU','Ban tubeless kompon menengah untuk motor matic ring 14. Cengkeram optimal di jalan basah maupun kering.'),
('P-015','USR-003','IRC NR73 Bebek 80/90-17','IRC','80/90-17',185000,20,'BARU','Ban tubetype untuk motor bebek, tahan lama untuk pemakaian harian.'),
('P-027','USR-003','Maxxis Victra S98 100/80-14','Maxxis','100/80-14',140000,3,'COPOTAN','Ban copotan kondisi sekitar 90%, tapak masih tebal, tanpa tambalan.'),
('P-031','USR-003','Michelin Pilot Street 110/70-17','Michelin','110/70-17',465000,8,'BARU','Ban sport harian dengan grip kuat dan stabil di tikungan.'),
('P-040','USR-003','Oli Caltex Havoline Super 4T 10W-40 0.8L','Caltex','-',52000,40,'BARU','Oli mesin motor 4 tak SAE 10W-40, kemasan 0.8 liter.'),
('P-041','USR-003','Kampas Rem Supra X','Sparepart','-',45000,25,'BARU','Kampas rem depan untuk Honda Supra X.');
INSERT INTO carts VALUES ('CRT-001','USR-001',NOW(),0);
INSERT INTO orders VALUES
('ORD-0008','USR-001','USR-003','2026-11-25 09:10:00','Budi Santoso','Jl. Bae No. 12, Kec. Bae, Kudus',90000,'SELESAI','BERHASIL'),
('ORD-0011','USR-001','USR-003','2026-12-02 13:00:00','Budi Santoso','Jl. Bae No. 12, Kec. Bae, Kudus',465000,'DIPROSES','BERHASIL');
INSERT INTO order_items VALUES
('OI-0008A','ORD-0008','P-041',2,45000),
('OI-0011A','ORD-0011','P-031',1,465000);
INSERT INTO payments VALUES
('PAY-0008','ORD-0008','QRIS',90000,'BERHASIL','TRX-0008','2026-11-25 09:15:00'),
('PAY-0011','ORD-0011','VA_BCA',465000,'BERHASIL','TRX-0011','2026-12-02 13:05:00');
INSERT INTO orders VALUES ('ORD-0012','USR-001','USR-003','2026-12-03 10:30:00','Budi Santoso','Jl. Bae No. 12, Kec. Bae, Kudus',245000,'SELESAI','BERHASIL');
INSERT INTO order_items VALUES ('OI-0012A','ORD-0012','P-014',1,245000);
INSERT INTO payments VALUES ('PAY-0012','ORD-0012','QRIS',245000,'BERHASIL','TRX-0012','2026-12-03 10:35:00');
