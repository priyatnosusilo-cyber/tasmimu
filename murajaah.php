<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/tingkat.php';
require_once __DIR__ . '/inc/muatan.php';
require_once __DIR__ . '/inc/suara.php';
require_once __DIR__ . '/inc/antrean.php';
require_once __DIR__ . '/inc/adab.php';
require_once __DIR__ . '/inc/motivasi.php';

$p = wajib_profil();
$rumah = $p['rumah'];

$surah_id = (int)($_GET['surah'] ?? 0);
$awal     = max(1, (int)($_GET['awal'] ?? 1));
$akhir    = max($awal, (int)($_GET['akhir'] ?? $awal));
$tingkat  = tingkat_sah((int)($_GET['tingkat'] ?? TINGKAT_BAWAAN));
$acak     = max(10, min(90, (int)($_GET['acak'] ?? 50)));
$asal     = in_array($_GET['asal'] ?? '', ['target', 'antrean'], true) ? $_GET['asal'] : 'bebas';
// Target hanya dicatat kalau memang milik profil ini dan masih aktif.
$target_id = null;
if ($asal === 'target' && (int)($_GET['target'] ?? 0) > 0) {
    $tg = ambil1('SELECT id FROM target WHERE id = ? AND profil_id = ? AND aktif = 1', [(int)$_GET['target'], (int)$p['id']]);
    $target_id = $tg ? (int)$tg['id'] : null;
}

$surah = ambil1('SELECT * FROM surah WHERE id = ?', [$surah_id]);
if (!$surah) {
    header('Location: anak.php');
    exit;
}
$akhir = min($akhir, (int)$surah['jumlah_ayat']);

$siap = muatan_rentang($surah_id, $awal, $akhir, $tingkat, $acak);
$ayat = $siap['ayat'];
if (!$ayat) {
    header('Location: anak.php');
    exit;
}
$total_kata = $siap['total'];
$muatan     = $siap['muatan'];

jalan(
    'INSERT INTO sesi (profil_id, tingkat, tingkat_awal, tingkat_terendah, surah_id, ayat_awal, ayat_akhir, jumlah_kata, asal, target_id)
     VALUES (?,?,?,?,?,?,?,?,?,?)',
    [$p['id'], $tingkat, $tingkat, $tingkat, $surah_id, $awal, $akhir, $total_kata, $asal, $target_id]
);
$sesi_id = (int)db()->lastInsertId();

// Rekaman suara: diperiksa di server lewat saklar setelan rumah. Ayatnya
// dipilih acak supaya tidak bisa disiapkan lebih dulu.
$rekam = boleh_rekam((int)$p['id'], (int)$rumah['id']);
$rekam_ayat = $rekam && $ayat ? (int)$ayat[array_rand($ayat)]['id'] : 0;
$rekam_detik = max(5, min(30, (int)(cfg()['rekam_detik'] ?? 10)));

$label_asal = ['bebas' => '', 'target' => ' · target', 'antrean' => ' · antrean ulang'];
$adab    = adab_untuk_halaman($rumah);
$gerbang = adab_nyala($rumah);
$m_mulai = $gerbang ? motivasi_hari('mulai', (int)$rumah['id']) : null;

// Calon penyimak: profil lain di rumah ini, orang tua lebih dulu.
$calon_penyimak = ambil(
    "SELECT id, nama, jenis FROM profil WHERE rumah_id = ? AND id <> ? AND aktif = 1
      ORDER BY jenis = 'ortu' DESC, nama",
    [(int)$rumah['id'], (int)$p['id']]
);

kepala($surah['nama_latin'], $p, 'ayat ' . $awal . ' sampai ' . $akhir . $label_asal[$asal], false, true);
?>
<?php if ($gerbang): ?>
<div class="gerbang" id="gerbang">
  <div class="gerbang-isi">
    <?php
      // Basmalah diambil dari teks Tanzil (surah 1 ayat 1), bukan ditulis tangan.
      $basmalah_gerbang = (string)(ambil1('SELECT teks_uthmani FROM ayat WHERE surah_id = 1 AND nomor = 1')['teks_uthmani'] ?? '');
    ?>
    <div class="gerbang-ar" dir="rtl" lang="ar">أَعُوذُ بِاللَّهِ مِنَ الشَّيْطَانِ الرَّجِيمِ</div>
    <?php if ($basmalah_gerbang !== ''): ?>
      <div class="gerbang-ar" dir="rtl" lang="ar"><?= h($basmalah_gerbang) ?></div>
    <?php endif; ?>
    <div class="gerbang-lat">A'udzu billahi minasy syaithanir rajim<br>Bismillahir rahmanir rahim</div>
    <button class="btn pri besar" type="button" data-masuk>Mulai dengan ta'awudz</button>
    <div class="gerbang-ket" data-ket>Duduk tenang dulu. Waktu baca belum berjalan.</div>
    <?php motivasi_kartu($m_mulai, 'tenang'); ?>
  </div>
</div>
<script>document.body.classList.add('terkunci');</script>
<?php endif; ?>
<div class="body">
  <?php if ($surah['basmalah'] && $awal === 1): ?>
    <div class="mushaf" style="padding-bottom:6px;border-bottom:0">
      <div class="ar" style="font-size:22px"><?= h($surah['basmalah']) ?></div>
    </div>
  <?php endif; ?>

  <?php if ($rekam): ?>
    <div class="kabar" id="kabar-rekam">Orang tua menyalakan rekaman bacaan. Saat tiba gilirannya,
    aplikasi merekam <?= $rekam_detik ?> detik pada satu ayat, dan ada aba-aba dulu. Rekaman
    dihapus otomatis setelah <?= max(1, (int)(cfg()['bukti_hari'] ?? 30)) ?> hari.</div>
  <?php endif; ?>

  <div class="mode-bar" id="pilih-mode" role="group" aria-label="Cara murajaah">
    <button type="button" data-mode="sendiri" aria-pressed="true">Sendiri</button>
    <button type="button" data-mode="simak" aria-pressed="false"<?= $calon_penyimak ? '' : ' disabled title="Belum ada profil lain di rumah ini untuk menyimak"' ?>>Disimak</button>
  </div>
  <div class="penyimak" id="penyimak" hidden>
    <span>Yang menyimak:</span>
    <?php foreach ($calon_penyimak as $c): ?>
      <button type="button" data-penyimak="<?= (int)$c['id'] ?>" aria-pressed="false"><?= h($c['nama']) ?></button>
    <?php endforeach; ?>
  </div>
  <div class="levels-tempel">
    <div class="levels" id="levels" role="group" aria-label="Tingkat bantuan, dari mudah ke sulit">
      <?php foreach (URUT_TINGKAT as $n): $t = TINGKAT[$n]; ?>
        <button class="lv" data-lv="<?= $n ?>" aria-pressed="<?= $n === $tingkat ? 'true' : 'false' ?>"
                title="<?= h($t['ket']) ?>"><?= h($t['nama']) ?></button>
      <?php endforeach; ?>
    </div>
    <p class="kabar-tingkat" id="kabar-tingkat" role="status" hidden></p>
  </div>

  <!-- Persen kata yang ditutup pada tingkat acak. Diganti lewat api/tingkat.php,
       bukan memuat ulang halaman, supaya sesi dan tanda yang sudah dibuat tidak hilang. -->
  <div class="btnrow pilih-acak" id="pilih-acak" style="margin-top:0"<?= $tingkat === 6 ? '' : ' hidden' ?>>
    <span class="lbl" style="align-self:center;margin:0 6px 0 0">Ditutup</span>
    <?php foreach ([30, 50, 70] as $pc): ?>
      <button type="button" class="btn sm<?= $pc === $acak ? ' pri' : '' ?>" data-acak="<?= $pc ?>"
              aria-pressed="<?= $pc === $acak ? 'true' : 'false' ?>"><?= $pc ?>%</button>
    <?php endforeach; ?>
  </div>

  <div class="mushaf" id="mushaf"></div>
  <?php if (array_filter(array_column($muatan, 'arti'))): ?>
    <div class="ket-arti">
      <button type="button" class="btn sm" id="saklar-arti" aria-pressed="true">Sembunyikan arti</button>
      <p>Arti satu ayat utuh dari terjemahan Kemenag (Kementerian Agama RI), bukan arti per kata.
      Terjemahan membantu memahami makna, tetapi bukan pengganti lafal Al-Qur'an.</p>
    </div>
  <?php endif; ?>
  <div class="meter">
    <span>Bantuan <b id="cnt">0</b> dari <b><?= $total_kata ?></b> kata</span>
    <span>Rasio <b id="ratio">0%</b></span>
  </div>

  <div class="btnrow">
    <button class="btn pri besar" id="selesai">Selesai sesi</button>
    <a class="btn sm" href="anak.php">Batal</a>
  </div>
  <p class="hint" id="catatan-laju" hidden></p>
  <div class="hint" id="petunjuk-sendiri">
    <p>Semua ayat dianggap lancar. Kalau tersendat, ketuk <b>nomor ayatnya</b>: sekali untuk
    <b>ragu</b>, dua kali untuk <b>ulangi</b>, tiga kali untuk kembali lancar. Ayat yang diulangi
    masuk antrean ulang.</p>
    <p>Ketuk kata yang tertutup untuk membukanya tiga detik. Tiap kata dihitung satu kali
    sebagai bantuan walau dibuka berulang, dan tiga kata dibuka di satu ayat berarti ayat itu
    masuk antrean ulang.</p>
  </div>
  <div class="hint" id="petunjuk-simak" hidden>
    <p>Penyimak memegang HP, anak membaca dari hafalan tanpa melihat layar. Ketuk <b>kata yang
    salah atau terlewat</b>: kata itu menyala merah. Ketuk lagi untuk membatalkan. Tekan lama
    untuk memilih jenis kesalahan.</p>
    <p>Ayat yang ada kesalahannya masuk antrean ulang. Sesi disimak tidak mengubah tingkat
    bantuan, dan tercatat di simakan dengan nama penyimaknya.</p>
  </div>
</div>

<div class="lembar-jenis" id="lembar-jenis" hidden role="dialog" aria-label="Jenis kesalahan">
  <div class="lembar-isi">
    <p>Jenis kesalahan</p>
    <button type="button" data-jenis="lupa">Lupa atau terlewat</button>
    <button type="button" data-jenis="tertukar">Tertukar</button>
    <button type="button" data-jenis="makhraj">Makhraj</button>
    <button type="button" data-jenis="tajwid">Tajwid</button>
    <button type="button" data-jenis="waqaf">Waqaf</button>
    <button type="button" data-jenis="hapus" class="hapus">Bukan kesalahan</button>
  </div>
</div>

<script>
window.TASMIMU = {
  sesi: <?= $sesi_id ?>,
  csrf: <?= json_encode(token_csrf(), JSON_UNESCAPED_UNICODE) ?>,
  tingkat: <?= $tingkat ?>,
  acak: <?= $acak ?>,
  asal: <?= json_encode($asal) ?>,
  total: <?= $total_kata ?>,
  surah: <?= $surah_id ?>,
  awal: <?= $awal ?>,
  akhir: <?= $akhir ?>,
  bunyi: <?= (int)($rumah['bunyi'] ?? 1) ? 'true' : 'false' ?>,
  rekam: <?= $rekam ? 'true' : 'false' ?>,
  rekamAyat: <?= $rekam_ayat ?>,
  rekamDetik: <?= $rekam_detik ?>,
  profil: <?= (int)$p['id'] ?>,
  ayat: <?= json_encode($muatan, JSON_UNESCAPED_UNICODE) ?>
};
</script>
<script src="<?= aset('assets/murajaah.js') ?>"></script>
<script>window.TM_ADAB = <?= json_encode($adab, JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="<?= aset('assets/adab.js') ?>"></script>
<?php kaki();
