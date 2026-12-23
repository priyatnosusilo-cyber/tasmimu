(function () {
  var S = window.TASMIMU;
  var mushaf = document.getElementById('mushaf');
  var dibuka = {};        // kata_id -> 1, sekali hitung saja
  var bantuan = 0;
  var mulaiSesi = Date.now();
  // Ikon tombol jawaban: garis sederhana, satu gaya, bukan emoji.
  var SVG_A = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">';
  var IKON_RASA = {
    lancar: SVG_A + '<path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
    ragu:   SVG_A + '<path d="M12 5v9"/><circle cx="12" cy="18.6" r="1.4" fill="currentColor" stroke="none"/></svg>',
    ulangi: SVG_A + '<path d="M4.5 11a7.5 7.5 0 0 1 13-4.3L19.5 9"/><path d="M19.5 4v5h-5"/><path d="M19.5 13a7.5 7.5 0 0 1-13 4.3L4.5 15"/><path d="M4.5 20v-5h5"/></svg>'
  };
  var jawab = {};         // ayat_id -> {detik, rasa}
  var jamAyat = Date.now();
  var urut = 0;
  var terkirim = false;

  // Dipanggil gerbang adab setelah ta'awudz dan basmalah selesai. Tanpa ini
  // waktu baca ikut terhitung selama anak masih mendengarkan pembuka.
  window.tmMulaiJam = function () { mulaiSesi = Date.now(); jamAyat = Date.now(); };

  // Getaran halus. Tidak ada bunyi di layar ini: bunyi permainan di atas
  // mushaf tidak pantas dan mengganggu hafalan. Bunyi ditaruh di layar
  // selesai sesi, setelah bacaan ditutup.
  function getar(pola) {
    if (navigator.vibrate) { try { navigator.vibrate(pola); } catch (e) {} }
  }

  function gambar() {
    mushaf.innerHTML = '';
    S.ayat.forEach(function (a, idx) {
      var blok = document.createElement('div');
      blok.className = 'ayah';
      // Ayat yang sudah dijawab tetap ditandai setelah tampilan digambar ulang
      // karena pindah tingkat.
      var lalu = jawab[a.id];

      var baris = document.createElement('div');
      baris.className = 'ar';

      var no = document.createElement('span');
      no.className = 'no';
      no.textContent = a.nomor;
      no.title = a.potongan ? ('ayat ' + a.nomor + ', potongan ' + a.potongan + ' dari ' + a.dari)
                            : ('ayat ' + a.nomor);
      baris.appendChild(no);

      if (a.potongan) {
        var tag = document.createElement('span');
        tag.className = 'pot';
        tag.textContent = a.potongan + '/' + a.dari;
        baris.appendChild(tag);
      }

      a.kata.forEach(function (k) {
        var s = document.createElement('span');
        if (k.w) {
          s.className = 'waqaf';
          s.textContent = k.t + ' ';
          baris.appendChild(s);
          return;
        }
        s.className = 'w';
        s.textContent = k.t + ' ';
        if (k.b) s.classList.add('blur');
        if (k.x) s.classList.add('tutup');
        if (dibuka[k.id]) s.classList.add('used');
        if (k.b || k.x) {
          s.addEventListener('click', function () { buka(s, k, a.id); });
        }
        baris.appendChild(s);
      });

      blok.appendChild(baris);

      if (a.arti) {
        var arti = document.createElement('p');
        arti.className = 'arti';
        arti.lang = 'id';
        arti.textContent = a.arti;
        blok.appendChild(arti);
      }

      // Tiga tombol jawaban. Ini yang membuat catatannya jujur: tanpa ini
      // aplikasi cuma tahu apa yang diketuk, bukan apakah anaknya membaca.
      var rasa = document.createElement('div');
      rasa.className = 'rasa';
      [['lancar', 'Lancar', IKON_RASA.lancar], ['ragu', 'Ragu', IKON_RASA.ragu], ['ulangi', 'Ulangi', IKON_RASA.ulangi]]
        .forEach(function (x) {
          var b = document.createElement('button');
          b.type = 'button';
          b.className = 'rasa-b rasa-' + x[0];
          b.innerHTML = '<span aria-hidden="true">' + x[2] + '</span>' + x[1];
          if (lalu && lalu.rasa === x[0]) b.classList.add('pilih');
          b.addEventListener('click', function () { pilihRasa(blok, a.id, x[0], idx); });
          rasa.appendChild(b);
        });
      blok.appendChild(rasa);

      if (lalu) blok.classList.add('dijawab');
      mushaf.appendChild(blok);
    });
    sorot();
  }

  function sorot() {
    [].forEach.call(mushaf.children, function (el, i) {
      el.classList.toggle('kini', i === urut);
      el.classList.toggle('sudah', i < urut);
    });
  }

  function pilihRasa(blok, ayatId, rasa, idx) {
    var detik = Math.max(1, Math.round((Date.now() - jamAyat) / 1000));
    jamAyat = Date.now();
    jawab[ayatId] = { detik: detik, rasa: rasa };

    blok.classList.add('dijawab');
    [].forEach.call(blok.querySelectorAll('.rasa-b'), function (b) {
      b.classList.toggle('pilih', b.classList.contains('rasa-' + rasa));
    });

    if (rasa === 'lancar') { getar(18); percik(blok); }
    else if (rasa === 'ragu') { getar(30); }
    else { getar([25, 60, 25]); }

    if (idx >= urut) { urut = idx + 1; }
    sorot();

    var berikut = mushaf.children[urut];
    (berikut || document.getElementById('selesai'))
      .scrollIntoView({ behavior: 'smooth', block: 'center' });
    hitungSisa();
  }

  function percik(blok) {
    var p = document.createElement('span');
    p.className = 'percik';
    p.textContent = '\u2728';
    blok.appendChild(p);
    setTimeout(function () { p.remove(); }, 900);
  }

  function hitungSisa() {
    var sisa = S.ayat.length - Object.keys(jawab).length;
    var b = document.getElementById('selesai');
    b.textContent = sisa > 0 ? ('Selesai sesi, ' + sisa + ' ayat belum dijawab') : 'Selesai sesi';
    b.classList.toggle('siap', sisa === 0);
  }

  function buka(s, k, ayatId) {
    if (s.classList.contains('open')) return;
    var semula = k.t;
    s.classList.add('open', 'used');

    var d = new FormData();
    d.append('csrf', S.csrf);
    d.append('sesi', S.sesi);
    d.append('kata', k.id);

    fetch('api/buka.php', { method: 'POST', body: d })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.ok) { s.classList.remove('open'); return; }
        if (!dibuka[k.id]) { dibuka[k.id] = 1; bantuan++; ukur(); }
        getar(12);
        s.textContent = j.teks + ' ';
        setTimeout(function () {
          s.classList.remove('open');
          s.textContent = semula + ' ';
        }, 3000);
      })
      .catch(function () { s.classList.remove('open'); });
  }

  function ukur() {
    document.getElementById('cnt').textContent = bantuan;
    var r = S.total ? Math.round(bantuan / S.total * 100) : 0;
    document.getElementById('ratio').textContent = r + '%';
  }

  // Pindah tingkat di tengah sesi. Sesi, jawaban, bantuan, dan jam baca
  // tetap; hanya ayat yang belum dijawab yang berganti tampilan.
  var pindahJalan = false;
  document.getElementById('levels').addEventListener('click', function (e) {
    var b = e.target.closest('.lv');
    if (!b || pindahJalan || terkirim) return;
    var ke = parseInt(b.getAttribute('data-lv'), 10);
    if (ke === S.tingkat) return;
    pindahJalan = true;

    var d = new FormData();
    d.append('csrf', S.csrf);
    d.append('sesi', S.sesi);
    d.append('tingkat', ke);
    d.append('acak', S.acak);

    fetch('api/tingkat.php', { method: 'POST', body: d })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        pindahJalan = false;
        if (!j || !j.ok || !j.ayat || j.ayat.length !== S.ayat.length) {
          kabarTingkat('Tingkat tidak bisa diganti. Coba lagi.');
          return;
        }
        j.ayat.forEach(function (baru, i) {
          if (!jawab[S.ayat[i].id]) S.ayat[i] = baru;
        });
        S.tingkat = ke;
        [].forEach.call(document.querySelectorAll('.lv'), function (x) {
          x.setAttribute('aria-pressed', x === b ? 'true' : 'false');
        });
        gambar();
        var sudah = Object.keys(jawab).length;
        kabarTingkat('Pindah ke ' + j.nama + '.'
          + (sudah ? ' Ayat yang sudah dijawab tidak berubah.' : ''));
        var kini = mushaf.children[urut];
        if (kini) kini.scrollIntoView({ behavior: 'smooth', block: 'center' });
      })
      .catch(function () {
        pindahJalan = false;
        kabarTingkat('Tidak tersambung. Tingkat belum diganti.');
      });
  });

  function kabarTingkat(teks) {
    var el = document.getElementById('kabar-tingkat');
    if (!el) return;
    el.textContent = teks;
    el.hidden = false;
    clearTimeout(kabarTingkat.jam);
    kabarTingkat.jam = setTimeout(function () { el.hidden = true; }, 4000);
  }

  document.getElementById('selesai').addEventListener('click', function () {
    if (terkirim) return;
    terkirim = true;
    this.setAttribute('disabled', 'disabled');
    this.textContent = 'Menyimpan...';

    var d = new FormData();
    d.append('csrf', S.csrf);
    d.append('sesi', S.sesi);
    d.append('tingkat', S.tingkat);
    d.append('detik', Math.round((Date.now() - mulaiSesi) / 1000));
    d.append('per_ayat', JSON.stringify(jawab));

    fetch('api/sesi.php', { method: 'POST', body: d })
      .then(function () { window.location.href = 'selesai.php?sesi=' + S.sesi; })
      .catch(function () { window.location.href = 'selesai.php?sesi=' + S.sesi; });
  });

  // ---- bukti suara, hanya kalau orang tua menyalakan ----------------------
  var rekamSelesai = false;
  function kabar(teks, kelas) {
    var el = document.getElementById('kabar-rekam');
    if (!el) return;
    el.textContent = teks;
    el.className = kelas || 'kabar';
  }
  function mulaiRekam() {
    if (!S.rekam || rekamSelesai) return;
    if (!navigator.mediaDevices || !window.MediaRecorder) {
      kabar('Peramban ini tidak bisa merekam, sesi tetap tercatat tanpa suara.');
      return;
    }
    rekamSelesai = true;
    var hitung = 3;
    kabar('Bersiap merekam dalam ' + hitung + ' detik. Bacalah seperti biasa.');
    var jam = setInterval(function () {
      hitung--;
      if (hitung > 0) { kabar('Bersiap merekam dalam ' + hitung + ' detik.'); return; }
      clearInterval(jam);
      rekamSekarang();
    }, 1000);
  }
  function rekamSekarang() {
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (arus) {
      var rec, potongan = [];
      try { rec = new MediaRecorder(arus); }
      catch (e) {
        arus.getTracks().forEach(function (t) { t.stop(); });
        kabar('Perekam tidak bisa dijalankan.');
        return;
      }
      rec.ondataavailable = function (e) { if (e.data && e.data.size) potongan.push(e.data); };
      rec.onstop = function () {
        arus.getTracks().forEach(function (t) { t.stop(); });
        var d = new FormData();
        d.append('csrf', S.csrf);
        d.append('sesi', S.sesi);
        d.append('ayat', S.rekamAyat);
        d.append('detik', S.rekamDetik);
        d.append('suara', new Blob(potongan, { type: 'audio/webm' }), 'rekaman.webm');
        fetch('api/rekam.php', { method: 'POST', body: d })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            kabar(j && j.ok ? 'Rekaman tersimpan sebagai bukti sesi ini.'
                            : 'Rekaman tidak tersimpan, sesi tetap tercatat.');
          })
          .catch(function () { kabar('Rekaman tidak terkirim, sesi tetap tercatat.'); });
      };
      rec.start();
      kabar('Sedang merekam, ' + S.rekamDetik + ' detik.', 'galat');
      setTimeout(function () { if (rec.state !== 'inactive') rec.stop(); }, S.rekamDetik * 1000);
    }).catch(function () { kabar('Mikrofon tidak diizinkan, sesi tetap tercatat tanpa suara.'); });
  }
  if (S.rekam) { setTimeout(mulaiRekam, 20000); }

  // Saklar arti. Pilihannya diingat per profil di perangkat ini; kalau
  // penyimpanan peramban tidak bisa dipakai, arti tetap tampil.
  var saklarArti = document.getElementById('saklar-arti');
  var kunciArti = 'tasmimu-arti-' + S.profil;
  function pasangArti(nyala) {
    document.body.classList.toggle('tanpa-arti', !nyala);
    if (saklarArti) {
      saklarArti.setAttribute('aria-pressed', nyala ? 'true' : 'false');
      saklarArti.textContent = nyala ? 'Sembunyikan arti' : 'Tampilkan arti';
    }
  }
  if (saklarArti) {
    var awalArti = true;
    try { awalArti = localStorage.getItem(kunciArti) !== '0'; } catch (e) {}
    pasangArti(awalArti);
    saklarArti.addEventListener('click', function () {
      var nyala = document.body.classList.contains('tanpa-arti');
      pasangArti(nyala);
      try { localStorage.setItem(kunciArti, nyala ? '1' : '0'); } catch (e) {}
    });
  }

  gambar();
  ukur();
  hitungSisa();
})();
