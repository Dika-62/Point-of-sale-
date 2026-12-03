/* ===== Halaman kasir: keranjang, diskon, pembayaran, tombol pintas ===== */
const cariCepat = k => {                      // kode persis, atau nama yang cocok tepat satu barang
  k = k.trim().toLowerCase(); if (!k) return null;
  const b = BARANG.find(x => x.kode.toLowerCase() === k); if (b) return b;
  const m = BARANG.filter(x => x.nama.toLowerCase().includes(k));
  return m.length === 1 ? m[0] : null;
};
const DENOM = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100];
const pecah = n => { const out = []; n = Math.round(n); for (const d of DENOM) { const c = Math.floor(n / d); if (c) { out.push([d, c]); n -= c * d; } } return {out, sisa: n}; };

let cart = CART_AWAL.map(i => ({...i}));
let sel = cart.length ? 0 : -1;
const pesan = s => { $('msg').textContent = s || ''; };

/* ----- Keranjang penjualan ----- */
function hitung() {
  const brg = cart.reduce((a, i) => a + i.qty, 0);
  const hrg = cart.reduce((a, i) => a + Math.max(0, i.qty * i.harga - (i.diskon || 0)), 0);
  const dsk = Math.max(0, parseFloat($('dsk').value) || 0);
  const pot = $('dskTipe').value === '%' ? hrg * Math.min(dsk, 100) / 100 : Math.min(dsk, hrg);
  const grand = Math.round(hrg - pot);
  const bayar = parseInt($('bayar').value, 10) || 0;
  $('tBrg').textContent = brg;
  $('tHrg').textContent = rp(hrg);
  $('gt').textContent   = rp(grand);
  const k = $('kemb'), ul = $('pecah');
  k.classList.remove('kurang'); ul.innerHTML = '';
  if (!grand) { k.textContent = '0'; return; }
  if (bayar < grand) { k.textContent = bayar ? 'Kurang ' + rp(grand - bayar) : '0'; if (bayar) k.classList.add('kurang'); return; }
  const kem = bayar - grand; k.textContent = rp(kem);
  const {out, sisa} = pecah(kem);
  ul.innerHTML = out.map(([d, c]) => `<li><span>${c} ${d >= 1000 ? 'lembar' : 'keping'}</span><span>Rp${rp(d)}</span></li>`).join('')
               + (sisa ? `<li><span>Sisa dibulatkan</span><span>Rp${sisa}</span></li>` : '');
}
function render() {
  if (sel >= cart.length) sel = cart.length - 1;
  $('cart').innerHTML = cart.length ? cart.map((c, i) => `<tr class="${i === sel ? 'sel' : ''}">
    <td>${i + 1}</td><td>${esc(c.kode)}</td><td>${esc(c.nama)}</td>
    <td>${MODE_LIHAT ? c.qty : `<input type="number" min="1" value="${c.qty}" data-i="${i}" data-awal="${c.qty}" class="qty" aria-label="Jumlah ${esc(c.nama)}">`}</td>
    <td class="n">${rp(c.harga)}</td>
    <td class="n">${MODE_LIHAT ? rp(c.diskon || 0) : `<input type="number" min="0" step="any" value="${c.diskon || 0}" data-i="${i}" data-awal="${c.diskon || 0}" class="dsk-item" aria-label="Diskon ${esc(c.nama)}" style="width:80px;text-align:right">`}</td>
    <td class="n">${rp(Math.max(0, c.qty * c.harga - (c.diskon || 0)))}</td>
    <td>${MODE_LIHAT ? '-' : `<button type="button" class="b-red" data-del="${i}" tabindex="-1" aria-label="Hapus ${esc(c.nama)}">✕</button>`}</td></tr>`).join('')
    : `<tr><td colspan="8" class="empty">${MODE_LIHAT ? 'Nota ini tidak memiliki barang.' : 'Belum ada barang. Ketik kode lalu Enter.'}</td></tr>`;
  hitung();
}
const QTY_LAMA = {};                                   // saat edit: jumlah nota lama ikut tersedia (stoknya dikembalikan dulu)
if (MODE_EDIT) CART_AWAL.forEach(c => { if (c.harga_pokok !== null) QTY_LAMA[c.kode] = c.qty; });
const stokTersedia = kode => ((BARANG.find(b => b.kode === kode) || {}).stok || 0) + (QTY_LAMA[kode] || 0);
/* Saat mengedit nota yang sudah tersimpan, setiap tambah / ubah / hapus item meminta konfirmasi */
const yakin = op => !MODE_EDIT || confirm('Apakah Anda yakin akan ' + op + ' Data?');
function tambah() {
  const b = cariCepat($('kode').value);
  if (!b) { pesan('Barang tidak ditemukan: ' + $('kode').value); $('kode').select(); return; }
  pesan('');
  const i = cart.findIndex(c => c.kode === b.kode);
  if ((i >= 0 ? cart[i].qty : 0) + 1 > stokTersedia(b.kode)) { pesan(`Stok ${b.nama} hanya ${stokTersedia(b.kode)}.`); $('kode').select(); return; }
  if (!yakin('menambah')) return;
  if (i >= 0) { cart[i].qty++; sel = i; } else { cart.push({kode: b.kode, nama: b.nama, harga: b.harga, qty: 1, diskon: 0}); sel = cart.length - 1; }
  $('kode').value = ''; render();
}
function ubahQty(d) {
  if (sel < 0) return;
  if (d > 0 && cart[sel].qty + d > stokTersedia(cart[sel].kode)) { pesan(`Stok ${cart[sel].nama} hanya ${stokTersedia(cart[sel].kode)}.`); return; }
  if (!yakin('mengubah')) return;
  cart[sel].qty = Math.max(1, cart[sel].qty + d); render();
}

$('kode').addEventListener('keydown', e => {
  const kosong = $('kode').value === '';
  if (e.key === 'Enter') { e.preventDefault(); if (kosong) { if (cart.length) $('bayar').focus(); } else tambah(); return; }
  if ((e.ctrlKey && e.key === 'ArrowUp') || e.key === 'PageUp')     { e.preventDefault(); if (cart.length) { sel = Math.max(0, sel - 1); render(); } }
  if ((e.ctrlKey && e.key === 'ArrowDown') || e.key === 'PageDown') { e.preventDefault(); if (cart.length) { sel = Math.min(cart.length - 1, sel + 1); render(); } }
  if (kosong && e.key === '+') { e.preventDefault(); ubahQty(1); }
  if (kosong && e.key === '-') { e.preventDefault(); ubahQty(-1); }
  if (kosong && e.key === 'Delete' && sel >= 0) { e.preventDefault(); if (yakin('menghapus')) { cart.splice(sel, 1); render(); } }
});
$('cart').addEventListener('input', e => {
  const t = e.target;
  if (t.classList.contains('qty')) { cart[t.dataset.i].qty = Math.max(1, parseInt(t.value) || 1); hitung(); }
  else if (t.classList.contains('dsk-item')) { cart[t.dataset.i].diskon = Math.max(0, parseFloat(t.value) || 0); hitung(); }
});
$('cart').addEventListener('change', e => {
  const el = e.target, c = cart[el.dataset.i]; if (!c) return;
  if (el.classList.contains('qty')) {
    if (!yakin('mengubah')) c.qty = Number(el.dataset.awal);
    const t = stokTersedia(c.kode);
    if (c.qty > t) { pesan(`Stok ${c.nama} hanya ${t}.`); c.qty = Math.max(1, t); }
  } else if (el.classList.contains('dsk-item')) {
    if (!yakin('mengubah')) c.diskon = Number(el.dataset.awal);
    else if ((c.diskon || 0) > c.qty * c.harga) { pesan(`Diskon ${c.nama} tidak boleh melebihi nilainya.`); c.diskon = c.qty * c.harga; }
  } else return;
  render();
});
$('cart').addEventListener('keydown', e => {
  if ((e.target.classList.contains('qty') || e.target.classList.contains('dsk-item')) && (e.key === 'Enter' || e.key === 'Escape')) { e.preventDefault(); render(); $('kode').focus(); }
});
$('cart').addEventListener('click', e => {
  const d = e.target.closest('[data-del]');
  if (d && yakin('menghapus')) { cart.splice(+d.dataset.del, 1); render(); $('kode').focus(); }
});

/* ----- Diskon & pembayaran ----- */
['dsk', 'dskTipe'].forEach(id => $(id).addEventListener('input', hitung));
$('dsk').addEventListener('keydown', e => {
  if (MODE_LIHAT) { if (e.key === 'Enter') e.preventDefault(); return; }
  if (e.key === '%') { e.preventDefault(); $('dskTipe').value = '%'; hitung(); }
  else if (e.key === 'r' || e.key === 'R') { e.preventDefault(); $('dskTipe').value = 'Rp'; hitung(); }
  else if (e.key === 'Enter') { e.preventDefault(); $('bayar').focus(); }
});
$('bayar').addEventListener('input', () => { $('bayar').value = $('bayar').value.replace(/\D/g, ''); hitung(); });
$('bayar').addEventListener('keydown', e => {
  if (MODE_LIHAT) { if (e.key === 'Enter') e.preventDefault(); return; }
  if (e.key === '=') { e.preventDefault(); $('bayar').value = $('gt').textContent.replace(/\./g, ''); hitung(); }
  else if (e.key === 'Enter') { e.preventDefault(); $('formJual').requestSubmit(); }
});
$('plg').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('kode').focus(); } });
if ($('alasan')) $('alasan').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('kode').focus(); } });

$('formJual').addEventListener('submit', e => {
  if (MODE_LIHAT) { e.preventDefault(); return; }                  // mode lihat: tidak ada yang disimpan
  const grand = parseInt($('gt').textContent.replace(/\./g, ''), 10) || 0;
  const bayar = parseInt($('bayar').value, 10) || 0;
  let err = '';
  if (!cart.length) err = 'Tambahkan minimal satu barang.';
  else if (cart.some(c => c.qty > stokTersedia(c.kode))) { const c = cart.find(c => c.qty > stokTersedia(c.kode)); err = `Stok ${c.nama} hanya ${stokTersedia(c.kode)}.`; }
  else if (bayar < grand) err = 'Uang bayar kurang dari grand total.';
  if (err) { e.preventDefault(); pesan(err); (cart.length ? $('bayar') : $('kode')).focus(); return; }
  if ($('formJual').dataset.kirim) { e.preventDefault(); return; }            // klik ganda: sudah dikirim
  if (!confirm(MODE_EDIT ? 'Apakah Anda yakin akan mengubah Data?' : 'Apakah Anda yakin akan menambah Data?')) { e.preventDefault(); return; }
  $('formJual').dataset.kirim = '1';
  $('items').value = JSON.stringify(cart.map(c => ({kode: c.kode, qty: c.qty, diskon: c.diskon || 0})));
});

/* ----- Tombol pintas global ----- */
document.addEventListener('keydown', e => {
  if (dlgBuka()) return;
  const pindah = el => { e.preventDefault(); el.focus(); if (el.select) el.select(); };
  switch (e.key) {
    case 'F1': pindah($('plg')); break;
    case 'F2': pindah(MODE_LIHAT ? $('nota') : $('kode')); break;
    case 'F3': pindah($('dsk')); break;
    case 'F4': pindah($('bayar')); break;
    case 'F7': if (!MODE_LIHAT && sel >= 0) pindah(document.querySelector(`.qty[data-i="${sel}"]`)); else e.preventDefault(); break;
    case 'F8': e.preventDefault(); if (ADALAH_SPV) location.href = 'transaksi.php'; break;
    case 'F9': e.preventDefault(); if (!MODE_LIHAT) $('formJual').requestSubmit(); break;
    case 'F10': e.preventDefault(); location.href = 'index.php'; break;
    case 'Escape': if (document.activeElement !== $('kode')) $('kode').focus(); break;
  }
});


render();   // tampilkan keranjang awal (kosong, atau isi nota saat mode edit)

/* ----- Cari nota lewat kolom No. Nota ----- */
let notaSaatIni = $('nota').dataset.awal;           // nomor yang sedang dipakai form ini
let timerNota;
async function ambilNota(q, persis) {
  try {
    const r = await fetch('cari_nota.php?' + (persis ? 'persis=1&' : '') + 'q=' + encodeURIComponent(q), {credentials: 'same-origin'});
    return r.ok ? await r.json() : null;
  } catch (e) { return null; }
}
$('nota').addEventListener('input', () => {
  clearTimeout(timerNota);
  timerNota = setTimeout(async () => {
    const q = $('nota').value.trim(); if (!q || q === notaSaatIni) return;
    const d = await ambilNota(q, false); if (!d) return;
    $('dlNota').innerHTML = d.map(n => `<option value="${esc(n.nota)}">${esc(n.nama)} (${esc(n.tgl)}, Rp${rp(n.total)}${n.status !== 'Normal' ? ', ' + esc(n.status) : ''})</option>`).join('');
  }, 200);
});
/* Nomor nota diketik lalu Enter: sudah ada -> tampilkan transaksinya; belum ada -> form transaksi baru dengan nomor itu */
async function bukaNota() {
  const v = $('nota').value.trim();
  const lanjut = nomor => !(MODE_EDIT && cart.length) || confirm('Perubahan di form ini belum disimpan dan akan hilang. Lanjutkan ke nota ' + nomor + '?');
  if (!v || v.toLowerCase() === notaSaatIni.toLowerCase()) { $('nota').value = notaSaatIni; (MODE_LIHAT ? $('nota') : $('kode')).focus(); return; }
  if (!/^[A-Za-z0-9._\/-]{1,20}$/.test(v)) { pesan('Nomor nota hanya boleh huruf, angka, titik, strip, atau garis miring (maksimal 20 karakter).'); $('nota').select(); return; }
  const d = await ambilNota(v, true);
  if (d === null) { pesan('Pencarian nota gagal: cari_nota.php tidak bisa dibuka. Pastikan filenya ada di folder pos_php.'); return; }
  if (d[0]) {                                           // ditemukan: tampilkan data transaksi yang tersimpan
    if (!MODE_LIHAT && !MODE_EDIT && cart.length && !confirm('Isi form ini belum disimpan dan akan hilang. Lanjutkan membuka nota ' + d[0].nota + '?')) return;
    if (lanjut(d[0].nota)) location.href = 'index.php?lihat=' + encodeURIComponent(d[0].nota);
    return;
  }
  if (MODE_LIHAT || MODE_EDIT) { if (lanjut(v)) location.href = 'index.php?nota=' + encodeURIComponent(v); return; }
  notaSaatIni = v; $('nota').value = v;                // belum ada: transaksi baru memakai nomor ini
  pesan('Nomor nota ' + v + ' belum ada. Isi barang lalu Simpan untuk menambah transaksi baru.'); $('kode').focus();
}
$('nota').addEventListener('keydown', e => {
  if (e.key === 'Enter') { e.preventDefault(); bukaNota(); }
  else if (e.key === 'Escape') { $('nota').value = notaSaatIni; (MODE_LIHAT ? $('nota') : $('kode')).focus(); }
});
document.addEventListener('keydown', e => {
  if (e.altKey && !e.ctrlKey && !e.metaKey && e.key.toLowerCase() === 'n' && !dlgBuka()) { e.preventDefault(); $('nota').focus(); $('nota').select(); }
});
