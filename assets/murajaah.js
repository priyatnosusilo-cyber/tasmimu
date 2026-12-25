(function () {
  var S = window.TASMIMU;
  var mushaf = document.getElementById('mushaf');
  var dibuka = {};        // kata_id -> 1, sekali hitung saja
  var bantuan = 0;
  var mulaiSesi = Date.now();
  var terkirim = false;

  // Dua mode.
  //  sendiri: semua ayat dianggap lancar. Anak mengetuk NOMOR ayat yang
  //           tersendat: sekali ragu, dua kali ulangi, tiga kali kembali.
  //  simak:   penyimak memegang HP. Teks tampil penuh, penyimak mengetuk
  //           KATA yang salah. Tekan lama untuk memilih jenis kesalahan.
  var mode = 'sendiri';
  var tanda = {};         // ayat_id -> 'ragu' | 'ulangi'   (mode sendiri)
  var salah = {};         // kata_id -> jenis               (mode simak)
  var penyimak = null;    // profil id penyimak
  var JENIS = { lupa: 'lupa', tertukar: 'tertukar', makhraj: 'makhraj', tajwid: 'tajwid', waqaf: 'waqaf' };

  // Dipanggil gerbang adab setelah ta'awudz dan basmalah selesai. Tanpa ini
  // waktu baca ikut terhitung selama anak masih mendengarkan pembuka.
  window.tmMulaiJam = function () { mulaiSesi = Date.now(); };

  // Getaran halus. Tidak ada bunyi di layar ini: bunyi permainan di atas
  // mushaf tidak pantas dan mengganggu hafalan. Bunyi ditaruh di layar
  // selesai sesi, setelah bacaan ditutup.
  function getar(pola) {
    if (navigator.vibrate) { try { navigator.vibrate(pola); } catch (e) {} }
  }

  function gambar() {
    mushaf.innerHTML = '';
    mushaf.classList.toggle('simak', mode === 'simak');
    S.ayat.forEach(function (a) {
      var blok = document.createElement('div');
      blok.className = 'ayah';
      blok.dataset.ayat = a.id;

      var baris = document.createElement('div');
      baris.className = 'ar';

      // Nomor ayat. Di mode sendiri, inilah yang diketuk untuk menandai.
      var no = document.createElement('button');
      no.type = 'button';
      no.className = 'no';
      no.dataset.ayat = a.id;
      no.textContent = a.nomor;
      no.title = (a.potongan ? ('ayat ' + a.nomor + ', potongan ' + a.potongan + ' dari ' + a.dari)
                              : ('ayat ' + a.nomor));
      no.addEventListener('click', function () { if (mode === 'sendiri') ketukNomor(a.id); });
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
        s.dataset.kata = k.id;
        if (k.b) s.classList.add('blur');
        if (k.x) s.classList.add('tutup');
        if (dibuka[k.id]) s.classList.add('used');
        if (salah[k.id]) { s.classList.add('salah'); s.dataset.jenis = salah[k.id]; }
        if (mode === 'simak') {
          pasangSimak(s, k);
        } else if (k.b || k.x) {
          s.addEventListener('click', function () { buka(s, k); });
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
      mushaf.appendChild(blok);
    });
    pasangTanda();
  }

  // ---- mode sendiri: tandai yang tersendat saja ---------------------------
  function ketukNomor(ayatId) {
    var kini = tanda[ayatId];
    var baru = !kini ? 'ragu' : (kini === 'ragu' ? 'ulangi' : null);
    if (baru) tanda[ayatId] = baru; else delete tanda[ayatId];
    getar(baru === 'ulangi' ? [25, 60, 25] : (baru ? 30 : 12));
    pasangTanda();
    hitungSisa();
  }

  function pasangTanda() {
    [].forEach.call(mushaf.querySelectorAll('.no'), function (no) {
      var t = mode === 'sendiri' ? tanda[no.dataset.ayat] : null;
      no.classList.toggle('t-ragu', t === 'ragu');
      no.classList.toggle('t-ulangi', t === 'ulangi');
      no.setAttribute('aria-label', 'Ayat ' + no.textContent + ': ' + (t || 'lancar')
        + (mode === 'sendiri' ? '. Ketuk untuk mengganti tanda.' : ''));
    });
  }

  // ---- mode simak: ketuk kata yang salah ------------------------------------
  var tekanLama = null;
  function pasangSimak(s, k) {
    var lama = false;
    s.addEventListener('pointerdown', function () {
      lama = false;
      clearTimeout(tekanLama);
      tekanLama = setTimeout(function () { lama = true; bukaJenis(s, k); }, 500);
    });
    ['pointerup', 'pointerleave', 'pointercancel'].forEach(function (ev) {
      s.addEventListener(ev, function () { clearTimeout(tekanLama); });
    });
    s.addEventListener('contextmenu', function (e) { e.preventDefault(); });
    s.addEventListener('click', function () {
      if (lama) return;
      if (salah[k.id]) delete salah[k.id]; else salah[k.id] = 'lupa';
      tulisSalah(s, k.id);
      getar(salah[k.id] ? 30 : 12);
      hitungSisa();
    });
  }

  function tulisSalah(s, kid) {
    s.classList.toggle('salah', !!salah[kid]);
    if (salah[kid]) s.dataset.jenis = salah[kid]; else delete s.dataset.jenis;
  }

  var lembar = document.getElementById('lembar-jenis');
  var kataPilih = null;
  function bukaJenis(s, k) {
    if (!lembar) return;
    kataPilih = { s: s, k: k };
    getar(20);
    lembar.hidden = false;
    var b = lembar.querySelector('[data-jenis="' + (salah[k.id] || 'lupa') + '"]');
    if (b) b.focus();
  }
  if (lembar) {
    lembar.addEventListener('click', function (e) {
      var b = e.target.closest('[data-jenis]');
      if (!b || !kataPilih) { if (e.target === lembar) lembar.hidden = true; return; }
      var j = b.getAttribute('data-jenis');
      if (j === 'hapus') delete salah[kataPilih.k.id];
      else if (JENIS[j]) salah[kataPilih.k.id] = j;
      tulisSalah(kataPilih.s, kataPilih.k.id);
      lembar.hidden = true;
      kataPilih = null;
      hitungSisa();
    });
  }

  // ---- pilihan mode dan penyimak --------------------------------------------
  var barMode = document.getElementById('pilih-mode');
  var kotakPenyimak = document.getElementById('penyimak');
  function pasangMode(m) {
    mode = m;
    [].forEach.call(barMode.querySelectorAll('[data-mode]'), function (b) {
      b.setAttribute('aria-pressed', b.getAttribute('data-mode') === m ? 'true' : 'false');
    });
    kotakPenyimak.hidden = m !== 'simak';
    document.getElementById('levels').classList.toggle('mati', m === 'simak');
    document.getElementById('petunjuk-sendiri').hidden = m !== 'sendiri';
    document.getElementById('petunjuk-simak').hidden = m !== 'simak';
    gambar();
    hitungSisa();
  }

  if (barMode) {
    barMode.addEventListener('click', function (e) {
      var b = e.target.closest('[data-mode]');
      if (!b || terkirim) return;
      var m = b.getAttribute('data-mode');
      if (m === mode) return;
      if (m === 'sendiri' && Object.keys(salah).length) {
        kabarTingkat('Masih ada kesalahan yang ditandai penyimak. Hapus dulu, atau selesaikan simakannya.');
        return;
      }
      if (m === 'simak') {
        // Penyimak perlu melihat teks lengkap: ganti ke tingkat baca.
        gantiTingkat(0, function (ok) {
          if (!ok) return;
          pasangMode('simak');
          kabarTingkat('Mode disimak. Teks tampil penuh untuk penyimak. Ketuk kata yang salah.');
        });
      } else {
        pasangMode('sendiri');
        kabarTingkat('Mode sendiri. Sesi ini sempat tampil penuh, jadi tidak ikut menaikkan tingkat.');
      }
    });
  }

  if (kotakPenyimak) {
    kotakPenyimak.addEventListener('click', function (e) {
      var b = e.target.closest('[data-penyimak]');
      if (!b) return;
      penyimak = parseInt(b.getAttribute('data-penyimak'), 10);
      [].forEach.call(kotakPenyimak.querySelectorAll('[data-penyimak]'), function (x) {
        x.setAttribute('aria-pressed', x === b ? 'true' : 'false');
      });
      hitungSisa();
    });
  }

  function hitungSisa() {
    var b = document.getElementById('selesai');
    if (mode === 'simak') {
      var n = Object.keys(salah).length;
      b.textContent = !penyimak ? 'Pilih dulu siapa yang menyimak'
        : ('Selesai simakan, ' + (n ? n + ' kesalahan' : 'tanpa kesalahan'));
      b.classList.toggle('siap', !!penyimak);
    } else {
      var t = Object.keys(tanda).length;
      b.textContent = 'Selesai sesi' + (t ? ', ' + t + ' ayat ditandai' : '');
      b.classList.add('siap');
    }
  }

  // ---- membuka kata tertutup (mode sendiri) ----------------------------------
  function buka(s, k) {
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

  // ---- pindah tingkat di tengah sesi ----------------------------------------
  // Sesi, tanda, bantuan, dan jam baca tetap; teks ayat berganti tampilan.
  var pindahJalan = false;
  function gantiTingkat(ke, lalu) {
    if (pindahJalan) return;
    pindahJalan = true;
    var d = new FormData();
    d.append('csrf', S.csrf);
    d.append('sesi', S.sesi);
    d.append('tingkat', ke);
    d.append('acak', S.acak);

    kirimTingkat(d, 0, function (j, galat) {
      pindahJalan = false;
      if (galat || !j || !j.ok || !j.ayat || j.ayat.length !== S.ayat.length) {
        kabarTingkat(galat || 'Tingkat tidak bisa diganti. Coba lagi.');
        if (lalu) lalu(false);
        return;
      }
      S.ayat = j.ayat;
      S.tingkat = ke;
      [].forEach.call(document.querySelectorAll('.lv'), function (x) {
        x.setAttribute('aria-pressed', parseInt(x.getAttribute('data-lv'), 10) === ke ? 'true' : 'false');
      });
      tandaiAcak();
      gambar();
      if (lalu) lalu(true, j);
    });
  }

  // Satu kali coba ulang kalau sambungan putus sebentar (sinyal HP naik turun).
  // Jawaban yang bukan JSON (token kedaluwarsa) dan sesi yang sudah ditutup
  // diberi pesan yang jelas, bukan "coba lagi" yang tidak akan pernah berhasil.
  function kirimTingkat(d, ke, selesai) {
    fetch('api/tingkat.php', { method: 'POST', body: d, credentials: 'same-origin' })
      .then(function (r) {
        return r.text().then(function (t) {
          var j = null;
          try { j = JSON.parse(t); } catch (e) { j = null; }
          if (r.status === 400) return selesai(null, 'Halaman ini sudah lama terbuka. Muat ulang halaman, lalu pilih tingkat lagi.');
          if (r.status === 404) return selesai(null, 'Sesi ini sudah ditutup. Kembali ke beranda untuk mulai lagi.');
          if (!r.ok || !j) {
            if (ke < 1) return setTimeout(function () { kirimTingkat(d, ke + 1, selesai); }, 700);
            return selesai(null, 'Server sedang sibuk. Tingkat belum diganti, coba lagi sebentar.');
          }
          selesai(j, null);
        });
      })
      .catch(function () {
        if (ke < 1) return setTimeout(function () { kirimTingkat(d, ke + 1, selesai); }, 700);
        selesai(null, 'Tidak tersambung. Tingkat belum diganti.');
      });
  }

  // Tombol 30/50/70 hanya tampil di tingkat acak, dan ikut muncul kalau
  // pindah ke acak di tengah sesi.
  var kotakAcak = document.getElementById('pilih-acak');
  function tandaiAcak() {
    if (!kotakAcak) return;
    kotakAcak.hidden = S.tingkat !== 6 || mode === 'simak';
    [].forEach.call(kotakAcak.querySelectorAll('[data-acak]'), function (x) {
      var on = parseInt(x.getAttribute('data-acak'), 10) === S.acak;
      x.classList.toggle('pri', on);
      x.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }
  if (kotakAcak) kotakAcak.addEventListener('click', function (e) {
    var b = e.target.closest('[data-acak]');
    if (!b || terkirim || pindahJalan) return;
    var pc = parseInt(b.getAttribute('data-acak'), 10);
    if (pc === S.acak) return;
    var lama = S.acak;
    S.acak = pc;
    gantiTingkat(6, function (ok) {
      if (ok) kabarTingkat('Sekarang ' + pc + '% kata ditutup.');
      else { S.acak = lama; tandaiAcak(); }
    });
  });

  document.getElementById('levels').addEventListener('click', function (e) {
    var b = e.target.closest('.lv');
    if (!b || terkirim || mode === 'simak') return;
    var ke = parseInt(b.getAttribute('data-lv'), 10);
    if (ke === S.tingkat) return;
    gantiTingkat(ke, function (ok, j) {
      if (ok) kabarTingkat('Pindah ke ' + j.nama + '.');
    });
  });

  function kabarTingkat(teks) {
    var el = document.getElementById('kabar-tingkat');
    if (!el) return;
    el.textContent = teks;
    el.hidden = false;
    clearTimeout(kabarTingkat.jam);
    kabarTingkat.jam = setTimeout(function () { el.hidden = true; }, 4500);
  }

  // ---- selesai ---------------------------------------------------------------
  document.getElementById('selesai').addEventListener('click', function () {
    if (terkirim) return;
    if (mode === 'simak' && !penyimak) {
      kabarTingkat('Pilih dulu siapa yang menyimak.');
      kotakPenyimak.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    terkirim = true;
    var tombol = this;
    tombol.setAttribute('disabled', 'disabled');
    tombol.textContent = 'Menyimpan...';

    // Waktu per ayat tidak diukur lagi (tidak ada ketukan per ayat), jadi
    // dikirim 0 dan dicatat "tidak terukur", bukan dikarang.
    var perAyat = {};
    S.ayat.forEach(function (a) {
      perAyat[a.id] = { detik: 0, rasa: tanda[a.id] || 'lancar' };
    });
    var kesalahan = Object.keys(salah).map(function (kid) {
      return { kata: parseInt(kid, 10), jenis: salah[kid] };
    });

    var d = new FormData();
    d.append('csrf', S.csrf);
    d.append('sesi', S.sesi);
    d.append('tingkat', S.tingkat);
    d.append('detik', Math.round((Date.now() - mulaiSesi) / 1000));
    d.append('mode', mode);
    d.append('per_ayat', JSON.stringify(mode === 'sendiri' ? perAyat : {}));
    if (mode === 'simak') {
      d.append('penyimak', penyimak);
      d.append('kesalahan', JSON.stringify(kesalahan));
    }

    fetch('api/sesi.php', { method: 'POST', body: d })
      .then(function (r) { return r.json().then(function (j) { return { r: r, j: j }; }); })
      .then(function (x) {
        if (!x.r.ok || !x.j || !x.j.ok) {
          terkirim = false;
          tombol.removeAttribute('disabled');
          hitungSisa();
          kabarTingkat((x.j && x.j.pesan) || 'Sesi belum tersimpan. Coba lagi.');
          return;
        }
        window.location.href = 'selesai.php?sesi=' + S.sesi;
      })
      .catch(function () {
        terkirim = false;
        tombol.removeAttribute('disabled');
        hitungSisa();
        kabarTingkat('Tidak tersambung. Sesi belum tersimpan, coba lagi.');
      });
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

  // Pilihan font. Disimpan per profil dan sebagai pilihan terakhir perangkat
  // ini; kepala halaman memasangnya sebelum tergambar.
  var pilihFont = document.getElementById('pilih-font');
  if (pilihFont) {
    pilihFont.value = document.documentElement.dataset.font || 'naskh';
    pilihFont.addEventListener('change', function () {
      var f = pilihFont.value;
      if (f === 'naskh') delete document.documentElement.dataset.font;
      else document.documentElement.dataset.font = f;
      try {
        localStorage.setItem('tasmimu-font-' + S.profil, f);
        localStorage.setItem('tasmimu-font', f);
      } catch (e) {}
    });
  }

  gambar();
  ukur();
  hitungSisa();
})();
