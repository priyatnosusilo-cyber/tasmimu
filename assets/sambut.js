// Pergantian kutipan di halaman sambutan. Berganti pelan tiap 8 detik,
// berhenti saat disentuh atau difokus, dan bisa dijeda. Kalau perangkat
// meminta gerak dikurangi, tidak berganti sendiri sama sekali.
(function () {
  var panel = document.querySelector('.ayat-bingkai');
  if (!panel) return;
  var kutip = panel.querySelectorAll('.kutip-ganti');
  var titik = panel.querySelectorAll('.ayat-titik button');
  var jeda = panel.querySelector('.ayat-jeda');
  if (kutip.length < 2) return;

  var kini = 0, jam = null, dijeda = false, ditahan = false;
  var kurangiGerak = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function tampil(i) {
    kutip[kini].classList.remove('aktif');
    kutip[kini].setAttribute('aria-hidden', 'true');
    if (titik[kini]) titik[kini].removeAttribute('aria-current');
    kini = (i + kutip.length) % kutip.length;
    kutip[kini].classList.add('aktif');
    kutip[kini].removeAttribute('aria-hidden');
    if (titik[kini]) titik[kini].setAttribute('aria-current', 'true');
  }
  function jalan() {
    berhenti();
    if (dijeda || ditahan || kurangiGerak) return;
    jam = setInterval(function () { tampil(kini + 1); }, 8000);
  }
  function berhenti() { if (jam) { clearInterval(jam); jam = null; } }

  titik.forEach(function (b, i) {
    b.addEventListener('click', function () { tampil(i); jalan(); });
  });
  if (jeda) {
    if (kurangiGerak) { dijeda = true; jeda.textContent = 'Putar'; jeda.setAttribute('aria-pressed', 'true'); }
    jeda.addEventListener('click', function () {
      dijeda = !dijeda; kurangiGerak = false;
      jeda.textContent = dijeda ? 'Putar' : 'Jeda';
      jeda.setAttribute('aria-pressed', dijeda ? 'true' : 'false');
      jalan();
    });
  }
  // Orang yang sedang membaca tidak boleh disela pergantian.
  panel.addEventListener('mouseenter', function () { ditahan = true; berhenti(); });
  panel.addEventListener('mouseleave', function () { ditahan = false; jalan(); });
  panel.addEventListener('focusin', function () { ditahan = true; berhenti(); });
  panel.addEventListener('focusout', function () { ditahan = false; jalan(); });
  document.addEventListener('visibilitychange', function () { document.hidden ? berhenti() : jalan(); });
  jalan();
})();
