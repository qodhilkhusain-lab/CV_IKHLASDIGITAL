/* DNZ-ECOM front-end (vanilla JS, hash router). Layar mengikuti SDD Bab 5.1 */
const API = '/api/v1';
const S = { token: localStorage.getItem('dnz_token'), user: JSON.parse(localStorage.getItem('dnz_user') || 'null'), cartCount: 0, pay: null };
const $ = (s, r = document) => r.querySelector(s);
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const rp = n => 'Rp ' + new Intl.NumberFormat('id-ID').format(Number(n || 0));
const tgl = s => s ? new Date(s.replace(' ', 'T')).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) : '-';
const badge = v => `<span class="badge b-${esc(v)}">${esc(v)}</span>`;
const label = c => c === 'COPOTAN' ? 'Copotan' : 'Baru';

async function api(path, { method = 'GET', body, form } = {}) {
  const headers = {};
  if (S.token) headers.Authorization = 'Bearer ' + S.token;
  if (body) headers['Content-Type'] = 'application/json';
  const res = await fetch(API + path, { method, headers, body: form || (body ? JSON.stringify(body) : undefined) });
  const j = await res.json().catch(() => ({ status: 'error', message: 'Respons server tidak valid' }));
  if (j.status !== 'success') {
    if (res.status === 401 && S.token) { logout(true); }
    throw new Error(j.message || 'Terjadi kesalahan');
  }
  return j.data;
}
function toast(msg, kind = '') {
  const t = document.createElement('div'); t.className = 'toast ' + kind; t.textContent = msg;
  $('#toast').append(t); setTimeout(() => t.remove(), 3500);
}
const run = fn => async (...a) => { try { await fn(...a); } catch (e) { toast(e.message, 'bad'); } };
function modal(html, onReady) {
  const bg = document.createElement('div'); bg.className = 'modal-bg';
  bg.innerHTML = `<div class="modal" role="dialog">${html}</div>`;
  bg.addEventListener('click', e => { if (e.target === bg) bg.remove(); });
  document.body.append(bg); onReady && onReady(bg); return bg;
}
function confirmBox(text) {
  return new Promise(res => {
    const m = modal(`<h2>Konfirmasi</h2><p>${esc(text)}</p><div class="actions"><button class="btn" id="n">Batal</button><button class="btn primary" id="y">Ya</button></div>`);
    $('#n', m).onclick = () => { m.remove(); res(false); }; $('#y', m).onclick = () => { m.remove(); res(true); };
  });
}

/* ---------- sesi ---------- */
function setSession(d) {
  S.token = d.token; S.user = d.user;
  localStorage.setItem('dnz_token', d.token); localStorage.setItem('dnz_user', JSON.stringify(d.user));
}
function logout(silent) {
  S.token = null; S.user = null; S.cartCount = 0; localStorage.removeItem('dnz_token'); localStorage.removeItem('dnz_user');
  if (!silent) toast('Anda telah keluar'); location.hash = '#/auth'; renderNav();
}
const home = () => S.user?.role === 'ADMIN_TOKO' ? '#/admin/products' : S.user?.role === 'PEMILIK_TOKO' ? '#/owner' : '#/';

function renderNav() {
  const u = S.user, h = location.hash || '#/';
  const lk = (href, text) => `<a href="${href}" class="${h === href || (href !== '#/' && h.startsWith(href)) ? 'active' : ''}">${text}</a>`;
  let links = '';
  if (!u) links = lk('#/', 'Katalog');
  else if (u.role === 'KONSUMEN') links = lk('#/', 'Katalog') + lk('#/cart', `Keranjang (${S.cartCount})`) + lk('#/orders', 'Pesanan Saya');
  else if (u.role === 'ADMIN_TOKO') links = lk('#/admin/products', 'Kelola Produk') + lk('#/admin/orders', 'Kelola Pesanan');
  else links = lk('#/owner', 'Laporan Penjualan');
  $('#nav').innerHTML = `<a class="logo" href="${u ? home() : '#/'}"><b>DNZ</b> Ban &amp; Sparepart</a><nav>${links}</nav>` +
    (u ? `<div class="who"><span>${esc(u.name)} · ${esc(u.role.replace('_', ' '))}</span><span class="avatar">${esc(u.name[0])}</span><button class="btn sm" onclick="logout()">Keluar</button></div>`
       : `<a class="btn sm primary" style="background:#fff;color:var(--primary)" href="#/auth">Masuk / Daftar</a>`);
}
async function refreshCartCount() {
  if (S.user?.role !== 'KONSUMEN') return;
  try { const c = await api('/cart'); S.cartCount = c.items.length; renderNav(); } catch { }
}

/* ---------- router ---------- */
const routes = [
  [/^#\/auth$/, vAuth, null], [/^#\/?$/, vCatalog, null], [/^#\/product\/(.+)$/, vProduct, null],
  [/^#\/cart$/, vCart, ['KONSUMEN']], [/^#\/checkout$/, vCheckout, ['KONSUMEN']], [/^#\/pay\/(.+)$/, vPay, ['KONSUMEN']],
  [/^#\/orders$/, vOrders, ['KONSUMEN']],
  [/^#\/admin\/products$/, vAdminProducts, ['ADMIN_TOKO']], [/^#\/admin\/orders$/, vAdminOrders, ['ADMIN_TOKO']],
  [/^#\/owner$/, vOwner, ['PEMILIK_TOKO']],
];
async function route() {
  const h = location.hash || '#/'; renderNav();
  for (const [re, fn, roles] of routes) {
    const m = h.match(re); if (!m) continue;
    if (roles) {
      if (!S.user) { toast('Silakan login terlebih dahulu', 'bad'); location.hash = '#/auth'; return; }
      if (!roles.includes(S.user.role)) { location.hash = home(); return; }
    }
    $('#app').innerHTML = '<p class="empty">Memuat…</p>';
    try { await fn(...m.slice(1)); } catch (e) { $('#app').innerHTML = `<div class="card empty">${esc(e.message)}</div>`; }
    window.scrollTo(0, 0); return;
  }
  location.hash = '#/';
}
window.addEventListener('hashchange', route);

/* ---------- WF-01 Registrasi & Login ---------- */
function vAuth() {
  $('#app').innerHTML = `<h1>Autentikasi Pengguna</h1><p class="sub">Konsumen, Admin Toko, dan Pemilik Toko masuk dari sini.</p>
  <div class="cols2">
   <form class="card" id="fl"><h2>Masuk ke Akun</h2>
    <label for="le">Email *</label><input id="le" type="email" required placeholder="nama@email.com" autocomplete="email">
    <label for="lp">Kata Sandi *</label><input id="lp" type="password" required autocomplete="current-password">
    <div class="err" id="lerr" role="alert"></div>
    <button class="btn primary" style="width:100%;margin-top:16px">Masuk</button>
    <div class="note">Demo: budi@mail.com · admin@dnzban.com · owner@dnzban.com — kata sandi <span class="mono">password123</span></div></form>
   <form class="card" id="fr"><h2>Daftar Akun Konsumen Baru</h2>
    <label for="rn">Nama Lengkap *</label><input id="rn" required>
    <label for="re">Email *</label><input id="re" type="email" required>
    <label for="rt">No. Telepon / WA *</label><input id="rt" required placeholder="08xxxxxxxxxx">
    <label for="rp">Kata Sandi (min. 8 karakter) *</label><input id="rp" type="password" minlength="8" required autocomplete="new-password">
    <label for="ra">Alamat Pengiriman Default *</label><textarea id="ra" required placeholder="Jalan, Desa/Kelurahan, Kecamatan, Kota/Kabupaten…"></textarea>
    <div class="err" id="rerr" role="alert"></div>
    <button class="btn primary" style="width:100%;margin-top:16px">Daftar Sekarang</button></form></div>`;
  const done = async d => { setSession(d); await refreshCartCount(); location.hash = home(); };
  $('#fl').onsubmit = async e => { e.preventDefault(); $('#lerr').textContent = '';
    try { await done(await api('/auth/login', { method: 'POST', body: { email: $('#le').value, password: $('#lp').value } })); }
    catch (x) { $('#lerr').textContent = '⚠ ' + x.message; } };
  $('#fr').onsubmit = async e => { e.preventDefault(); $('#rerr').textContent = '';
    try { await done(await api('/auth/register', { method: 'POST', body: { name: $('#rn').value, email: $('#re').value, phone: $('#rt').value, password: $('#rp').value, address: $('#ra').value } })); }
    catch (x) { $('#rerr').textContent = '⚠ ' + x.message; } };
}

/* ---------- WF-02 Katalog ---------- */
const thumb = (p, big) => p.photo
  ? `<div class="thumb ${big ? 'big' : ''}" style="background-image:url('${esc(p.photo)}')" role="img" aria-label="${esc(p.name)}"></div>`
  : `<div class="thumb ${big ? 'big' : ''} ${p.condition === 'COPOTAN' ? 'copotan' : /oli/i.test(p.name) ? 'oli' : ''}">${esc(p.name.replace(p.size, '').trim().split(' ').slice(0, 4).join(' ').toUpperCase())}${p.size !== '-' ? '<br>' + esc(p.size) : ''}</div>`;
async function vCatalog() {
  const meta = await api('/products/meta');
  $('#app').innerHTML = `<div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px">
   <div><h1>Katalog Ban &amp; Sparepart Motor</h1><p class="sub">Pilihan ban tubeless, tubetype, ban copotan layak pakai, dan suku cadang resmi.</p></div>
   <form class="searchbar" id="fs"><input id="q" placeholder="Cari nama ban, merek, atau ukuran (mis. 90/80-14)…" aria-label="Cari produk"><button class="btn primary">Cari</button></form></div>
   <div class="layout"><aside class="card filter" id="ff"><h2>Filter Katalog</h2>
    <strong>Merek Produk</strong>${meta.brands.map(b => `<label class="opt"><input type="checkbox" name="brand" value="${esc(b)}">${esc(b)}</label>`).join('')}
    <label for="fz">Ukuran Ring</label><select id="fz"><option value="">Semua ukuran</option>${meta.sizes.map(s => `<option>${esc(s)}</option>`).join('')}</select>
    <strong style="display:block;margin-top:12px">Kondisi Produk</strong>
    <label class="opt"><input type="radio" name="cond" value="" checked>Semua</label><label class="opt"><input type="radio" name="cond" value="BARU">Baru</label><label class="opt"><input type="radio" name="cond" value="COPOTAN">Copotan</label>
    <button class="btn primary" style="width:100%;margin-top:14px" id="ap">Terapkan</button><button class="btn" style="width:100%;margin-top:8px" id="rs">Reset</button>
    <div class="note">Stok ban copotan diperbarui tiap hari.</div></aside><section id="list"></section></div>`;
  const load = run(async () => {
    const p = new URLSearchParams(); const q = $('#q').value.trim(); if (q) p.set('q', q);
    const br = [...document.querySelectorAll('[name=brand]:checked')].map(x => x.value); if (br.length) p.set('brand', br.join(','));
    if ($('#fz').value) p.set('size', $('#fz').value);
    const c = document.querySelector('[name=cond]:checked').value; if (c) p.set('condition', c);
    const items = await api('/products?' + p);
    $('#list').innerHTML = items.length ? `<div class="grid">${items.map(p => `<article class="card pcard">${thumb(p)}
      <div class="row">${badge(p.condition)}<span>Stok: ${p.stock} pcs</span></div><div class="pname">${esc(p.name)}</div><div class="price">${rp(p.price)}</div>
      <div class="actions"><a class="btn" href="#/product/${esc(p.productId)}">Detail</a><button class="btn primary" ${p.stock < 1 ? 'disabled' : ''} onclick="addToCart('${esc(p.productId)}',1)">${p.stock < 1 ? 'Habis' : '+ Keranjang'}</button></div></article>`).join('')}</div>`
      : '<div class="card empty">Produk tidak ditemukan.</div>';
  });
  $('#fs').onsubmit = e => { e.preventDefault(); load(); }; $('#ap').onclick = load;
  $('#rs').onclick = () => { $('#ff').querySelectorAll('input[type=checkbox]').forEach(x => x.checked = false); $('#fz').value = ''; document.querySelector('[name=cond][value=""]').checked = true; $('#q').value = ''; load(); };
  load();
}
window.addToCart = run(async (pid, qty) => {
  if (!S.user) { toast('Login dahulu untuk berbelanja', 'bad'); location.hash = '#/auth'; return; }
  if (S.user.role !== 'KONSUMEN') { toast('Hanya konsumen yang dapat berbelanja', 'bad'); return; }
  const c = await api('/cart/items', { method: 'POST', body: { productId: pid, quantity: qty } });
  S.cartCount = c.items.length; renderNav(); toast('Ditambahkan ke keranjang', 'good');
});

/* ---------- WF-03 Detail Produk ---------- */
async function vProduct(id) {
  const p = await api('/products/' + encodeURIComponent(id));
  $('#app').innerHTML = `<p class="sub"><a href="#/">Beranda</a> › Katalog Produk › Detail Produk</p>
  <div class="cols2"><div>${thumb(p, true)}<div class="gallery">${p.photos.map(x => `<img src="${esc(x.url)}" alt="foto ${esc(p.name)}" onclick="this.closest('div').previousElementSibling.style.backgroundImage='url(${esc(x.url)})'">`).join('')}</div></div>
   <div class="card"><h1>${esc(p.name)}</h1><div class="price" style="font-size:22px">${rp(p.price)}</div>
    <div class="note">Merek: ${esc(p.brand)} | Ukuran: ${esc(p.size)} | Kondisi: ${label(p.condition)} | Stok: ${p.stock}</div>
    <h2>Deskripsi Produk</h2><p>${esc(p.description || 'Belum ada deskripsi.')}</p>
    <label for="qn">Jumlah Pembelian *</label><input id="qn" type="number" min="1" max="${p.stock}" value="1">
    <div class="note">ℹ Tersedia opsi pemasangan langsung di bengkel Toko Ban DNZ Dawe.</div>
    <div class="actions"><a class="btn" href="#/">Kembali</a><button class="btn primary" ${p.stock < 1 ? 'disabled' : ''} id="add">+ Tambah ke Keranjang</button></div></div></div>`;
  $('#add').onclick = () => { const q = parseInt($('#qn').value, 10) || 1; if (q > p.stock) return toast('Jumlah melebihi stok tersedia', 'bad'); addToCart(p.productId, q); };
}

/* ---------- WF-04 Keranjang ---------- */
async function vCart() {
  const c = await api('/cart'); S.cartCount = c.items.length; renderNav();
  $('#app').innerHTML = `<h1>Keranjang Belanja</h1><p class="sub">Periksa kembali spesifikasi barang sebelum checkout.</p>
  ${c.items.length ? `<div class="two"><div class="card tbl-wrap"><table class="tbl"><tr><th>Produk</th><th>Qty</th><th>Subtotal</th><th>Aksi</th></tr>
   ${c.items.map(i => `<tr><td><strong>${esc(i.name)}</strong><br><small>Kondisi: ${label(i.condition)} · ${rp(i.price)}</small></td>
    <td><span class="qty"><button aria-label="kurangi" onclick="setQty('${i.itemId}',${i.quantity - 1})">−</button><span class="mono">${i.quantity}</span><button aria-label="tambah" onclick="setQty('${i.itemId}',${i.quantity + 1})">+</button></span></td>
    <td class="mono">${rp(i.subtotal)}</td><td><button class="btn sm danger" onclick="delItem('${i.itemId}')">Hapus</button></td></tr>`).join('')}</table></div>
   <div class="card"><h2>Ringkasan</h2><div class="sumbox"><div class="r"><span>Subtotal (${c.items.length} item)</span><span class="mono">${rp(c.totalAmount)}</span></div><div class="r"><span>Biaya Penanganan</span><span>Rp 0 (Gratis)</span></div><div class="r tot"><span>Total</span><span class="mono">${rp(c.totalAmount)}</span></div></div>
   <div class="note">⚠ Stok akan dikunci saat pesanan dibuat.</div><a class="btn primary" style="width:100%" href="#/checkout">Checkout</a></div></div>`
  : '<div class="card empty">Keranjang masih kosong. <a href="#/">Belanja sekarang</a></div>'}`;
}
window.setQty = run(async (id, q) => { await api('/cart/items/' + id, { method: 'PUT', body: { quantity: q } }); vCart(); });
window.delItem = run(async id => { await api('/cart/items/' + id, { method: 'DELETE' }); vCart(); });

/* ---------- WF-05 Checkout & Pembayaran ---------- */
async function vCheckout() {
  const [c, me] = await Promise.all([api('/cart'), api('/auth/me')]);
  if (!c.items.length) { location.hash = '#/cart'; return; }
  $('#app').innerHTML = `<h1>Checkout &amp; Pembayaran</h1><p class="sub">Lengkapi alamat dan pilih metode pembayaran.</p><div class="two">
   <div class="card"><h2>Ringkasan Pesanan</h2><table class="tbl">${c.items.map(i => `<tr><td>${esc(i.name)} × <span class="mono">${i.quantity}</span></td><td class="mono" style="text-align:right">${rp(i.subtotal)}</td></tr>`).join('')}</table>
    <div class="sumbox"><div class="r tot"><span>Total Pembayaran</span><span class="mono">${rp(c.totalAmount)}</span></div></div></div>
   <form class="card" id="fc"><h2>Informasi Pengiriman &amp; Pembayaran</h2>
    <label for="cn">Nama Penerima *</label><input id="cn" required minlength="3" maxlength="100" value="${esc(me.name)}">
    <label for="ca">Alamat Pengiriman Lengkap *</label><textarea id="ca" required minlength="10" placeholder="Jalan, Desa/Kelurahan, Kecamatan, Kabupaten…">${esc(me.address)}</textarea>
    <label for="cm">Metode Pembayaran (Midtrans) *</label><select id="cm"><option value="VA_BCA">Transfer Bank — BCA Virtual Account</option><option value="VA_BNI">Transfer Bank — BNI Virtual Account</option><option value="QRIS">QRIS</option></select>
    <div class="actions" style="margin-top:20px"><a class="btn" href="#/cart">Kembali</a><button class="btn primary">Buat Pesanan &amp; Bayar</button></div></form></div>`;
  $('#fc').onsubmit = run(async e => {
    e.preventDefault(); const btn = e.submitter; btn.disabled = true;
    try {
      const o = await api('/orders/checkout', { method: 'POST', body: { recipientName: $('#cn').value, shippingAddress: $('#ca').value } });
      S.cartCount = 0;
      S.pay = await api('/payments/create', { method: 'POST', body: { orderId: o.orderId, method: $('#cm').value } });
      location.hash = '#/pay/' + o.orderId;
    } finally { btn.disabled = false; }
  });
}
async function vPay(orderId) {
  const o = await api('/orders/' + encodeURIComponent(orderId));
  const pay = S.pay && S.pay.orderId === orderId ? S.pay : null;
  if (o.paymentStatus === 'BERHASIL') {
    $('#app').innerHTML = `<div class="card hero-ok"><div class="big">✅</div><h1>Pembayaran Berhasil</h1><p>Bukti lunas untuk pesanan <b class="mono">${esc(o.orderId)}</b></p>
    <p class="mono" style="font-size:20px">${rp(o.totalAmount)}</p><a class="btn primary" href="#/orders">Pantau Status di Lacak Pesanan</a></div>`; return;
  }
  const failed = o.paymentStatus === 'GAGAL';
  $('#app').innerHTML = `<div class="card" style="max-width:640px;margin:0 auto"><h1>${failed ? '❌ Pembayaran Gagal' : 'Selesaikan Pembayaran'}</h1>
   <p class="sub">Pesanan <b class="mono">${esc(o.orderId)}</b> · Total <b class="mono">${rp(o.totalAmount)}</b> · ${badge(o.paymentStatus)}</p>
   ${pay && !failed ? `<div class="note">${pay.method === 'QRIS' ? 'Scan kode QRIS pada aplikasi pembayaran Anda.' + (pay.qrUrl ? `<br><img src="${esc(pay.qrUrl)}" alt="QRIS" width="200">` : '') :
      `Transfer ke Virtual Account ${esc((pay.bank || '').toUpperCase())}:<br><b class="mono" style="font-size:20px">${esc(pay.vaNumber)}</b>`}</div>
     ${pay.simulation ? `<div class="note"><b>Mode simulasi</b> (MIDTRANS_SERVER_KEY belum diisi) — simulasikan hasil dari payment gateway:<div class="actions" style="margin-top:8px"><button class="btn primary" id="sok">Simulasikan Berhasil</button><button class="btn danger" id="sno">Simulasikan Gagal</button></div></div>` : ''}
     <button class="btn" id="chk">Cek Status Pembayaran</button>` : `
     <label for="pm">Pilih metode pembayaran</label><select id="pm"><option value="VA_BCA">BCA Virtual Account</option><option value="VA_BNI">BNI Virtual Account</option><option value="QRIS">QRIS</option></select>
     <button class="btn primary" style="margin-top:12px" id="retry">${failed ? 'Coba Bayar Kembali' : 'Bayar Sekarang'}</button>`}
   <p style="margin-top:16px"><a href="#/orders">Lihat semua pesanan</a></p></div>`;
  const refresh = () => vPay(orderId);
  const sim = r => run(async () => { await api('/payments/simulate', { method: 'POST', body: { paymentId: pay.paymentId, result: r } }); refresh(); });
  if ($('#sok')) { $('#sok').onclick = sim('success'); $('#sno').onclick = sim('fail'); }
  if ($('#chk')) $('#chk').onclick = run(refresh);
  if ($('#retry')) $('#retry').onclick = run(async () => { S.pay = await api('/payments/create', { method: 'POST', body: { orderId, method: $('#pm').value } }); refresh(); });
}

/* ---------- WF-06 Pelacakan Pesanan ---------- */
const FLOW = ['DIPESAN', 'DIPROSES', 'DIKIRIM', 'SELESAI'];
const steps = s => s === 'DIBATALKAN' ? '<div class="steps"><div style="background:var(--bad);color:#fff">DIBATALKAN</div></div>'
  : `<div class="steps">${FLOW.map((x, i) => `<div class="${i <= FLOW.indexOf(s) ? 'done' : ''}">${x}</div>`).join('')}</div>`;
let ordersCache = [];
async function vOrders() {
  ordersCache = await api('/orders');
  $('#app').innerHTML = `<h1>Riwayat &amp; Status Pesanan Saya</h1><p class="sub">Alur: DIPESAN → DIPROSES → DIKIRIM → SELESAI (atau DIBATALKAN bila kedaluwarsa).</p>
  <div class="card"><div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:12px"><div style="flex:1;min-width:200px"><label for="fst" style="margin-top:0">Filter Status Pesanan</label><select id="fst"><option value="">Semua Status</option>${['DIPESAN', 'DIPROSES', 'DIKIRIM', 'SELESAI', 'DIBATALKAN'].map(s => `<option>${s}</option>`).join('')}</select></div>
   <div style="flex:1;min-width:200px"><label for="fid" style="margin-top:0">Cari ID Pesanan</label><input id="fid" placeholder="Contoh: ORD-0008"></div></div>
   <div class="tbl-wrap" id="ot"></div></div>`;
  const draw = () => {
    const st = $('#fst').value, q = $('#fid').value.trim().toLowerCase();
    const rows = ordersCache.filter(o => (!st || o.status === st) && (!q || o.orderId.toLowerCase().includes(q)));
    $('#ot').innerHTML = rows.length ? `<table class="tbl"><tr><th>ID Order</th><th>Tanggal</th><th>Ringkasan Item</th><th>Total</th><th>Status</th><th>Bayar</th><th>Aksi</th></tr>${rows.map(o => `<tr>
     <td class="mono">${esc(o.orderId)}</td><td>${tgl(o.orderDate)}</td><td>${o.items.map(i => esc(i.name) + ' (' + i.quantity + ')').join(', ')}</td><td class="mono">${rp(o.totalAmount)}</td><td>${badge(o.status)}</td><td>${badge(o.paymentStatus)}</td>
     <td style="white-space:nowrap">${o.status === 'DIPESAN' && o.paymentStatus !== 'BERHASIL' ? `<a class="btn sm primary" href="#/pay/${o.orderId}">${o.paymentStatus === 'GAGAL' ? 'Bayar Ulang' : 'Bayar Sekarang'}</a> ` : ''}
     <button class="btn sm" onclick="orderDetail('${o.orderId}')">Lihat Detail</button>
     ${o.status === 'DIKIRIM' ? ` <button class="btn sm primary" onclick="receive('${o.orderId}')">Pesanan Diterima</button>` : ''}
     ${o.status === 'DIPESAN' && o.paymentStatus !== 'BERHASIL' ? ` <button class="btn sm danger" onclick="cancelMine('${o.orderId}')">Batalkan</button>` : ''}</td></tr>`).join('')}</table>` : '<p class="empty">Belum ada pesanan.</p>';
  };
  $('#fst').onchange = draw; $('#fid').oninput = draw; draw();
}
window.orderDetail = id => { const o = ordersCache.find(x => x.orderId === id);
  modal(`<h2>Pesanan <span class="mono">${esc(o.orderId)}</span></h2>${steps(o.status)}<p>Penerima: <b>${esc(o.recipientName)}</b><br>${esc(o.shippingAddress)}</p>
   <table class="tbl">${o.items.map(i => `<tr><td>${esc(i.name)} × ${i.quantity}</td><td class="mono" style="text-align:right">${rp(i.unitPrice * i.quantity)}</td></tr>`).join('')}<tr><th>Total</th><th class="mono" style="text-align:right">${rp(o.totalAmount)}</th></tr></table>
   <p>Pembayaran: ${o.payment ? esc(o.payment.method) + ' ' + badge(o.payment.status) : 'Belum ada'} ${o.processedBy ? '· Diproses staf ' + esc(o.processedBy) : ''}</p>
   <div class="actions"><button class="btn primary" onclick="this.closest('.modal-bg').remove()">Tutup</button></div>`); };
window.receive = run(async id => { await api(`/orders/${id}/receive`, { method: 'POST' }); toast('Terima kasih! Pesanan selesai', 'good'); vOrders(); });
window.cancelMine = run(async id => { if (await confirmBox(`Batalkan pesanan ${id}?`)) { await api(`/orders/${id}/cancel`, { method: 'POST' }); toast('Pesanan dibatalkan'); vOrders(); } });

/* ---------- WF-07 Admin: Kelola Produk & Pesanan ---------- */
const adminSide = a => `<aside class="side"><a href="#/admin/products" class="${a === 'p' ? 'active' : ''}">Kelola Produk</a><a href="#/admin/orders" class="${a === 'o' ? 'active' : ''}">Kelola Pesanan</a><a href="#" onclick="logout();return false">Keluar</a></aside>`;
async function vAdminProducts() {
  const items = await api('/admin/products');
  $('#app').innerHTML = `<div class="sidebar-layout">${adminSide('p')}<section><div style="display:flex;justify-content:space-between;align-items:center"><h1>Kelola Produk</h1><button class="btn primary" onclick="productForm()">+ Tambah Produk</button></div>
   <div class="card tbl-wrap" style="margin-top:16px"><table class="tbl"><tr><th>ID</th><th>Produk</th><th>Kondisi</th><th>Harga</th><th>Stok</th><th>Aksi</th></tr>${items.map(p => `<tr><td class="mono">${esc(p.productId)}</td><td>${esc(p.name)}<br><small>${esc(p.brand)} · ${esc(p.size)}</small></td><td>${badge(p.condition)}</td><td class="mono">${rp(p.price)}</td>
    <td><input type="number" min="0" value="${p.stock}" style="width:80px" aria-label="stok ${esc(p.name)}" onchange="setStock('${p.productId}',this.value)"></td>
    <td style="white-space:nowrap"><button class="btn sm" onclick='productForm(${JSON.stringify(p).replace(/'/g, '&#39;')})'>Ubah</button> <button class="btn sm danger" onclick="delProduct('${p.productId}')">Hapus</button></td></tr>`).join('')}</table></div></section></div>`;
}
window.setStock = run(async (id, v) => { await api(`/admin/products/${id}/stock`, { method: 'PATCH', body: { stock: Number(v) } }); toast('Stok diperbarui', 'good'); });
window.delProduct = run(async id => { if (await confirmBox('Hapus produk ini?')) { await api('/admin/products/' + id, { method: 'DELETE' }); vAdminProducts(); } });
window.productForm = p => {
  const m = modal(`<h2>${p ? 'Ubah' : 'Tambah'} Data Produk</h2><form id="fp">
   <label for="pn">Nama Produk *</label><input id="pn" required value="${esc(p?.name)}" placeholder="Contoh: FDR Sport XR Evo 90/80-14">
   <div class="cols2"><div><label for="pb">Merek *</label><input id="pb" required value="${esc(p?.brand)}"></div><div><label for="ps">Ukuran</label><input id="ps" value="${esc(p?.size === '-' ? '' : p?.size)}" placeholder="90/80-14"></div></div>
   <div class="cols2"><div><label for="pp">Harga Satuan (Rp) *</label><input id="pp" type="number" min="0" required value="${p?.price ?? ''}"></div><div><label for="pt">Stok *</label><input id="pt" type="number" min="0" required value="${p?.stock ?? ''}"></div></div>
   <label for="pc">Kondisi Produk *</label><select id="pc"><option value="BARU">Baru</option><option value="COPOTAN" ${p?.condition === 'COPOTAN' ? 'selected' : ''}>Copotan</option></select>
   <label for="pd">Deskripsi &amp; Spesifikasi</label><textarea id="pd">${esc(p?.description)}</textarea>
   <label for="pf">Foto Produk (JPG/PNG/WEBP, maks. 2 MB)</label><input id="pf" type="file" accept="image/jpeg,image/png,image/webp">
   <div class="actions"><button type="button" class="btn" id="cx">Batal</button><button class="btn primary">Simpan Produk</button></div></form>`);
  $('#cx', m).onclick = () => m.remove();
  $('#fp', m).onsubmit = run(async e => {
    e.preventDefault();
    const f = $('#pf', m).files[0];
    if (f && f.size > 2 * 1024 * 1024) return toast('Ukuran foto maksimal 2 MB', 'bad');
    const body = { name: $('#pn', m).value, brand: $('#pb', m).value, size: $('#ps', m).value, price: $('#pp', m).value, stock: $('#pt', m).value, condition: $('#pc', m).value, description: $('#pd', m).value };
    const r = p ? await api('/admin/products/' + p.productId, { method: 'PUT', body }) : await api('/admin/products', { method: 'POST', body });
    if (f) { const fd = new FormData(); fd.append('photo', f); await api(`/admin/products/${r.productId}/photos`, { method: 'POST', form: fd }); }
    m.remove(); toast('Produk disimpan', 'good'); vAdminProducts();
  });
};
async function vAdminOrders() {
  const list = await api('/admin/orders');
  const NEXT = { DIPESAN: ['DIPROSES', 'Proses'], DIPROSES: ['DIKIRIM', 'Kirim'], DIKIRIM: ['SELESAI', 'Selesaikan'] };
  $('#app').innerHTML = `<div class="sidebar-layout">${adminSide('o')}<section><h1>Daftar Pesanan Pelanggan</h1><p class="sub">Pesanan hanya bisa diproses/dikirim bila pembayaran berstatus BERHASIL.</p>
   <div class="card tbl-wrap"><table class="tbl"><tr><th>ID Order</th><th>Pemesan</th><th>Total</th><th>Status</th><th>Bayar</th><th>Aksi</th></tr>${list.map(o => `<tr><td class="mono">${esc(o.orderId)}</td><td>${esc(o.customer)}<br><small>${tgl(o.orderDate)}</small></td><td class="mono">${rp(o.totalAmount)}</td><td>${badge(o.status)}</td><td>${badge(o.paymentStatus)}</td>
   <td style="white-space:nowrap">${NEXT[o.status] ? `<button class="btn sm primary" onclick="setStatus('${o.orderId}','${NEXT[o.status][0]}')">${NEXT[o.status][1]}</button> ` : ''}${o.status === 'DIPESAN' ? `<button class="btn sm danger" onclick="setStatus('${o.orderId}','DIBATALKAN')">Batalkan</button>` : ''}</td></tr>`).join('')}</table>${list.length ? '' : '<p class="empty">Belum ada pesanan.</p>'}</div></section></div>`;
}
window.setStatus = run(async (id, s) => {
  if (!await confirmBox(s === 'DIBATALKAN' ? `Batalkan pesanan ${id}? Aksi ini tidak dapat dibatalkan.` : `Ubah status ${id} menjadi ${s}?`)) return;
  await api(`/admin/orders/${id}/status`, { method: 'PATCH', body: { newStatus: s } }); toast('Status pesanan berhasil diperbarui', 'good'); vAdminOrders();
});

/* ---------- WF-08 Pemilik: Dashboard & Laporan ---------- */
async function vOwner() {
  const d = new Date(), pad = n => String(n).padStart(2, '0');
  const first = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-01`, last = new Date(d.getFullYear(), d.getMonth() + 1, 0);
  $('#app').innerHTML = `<h1>Laporan Penjualan &amp; Rekap Omzet</h1><p class="sub">Hanya pesanan berstatus SELESAI yang dihitung sebagai penjualan.</p>
  <div class="card"><div class="cols2" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr));align-items:end"><div><label for="op" style="margin-top:0">Periode *</label><select id="op"><option value="BULANAN">Bulanan</option><option value="HARIAN">Harian</option></select></div>
   <div><label for="os" style="margin-top:0">Tanggal Mulai *</label><input id="os" type="date" value="${first}"></div><div><label for="oe" style="margin-top:0">Tanggal Akhir *</label><input id="oe" type="date" value="${last.getFullYear()}-${pad(last.getMonth() + 1)}-${pad(last.getDate())}"></div>
   <div style="display:flex;gap:8px"><button class="btn primary" id="show">Tampilkan</button><button class="btn" id="mk">Simpan Laporan</button></div></div>
   <div id="sum"></div></div><div class="card" style="margin-top:20px"><h2>Laporan Tersimpan</h2><div class="tbl-wrap" id="rl"></div></div>`;
  const load = run(async () => {
    const s = await api(`/owner/summary?start=${$('#os').value}&end=${$('#oe').value}`), max = Math.max(1, ...s.daily.map(x => x.total));
    $('#sum').innerHTML = `<div class="stats"><div class="stat"><small>Total Pesanan Selesai</small><strong>${s.completedOrders} Transaksi</strong></div><div class="stat"><small>Total Penjualan (SELESAI)</small><strong class="mono">${rp(s.totalSales)}</strong></div><div class="stat"><small>Produk Terlaris</small><strong>${esc(s.bestProduct || '-')}</strong></div></div>
     ${s.daily.length ? `<div class="bars" role="img" aria-label="grafik penjualan harian">${s.daily.map(x => `<div style="height:${Math.max(3, x.total / max * 100)}px" title="${tgl(x.date)}: ${rp(x.total)}"><span>${x.date.slice(8)}</span></div>`).join('')}</div><div style="height:16px"></div>` : '<p class="empty">Tidak ada penjualan pada rentang ini.</p>'}
     <small>Status pesanan keseluruhan: ${Object.entries(s.byStatus).map(([k, v]) => `${k}: ${v}`).join(' · ')}</small>`;
    const rl = await api('/owner/reports');
    $('#rl').innerHTML = rl.length ? `<table class="tbl"><tr><th>ID Laporan</th><th>Periode</th><th>Rentang Tanggal</th><th>Jumlah Order</th><th>Total Penjualan</th><th>Unduh</th></tr>${rl.map(r => `<tr><td class="mono">${esc(r.reportId)}</td><td>${r.period}</td><td>${tgl(r.startDate)} – ${tgl(r.endDate)}</td><td>${r.orderCount}</td><td class="mono">${rp(r.totalSales)}</td>
      <td style="white-space:nowrap"><button class="btn sm" onclick="dlCsv('${r.reportId}')">CSV</button> <button class="btn sm primary" onclick="dlPdf('${r.reportId}')">PDF</button></td></tr>`).join('')}</table>` : '<p class="empty">Belum ada laporan tersimpan.</p>';
  });
  $('#show').onclick = load;
  $('#mk').onclick = run(async () => { const r = await api('/owner/reports', { method: 'POST', body: { period: $('#op').value, startDate: $('#os').value, endDate: $('#oe').value } }); toast(`Laporan ${r.reportId} disimpan`, 'good'); load(); });
  load();
}
window.dlCsv = run(async id => {
  const res = await fetch(`${API}/owner/reports/${id}/csv`, { headers: { Authorization: 'Bearer ' + S.token } });
  if (!res.ok) throw new Error('Gagal mengunduh laporan');
  const a = document.createElement('a'); a.href = URL.createObjectURL(await res.blob()); a.download = id + '.csv'; a.click();
});
window.dlPdf = run(async id => {      // PDF = dialog cetak browser ("Simpan sebagai PDF")
  const r = await api('/owner/reports/' + id), w = window.open('', '_blank');
  if (!w) throw new Error('Pop-up diblokir browser');
  w.document.write(`<html><head><title>${r.reportId}</title><style>body{font:14px sans-serif;padding:24px}table{border-collapse:collapse;width:100%}td,th{border:1px solid #999;padding:6px 8px;text-align:left}</style></head><body>
   <h2>Laporan Penjualan DNZ Ban &amp; Sparepart</h2><p>${esc(r.reportId)} · ${r.period} · ${tgl(r.startDate)} – ${tgl(r.endDate)}</p>
   <table><tr><th>ID Pesanan</th><th>Tanggal</th><th>Pelanggan</th><th>Total</th></tr>${r.orders.map(o => `<tr><td>${esc(o.orderId)}</td><td>${tgl(o.orderDate)}</td><td>${esc(o.customer)}</td><td>${rp(o.total)}</td></tr>`).join('')}
   <tr><th colspan="3">TOTAL</th><th>${rp(r.totalSales)}</th></tr></table></body></html>`);
  w.document.close(); w.focus(); w.print();
});

/* ---------- mulai ---------- */
refreshCartCount(); route();
