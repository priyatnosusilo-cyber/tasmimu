// Perekam suara adab. Dipakai hanya di ortu_suara.php, di area yang dijaga PIN.
// Mikrofon dibuka saat tombol Rekam ditekan dan ditutup lagi begitu selesai,
// supaya lampu mikrofon tidak menyala lebih lama daripada perlunya.
(function () {
  var BATAS = 8000; // milidetik, berhenti sendiri

  function pilihMime() {
    var calon = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4'];
    for (var i = 0; i < calon.length; i++) {
      if (window.MediaRecorder && MediaRecorder.isTypeSupported(calon[i])) return calon[i];
    }
    return '';
  }

  function pasang(kotak) {
    var jenis = kotak.getAttribute('data-jenis');
    var bRekam = kotak.querySelector('[data-rekam]');
    var bStop = kotak.querySelector('[data-stop]');
    var audio = kotak.querySelector('[data-putar]');
    var status = kotak.querySelector('[data-status]');
    var pesan = kotak.querySelector('[data-pesan]');
    var rec = null, arus = null, potong = [], jam = null, mulai = 0;

    function kabar(t, buruk) {
      pesan.textContent = t || '';
      pesan.style.color = buruk ? '#B4442E' : '';
    }

    function bersih() {
      if (jam) { clearTimeout(jam); jam = null; }
      if (arus) { arus.getTracks().forEach(function (t) { t.stop(); }); arus = null; }
      bRekam.hidden = false;
      bStop.hidden = true;
    }

    bRekam.addEventListener('click', function () {
      if (!navigator.mediaDevices || !window.MediaRecorder) {
        kabar('Peramban ini tidak bisa merekam. Coba Chrome atau Edge terbaru.', true);
        return;
      }
      kabar('Meminta izin mikrofon...');
      navigator.mediaDevices.getUserMedia({ audio: true }).then(function (s) {
        arus = s;
        potong = [];
        var mime = pilihMime();
        rec = new MediaRecorder(s, mime ? { mimeType: mime } : undefined);
        rec.ondataavailable = function (e) { if (e.data && e.data.size) potong.push(e.data); };
        rec.onstop = function () { kirim(mime); };
        rec.start();
        mulai = Date.now();
        bRekam.hidden = true;
        bStop.hidden = false;
        kabar('Merekam... tekan Berhenti kalau sudah.');
        jam = setTimeout(function () { if (rec && rec.state === 'recording') rec.stop(); }, BATAS);
      }).catch(function () {
        kabar('Mikrofon tidak bisa dipakai. Periksa izin di peramban.', true);
        bersih();
      });
    });

    bStop.addEventListener('click', function () {
      if (rec && rec.state === 'recording') rec.stop();
    });

    function kirim(mime) {
      var detik = Math.round((Date.now() - mulai) / 1000);
      bersih();
      var gumpal = new Blob(potong, { type: mime || 'audio/webm' });
      if (gumpal.size < 400) {
        kabar('Rekamannya terlalu pendek. Coba lagi.', true);
        return;
      }
      kabar('Menyimpan...');
      var fd = new FormData();
      fd.append('csrf', window.TM_CSRF);
      fd.append('jenis', jenis);
      fd.append('detik', String(detik));
      fd.append('mime', (mime || 'audio/webm').split(';')[0]);
      fd.append('suara', gumpal, jenis + '.webm');

      fetch('api/suara.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
        .then(function (j) {
          if (!j.ok) {
            kabar('Gagal disimpan' + (j.sebab ? ': ' + j.sebab : '') + '.', true);
            return;
          }
          audio.src = 'api/adab.php?jenis=' + encodeURIComponent(jenis) + '&t=' + Date.now();
          audio.hidden = false;
          status.textContent = 'sudah ada';
          status.className = 'pill g';
          kabar('Tersimpan, ' + detik + ' detik. Dengarkan dulu sebelum ditinggal.');
        })
        .catch(function () { kabar('Gagal mengirim ke server.', true); });
    }
  }

  document.querySelectorAll('.rekam[data-jenis]').forEach(pasang);
})();
