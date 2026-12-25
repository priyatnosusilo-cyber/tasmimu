<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/avatar.php';
require_once __DIR__ . '/inc/tingkat.php';
require_once __DIR__ . '/inc/antrean.php';
require_once __DIR__ . '/inc/pilih_surah.php';
require_once __DIR__ . '/inc/adab.php';
require_once __DIR__ . '/inc/motivasi.php';

$p     = wajib_profil();
$pid   = (int)$p['id'];
$rumah = $p['rumah'];

$hari_ini = (int)(ambil1(
    "SELECT COUNT(*) AS n FROM sesi WHERE profil_id = ? AND status = 'selesai' AND DATE(mulai) = CURDATE()",
    [$pid])['n'] ?? 0);
$rentetan = rentetan_hari($pid);
$target_sesi = max(1, (int)$p['target_sesi']);

$pekan = ambil1(
    "SELECT COALESCE(SUM(jumlah_kata),0) AS kata, COALESCE(SUM(jumlah_bantuan),0) AS bantuan
       FROM sesi WHERE profil_id = ? AND status = 'selesai' AND laju_wajar = 1
        AND mulai >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)",
    [$pid]) ?: ['kata' => 0, 'bantuan' => 0];
$rasio = (int)$pekan['kata'] > 0 ? round((int)$pekan['bantuan'] / (int)$pekan['kata'] * 100) : 0;

$tingkat_juz = [];
foreach (ambil('SELECT juz, tingkat FROM tingkat_anak WHERE profil_id = ?', [$pid]) as $t) {
    $tingkat_juz[(int)$t['juz']] = (int)$t['tingkat'];
}

$antre = antrean_jatuh_tempo($pid);
$per_surah = [];
foreach ($antre as $a) {
    $per_surah[(int)$a['surah_id']]['nama'] = $a['nama_latin'];
    $per_surah[(int)$a['surah_id']]['ayat'][] = (int)$a['nomor'];
}

$target = ambil(
    'SELECT t.*, s.nama_latin FROM target t JOIN surah s ON s.id = t.surah_id
      WHERE t.profil_id = ? AND t.aktif = 1 ORDER BY t.tenggat IS NULL, t.tenggat LIMIT 5',
    [$pid]
);

// Peta juz 30: surah mana yang sudah pernah dikerjakan sampai tingkat berapa.
$peta = ambil(
    "SELECT s.id, s.nama_latin, s.jumlah_ayat,
            GROUP_CONCAT(DISTINCT COALESCE(se.tingkat_terendah, se.tingkat)) AS daftar_tingkat,
            COUNT(se.id) AS sesi
       FROM surah s
       JOIN ayat a ON a.surah_id = s.id AND a.nomor = 1 AND a.juz = 30
       LEFT JOIN sesi se ON se.surah_id = s.id AND se.profil_id = ? AND se.status = 'selesai'
      GROUP BY s.id, s.nama_latin, s.jumlah_ayat
      ORDER BY s.id DESC",
    [$pid]
);
// Tingkat tersulit yang pernah dituntaskan per surah, menurut urutan tingkat.
foreach ($peta as &$ps) {
    $ps['tingkat'] = null;
    foreach (array_filter(explode(',', (string)$ps['daftar_tingkat']), 'strlen') as $x) {
        $x = tingkat_sah((int)$x);
        if ($ps['tingkat'] === null || peringkat_tingkat($x) > peringkat_tingkat($ps['tingkat'])) {
            $ps['tingkat'] = $x;
        }
    }
}
unset($ps);
// Lanjutkan: sesi terakhir, lalu potongan berikutnya di surah yang sama
// dengan panjang yang sama. Kalau surahnya sudah habis, ulangi rentang itu.
$lanjut = null;
$akhir = ambil1(
    "SELECT s.surah_id, s.ayat_awal, s.ayat_akhir, s.selesai, sr.nama_latin, sr.jumlah_ayat,
            (SELECT a.juz FROM ayat a WHERE a.surah_id = s.surah_id AND a.nomor = s.ayat_akhir) AS juz
       FROM sesi s JOIN surah sr ON sr.id = s.surah_id
      WHERE s.profil_id = ? AND s.status = 'selesai'
      ORDER BY s.selesai DESC LIMIT 1",
    [$pid]
);
if ($akhir) {
    $aw = (int)$akhir['ayat_awal']; $ak = (int)$akhir['ayat_akhir']; $n = (int)$akhir['jumlah_ayat'];
    $panjang = max(1, $ak - $aw + 1);
    $habis = $ak >= $n;
    $lanjut = [
        'surah'  => (int)$akhir['surah_id'],
        'nama'   => (string)$akhir['nama_latin'],
        'awal'   => $habis ? $aw : $ak + 1,
        'akhir'  => $habis ? $ak : min($n, $ak + $panjang),
        'ulang'  => $habis,
        'lalu'   => $aw . ($ak !== $aw ? ' sampai ' . $ak : ''),
        'kapan'  => (string)$akhir['selesai'],
        'tingkat'=> tingkat_sah($tingkat_juz[(int)($akhir['juz'] ?? 30)] ?? TINGKAT_BAWAAN),
    ];
}

// Pintasan: rentang favorit, lalu rentang yang terakhir dikerjakan.
// Tingkat tiap pintasan mengikuti tingkat anak di juz ayat awalnya.
$pintas_tingkat = function (?int $juz) use ($tingkat_juz): int {
    return tingkat_sah($tingkat_juz[$juz ?? 30] ?? TINGKAT_BAWAAN);
};
$favorit = [];
foreach (ambil(
    "SELECT f.surah_id, f.ayat_awal, f.ayat_akhir, sr.nama_latin,
            (SELECT a.juz FROM ayat a WHERE a.surah_id = f.surah_id AND a.nomor = f.ayat_awal) AS juz
       FROM favorit f JOIN surah sr ON sr.id = f.surah_id
      WHERE f.profil_id = ? ORDER BY f.dibuat", [$pid]) as $f) {
    $favorit[] = ['surah' => (int)$f['surah_id'], 'awal' => (int)$f['ayat_awal'], 'akhir' => (int)$f['ayat_akhir'],
                  'nama' => (string)$f['nama_latin'], 'tingkat' => $pintas_tingkat($f['juz'] === null ? null : (int)$f['juz'])];
}
$kunci_fav = array_map(fn($f) => $f['surah'] . ':' . $f['awal'] . '-' . $f['akhir'], $favorit);
$terakhir = [];
foreach (ambil(
    "SELECT s.surah_id, s.ayat_awal, s.ayat_akhir, MAX(s.selesai) AS kapan, sr.nama_latin,
            (SELECT a.juz FROM ayat a WHERE a.surah_id = s.surah_id AND a.nomor = s.ayat_awal) AS juz
       FROM sesi s JOIN surah sr ON sr.id = s.surah_id
      WHERE s.profil_id = ? AND s.status = 'selesai'
      GROUP BY s.surah_id, s.ayat_awal, s.ayat_akhir, sr.nama_latin
      ORDER BY kapan DESC LIMIT 8", [$pid]) as $r) {
    $k = $r['surah_id'] . ':' . $r['ayat_awal'] . '-' . $r['ayat_akhir'];
    if (in_array($k, $kunci_fav, true)) continue;
    $terakhir[] = ['surah' => (int)$r['surah_id'], 'awal' => (int)$r['ayat_awal'], 'akhir' => (int)$r['ayat_akhir'],
                   'nama' => (string)$r['nama_latin'], 'tingkat' => $pintas_tingkat($r['juz'] === null ? null : (int)$r['juz'])];
    if (count($terakhir) >= 4) break;
}
$csrf = token_csrf();

$lencana = ambil('SELECT * FROM lencana WHERE profil_id = ? ORDER BY didapat DESC LIMIT 8', [$pid]);

$adab   = adab_untuk_halaman($rumah);
$m_anak = motivasi_hari('anak', (int)$rumah['id']);

// Simakan kemarin dan hari ini yang belum sempat dibalas anak. Dipakai untuk
// tombol terima kasih, bukan untuk menilai apa pun.
$disimak = ambil1(
    "SELECT s.*, sr.nama_latin, pr.nama AS nama_ortu
       FROM simakan s
       JOIN surah sr ON sr.id = s.surah_id
       JOIN profil pr ON pr.id = s.oleh
      WHERE s.profil_id = ? AND s.dibuat >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
      ORDER BY s.dibuat DESC LIMIT 1",
    [$pid]
);

kepala('Halo, ' . $p['nama'], $p, null, true);
?>
<div class="sapa" style="--w:<?= h($p['warna']) ?>">
  <div class="sapa-ava"><?= avatar_svg((string)$p['avatar'], (int)$p['kulit'], 56, (string)$p['warna']) ?></div>
  <div class="sapa-isi">
    <div class="sapa-nama">Halo, <?= h($p['nama']) ?></div>
    <div class="sapa-ket">
      <?php if ($rentetan > 0): ?>
        <span class="api">🔥 <?= $rentetan ?> hari berturut-turut</span>
      <?php else: ?>
        Ayo mulai lagi hari ini
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="cincin-baris">
  <?php $persen = min(100, (int)round($hari_ini / $target_sesi * 100)); ?>
  <div class="cincin" style="--p:<?= $persen ?>;--w:<?= h($p['warna']) ?>">
    <span><?= $hari_ini ?><small>/<?= $target_sesi ?></small></span>
  </div>
  <div class="cincin-ket">
    <div class="t">Sesi hari ini</div>
    <div class="m"><?= $hari_ini >= $target_sesi ? 'Target hari ini tercapai' : 'Kurang ' . ($target_sesi - $hari_ini) . ' sesi lagi' ?></div>
    <div class="m">Rasio bantuan 7 hari: <?= $rasio ?>%</div>
  </div>
</div>

<div class="body">
<?php if ($disimak): ?>
  <div class="kabar ok"><b><?= h($disimak['nama_ortu']) ?> menyimak <?= h($disimak['nama_latin']) ?>
  <?= (int)$disimak['ayat_awal'] ?><?= (int)$disimak['ayat_akhir'] !== (int)$disimak['ayat_awal']
      ? ' sampai ' . (int)$disimak['ayat_akhir'] : '' ?>.</b>
  <?php if (!empty($disimak['catatan'])): ?><br><?= h((string)$disimak['catatan']) ?><?php endif; ?>
  <div class="btnrow" style="margin:9px 0 0">
    <button class="btn sm" type="button" id="jazakallah">Bilang jazakallahu khairan</button>
  </div></div>
<?php endif; ?>

<?php if ($lanjut):
    $kapan = (int)floor((strtotime(date('Y-m-d')) - strtotime(date('Y-m-d', strtotime($lanjut['kapan'])))) / 86400); ?>
  <a class="lanjut" href="murajaah.php?surah=<?= $lanjut['surah'] ?>&awal=<?= $lanjut['awal'] ?>&akhir=<?= $lanjut['akhir'] ?>&tingkat=<?= $lanjut['tingkat'] ?>">
    <span class="lanjut-kiri">
      <span class="lanjut-label"><?= $lanjut['ulang'] ? 'Ulangi' : 'Lanjutkan' ?></span>
      <span class="lanjut-judul"><?= h($lanjut['nama']) ?> ayat <?= $lanjut['awal'] ?><?= $lanjut['akhir'] !== $lanjut['awal'] ? ' sampai ' . $lanjut['akhir'] : '' ?></span>
      <span class="lanjut-ket">Terakhir ayat <?= h($lanjut['lalu']) ?>, <?= $kapan === 0 ? 'hari ini' : ($kapan === 1 ? 'kemarin' : $kapan . ' hari lalu') ?> · tingkat <?= h(nama_tingkat($lanjut['tingkat'])) ?></span>
    </span>
    <span class="lanjut-panah" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5l7 7-7 7"/></svg></span>
  </a>
<?php endif; ?>

<?php if ($per_surah): ?>
  <div class="sechead"><h2>Ayat yang menunggu</h2><span><?= count($antre) ?> ayat</span></div>
  <?php foreach ($per_surah as $sid => $g):
      $min = min($g['ayat']); $maks = max($g['ayat']); $tj = $tingkat_juz[30] ?? TINGKAT_BAWAAN; ?>
    <a class="kartu-aksi" href="murajaah.php?surah=<?= $sid ?>&awal=<?= $min ?>&akhir=<?= $maks ?>&tingkat=<?= $tj ?>&asal=antrean">
      <span class="kartu-aksi-ikon">🔁</span>
      <span>
        <span class="t"><?= h($g['nama']) ?> <?= $min ?><?= $maks !== $min ? ' sampai ' . $maks : '' ?></span>
        <span class="m"><?= count($g['ayat']) ?> ayat pernah macet</span>
      </span>
    </a>
  <?php endforeach; ?>
<?php endif; ?>

<?php if ($target): ?>
  <div class="sechead"><h2>Target dari orang tua</h2><span><?= count($target) ?></span></div>
  <?php foreach ($target as $t): ?>
    <a class="kartu-aksi" href="murajaah.php?surah=<?= (int)$t['surah_id'] ?>&awal=<?= (int)$t['ayat_awal'] ?>&akhir=<?= (int)$t['ayat_akhir'] ?>&tingkat=<?= (int)$t['tingkat_min'] ?>&asal=target">
      <span class="kartu-aksi-ikon">🎯</span>
      <span>
        <span class="t"><?= h($t['nama_latin']) ?> <?= (int)$t['ayat_awal'] ?> sampai <?= (int)$t['ayat_akhir'] ?></span>
        <span class="m"><?= $t['tenggat'] ? 'sampai ' . h(date('d M', strtotime($t['tenggat']))) : 'tanpa tenggat' ?>
          · <?= h(nama_tingkat(tingkat_sah((int)$t['tingkat_min']))) ?></span>
      </span>
    </a>
  <?php endforeach; ?>
<?php endif; ?>

  <?php if ($favorit || $terakhir): ?>
  <div class="sechead"><h2>Pintasan</h2><span>sekali ketuk langsung mulai</span></div>
  <div class="pintas" id="pintasan">
    <?php foreach ($favorit as $f): ?>
      <a class="pin fav" href="murajaah.php?surah=<?= $f['surah'] ?>&awal=<?= $f['awal'] ?>&akhir=<?= $f['akhir'] ?>&tingkat=<?= $f['tingkat'] ?>">
        <span class="pin-bintang" aria-hidden="true">★</span>
        <span class="pin-isi"><b><?= h($f['nama']) ?></b><small>ayat <?= $f['awal'] ?><?= $f['akhir'] !== $f['awal'] ? '-' . $f['akhir'] : '' ?></small></span>
      </a>
    <?php endforeach; ?>
    <?php foreach ($terakhir as $f): ?>
      <a class="pin" href="murajaah.php?surah=<?= $f['surah'] ?>&awal=<?= $f['awal'] ?>&akhir=<?= $f['akhir'] ?>&tingkat=<?= $f['tingkat'] ?>">
        <span class="pin-bintang" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg></span>
        <span class="pin-isi"><b><?= h($f['nama']) ?></b><small>ayat <?= $f['awal'] ?><?= $f['akhir'] !== $f['awal'] ? '-' . $f['akhir'] : '' ?></small></span>
      </a>
    <?php endforeach; ?>
  </div>
  <?php if (!$favorit): ?><p class="hint pintas-ket">Yang ini terakhir dikerjakan. Rentang yang sering dipakai bisa disimpan dengan tombol Favoritkan di bawah.</p><?php endif; ?>
  <?php endif; ?>

  <?php $daftar_juz = daftar_juz(); ?>
  <div class="sechead"><h2>Murajaah bebas</h2><span>pilih sendiri</span></div>
  <div class="cari">
    <svg class="cari-ikon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.6-3.6"/></svg>
    <input type="search" id="cari-surah" placeholder="Cari surah, misal ikhlas atau 2:255" autocomplete="off" aria-label="Cari surah atau ayat">
  </div>
  <div class="cari-hasil" id="cari-hasil" role="listbox" hidden></div>
  <div class="tab" role="tablist">
    <button class="tab-b" id="tab-juz"   role="tab" aria-selected="true"  aria-controls="isi-juz">Per juz</button>
    <button class="tab-b" id="tab-surah" role="tab" aria-selected="false" aria-controls="isi-surah">Per surah</button>
  </div>
  <form method="get" action="murajaah.php">
    <div id="isi-juz" role="tabpanel">
      <div class="field"><span class="lbl">Juz</span>
        <select id="pilih-juz">
          <?php foreach (JUZ_UTAMA as $j): if (!isset($daftar_juz[$j])) continue; ?>
            <option value="<?= $j ?>"<?= $j === 30 ? ' selected' : '' ?>>Juz <?= $j ?> — <?= $daftar_juz[$j] ?> ayat</option>
          <?php endforeach; ?>
          <?php foreach ($daftar_juz as $j => $n): if (in_array($j, JUZ_UTAMA, true)) continue; ?>
            <option value="<?= $j ?>">Juz <?= $j ?> — <?= $n ?> ayat</option>
          <?php endforeach; ?>
        </select></div>
      <div class="field"><span class="lbl">Surah di juz itu</span><select id="surah-juz"></select></div>
    </div>
    <div id="isi-surah" role="tabpanel" hidden>
      <div class="field"><span class="lbl">Surah</span><select id="surah-semua"><?php opsi_surah(112); ?></select></div>
    </div>
    <input type="hidden" name="surah" id="surah-terpilih" value="112">

    <div class="rentang">
      <div class="rentang-judul"><span>Rentang ayat</span>
        <button type="button" class="tombol-fav" id="tombol-fav" aria-pressed="false" title="Simpan rentang ini ke favorit">
          <span aria-hidden="true">☆</span> <em>Favoritkan</em></button></div>
      <div class="rentang-isi">
        <label class="rentang-kotak"><span>dari</span>
          <button type="button" class="geser" data-ke="ayat-awal" data-d="-1" aria-label="Ayat awal kurangi">−</button>
          <input type="number" name="awal" id="ayat-awal" value="1" min="1" required inputmode="numeric">
          <button type="button" class="geser" data-ke="ayat-awal" data-d="1" aria-label="Ayat awal tambah">+</button></label>
        <label class="rentang-kotak"><span>sampai</span>
          <button type="button" class="geser" data-ke="ayat-akhir" data-d="-1" aria-label="Ayat akhir kurangi">−</button>
          <input type="number" name="akhir" id="ayat-akhir" value="4" min="1" required inputmode="numeric">
          <button type="button" class="geser" data-ke="ayat-akhir" data-d="1" aria-label="Ayat akhir tambah">+</button></label>
      </div>
      <p class="hint" id="ket-rentang"></p>
    </div>

    <button class="btn pri besar mulai" type="submit">
      <span>Mulai murajaah</span>
      <small id="rentang-mulai">ayat 1 sampai 4</small>
    </button>

    <details class="atur">
      <summary><span>Tingkat</span><b id="tingkat-nama"></b><i class="atur-panah" aria-hidden="true"></i></summary>
      <div class="field" style="margin-top:8px"><span class="lbl">Tingkat</span>
        <select name="tingkat" id="pilih-tingkat">
          <?php $tdef = tingkat_sah($tingkat_juz[30] ?? TINGKAT_BAWAAN); foreach (URUT_TINGKAT as $i => $n): $t = TINGKAT[$n]; ?>
            <option value="<?= $n ?>"<?= $n === $tdef ? ' selected' : '' ?>><?= $i + 1 ?>. <?= h($t['nama']) ?>, <?= h($t['ket']) ?></option>
          <?php endforeach; ?>
        </select></div>
    </details>
  </form>

  <div class="sechead"><h2>Peta juz 30</h2><span>warna menunjukkan tingkat tertinggi</span></div>
  <div class="peta">
    <?php foreach ($peta as $s): $t = $s['tingkat']; ?>
      <a class="batu<?= $t === null ? '' : ' nyala p' . peringkat_tingkat((int)$t) ?>"
         href="murajaah.php?surah=<?= (int)$s['id'] ?>&awal=1&akhir=<?= min(10, (int)$s['jumlah_ayat']) ?>&tingkat=<?= $t === null ? TINGKAT_BAWAAN : (int)$t ?>"
         title="<?= h($s['nama_latin']) ?><?= $t === null ? ', belum pernah' : ', sampai ' . h(nama_tingkat((int)$t)) ?>">
        <span class="batu-no"><?= (int)$s['id'] ?></span>
        <span class="batu-nama"><?= h(preg_replace('/^(Al|An|Ash|At|Ad|Az|As|Ar)-/', '', (string)$s['nama_latin'])) ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="peta-ket" aria-hidden="true">
    <span><i class="batu-warna"></i>belum</span>
    <?php foreach (URUT_TINGKAT as $i => $n): ?><span><i class="batu-warna p<?= $i ?>"></i><?= h(TINGKAT[$n]['nama']) ?></span><?php endforeach; ?>
  </div>

  <?php if ($lencana): ?>
  <div class="sechead"><h2>Lencana</h2><span><?= count($lencana) ?></span></div>
  <div class="lencana-baris">
    <?php foreach ($lencana as $l): ?>
      <span class="lencana" title="<?= h(date('d M Y', strtotime($l['didapat']))) ?>">⭐ <?= h($l['judul']) ?></span>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($m_anak): ?><div class="dasbor-kutipan"><?php motivasi_kartu($m_anak); ?></div><?php endif; ?>

  <div class="btnrow" style="margin-top:18px">
    <a class="btn sm" href="riwayat.php">Riwayat</a>
    <a class="btn sm" href="index.php">Ganti profil</a>
  </div>
</div>
<script>window.TM_FAV = <?= json_encode(['csrf' => $csrf, 'daftar' => $kunci_fav]) ?>;</script>
<script>window.SURAH = <?= json_encode(surah_untuk_pemilih(), JSON_UNESCAPED_UNICODE) ?>;</script>
<script>window.TM_ADAB = <?= json_encode($adab, JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="<?= aset('assets/pilih.js') ?>"></script>
<script src="<?= aset('assets/adab.js') ?>"></script>
<?php kaki();
