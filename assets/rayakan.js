(function () {
  // Layar ini satu-satunya tempat yang berbunyi. Bacaan sudah ditutup, jadi
  // tidak ada bunyi yang menimpa mushaf. Nadanya dibangkitkan WebAudio, bukan
  // berkas musik: nol bita, dan bukan musik berinstrumen.
  var bintang = window.BINTANG || 0;

  function konfeti(jumlah) {
    var warna = ['#0E7180', '#C9A24A', '#1C6B45', '#6B3FA0', '#B4442E'];
    var wadah = document.createElement('div');
    wadah.className = 'konfeti';
    document.body.appendChild(wadah);
    for (var i = 0; i < jumlah; i++) {
      var k = document.createElement('i');
      k.style.left = Math.random() * 100 + 'vw';
      k.style.background = warna[i % warna.length];
      k.style.animationDelay = (Math.random() * 0.6) + 's';
      k.style.animationDuration = (1.8 + Math.random() * 1.2) + 's';
      k.style.transform = 'rotate(' + Math.random() * 360 + 'deg)';
      wadah.appendChild(k);
    }
    setTimeout(function () { wadah.remove(); }, 3600);
  }

  function nada(urutan) {
    if (!window.BUNYI) return;
    var AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return;
    try {
      var ac = new AC();
      urutan.forEach(function (n, i) {
        var o = ac.createOscillator();
        var g = ac.createGain();
        o.type = 'sine';
        o.frequency.value = n;
        var t = ac.currentTime + i * 0.13;
        g.gain.setValueAtTime(0.0001, t);
        g.gain.exponentialRampToValueAtTime(0.12, t + 0.03);
        g.gain.exponentialRampToValueAtTime(0.0001, t + 0.28);
        o.connect(g); g.connect(ac.destination);
        o.start(t); o.stop(t + 0.3);
      });
      setTimeout(function () { ac.close(); }, 1600);
    } catch (e) {}
  }

  if (navigator.vibrate) {
    try { navigator.vibrate(bintang >= 2 ? [20, 50, 20] : 20); } catch (e) {}
  }

  if (bintang >= 3)      { konfeti(70); nada([523.25, 659.25, 783.99, 1046.5]); }
  else if (bintang === 2){ konfeti(40); nada([523.25, 659.25, 783.99]); }
  else if (bintang === 1){ nada([523.25, 659.25]); }
})();
