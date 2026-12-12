<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

const K = 'KONSUMEN', A = 'ADMIN_TOKO', O = 'PEMILIK_TOKO';

/* ================= Pemetaan baris DB -> JSON ================= */
function mapProduct(array $r): array {
    return [
        'productId' => $r['product_id'], 'name' => $r['name'], 'brand' => $r['brand'], 'size' => $r['size'],
        'price' => rp($r['price']), 'stock' => (int)$r['stock'], 'condition' => $r['condition'],
        'description' => $r['description'], 'photo' => $r['photo'] ?? null,
    ];
}
function mapOrder(array $r): array {
    return [
        'orderId' => $r['order_id'], 'orderDate' => $r['order_date'], 'recipientName' => $r['recipient_name'],
        'shippingAddress' => $r['shipping_address'], 'totalAmount' => rp($r['total_amount']),
        'status' => $r['status'], 'paymentStatus' => $r['payment_status'],
        'processedBy' => $r['staff_id'] ?? null, 'customer' => $r['customer_name'] ?? null,
    ];
}
function orderItems(string $orderId): array {
    $st = db()->prepare('SELECT oi.product_id, p.name, oi.quantity, oi.unit_price FROM order_items oi JOIN products p ON p.product_id=oi.product_id WHERE oi.order_id=?');
    $st->execute([$orderId]);
    return array_map(fn($i) => ['productId' => $i['product_id'], 'name' => $i['name'], 'quantity' => (int)$i['quantity'], 'unitPrice' => rp($i['unit_price'])], $st->fetchAll());
}
function loadOrder(string $id): array {
    $st = db()->prepare('SELECT o.*, a.staff_id, u.name AS customer_name FROM orders o LEFT JOIN admin_toko a ON a.user_id=o.admin_user_id JOIN users u ON u.user_id=o.konsumen_user_id WHERE o.order_id=?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) fail(404, 'NOT_FOUND', 'Pesanan tidak ditemukan');
    return $r;
}
function orderFull(array $row): array {
    $o = mapOrder($row);
    $o['items'] = orderItems($row['order_id']);
    $p = db()->prepare('SELECT payment_id, method, amount, status, transaction_id, paid_at FROM payments WHERE order_id=? ORDER BY payment_id DESC LIMIT 1');
    $p->execute([$row['order_id']]);
    $pay = $p->fetch();
    $o['payment'] = $pay ? ['paymentId' => $pay['payment_id'], 'method' => $pay['method'], 'amount' => rp($pay['amount']), 'status' => $pay['status'], 'transactionId' => $pay['transaction_id'], 'paidAt' => $pay['paid_at']] : null;
    return $o;
}

/* ================= AUTH (UC-01, UC-02) ================= */
function register(): void {
    $b = body();
    $name = trim((string)($b['name'] ?? '')); $email = strtolower(trim((string)($b['email'] ?? '')));
    $phone = trim((string)($b['phone'] ?? '')); $pw = (string)($b['password'] ?? ''); $addr = trim((string)($b['address'] ?? ''));
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || $addr === '') fail(400, 'VALIDATION', 'Lengkapi semua kolom wajib dengan benar');
    if (strlen($pw) < 8) fail(400, 'VALIDATION', 'Kata sandi minimal 8 karakter');
    $pdo = db();
    $c = $pdo->prepare('SELECT 1 FROM users WHERE email=?'); $c->execute([$email]);
    if ($c->fetch()) fail(409, 'EMAIL_EXISTS', 'Email sudah terdaftar');
    $id = newId('USR');
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO users VALUES (?,?,?,?,?,?)')->execute([$id, $name, $email, password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]), $phone, K]);
    $pdo->prepare('INSERT INTO konsumen VALUES (?,?)')->execute([$id, $addr]);
    $pdo->commit();
    ok(tokenFor(['user_id' => $id, 'name' => $name, 'email' => $email, 'role' => K]), 'Registrasi berhasil', 201);
}
function tokenFor(array $u): array {
    $token = jwtEncode(['sub' => $u['user_id'], 'role' => $u['role'], 'name' => $u['name'], 'exp' => time() + 43200]);
    return ['token' => $token, 'user' => ['userId' => $u['user_id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']]];
}
function login(): void {
    $b = body();
    $st = db()->prepare('SELECT * FROM users WHERE email=?');
    $st->execute([strtolower(trim((string)($b['email'] ?? '')))]);
    $u = $st->fetch();
    if (!$u || !password_verify((string)($b['password'] ?? ''), $u['password_hash'])) fail(401, 'INVALID_CREDENTIALS', 'Email atau kata sandi tidak valid');
    ok(tokenFor($u), 'Login berhasil');
}
function me(): void {
    $p = authUser();
    $st = db()->prepare('SELECT u.user_id,u.name,u.email,u.phone,u.role,k.address FROM users u LEFT JOIN konsumen k ON k.user_id=u.user_id WHERE u.user_id=?');
    $st->execute([$p['sub']]);
    $u = $st->fetch();
    ok(['userId' => $u['user_id'], 'name' => $u['name'], 'email' => $u['email'], 'phone' => $u['phone'], 'role' => $u['role'], 'address' => $u['address']]);
}

/* ================= KATALOG (UC-03, UC-04) ================= */
function listProducts(): void {
    $w = ['1=1']; $a = [];
    if (($q = trim((string)($_GET['q'] ?? ''))) !== '') { $w[] = '(p.name LIKE ? OR p.brand LIKE ? OR p.size LIKE ?)'; array_push($a, "%$q%", "%$q%", "%$q%"); }
    if (!empty($_GET['brand'])) {
        $brands = array_filter(explode(',', (string)$_GET['brand']));
        if ($brands) { $w[] = 'p.brand IN (' . implode(',', array_fill(0, count($brands), '?')) . ')'; array_push($a, ...$brands); }
    }
    if (!empty($_GET['size'])) { $w[] = 'p.size=?'; $a[] = $_GET['size']; }
    if (!empty($_GET['condition'])) {
        if (!in_array($_GET['condition'], ['BARU', 'COPOTAN'], true)) fail(400, 'BAD_FILTER', 'Parameter filter tidak valid');
        $w[] = 'p.`condition`=?'; $a[] = $_GET['condition'];
    }
    $sql = 'SELECT p.*, (SELECT file_url FROM product_photos f WHERE f.product_id=p.product_id ORDER BY uploaded_at LIMIT 1) AS photo FROM products p WHERE ' . implode(' AND ', $w) . ' ORDER BY p.name';
    $st = db()->prepare($sql); $st->execute($a);
    ok(array_map('mapProduct', $st->fetchAll()));
}
function productMeta(): void {
    $pdo = db();
    ok(['brands' => $pdo->query('SELECT DISTINCT brand FROM products ORDER BY brand')->fetchAll(PDO::FETCH_COLUMN),
        'sizes' => $pdo->query("SELECT DISTINCT size FROM products WHERE size<>'-' ORDER BY size")->fetchAll(PDO::FETCH_COLUMN)]);
}
function productDetail(array $p): void {
    $st = db()->prepare('SELECT * FROM products WHERE product_id=?'); $st->execute([$p['id']]);
    $r = $st->fetch();
    if (!$r) fail(404, 'NOT_FOUND', 'Produk tidak ditemukan');
    $ph = db()->prepare('SELECT photo_id, file_url FROM product_photos WHERE product_id=? ORDER BY uploaded_at'); $ph->execute([$p['id']]);
    $d = mapProduct($r);
    $d['photos'] = array_map(fn($x) => ['photoId' => $x['photo_id'], 'url' => $x['file_url']], $ph->fetchAll());
    $d['photo'] = $d['photos'][0]['url'] ?? null;
    ok($d);
}

/* ================= KERANJANG (UC-05) ================= */
function cartId(string $uid): string {
    $st = db()->prepare('SELECT cart_id FROM carts WHERE user_id=?'); $st->execute([$uid]);
    if ($id = $st->fetchColumn()) return $id;
    $id = newId('CRT');
    db()->prepare('INSERT INTO carts (cart_id,user_id,total_amount) VALUES (?,?,0)')->execute([$id, $uid]);
    return $id;
}
function recalcCart(string $cid): void {
    db()->prepare('UPDATE carts SET total_amount=(SELECT COALESCE(SUM(subtotal),0) FROM cart_items WHERE cart_id=?) WHERE cart_id=?')->execute([$cid, $cid]);
}
function cartView(string $uid): array {
    $cid = cartId($uid);
    $st = db()->prepare('SELECT ci.item_id, ci.product_id, ci.quantity, ci.subtotal, p.name, p.price, p.stock, p.`condition`, p.size FROM cart_items ci JOIN products p ON p.product_id=ci.product_id WHERE ci.cart_id=? ORDER BY ci.item_id');
    $st->execute([$cid]);
    $items = array_map(fn($i) => ['itemId' => $i['item_id'], 'productId' => $i['product_id'], 'name' => $i['name'], 'condition' => $i['condition'],
        'price' => rp($i['price']), 'quantity' => (int)$i['quantity'], 'subtotal' => rp($i['subtotal']), 'stock' => (int)$i['stock']], $st->fetchAll());
    $tot = db()->prepare('SELECT total_amount FROM carts WHERE cart_id=?'); $tot->execute([$cid]);
    return ['cartId' => $cid, 'items' => $items, 'totalAmount' => rp($tot->fetchColumn())];
}
function getCart(): void { $u = authUser([K]); ok(cartView($u['sub'])); }
function addCartItem(): void {
    $u = authUser([K]); $b = body();
    $pid = (string)($b['productId'] ?? ''); $qty = (int)($b['quantity'] ?? 1);
    if ($qty < 1) fail(400, 'VALIDATION', 'Jumlah barang minimal 1');
    $st = db()->prepare('SELECT * FROM products WHERE product_id=?'); $st->execute([$pid]);
    $p = $st->fetch();
    if (!$p) fail(404, 'NOT_FOUND', 'Produk tidak ditemukan');
    $cid = cartId($u['sub']);
    $ex = db()->prepare('SELECT item_id, quantity FROM cart_items WHERE cart_id=? AND product_id=?'); $ex->execute([$cid, $pid]);
    $row = $ex->fetch();
    $newQty = $qty + ($row ? (int)$row['quantity'] : 0);
    if ($newQty > (int)$p['stock']) fail(422, 'INSUFFICIENT_STOCK', 'Stok produk tidak mencukupi');
    $sub = $newQty * rp($p['price']);
    if ($row) db()->prepare('UPDATE cart_items SET quantity=?, subtotal=? WHERE item_id=?')->execute([$newQty, $sub, $row['item_id']]);
    else db()->prepare('INSERT INTO cart_items VALUES (?,?,?,?,?)')->execute([newId('CI'), $cid, $pid, $newQty, $sub]);
    recalcCart($cid);
    ok(cartView($u['sub']), 'Produk ditambahkan ke keranjang', 201);
}
function updateCartItem(array $p): void {          // CartCtrl.updateQuantity (SDD 6.5)
    $u = authUser([K]); $qty = (int)(body()['quantity'] ?? 0);
    $cid = cartId($u['sub']);
    $st = db()->prepare('SELECT ci.item_id, p.price, p.stock FROM cart_items ci JOIN products p ON p.product_id=ci.product_id WHERE ci.item_id=? AND ci.cart_id=?');
    $st->execute([$p['id'], $cid]);
    $r = $st->fetch();
    if (!$r) fail(404, 'NOT_FOUND', 'Item keranjang tidak ditemukan');
    if ($qty === 0) { deleteCartItem($p); }
    if ($qty < 1) fail(400, 'VALIDATION', 'Jumlah barang minimal 1');
    if ($qty > (int)$r['stock']) fail(422, 'INSUFFICIENT_STOCK', 'Stok produk tidak mencukupi');
    db()->prepare('UPDATE cart_items SET quantity=?, subtotal=? WHERE item_id=?')->execute([$qty, $qty * rp($r['price']), $p['id']]);
    recalcCart($cid);
    ok(cartView($u['sub']), 'Keranjang diperbarui');
}
function deleteCartItem(array $p): void {
    $u = authUser([K]); $cid = cartId($u['sub']);
    $st = db()->prepare('DELETE FROM cart_items WHERE item_id=? AND cart_id=?'); $st->execute([$p['id'], $cid]);
    if (!$st->rowCount()) fail(404, 'NOT_FOUND', 'Item keranjang tidak ditemukan');
    recalcCart($cid);
    ok(cartView($u['sub']), 'Item dihapus');
}

/* ================= CHECKOUT & PESANAN (UC-06, UC-09) ================= */
function checkout(): void {                        // CheckoutCtrl.checkout (SDD 6.5/6.6)
    $u = authUser([K]); $b = body(); $pdo = db();
    $rec = trim((string)($b['recipientName'] ?? '')); $addr = trim((string)($b['shippingAddress'] ?? ''));
    if (u8len($rec) < 3 || u8len($rec) > 100 || u8len($addr) < 10) fail(400, 'VALIDATION', 'Harap lengkapi nama penerima dan alamat pengiriman');
    $cid = cartId($u['sub']);
    $it = $pdo->prepare('SELECT product_id, quantity FROM cart_items WHERE cart_id=? ORDER BY product_id'); $it->execute([$cid]);
    $items = $it->fetchAll();
    if (!$items) fail(422, 'EMPTY_CART', 'Keranjang belanja masih kosong');
    $oid = 'ORD-' . strtoupper(base_convert((string)time(), 10, 36)) . random_int(10, 99);
    try {
        $pdo->beginTransaction();
        $total = 0.0; $lines = [];
        foreach ($items as $i) {
            $s = $pdo->prepare('SELECT name, price, stock FROM products WHERE product_id=? FOR UPDATE'); $s->execute([$i['product_id']]);
            $p = $s->fetch();
            if (!$p || (int)$p['stock'] < (int)$i['quantity']) { $pdo->rollBack(); fail(409, 'INSUFFICIENT_STOCK', "Stok produk {$p['name']} tidak mencukupi, silakan sesuaikan keranjang"); }
            $lines[] = [$i['product_id'], (int)$i['quantity'], rp($p['price'])];
            $total += $i['quantity'] * rp($p['price']);
        }
        $pdo->prepare("INSERT INTO orders (order_id,konsumen_user_id,recipient_name,shipping_address,total_amount,status,payment_status) VALUES (?,?,?,?,?,'DIPESAN','PENDING')")
            ->execute([$oid, $u['sub'], $rec, $addr, $total]);
        foreach ($lines as [$pid, $q, $price]) {          // unit_price dikunci saat checkout (SDD 2.4)
            $pdo->prepare('INSERT INTO order_items VALUES (?,?,?,?,?)')->execute([newId('OI'), $oid, $pid, $q, $price]);
            $pdo->prepare('UPDATE products SET stock = stock - ? WHERE product_id=?')->execute([$q, $pid]);
        }
        $pdo->prepare('DELETE FROM cart_items WHERE cart_id=?')->execute([$cid]);
        recalcCart($cid);
        $pdo->commit();
    } catch (ApiError $e) { throw $e; }
    catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    ok(orderFull(loadOrder($oid)), 'Pesanan berhasil dibuat', 201);
}
function myOrders(): void {
    $u = authUser([K]);
    $st = db()->prepare('SELECT order_id FROM orders WHERE konsumen_user_id=? ORDER BY order_date DESC'); $st->execute([$u['sub']]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) $out[] = orderFull(loadOrder($id));
    ok($out);
}
function myOrder(array $p): void {
    $u = authUser([K]); $o = loadOrder($p['id']);
    if ($o['konsumen_user_id'] !== $u['sub']) fail(403, 'FORBIDDEN', 'Akses ditolak');
    ok(orderFull($o));
}
function restoreStock(string $orderId): void {
    db()->prepare('UPDATE products p JOIN order_items oi ON oi.product_id=p.product_id SET p.stock = p.stock + oi.quantity WHERE oi.order_id=?')->execute([$orderId]);
}
function cancelOrder(array $p): void {
    $u = authUser([K, A]); $o = loadOrder($p['id']);
    if ($u['role'] === K && $o['konsumen_user_id'] !== $u['sub']) fail(403, 'FORBIDDEN', 'Akses ditolak');
    if ($o['status'] !== 'DIPESAN') fail(422, 'INVALID_TRANSITION', 'Pesanan hanya dapat dibatalkan saat berstatus DIPESAN');
    if ($u['role'] === K && $o['payment_status'] === 'BERHASIL') fail(422, 'ALREADY_PAID', 'Pesanan sudah dibayar, hubungi toko untuk pembatalan');
    $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare("UPDATE orders SET status='DIBATALKAN' WHERE order_id=?")->execute([$p['id']]);
    restoreStock($p['id']);
    $pdo->commit();
    ok(orderFull(loadOrder($p['id'])), 'Pesanan dibatalkan');
}
function receiveOrder(array $p): void {
    $u = authUser([K]); $o = loadOrder($p['id']);
    if ($o['konsumen_user_id'] !== $u['sub']) fail(403, 'FORBIDDEN', 'Akses ditolak');
    if ($o['status'] !== 'DIKIRIM') fail(422, 'INVALID_TRANSITION', 'Pesanan belum berstatus DIKIRIM');
    db()->prepare("UPDATE orders SET status='SELESAI' WHERE order_id=?")->execute([$p['id']]);
    ok(orderFull(loadOrder($p['id'])), 'Pesanan diterima');
}

/* ================= PEMBAYARAN (UC-07, UC-08) ================= */
function serverKey(): string { return env('MIDTRANS_SERVER_KEY', ''); }
function midtransSignature(string $orderId, string $statusCode, string $gross): string {
    return hash('sha512', $orderId . $statusCode . $gross . (serverKey() ?: 'mock-server-key'));
}
function createPayment(): void {
    $u = authUser([K]); $b = body(); $pdo = db();
    $method = (string)($b['method'] ?? '');
    if (!in_array($method, ['QRIS', 'VA_BCA', 'VA_BNI'], true)) fail(400, 'VALIDATION', 'Metode pembayaran tidak valid');
    $o = loadOrder((string)($b['orderId'] ?? ''));
    if ($o['konsumen_user_id'] !== $u['sub']) fail(403, 'FORBIDDEN', 'Akses ditolak');
    if ($o['status'] !== 'DIPESAN' || $o['payment_status'] === 'BERHASIL') fail(422, 'INVALID_STATE', 'Pesanan tidak dapat dibayar');
    $pdo->prepare("UPDATE payments SET status='GAGAL' WHERE order_id=? AND status='PENDING'")->execute([$o['order_id']]);
    $pid = newId('PAY'); $amount = rp($o['total_amount']); $trx = null; $instr = [];
    if (serverKey() !== '') {                                // mode Midtrans sungguhan
        $payload = ['transaction_details' => ['order_id' => $pid, 'gross_amount' => (int)$amount]];
        if ($method === 'QRIS') $payload['payment_type'] = 'qris';
        else { $payload['payment_type'] = 'bank_transfer'; $payload['bank_transfer'] = ['bank' => $method === 'VA_BCA' ? 'bca' : 'bni']; }
        $base = env('MIDTRANS_IS_PRODUCTION') === 'true' ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
        $ch = curl_init("$base/v2/charge");
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'Authorization: Basic ' . base64_encode(serverKey() . ':')],
            CURLOPT_POSTFIELDS => json_encode($payload)]);
        $res = json_decode((string)curl_exec($ch), true); curl_close($ch);
        if (!is_array($res) || !in_array($res['status_code'] ?? '', ['200', '201'], true)) fail(502, 'GATEWAY_ERROR', 'Gagal menghubungi payment gateway, silakan coba lagi');
        $trx = $res['transaction_id'] ?? null;
        $instr = ['vaNumber' => $res['va_numbers'][0]['va_number'] ?? null, 'bank' => $res['va_numbers'][0]['bank'] ?? null,
                  'qrUrl' => array_values(array_filter($res['actions'] ?? [], fn($a) => $a['name'] === 'generate-qr-code'))[0]['url'] ?? null];
    } else {                                                 // mode simulasi (tanpa kunci Midtrans)
        $trx = 'MOCK-' . strtoupper(bin2hex(random_bytes(6)));
        $instr = ['vaNumber' => $method === 'QRIS' ? null : '8077' . random_int(10000000, 99999999), 'bank' => $method === 'VA_BNI' ? 'bni' : 'bca', 'qrUrl' => null];
    }
    $pdo->prepare("INSERT INTO payments (payment_id,order_id,method,amount,status,transaction_id) VALUES (?,?,?,?, 'PENDING', ?)")->execute([$pid, $o['order_id'], $method, $amount, $trx]);
    $pdo->prepare("UPDATE orders SET payment_status='PENDING' WHERE order_id=?")->execute([$o['order_id']]);
    ok(['paymentId' => $pid, 'orderId' => $o['order_id'], 'method' => $method, 'amount' => $amount, 'simulation' => serverKey() === ''] + $instr, 'Instruksi pembayaran dibuat', 201);
}
/** Inti verifikasi status (dipakai webhook & simulasi). */
function applyPaymentStatus(string $paymentId, string $txStatus): array {
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM payments WHERE payment_id=?'); $st->execute([$paymentId]);
    $pay = $st->fetch();
    if (!$pay) fail(404, 'NOT_FOUND', 'Pembayaran tidak ditemukan');
    $new = in_array($txStatus, ['settlement', 'capture'], true) ? 'BERHASIL' : (in_array($txStatus, ['deny', 'cancel', 'expire', 'failure'], true) ? 'GAGAL' : 'PENDING');
    if ($pay['status'] === 'BERHASIL' || $new === 'PENDING') return ['paymentId' => $paymentId, 'status' => $pay['status']];   // idempoten
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE payments SET status=?, paid_at=? WHERE payment_id=?')->execute([$new, $new === 'BERHASIL' ? date('Y-m-d H:i:s') : null, $paymentId]);
    $pdo->prepare('UPDATE orders SET payment_status=? WHERE order_id=?')->execute([$new, $pay['order_id']]);   // markPaid() pada STM-01
    $pdo->commit();
    return ['paymentId' => $paymentId, 'status' => $new];
}
function paymentWebhook(): void {
    $b = body();
    foreach (['order_id', 'status_code', 'gross_amount', 'signature_key', 'transaction_status'] as $k) if (!isset($b[$k])) fail(400, 'VALIDATION', "Field $k wajib");
    if (!hash_equals(midtransSignature((string)$b['order_id'], (string)$b['status_code'], (string)$b['gross_amount']), (string)$b['signature_key']))
        fail(401, 'INVALID_SIGNATURE', 'signature_key tidak valid');
    ok(applyPaymentStatus((string)$b['order_id'], (string)$b['transaction_status']), 'Status pembayaran diperbarui');
}
function simulatePayment(): void {                 // hanya aktif di mode simulasi
    if (serverKey() !== '') fail(404, 'NOT_FOUND', 'Endpoint tidak tersedia');
    $u = authUser([K]); $b = body();
    $st = db()->prepare('SELECT p.payment_id, o.konsumen_user_id FROM payments p JOIN orders o ON o.order_id=p.order_id WHERE p.payment_id=?');
    $st->execute([(string)($b['paymentId'] ?? '')]);
    $r = $st->fetch();
    if (!$r) fail(404, 'NOT_FOUND', 'Pembayaran tidak ditemukan');
    if ($r['konsumen_user_id'] !== $u['sub']) fail(403, 'FORBIDDEN', 'Akses ditolak');
    ok(applyPaymentStatus($r['payment_id'], ($b['result'] ?? 'success') === 'success' ? 'settlement' : 'deny'), 'Simulasi diterapkan');
}

/* ================= ADMIN TOKO (UC-10 s.d. UC-13) ================= */
function adminProducts(): void { authUser([A]); listProducts(); }
function validateProduct(array $b): array {
    $name = trim((string)($b['name'] ?? '')); $brand = trim((string)($b['brand'] ?? '')); $size = trim((string)($b['size'] ?? '')) ?: '-';
    $price = $b['price'] ?? null; $stock = $b['stock'] ?? null; $cond = $b['condition'] ?? '';
    if ($name === '' || $brand === '' || !is_numeric($price) || $price < 0 || !is_numeric($stock) || $stock < 0 || !in_array($cond, ['BARU', 'COPOTAN'], true))
        fail(400, 'VALIDATION', 'Nama, merek, harga, stok, dan kondisi wajib diisi dengan benar');
    return [$name, $brand, $size, (float)$price, (int)$stock, $cond, ($d = trim((string)($b['description'] ?? ''))) === '' ? null : $d];
}
function createProduct(): void {
    $u = authUser([A]); $v = validateProduct(body()); $id = newId('P');
    db()->prepare('INSERT INTO products (product_id,admin_user_id,name,brand,size,price,stock,`condition`,description) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$id, $u['sub'], ...$v]);
    ok(['productId' => $id], 'Produk disimpan', 201);
}
function updateProduct(array $p): void {
    authUser([A]); $v = validateProduct(body());
    $st = db()->prepare('UPDATE products SET name=?,brand=?,size=?,price=?,stock=?,`condition`=?,description=? WHERE product_id=?'); $st->execute([...$v, $p['id']]);
    ok(['productId' => $p['id']], 'Produk diperbarui');
}
function updateStock(array $p): void {
    authUser([A]); $s = body()['stock'] ?? null;
    if (!is_numeric($s) || $s < 0) fail(400, 'VALIDATION', 'Stok harus bilangan >= 0');
    db()->prepare('UPDATE products SET stock=? WHERE product_id=?')->execute([(int)$s, $p['id']]);
    ok(['productId' => $p['id'], 'stock' => (int)$s], 'Stok diperbarui');
}
function deleteProduct(array $p): void {
    authUser([A]);
    try { db()->prepare('DELETE FROM products WHERE product_id=?')->execute([$p['id']]); }
    catch (PDOException $e) { fail(409, 'IN_USE', 'Produk sudah pernah dipesan/ada di keranjang dan tidak dapat dihapus. Set stok ke 0.'); }
    ok(null, 'Produk dihapus');
}
function uploadPhoto(array $p): void {             // UC-11, validasi MIME & 2 MB (SDD 7.3)
    authUser([A]);
    $f = $_FILES['photo'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) fail(400, 'UPLOAD_FAILED', 'Berkas foto gagal diunggah, silakan ulangi');
    if ($f['size'] > 2 * 1024 * 1024) fail(400, 'FILE_TOO_LARGE', 'Ukuran foto maksimal 2 MB');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext) fail(400, 'BAD_MIME', 'Format harus JPG, PNG, atau WEBP');
    $chk = db()->prepare('SELECT 1 FROM products WHERE product_id=?'); $chk->execute([$p['id']]);
    if (!$chk->fetch()) fail(404, 'NOT_FOUND', 'Produk tidak ditemukan');
    $dir = __DIR__ . '/../public/storage/products'; if (!is_dir($dir)) mkdir($dir, 0775, true);
    $name = bin2hex(random_bytes(8)) . ".$ext";
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) fail(500, 'UPLOAD_FAILED', 'Gagal menyimpan berkas');
    $pid = newId('PH');
    db()->prepare('INSERT INTO product_photos (photo_id,product_id,file_url) VALUES (?,?,?)')->execute([$pid, $p['id'], "/storage/products/$name"]);
    ok(['photoId' => $pid, 'url' => "/storage/products/$name"], 'Foto diunggah', 201);
}
function adminOrders(): void {
    authUser([A]);
    $ids = db()->query('SELECT order_id FROM orders ORDER BY order_date DESC')->fetchAll(PDO::FETCH_COLUMN);
    ok(array_map(fn($id) => orderFull(loadOrder($id)), $ids));
}
const TRANSITIONS = ['DIPESAN' => ['DIPROSES', 'DIBATALKAN'], 'DIPROSES' => ['DIKIRIM'], 'DIKIRIM' => ['SELESAI']];
function processOrder(array $p): void {            // OrderCtrl.processOrder (SDD 6.5/6.6)
    $u = authUser([A]);
    $new = (string)(body()['newStatus'] ?? '');
    if (!in_array($new, ['DIPESAN', 'DIPROSES', 'DIKIRIM', 'SELESAI', 'DIBATALKAN'], true)) fail(400, 'VALIDATION', 'Status tidak valid');
    $o = loadOrder($p['id']);
    if (in_array($new, ['DIPROSES', 'DIKIRIM'], true) && $o['payment_status'] !== 'BERHASIL')
        fail(422, 'PAYMENT_UNCONFIRMED', 'Pesanan belum dapat diproses karena pembayaran belum terkonfirmasi');
    if (in_array($o['status'], ['SELESAI', 'DIBATALKAN'], true)) fail(422, 'FINAL_STATUS', 'Status pesanan yang sudah final tidak dapat diubah');
    if (!in_array($new, TRANSITIONS[$o['status']] ?? [], true)) fail(422, 'INVALID_TRANSITION', "Transisi {$o['status']} → $new tidak diizinkan");
    $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare('UPDATE orders SET status=?, admin_user_id=? WHERE order_id=?')->execute([$new, $u['sub'], $p['id']]);
    if ($new === 'DIBATALKAN') restoreStock($p['id']);
    $pdo->commit();
    ok(orderFull(loadOrder($p['id'])), 'Status pesanan berhasil diperbarui');
}

/* ================= PEMILIK TOKO (UC-14, UC-15) ================= */
function rangeParams(): array {
    $s = $_GET['start'] ?? date('Y-m-01'); $e = $_GET['end'] ?? date('Y-m-t');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $e) || $s > $e) fail(400, 'VALIDATION', 'Rentang tanggal tidak valid');
    return [$s . ' 00:00:00', $e . ' 23:59:59'];
}
function ownerSummary(): void {
    authUser([O]); [$s, $e] = rangeParams(); $pdo = db();
    $t = $pdo->prepare("SELECT COUNT(*) c, COALESCE(SUM(total_amount),0) t FROM orders WHERE status='SELESAI' AND order_date BETWEEN ? AND ?"); $t->execute([$s, $e]);
    $tot = $t->fetch();
    $b = $pdo->prepare("SELECT p.name, SUM(oi.quantity) q FROM order_items oi JOIN orders o ON o.order_id=oi.order_id JOIN products p ON p.product_id=oi.product_id WHERE o.status='SELESAI' AND o.order_date BETWEEN ? AND ? GROUP BY p.product_id ORDER BY q DESC LIMIT 1");
    $b->execute([$s, $e]); $best = $b->fetch();
    $d = $pdo->prepare("SELECT DATE(order_date) d, SUM(total_amount) t FROM orders WHERE status='SELESAI' AND order_date BETWEEN ? AND ? GROUP BY DATE(order_date) ORDER BY d"); $d->execute([$s, $e]);
    $st = $pdo->query('SELECT status, COUNT(*) c FROM orders GROUP BY status')->fetchAll();
    ok(['completedOrders' => (int)$tot['c'], 'totalSales' => rp($tot['t']), 'bestProduct' => $best ? $best['name'] : null,
        'daily' => array_map(fn($x) => ['date' => $x['d'], 'total' => rp($x['t'])], $d->fetchAll()),
        'byStatus' => array_column($st, 'c', 'status')]);
}
function listReports(): void {
    authUser([O]);
    $st = db()->query('SELECT r.*, (SELECT COUNT(*) FROM sales_report_orders x WHERE x.report_id=r.report_id) n FROM sales_reports r ORDER BY generated_at DESC');
    ok(array_map(fn($r) => ['reportId' => $r['report_id'], 'period' => $r['period'], 'startDate' => $r['start_date'], 'endDate' => $r['end_date'],
        'orderCount' => (int)$r['n'], 'totalSales' => rp($r['total_sales']), 'generatedAt' => $r['generated_at']], $st->fetchAll()));
}
function createReport(): void {
    $u = authUser([O]); $b = body(); $pdo = db();
    $period = $b['period'] ?? ''; $s = $b['startDate'] ?? ''; $e = $b['endDate'] ?? '';
    if (!in_array($period, ['HARIAN', 'BULANAN'], true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$s) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$e) || $s > $e) fail(400, 'VALIDATION', 'Periode dan rentang tanggal wajib valid');
    $q = $pdo->prepare("SELECT order_id, total_amount FROM orders WHERE status='SELESAI' AND order_date BETWEEN ? AND ?"); $q->execute(["$s 00:00:00", "$e 23:59:59"]);
    $rows = $q->fetchAll(); $total = array_sum(array_map(fn($r) => rp($r['total_amount']), $rows)); $rid = newId('RPT');
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO sales_reports (report_id,pemilik_user_id,period,start_date,end_date,total_sales) VALUES (?,?,?,?,?,?)')->execute([$rid, $u['sub'], $period, "$s 00:00:00", "$e 23:59:59", $total]);
    foreach ($rows as $r) $pdo->prepare('INSERT INTO sales_report_orders VALUES (?,?)')->execute([$rid, $r['order_id']]);
    $pdo->commit();
    ok(['reportId' => $rid, 'orderCount' => count($rows), 'totalSales' => $total], 'Laporan dibuat', 201);
}
function reportRows(string $id): array {
    $r = db()->prepare('SELECT * FROM sales_reports WHERE report_id=?'); $r->execute([$id]);
    $rep = $r->fetch();
    if (!$rep) fail(404, 'NOT_FOUND', 'Laporan tidak ditemukan');
    $q = db()->prepare('SELECT o.order_id, o.order_date, u.name, o.total_amount FROM sales_report_orders x JOIN orders o ON o.order_id=x.order_id JOIN users u ON u.user_id=o.konsumen_user_id WHERE x.report_id=? ORDER BY o.order_date');
    $q->execute([$id]);
    return [$rep, $q->fetchAll()];
}
function reportDetail(array $p): void {
    authUser([O]); [$rep, $rows] = reportRows($p['id']);
    ok(['reportId' => $rep['report_id'], 'period' => $rep['period'], 'startDate' => $rep['start_date'], 'endDate' => $rep['end_date'], 'totalSales' => rp($rep['total_sales']),
        'orders' => array_map(fn($r) => ['orderId' => $r['order_id'], 'orderDate' => $r['order_date'], 'customer' => $r['name'], 'total' => rp($r['total_amount'])], $rows)]);
}
function reportCsv(array $p): void {
    authUser([O]); [$rep, $rows] = reportRows($p['id']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $rep['report_id'] . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['ID Pesanan', 'Tanggal', 'Pelanggan', 'Total (Rp)']);
    foreach ($rows as $r) fputcsv($out, [$r['order_id'], $r['order_date'], $r['name'], $r['total_amount']]);
    fputcsv($out, ['', '', 'TOTAL', $rep['total_sales']]);
    exit;
}

/* ================= ROUTER ================= */
$routes = [
    ['POST',   '/auth/register',            'register'],
    ['POST',   '/auth/login',               'login'],
    ['GET',    '/auth/me',                  'me'],
    ['GET',    '/products',                 'listProducts'],
    ['GET',    '/products/meta',            'productMeta'],
    ['GET',    '/products/{id}',            'productDetail'],
    ['GET',    '/cart',                     'getCart'],
    ['POST',   '/cart/items',               'addCartItem'],
    ['PUT',    '/cart/items/{id}',          'updateCartItem'],
    ['DELETE', '/cart/items/{id}',          'deleteCartItem'],
    ['POST',   '/orders/checkout',          'checkout'],
    ['GET',    '/orders',                   'myOrders'],
    ['GET',    '/orders/{id}',              'myOrder'],
    ['POST',   '/orders/{id}/cancel',       'cancelOrder'],
    ['POST',   '/orders/{id}/receive',      'receiveOrder'],
    ['POST',   '/payments/create',          'createPayment'],
    ['POST',   '/payments/webhook',         'paymentWebhook'],
    ['POST',   '/payments/simulate',        'simulatePayment'],
    ['GET',    '/admin/products',           'adminProducts'],
    ['POST',   '/admin/products',           'createProduct'],
    ['PUT',    '/admin/products/{id}',      'updateProduct'],
    ['PATCH',  '/admin/products/{id}/stock','updateStock'],
    ['DELETE', '/admin/products/{id}',      'deleteProduct'],
    ['POST',   '/admin/products/{id}/photos','uploadPhoto'],
    ['GET',    '/admin/orders',             'adminOrders'],
    ['PATCH',  '/admin/orders/{id}/status', 'processOrder'],
    ['GET',    '/owner/summary',            'ownerSummary'],
    ['GET',    '/owner/reports',            'listReports'],
    ['POST',   '/owner/reports',            'createReport'],
    ['GET',    '/owner/reports/{id}',       'reportDetail'],
    ['GET',    '/owner/reports/{id}/csv',   'reportCsv'],
];

header('Content-Type: application/json; charset=utf-8');
try {
    $path = '/' . trim(preg_replace('#^.*?/api/v1#', '', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/');
    $method = $_SERVER['REQUEST_METHOD'];
    $pathMatched = false;
    foreach ($routes as [$m, $pattern, $fn]) {
        $re = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        if (!preg_match($re, $path, $mm)) continue;
        $pathMatched = true;
        if ($m !== $method) continue;
        $fn(array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY));
        exit;
    }
    fail($pathMatched ? 405 : 404, $pathMatched ? 'METHOD_NOT_ALLOWED' : 'NOT_FOUND', $pathMatched ? 'Metode tidak diizinkan' : 'Endpoint tidak ditemukan');
} catch (ApiError $e) {
    http_response_code($e->http);
    echo json_encode(['status' => 'error', 'code' => $e->errCode, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log($e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'code' => 'SERVER_ERROR', 'message' => 'Terjadi kesalahan pada server'], JSON_UNESCAPED_UNICODE);
}
