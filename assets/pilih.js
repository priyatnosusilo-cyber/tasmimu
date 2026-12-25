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

  // ---------------------------------------------- tombol − dan + rentang
  function batasi(el) {
    var v = Number(el.value) || 0;
    var lo = Number(el.min) || 1, hi = Number(el.max) || v;
    el.value = String(Math.max(lo, Math.min(hi, v)));
  }
  document.querySelectorAll('.geser').forEach(function (b) {
    b.addEventListener('click', function () {
      var el = document.getElementById(b.dataset.ke);
      el.value = String((Number(el.value) || 0) + Number(b.dataset.d));
      batasi(el);
      if (Number(akhir.value) < Number(awal.value)) {
        if (el === awal) akhir.value = awal.value; else awal.value = akhir.value;
      }
      tulisRentang(); tandaiFav();
    });
  });
  [awal, akhir].forEach(function (el) {
    el.addEventListener('change', function () { batasi(el); tulisRentang(); tandaiFav(); });
  });

  // ---------------------------------------------- nama tingkat di judul lipatan
  var selTingkat = document.getElementById('pilih-tingkat');
  var namaTingkat = document.getElementById('tingkat-nama');
  function tulisTingkat() {
    if (!selTingkat || !namaTingkat) return;
    var t = selTingkat.options[selTingkat.selectedIndex].textContent;
    namaTingkat.textContent = t.replace(/^\d+\.\s*/, '').split(',')[0];
  }
  if (selTingkat) selTingkat.addEventListener('change', tulisTingkat);
  tulisTingkat();

  // ---------------------------------------------- favorit
  var FAV = window.TM_FAV || { daftar: [] };
  var tFav = document.getElementById('tombol-fav');
  function kunci() { return terpilih.value + ':' + awal.value + '-' + akhir.value; }
  function tandaiFav() {
    if (!tFav) return;
    var ada = FAV.daftar.indexOf(kunci()) >= 0;
    tFav.setAttribute('aria-pressed', ada ? 'true' : 'false');
    tFav.querySelector('span').textContent = ada ? '★' : '☆';
    tFav.querySelector('em').textContent = ada ? 'Favorit' : 'Favoritkan';
  }
  if (tFav) tFav.addEventListener('click', function () {
    var k = kunci(), ada = FAV.daftar.indexOf(k) >= 0;
    var d = new FormData();
    d.append('csrf', FAV.csrf); d.append('aksi', ada ? 'hapus' : 'tambah');
    d.append('surah', terpilih.value); d.append('awal', awal.value); d.append('akhir', akhir.value);
    tFav.disabled = true;
    fetch('api/favorit.php', { method: 'POST', body: d, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
      .then(function (j) {
        tFav.disabled = false;
        if (!j.ok) { ket.textContent = j.pesan || 'Favorit belum tersimpan. Coba lagi.'; return; }
        if (ada) FAV.daftar.splice(FAV.daftar.indexOf(k), 1); else FAV.daftar.push(k);
        tandaiFav();
        ket.textContent = ada ? 'Dihapus dari favorit.' : 'Tersimpan di favorit. Muncul di Pintasan saat beranda dibuka lagi.';
      })
      .catch(function () { tFav.disabled = false; ket.textContent = 'Tidak tersambung. Coba lagi.'; });
  });
  [pilihJuz, surahJuz, surahAll, tabJuz, tabSurah].forEach(function (el) {
    el.addEventListener('change', tandaiFav); el.addEventListener('click', tandaiFav);
  });
  tandaiFav();

  // ---------------------------------------------- cari surah dan ayat
  // Nama Latin ditulis beragam (Ikhlas, Al-Ikhlaas, Yasin, Yaa Siin), jadi
  // dibandingkan setelah awalan Al-, huruf ganda dan h di akhir dibuang.
  function rapikan(t) {
    return String(t).toLowerCase()
      .replace(/^(al|an|ash|as|at|ad|az|ar|adh|ath)[-\s]/, '')
      .replace(/[^a-z]/g, '')
      .replace(/e{2,}/g, 'i').replace(/o{2,}/g, 'u')
      .replace(/(.)\1+/g, '$1')
      .replace(/h$/, '');
  }
  data.forEach(function (s) { s._k = rapikan(s.nama); });

  var cari = document.getElementById('cari-surah');
  var hasil = document.getElementById('cari-hasil');

  function urai(q) {
    q = q.trim().replace(/^(surah|surat|qs\.?)\s*/i, '');
    // "2:255", "2:1-5", "112", "112 1-4"
    var m = q.match(/^(\d{1,3})(?:\s*[:\s]\s*(\d{1,3})(?:\s*-\s*(\d{1,3}))?)?$/);
    if (m) return { no: Number(m[1]), a: m[2] ? Number(m[2]) : null, b: m[3] ? Number(m[3]) : null };
    // "mulk", "mulk 1-5", "baqarah 255"
    m = q.match(/^(.*?[a-zA-Z'][^\d]*?)\s*(?:(\d{1,3})(?:\s*-\s*(\d{1,3}))?)?$/);
    if (m) return { nama: rapikan(m[1]), a: m[2] ? Number(m[2]) : null, b: m[3] ? Number(m[3]) : null };
    return null;
  }

  function temukan(u) {
    if (!u) return [];
    if (u.no) return peta[u.no] ? [peta[u.no]] : [];
    if (!u.nama || u.nama.length < 2) return [];
    var awalan = [], dalam = [];
    data.forEach(function (s) {
      if (s._k.indexOf(u.nama) === 0 || (u.nama.length >= 4 && u.nama.indexOf(s._k) === 0)) awalan.push(s);
      else if (s._k.indexOf(u.nama) > 0) dalam.push(s);
    });
    return awalan.concat(dalam).slice(0, 6);
  }

  function rentangDari(u, s) {
    if (u.a === null) return null;
    var a = Math.max(1, Math.min(s.ayat, u.a));
    var b = u.b === null ? a : Math.max(a, Math.min(s.ayat, u.b));
    return [a, b];
  }

  function tampilHasil() {
    var u = urai(cari.value), daftar = temukan(u);
    hasil.innerHTML = '';
    if (!cari.value.trim()) { hasil.hidden = true; return; }
    if (!daftar.length) {
      hasil.innerHTML = '<p class="cari-kosong">Tidak ketemu. Coba nama lain atau nomor surah, misal 67 atau 2:255.</p>';
      hasil.hidden = false; return;
    }
    daftar.forEach(function (s) {
      var r = rentangDari(u, s);
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'cari-item'; b.setAttribute('role', 'option');
      b.innerHTML = '<span class="ci-no"></span><span class="ci-nama"></span><span class="ci-ket"></span>';
      b.querySelector('.ci-no').textContent = s.id;
      b.querySelector('.ci-nama').textContent = s.nama;
      b.querySelector('.ci-ket').textContent = r
        ? (r[0] === r[1] ? 'ayat ' + r[0] : 'ayat ' + r[0] + ' sampai ' + r[1])
        : s.ayat + ' ayat';
      b.addEventListener('click', function () { pakaiHasil(s, r); });
      hasil.appendChild(b);
    });
    hasil.hidden = false;
  }

  function pakaiHasil(s, r) {
    gantiTab(false);
    surahAll.value = String(s.id);
    pakaiSurah(s.id, false);
    if (r) { awal.value = String(r[0]); akhir.value = String(r[1]); }
    tulisRentang(); tandaiFav();
    cari.value = s.nama + (r ? ' ' + r[0] + (r[1] !== r[0] ? '-' + r[1] : '') : '');
    hasil.hidden = true;
    var kotak = document.querySelector('.rentang');
    if (kotak) {
      kotak.classList.remove('kedip'); void kotak.offsetWidth; kotak.classList.add('kedip');
      kotak.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }

  if (cari) {
    cari.addEventListener('input', tampilHasil);
    cari.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        var p = hasil.querySelector('.cari-item'); if (p) p.click();
      }
      if (e.key === 'Escape') { hasil.hidden = true; }
    });
  }
})();
