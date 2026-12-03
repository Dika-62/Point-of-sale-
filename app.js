/* ===== Dipakai semua halaman: tema, menu keyboard, dialog, navigasi tabel ===== */
const $  = id => document.getElementById(id);
const rp = n => Math.round(n).toLocaleString('id-ID');
const esc = s => String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const dlgBuka = () => document.querySelector('dialog[open]');

/* ----- Tema terang/gelap (tersimpan di browser) ----- */
function setTema(t) {
  document.documentElement.dataset.tema = t;
  try { localStorage.setItem('tema', t); } catch (e) {}
  if ($('btnTema')) $('btnTema').setAttribute('aria-pressed', t === 'dark');
}
const gantiTema = () => setTema(document.documentElement.dataset.tema === 'dark' ? 'light' : 'dark');
if ($('btnTema')) { $('btnTema').addEventListener('click', gantiTema); setTema(document.documentElement.dataset.tema || 'light'); }

/* ----- Menu lewat keyboard: Alt+angka pindah halaman, Alt+T tema, Alt+L keluar ----- */
document.addEventListener('keydown', e => {
  if (!e.altKey || e.ctrlKey || e.metaKey || !$('formKeluar')) return;
  const k = e.key.toLowerCase();
  const tujuan = document.querySelector(`.menu a[data-alt="${k}"]`);
  if (tujuan) { e.preventDefault(); location.href = tujuan.getAttribute('href'); }
  else if (k === 't') { e.preventDefault(); gantiTema(); }
  else if (k === 'l') { e.preventDefault(); if (confirm('Keluar dari aplikasi?')) $('formKeluar').requestSubmit(); }
});

/* ----- Navigasi baris tabel (transaksi, pelanggan, barang) ----- */
const barisRw = () => [...document.querySelectorAll('tr.rw')];
const fokusUtama = () => document.querySelector('[data-fokus]');
document.addEventListener('keydown', e => {
  if (dlgBuka()) return;
  const pergi = u => { if (u) location.href = u; };
  const tr = e.target.closest && e.target.closest('tr.rw');
  if (tr && e.target === tr) {
    const rows = barisRw(), i = rows.indexOf(tr);
    if (e.key === 'ArrowDown') { e.preventDefault(); (rows[i + 1] || tr).focus(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); (rows[i - 1] || tr).focus(); }
    else if (e.key === 'Enter') { e.preventDefault(); pergi(tr.dataset.enter); }
    else if (e.key === 'e' || e.key === 'E') { e.preventDefault(); pergi(tr.dataset.edit); }
    else if (e.key === 'Delete') { e.preventDefault(); pergi(tr.dataset.hapus); }
    else if (e.key === 'PageDown') { e.preventDefault(); pergi(document.querySelector('[data-next]')?.getAttribute('href')); }
    else if (e.key === 'PageUp')   { e.preventDefault(); pergi(document.querySelector('[data-prev]')?.getAttribute('href')); }
    else if (e.key === 'Escape') { e.preventDefault(); fokusUtama()?.focus(); }
    return;
  }
  if (document.body.classList.contains('hal-kasir')) return;     // halaman kasir punya tombol pintas sendiri
  if (e.key === 'F8') { const r = barisRw()[0]; if (r) { e.preventDefault(); r.focus(); } }
  else if (e.key === 'Escape') { fokusUtama()?.focus(); }
  else if (e.key === '/' && !/INPUT|SELECT|TEXTAREA/.test(document.activeElement.tagName)) {
    const c = document.querySelector('[data-cari]'); if (c) { e.preventDefault(); c.focus(); c.select(); }
  }
});

/* ----- Konfirmasi sebelum tambah / ubah / hapus (pesan dari atribut data-konfirmasi pada formulir) ----- */
document.addEventListener('submit', e => {
  const pesan = e.target.dataset && e.target.dataset.konfirmasi;
  if (!pesan || e.defaultPrevented) return;
  if (!confirm(pesan)) e.preventDefault();
});

/* ----- Dialog & toast ----- */
['dlg', 'dlgHapus'].forEach(id => {
  const d = $(id);
  if (d) d.showModal(), d.addEventListener('close', () => { location.href = (typeof DLG_TUTUP !== 'undefined') ? DLG_TUTUP : location.pathname; });
});
if ($('toast')) setTimeout(() => { $('toast').style.opacity = 0; }, 6000);
if (!dlgBuka()) fokusUtama()?.focus();
