// Cari di panduan: sembunyikan bagian yang tidak memuat kata yang diketik.
(function () {
  var kotak = document.getElementById('wiki-cari');
  if (!kotak) return;
  var bab = [].slice.call(document.querySelectorAll('.wiki-bab'));
  var isi = [].slice.call(document.querySelectorAll('.wiki-isi a'));
  var kosong = document.getElementById('wiki-kosong');
  var teks = bab.map(function (b) { return b.textContent.toLowerCase(); });

  kotak.addEventListener('input', function () {
    var q = kotak.value.trim().toLowerCase();
    var ada = 0;
    bab.forEach(function (b, i) {
      var cocok = !q || teks[i].indexOf(q) !== -1;
      b.hidden = !cocok;
      if (isi[i]) isi[i].hidden = !cocok;
      if (cocok) ada++;
    });
    kosong.hidden = ada > 0;
  });
})();
