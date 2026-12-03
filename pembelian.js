/* ===== Halaman pembelian ke supplier: keranjang pembelian + tombol pintas ===== */
let cart = ISI_AWAL.map(i => ({kode: i.kode, nama: i.nama, qty: i.qty, harga: i.harga}));
let sel = cart.length ? 0 : -1;
const pesan = s => { $('msg').textContent = s || ''; };
const cariCepat = k => {
  k = k.trim().toLowerCase(); if (!k) return null;
  return BARANG.find(x => x.kode.toLowerCase() === k) || (BARANG.filter(x => x.nama.toLowerCase().includes(k)).length === 1 ? BARANG.filter(x => x.nama.toLowerCase().includes(k))[0] : null);
};
function hitung() {
  $('tBrg').textContent = rp(cart.reduce((a, c) => a + c.qty, 0));
  $('gt').textContent = rp(cart.reduce((a, c) => a + c.qty * c.harga, 0));
}
function render() {
  if (sel >= cart.length) sel = cart.length - 1;
  $('cart').innerHTML = cart.length ? cart.map((c, i) => {
    const b = BARANG.find(x => x.kode === c.kode) || {stok: 0};
    return `<tr class="${i === sel ? 'sel' : ''}">
    <td>${i + 1}</td><td>${esc(c.kode)}</td><td>${esc(c.nama)}</td><td>${b.stok}</td>
    <td><input type="number" min="1" step="1" value="${c.qty}" data-i="${i}" data-f="qty" class="qty" aria-label="Jumlah ${esc(c.nama)}"></td>
    <td><input type="number" min="0" step="any" value="${c.harga}" data-i="${i}" data-f="harga" class="harga" aria-label="Harga beli ${esc(c.nama)}" style="width:110px"></td>
    <td class="n">${rp(c.qty * c.harga)}</td>
    <td><button type="button" class="b-red" data-del="${i}" tabindex="-1" aria-label="Hapus ${esc(c.nama)}">✕</button></td></tr>`;
  }).join('') : '<tr><td colspan="8" class="empty">Belum ada barang. Ketik kode lalu Enter.</td></tr>';
  hitung();
}
function tambah() {
  const b = cariCepat($('kode').value);
  if (!b) { pesan('Barang tidak ditemukan: ' + $('kode').value); $('kode').select(); return; }
  pesan('');
  const i = cart.findIndex(c => c.kode === b.kode);
  if (i >= 0) { cart[i].qty++; sel = i; } else { cart.push({kode: b.kode, nama: b.nama, qty: 1, harga: b.harga_dasar}); sel = cart.length - 1; }
  $('kode').value = ''; render();
}
const ubahQty = d => { if (sel >= 0) { cart[sel].qty = Math.max(1, cart[sel].qty + d); render(); } };

$('kode').addEventListener('keydown', e => {
  const kosong = $('kode').value === '';
  if (e.key === 'Enter') { e.preventDefault(); if (!kosong) tambah(); return; }
  if ((e.ctrlKey && e.key === 'ArrowUp') || e.key === 'PageUp')     { e.preventDefault(); if (cart.length) { sel = Math.max(0, sel - 1); render(); } }
  if ((e.ctrlKey && e.key === 'ArrowDown') || e.key === 'PageDown') { e.preventDefault(); if (cart.length) { sel = Math.min(cart.length - 1, sel + 1); render(); } }
  if (kosong && e.key === '+') { e.preventDefault(); ubahQty(1); }
  if (kosong && e.key === '-') { e.preventDefault(); ubahQty(-1); }
  if (kosong && e.key === 'Delete' && sel >= 0) { e.preventDefault(); cart.splice(sel, 1); render(); }
});
$('cart').addEventListener('input', e => {
  const t = e.target, c = cart[t.dataset.i]; if (!c) return;
  if (t.dataset.f === 'qty') c.qty = Math.max(1, parseInt(t.value, 10) || 1);
  else if (t.dataset.f === 'harga') c.harga = Math.max(0, parseFloat(t.value) || 0);
  hitung();
});
$('cart').addEventListener('change', e => { if (e.target.dataset.f) render(); });
$('cart').addEventListener('keydown', e => {
  if (e.target.dataset.f && (e.key === 'Enter' || e.key === 'Escape')) { e.preventDefault(); render(); $('kode').focus(); }
});
$('cart').addEventListener('click', e => {
  const d = e.target.closest('[data-del]');
  if (d) { cart.splice(+d.dataset.del, 1); render(); $('kode').focus(); }
});
$('supplier').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('kode').focus(); } });

$('formBeli').addEventListener('submit', e => {
  let err = '';
  if (!$('supplier').value) err = 'Pilih supplier.';
  else if ($('formBeli').dataset.kirim) { e.preventDefault(); return; }
  else if (!cart.length) err = 'Tambahkan minimal satu barang.';
  if (err) { e.preventDefault(); pesan(err); ($('supplier').value ? $('kode') : $('supplier')).focus(); return; }
  if (!confirm('Apakah Anda yakin akan menambah Data?')) { e.preventDefault(); return; }
  $('formBeli').dataset.kirim = '1';
  $('items').value = JSON.stringify(cart.map(c => ({kode: c.kode, qty: c.qty, harga: c.harga})));
});

document.addEventListener('keydown', e => {
  if (dlgBuka()) return;
  const pindah = el => { e.preventDefault(); el.focus(); if (el.select) el.select(); };
  switch (e.key) {
    case 'F1': pindah($('supplier')); break;
    case 'F2': pindah($('kode')); break;
    case 'F7': if (sel >= 0) pindah(document.querySelector(`.qty[data-i="${sel}"]`)); else e.preventDefault(); break;
    case 'F9': e.preventDefault(); $('formBeli').requestSubmit(); break;
    case 'F10': e.preventDefault(); location.href = 'pembelian.php'; break;
  }
});
render();
