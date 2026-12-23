(function () {
  var data = window.SURAH || [];
  var peta = {};
  data.forEach(function (s) { peta[s.id] = s; });

  var tabJuz   = document.getElementById('tab-juz');
  var tabSurah = document.getElementById('tab-surah');
  var isiJuz   = document.getElementById('isi-juz');
  var isiSurah = document.getElementById('isi-surah');
  var pilihJuz = document.getElementById('pilih-juz');
  var surahJuz = document.getElementById('surah-juz');
  var surahAll = document.getElementById('surah-semua');
  var terpilih = document.getElementById('surah-terpilih');
  var awal     = document.getElementById('ayat-awal');
  var akhir    = document.getElementById('ayat-akhir');
  var ket      = document.getElementById('ket-rentang');
  var label    = document.getElementById('rentang-mulai');

  // Rentang yang tertulis di tombol Mulai selalu sama dengan isian ayat,
  // supaya yang diketuk sama dengan yang dimulai.
  function tulisRentang() {
    if (!label) return;
    var a = Number(awal.value), b = Number(akhir.value);
    label.textContent = (a && b) ? (a === b ? 'ayat ' + a : 'ayat ' + a + ' sampai ' + b) : '';
  }

  if (!tabJuz || !pilihJuz) return;

  var modeJuz = true;

  function juzTerpilih() { return Number(pilihJuz.value); }

  // Bagian ayat surah ini yang berada di juz yang sedang dipilih.
  function bagianDiJuz(s, j) {
    for (var i = 0; i < s.juz.length; i++) {
      if (s.juz[i].juz === j) return s.juz[i];
    }
    return null;
  }

  function isiSurahJuz() {
    var j = juzTerpilih();
    surahJuz.innerHTML = '';
    data.forEach(function (s) {
      var b = bagianDiJuz(s, j);
      if (!b) return;
      var o = document.createElement('option');
      o.value = s.id;
      var sebagian = (b.akhir - b.awal + 1) < s.ayat;
      o.textContent = s.id + '. ' + s.nama + ' (' + (sebagian
        ? 'ayat ' + b.awal + ' sampai ' + b.akhir + ' di juz ini'
        : s.ayat + ' ayat') + ')';
      surahJuz.appendChild(o);
    });
    if (surahJuz.options.length) {
      surahJuz.selectedIndex = 0;
      pakaiSurah(Number(surahJuz.value), true);
    }
  }

  // Menyesuaikan batas ayat. Pada tab juz, rentangnya dibatasi bagian surah
  // yang memang ada di juz itu, supaya tidak keluar juz tanpa sadar.
  function pakaiSurah(id, pakaiBatasJuz) {
    var s = peta[id];
    if (!s) return;
    terpilih.value = id;

    var lo = 1, hi = s.ayat, catatan = '';
    if (pakaiBatasJuz && modeJuz) {
      var b = bagianDiJuz(s, juzTerpilih());
      if (b) {
        lo = b.awal;
        hi = b.akhir;
        if (hi - lo + 1 < s.ayat) {
          catatan = 'Di juz ' + juzTerpilih() + ', ' + s.nama + ' hanya ayat '
                  + lo + ' sampai ' + hi + '. Surah ini seluruhnya ' + s.ayat + ' ayat.';
        }
      }
    }

    awal.min = String(lo);  awal.max = String(hi);
    akhir.min = String(lo); akhir.max = String(hi);
    awal.value = String(lo);
    akhir.value = String(Math.min(hi, lo + 3));
    ket.textContent = catatan || (s.nama + ' punya ' + s.ayat + ' ayat.');
    tulisRentang();
  }

  function gantiTab(keJuz) {
    modeJuz = keJuz;
    tabJuz.setAttribute('aria-selected', keJuz ? 'true' : 'false');
    tabSurah.setAttribute('aria-selected', keJuz ? 'false' : 'true');
    isiJuz.hidden = !keJuz;
    isiSurah.hidden = keJuz;
    if (keJuz) {
      isiSurahJuz();
    } else {
      pakaiSurah(Number(surahAll.value), false);
    }
  }

  tabJuz.addEventListener('click', function (e) { e.preventDefault(); gantiTab(true); });
  tabSurah.addEventListener('click', function (e) { e.preventDefault(); gantiTab(false); });
  pilihJuz.addEventListener('change', isiSurahJuz);
  surahJuz.addEventListener('change', function () { pakaiSurah(Number(this.value), true); });
  surahAll.addEventListener('change', function () { pakaiSurah(Number(this.value), false); });

  // Jaga supaya ayat akhir tidak lebih kecil dari ayat awal.
  awal.addEventListener('change', function () {
    if (Number(akhir.value) < Number(this.value)) akhir.value = this.value;
  });

  gantiTab(true);
  awal.addEventListener('input', tulisRentang);
  akhir.addEventListener('input', tulisRentang);
  tulisRentang();
})();
