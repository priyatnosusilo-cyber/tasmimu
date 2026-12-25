// TasmiMu - service worker sederhana.
// Yang disimpan cuma kerangka tampilan dan halaman teks yang sudah pernah
// dibuka. Data siswa tidak pernah disimpan di cache, supaya tidak tertinggal
// di perangkat bersama.
const CACHE = 'tasmimu-v7';
const RANGKA = ['assets/app.css', 'assets/murajaah.js', 'assets/ikon.svg', 'manifest.json'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(RANGKA)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys()
      .then((k) => Promise.all(k.filter((x) => x !== CACHE).map((x) => caches.delete(x))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url);

  // Jangan pernah menyimpan jawaban api, halaman masuk, atau berkas bukti.
  if (e.request.method !== 'GET'
      || url.pathname.includes('/api/')
      || url.pathname.endsWith('masuk.php')
      || url.pathname.endsWith('keluar.php')) {
    return;
  }

  // Halaman yang membuka atau menutup sesi tidak boleh diambil dari cache.
  // Kalau sinyal putus sebentar dan murajaah.php lama dari cache yang tampil,
  // anak kembali ke ta'awudz dengan nomor sesi lama, lalu ganti tingkat gagal.
  // Yang boleh disimpan hanya berkas tampilan dan halaman bacaan.
  const bolehSimpan = url.pathname.includes('/assets/')
    || url.pathname.endsWith('manifest.json')
    || url.pathname.endsWith('panduan.php')
    || url.pathname.endsWith('privasi.php');
  if (!bolehSimpan) {
    return;
  }

  // Semuanya jaringan dulu, cache hanya cadangan saat jaringan mati.
  // Sengaja tidak memakai cache dulu untuk css dan js: selama aplikasi masih
  // sering diubah, cache yang basi lebih merepotkan daripada hemat muatnya.
  e.respondWith(
    fetch(e.request)
      .then((r) => {
        if (r && r.ok && r.type === 'basic') {
          const salinan = r.clone();
          caches.open(CACHE).then((c) => c.put(e.request, salinan));
        }
        return r;
      })
      .catch(() => caches.match(e.request))
  );
});
