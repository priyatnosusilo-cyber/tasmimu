// Pemutar suara adab. Rekamannya suara orang tua sendiri, dipasang di
// ortu_suara.php. Kalau belum ada, semuanya tetap jalan, cuma tanpa bunyi.
//
// Tidak ada apa pun di sini yang berbunyi di atas mushaf. Ta'awudz dan
// basmalah berbunyi di gerbang, sebelum mushaf digambar. Hamdalah dan
// barakallah di layar selesai, setelah bacaan ditutup.
(function () {
  var peta = window.TM_ADAB || {};
  var simpan = {};

  function ambil(jenis) {
    if (!peta[jenis]) return null;
    if (!simpan[jenis]) {
      var a = new Audio(peta[jenis]);
      a.preload = 'auto';
      simpan[jenis] = a;
    }
    return simpan[jenis];
  }

  // Selalu selesai, bahkan kalau peramban menolak memutar. Bunyi tidak boleh
  // jadi syarat anak bisa lanjut.
  function putar(jenis) {
    return new Promise(function (selesai) {
      var a = ambil(jenis);
      if (!a) { selesai(false); return; }
      var sudah = false;
      function tutup(ok) { if (!sudah) { sudah = true; selesai(ok); } }
      a.onended = function () { tutup(true); };
      a.onerror = function () { tutup(false); };
      setTimeout(function () { tutup(false); }, 9000);
      try {
        a.currentTime = 0;
        var p = a.play();
        if (p && p.catch) p.catch(function () { tutup(false); });
      } catch (e) { tutup(false); }
    });
  }

  function berurutan(daftar) {
    return daftar.reduce(function (rantai, j) {
      return rantai.then(function () { return putar(j); });
    }, Promise.resolve());
  }

  window.TMAdab = { putar: putar, berurutan: berurutan, punya: function (j) { return !!peta[j]; } };

  // ------------------------------------------------------------- gerbang
  // Satu ketukan sebelum mushaf terbuka. Ketukan itu juga yang mengizinkan
  // peramban membunyikan suara: tanpa gerbang, audio pasti diblokir.
  var gerbang = document.getElementById('gerbang');
  if (gerbang) {
    var tombol = gerbang.querySelector('[data-masuk]');
    var ket = gerbang.querySelector('[data-ket]');
    var jalan = false;

    tombol.addEventListener('click', function () {
      if (jalan) return;
      jalan = true;
      tombol.disabled = true;
      var ada = window.TMAdab.punya('taawudz') || window.TMAdab.punya('basmalah');
      if (ada) {
        tombol.textContent = 'Mendengarkan...';
        if (ket) ket.textContent = 'Setelah selesai, mushaf terbuka sendiri.';
      }
      berurutan(['taawudz', 'basmalah']).then(buka);
    });

    function buka() {
      gerbang.remove();
      document.body.classList.remove('terkunci');
      if (typeof window.tmMulaiJam === 'function') window.tmMulaiJam();
    }
  }

  // --------------------------------------------------- layar selesai sesi
  if (window.TM_SELESAI) {
    var urut = ['hamdalah'];
    if (window.TM_LENCANA) urut.push('barakallah');
    // Peramban boleh menolak memutar tanpa ketukan. Kalau ditolak, tombol
    // kecil muncul supaya anak tetap bisa mendengarnya.
    berurutan(urut).then(function () {});
    var tb = document.getElementById('putar-hamdalah');
    if (tb) {
      tb.addEventListener('click', function () { berurutan(urut); });
      tb.hidden = !window.TMAdab.punya('hamdalah');
    }
  }

  // ---------------------------------------------------- tombol jazakallah
  var jz = document.getElementById('jazakallah');
  if (jz) {
    jz.addEventListener('click', function () {
      jz.disabled = true;
      jz.textContent = 'Jazakallahu khairan';
      putar('jazakallah').then(function () {
        setTimeout(function () { jz.disabled = false; }, 400);
      });
    });
  }
})();
