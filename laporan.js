/* Tombol angka 1-6 mengganti jenis laporan (hanya saat tidak sedang mengetik) */
document.addEventListener('keydown', e => {
  if (e.ctrlKey || e.altKey || e.metaKey || dlgBuka()) return;
  if (/INPUT|SELECT|TEXTAREA/.test(document.activeElement.tagName)) return;
  const tab = document.querySelector(`.tabs a[data-tab="${e.key}"]`);
  if (tab) { e.preventDefault(); location.href = tab.getAttribute('href'); }
});
