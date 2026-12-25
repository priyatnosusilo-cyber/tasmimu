<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/simak.php';
require_once __DIR__ . '/inc/tingkat.php';
require_once __DIR__ . '/inc/antrean.php';
require_once __DIR__ . '/inc/adab.php';
require_once __DIR__ . '/inc/motivasi.php';
require_once __DIR__ . '/inc/target.php';

$p   = wajib_profil();
$pid = (int)$p['id'];
$id  = (int)($_GET['sesi'] ?? 0);

$s = ambil1(
    'SELECT s.*, sr.nama_latin FROM sesi s JOIN surah sr ON sr.id = s.surah_id
      WHERE s.id = ? AND s.profil_id = ?',
    [$id, $pid]
);
if (!$s) {
    header('Location: anak.php');
    exit;
}

// Sesi target: tawarkan potongan berikutnya langsung, supaya murajaah
// puluhan kali sehari tidak harus bolak-balik ke beranda.
$t_lanjut = null;
if (!empty($s['target_id'])) {
    $tr = ambil1('SELECT t.*, sr.nama_latin FROM target t LEFT JOIN surah sr ON sr.id = t.surah_id
                   WHERE t.id = ? AND t.profil_id = ? AND t.aktif = 1', [(int)$s['target_id'], $pid]);
    if ($tr) {
        $k = target_keadaan($tr, $pid);
        $t_lanjut = $k['lanjut'] ? $k : null;
    }
}

$rasio = (int)$s['jumlah_kata'] > 0
    ? round((int)$s['jumlah_bantuan'] / (int)$s['jumlah_kata'] * 100) : 0;
$menit = max(1, (int)round((int)$s['detik'] / 60));

$rinci = ambil(
    'SELECT sa.*, a.nomor FROM sesi_ayat sa JOIN ayat a ON a.id = sa.ayat_id
      WHERE sa.sesi_id = ? ORDER BY a.nomor',
    [$id]
);
$lancar = count(array_filter($rinci, fn($r) => $r['aku_rasa'] === 'lancar'));
$simak  = ringkas_simak($s);
$n_salah = $simak ? count($simak['salah']) : 0;
$macet  = count(array_filter($rinci, fn($r) => (int)$r['macet'] === 1));

// Rasio pekan sebelumnya, untuk dibandingkan.
$lalu = ambil1(
    "SELECT COALESCE(SUM(jumlah_kata),0) AS kata, COALESCE(SUM(jumlah_bantuan),0) AS bantuan
       FROM sesi WHERE profil_id = ? AND status = 'selesai' AND laju_wajar = 1 AND id <> ?
        AND mulai >= DATE_SUB(CURDATE(), INTERVAL 14 DAY) AND mulai < DATE_SUB(CURDATE(), INTERVAL 7 DAY)",
    [$pid, $id]) ?: ['kata' => 0, 'bantuan' => 0];
$rasio_lalu = (int)$lalu['kata'] > 0 ? round((int)$lalu['bantuan'] / (int)$lalu['kata'] * 100) : null;

$rentetan = rentetan_hari($pid);
$hari_ini = (int)(ambil1(
    "SELECT COUNT(*) AS n FROM sesi WHERE profil_id = ? AND status = 'selesai' AND DATE(mulai) = CURDATE()",
    [$pid])['n'] ?? 0);

// Lencana baru. Dinilai sekali, saat layar ini dibuka.
$baru = [];
function beri(int $pid, string $kode, string $judul, array &$baru): void
{
    if (ambil1('SELECT id FROM lencana WHERE profil_id = ? AND kode = ?', [$pid, $kode])) {
        return;
    }
    jalan('INSERT INTO lencana (profil_id, kode, judul, didapat) VALUES (?,?,?,CURDATE())',
          [$pid, $kode, $judul]);
    $baru[] = $judul;
}
if ((int)$s['laju_wajar'] === 1) {
    // Sesi disimak tampil penuh, jadi tidak dihitung "tanpa bantuan".
    if (!$simak && $rasio === 0 && (int)$s['jumlah_kata'] >= 10) {
        beri($pid, 'tanpa-bantuan', 'Satu sesi tanpa bantuan', $baru);
    }
    foreach ([3 => 'Tiga hari berturut-turut', 7 => 'Sepekan tanpa putus',
              30 => 'Sebulan tanpa putus'] as $n => $judul) {
        if ($rentetan >= $n) {
            beri($pid, 'rentetan-' . $n, $judul, $baru);
        }
    }
    if (!$simak && peringkat_tingkat((int)($s['tingkat_terendah'] ?? $s['tingkat'])) >= count(URUT_TINGKAT) - 1) {
        beri($pid, 'tingkat-5', 'Sampai tingkat kabur', $baru);
    }
}

$bintang = $simak
    ? ($n_salah === 0 ? 3 : ($n_salah <= 2 ? 2 : 1))
    : ($rasio === 0 ? 3 : ($rasio <= 10 ? 2 : 1));
if ((int)$s['laju_wajar'] !== 1) {
    $bintang = 0;
}

$adab    = adab_untuk_halaman($p['rumah']);
$m_tutup = motivasi_hari('selesai', (int)$p['rumah']['id']);

kepala('Selesai', $p, null, true);
?>
<div class="rayakan" style="--w:<?= h($p['warna']) ?>">
  <div class="bintang" aria-label="<?= $bintang ?> dari 3 bintang">
    <?php for ($i = 1; $i <= 3; $i++): ?>
      <span class="bt<?= $i <= $bintang ? ' nyala' : '' ?>" style="--d:<?= $i * 0.18 ?>s">★</span>
    <?php endfor; ?>
  </div>
  <h2><?= $bintang >= 2 ? 'Bagus sekali!' : ($bintang === 1 ? 'Sudah selesai' : 'Sesi tercatat') ?></h2>
  <p><?= h($s['nama_latin']) ?> ayat <?= (int)$s['ayat_awal'] ?> sampai <?= (int)$s['ayat_akhir'] ?></p>
</div>

<?php if ((int)$s['laju_wajar'] !== 1): ?>
  <div class="body"><div class="kabar">Sesi ini terlalu cepat untuk jumlah katanya, jadi tidak
  dihitung sebagai bukti lancar. Tetap tercatat, dan tidak apa-apa. Lain kali bacalah sampai
  selesai dulu sebelum menekan tombolnya.</div></div>
<?php endif; ?>

<?php if ($t_lanjut): ?>
  <div class="body" style="padding-bottom:0">
    <a class="lanjut-target" href="<?= h($t_lanjut['lanjut']['url']) ?>">
      <span class="lt-atas">Target <?= h($t_lanjut['nama']) ?>: <b><?= $t_lanjut['hari_ini'] ?>/<?= $t_lanjut['kali'] ?></b> hari ini</span>
      <span class="lt-isi">Lanjut <?= h($t_lanjut['lanjut']['teks']) ?></span>
    </a>
  </div>
<?php endif; ?>

<div class="stats">
  <?php if ($simak): ?>
  <div class="stat"><span class="lbl">Kesalahan</span><div class="val"><?= $n_salah ?></div>
    <div class="sub">disimak <?= h($simak['penyimak']) ?></div></div>
  <?php else: ?>
  <div class="stat"><span class="lbl">Rasio bantuan</span><div class="val"><?= $rasio ?><small>%</small></div>
    <div class="sub"><?= $rasio_lalu === null ? 'belum ada pembanding'
        : ($rasio < $rasio_lalu ? 'turun dari ' . $rasio_lalu . '% pekan lalu'
        : ($rasio > $rasio_lalu ? 'naik dari ' . $rasio_lalu . '%' : 'sama dengan pekan lalu')) ?></div></div>
  <?php endif; ?>
  <div class="stat"><span class="lbl">Lama</span><div class="val"><?= $menit ?><small> mnt</small></div>
    <div class="sub"><?= (int)$s['jumlah_kata'] ?> kata</div></div>
  <div class="stat"><span class="lbl">Ayat lancar</span><div class="val"><?= $lancar ?><small>/<?= count($rinci) ?></small></div>
    <div class="sub"><?= $simak ? 'menurut penyimak' : (int)$s['jumlah_bantuan'] . ' kata dibuka' ?></div></div>
  <div class="stat"><span class="lbl">Rentetan</span><div class="val"><?= $rentetan ?><small> hari</small></div>
    <div class="sub"><?= $hari_ini ?> sesi hari ini</div></div>
</div>

<div class="body">
  <?php if ($baru): ?>
    <div class="sechead"><h2>Lencana baru</h2></div>
    <div class="lencana-baris">
      <?php foreach ($baru as $b): ?><span class="lencana baru">⭐ <?= h($b) ?></span><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($macet > 0): ?>
    <div class="sechead"><h2>Dijadwalkan ulang</h2><span><?= $macet ?> ayat</span></div>
    <?php foreach ($rinci as $r): if ((int)$r['macet'] !== 1) continue; ?>
      <div class="row"><div class="t">Ayat <?= (int)$r['nomor'] ?>
        <?php if ($simak): ?><span class="pill w">ada kesalahan</span>
        <?php elseif ($r['aku_rasa'] === 'ulangi'): ?><span class="pill w">ditandai ulangi</span>
        <?php else: ?><span class="pill w"><?= (int)$r['jumlah_bantuan'] ?> kata dibuka</span><?php endif; ?></div>
        <div class="m">Muncul lagi besok</div></div>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php if ($simak && $simak['salah']): ?>
    <div class="sechead"><h2>Catatan penyimak</h2><span><?= h($simak['penyimak']) ?></span></div>
    <?php foreach ($simak['salah'] as $x): ?>
      <div class="row"><div class="t">Ayat <?= (int)$x['nomor'] ?>
        <span class="ar" dir="rtl" lang="ar" style="font-size:20px;line-height:1.6"><?= h($x['teks']) ?></span></div>
        <div class="m"><?= h($x['jenis']) ?></div></div>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php if ($m_tutup): ?>
    <div class="sechead"><h2>Pengingat</h2></div>
    <?php motivasi_kartu($m_tutup); ?>
  <?php endif; ?>

  <div class="btnrow">
    <a class="btn <?= $t_lanjut ? 'sm' : 'pri besar' ?>" href="anak.php">Kembali ke beranda</a>
    <button class="btn sm" type="button" id="putar-hamdalah" hidden>Dengarkan hamdalah</button>
    <a class="btn sm" href="sesi.php?id=<?= $id ?>">Lihat rincian</a>
  </div>
</div>
<script>
window.BUNYI = <?= (int)($p['rumah']['bunyi'] ?? 1) ? 'true' : 'false' ?>;
window.BINTANG = <?= $bintang ?>;
window.TM_ADAB = <?= json_encode($adab, JSON_UNESCAPED_SLASHES) ?>;
window.TM_SELESAI = true;
window.TM_LENCANA = <?= $baru ? 'true' : 'false' ?>;
</script>
<script src="<?= aset('assets/rayakan.js') ?>"></script>
<script src="<?= aset('assets/adab.js') ?>"></script>
<?php kaki();
