// Menu huruf Arab di kepala halaman. Pilihan disimpan per profil dan sebagai
// pilihan terakhir perangkat ini; pasang_font() di kepala halaman memasangnya
// lagi sebelum halaman tergambar, jadi tidak ada kedip huruf lama.
(function () {
  var tombol = document.getElementById('tombol-huruf');
  var menu = document.getElementById('menu-huruf');
  if (!tombol || !menu) return;
  var html = document.documentElement;
  var profil = window.TM_PROFIL_HURUF;

  function kini() { return html.dataset.font || 'naskh'; }

  function tandai() {
    [].forEach.call(menu.querySelectorAll('.pil-huruf'), function (b) {
      b.setAttribute('aria-checked', b.dataset.font === kini() ? 'true' : 'false');
    });
  }

  // Contoh tulisan: tiga kata pertama ayat yang sedang tampil.
  function isiContoh() {
    var kata = [].slice.call(document.querySelectorAll('#mushaf .w'))
      .filter(function (w) { return !w.classList.contains('tutup'); })
      .slice(0, 3).map(function (w) { return w.textContent.trim(); }).join(' ');
    [].forEach.call(menu.querySelectorAll('.contoh'), function (c) {
      c.textContent = kata;
      c.hidden = !kata;
    });
  }

  function buka(ya) {
    if (ya) { isiContoh(); tandai(); }
    menu.hidden = !ya;
    tombol.setAttribute('aria-expanded', ya ? 'true' : 'false');
    if (ya) {
      var pilih = menu.querySelector('[aria-checked="true"]') || menu.querySelector('.pil-huruf');
      if (pilih) pilih.focus();
    }
  }

  tombol.addEventListener('click', function (e) { e.stopPropagation(); buka(menu.hidden); });
  menu.addEventListener('click', function (e) {
    var b = e.target.closest('.pil-huruf');
    if (!b) return;
    var f = b.dataset.font;
    if (f === 'naskh') delete html.dataset.font; else html.dataset.font = f;
    try {
      if (profil) localStorage.setItem('tasmimu-font-' + profil, f);
      localStorage.setItem('tasmimu-font', f);
    } catch (err) {}
    tandai();
    setTimeout(function () { buka(false); tombol.focus(); }, 180);
  });
  document.addEventListener('click', function (e) {
    if (!menu.hidden && !menu.contains(e.target)) buka(false);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !menu.hidden) { buka(false); tombol.focus(); }
  });
  tandai();
})();
