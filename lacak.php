<?php
/** BisaUntung.com — lacak pesanan dengan kode + nomor WhatsApp. */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

$kode = trim((string) ($_GET['kode'] ?? $_POST['kode'] ?? ''));
$o    = null;
$otpAktif = otp_aktif('lacak');
$otpWa    = $otpAktif ? otp_sesi_wa('lacak') : '';
$otpKembali = 'lacak.php' . ($kode !== '' ? '?kode=' . rawurlencode($kode) : '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_ok()) {
        flash_set('bad', 'Sesi formulir kedaluwarsa. Silakan coba lagi.');
        redirect('lacak.php');
    }
    // Verifikasi keamanan Cloudflare Turnstile (bila diaktifkan pengelola).
    $tsLacak = turnstile_periksa();
    if (!$tsLacak['ok']) {
        flash_set('bad', (string) $tsLacak['error']);
        redirect($otpKembali);
    }
    $waPost = (string) ($_POST['wa'] ?? '');
    // Verifikasi nomor WhatsApp lewat OTP sebelum rincian pesanan ditampilkan.
    if ($otpAktif && !otp_sesi_ok($waPost, 'lacak')) {
        if (!otp_wa_sah($waPost)) {
            flash_set('bad', 'Nomor WhatsApp tidak valid. Contoh: 081234567890.');
            redirect($otpKembali);
        }
        $kodeOtp = preg_replace('/\D+/', '', (string) ($_POST['otp_kode'] ?? '')) ?? '';
        if ($kodeOtp === '') {
            flash_set('bad', 'Verifikasi nomor WhatsApp dulu: klik "Kirim kode", lalu masukkan kode OTP dari WhatsApp.');
            redirect($otpKembali);
        }
        $otpCek = otp_cek($waPost, $kodeOtp, 'lacak');
        if (empty($otpCek['ok'])) {
            flash_set('bad', 'Kode OTP tidak sah. ' . (string) $otpCek['error']);
            redirect($otpKembali);
        }
    }
    $hasil = pesanan_lacak($kode, $waPost);
    if (empty($hasil['ok'])) {
        flash_set('bad', (string) $hasil['error']);
    } else {
        $o = $hasil['row'];
        start_session();
        if (!in_array($o['id'], (array) ($_SESSION['pesanan'] ?? []), true)) {
            $_SESSION['pesanan'][] = $o['id'];
        }
    }
} elseif ($kode !== '') {
    // Pratinjau rincian setelah kode dibuka dari halaman pembayaran (sesi pembeli).
    start_session();
    $cari = pesanan_get($kode);
    if ($cari && in_array($cari['id'], (array) ($_SESSION['pesanan'] ?? []), true)) {
        $o = $cari;
    }
}

$page       = 'pesanan';
$page_title = 'Lacak pesanan — ' . SITE_NAME;
$page_desc  = 'Lacak status pesanan kupon dan nomor undian Anda dengan kode pesanan + nomor WhatsApp.';
$noindex    = true;
$turnstile_perlu = turnstile_aktif();

require __DIR__ . '/inc/header.php';
?>

<?= page_head('Lacak', 'Status pesanan & nomor kupon', 'Masukkan kode pesanan dan nomor WhatsApp yang Anda gunakan saat memesan. Kode pesanan tampil pada halaman pembayaran.') ?>

<section class="sec sec-tight">
  <div class="wrap">
    <div class="co-grid">
      <div>
        <form class="panel track-form" method="post" action="lacak.php"<?= $otpAktif ? ' data-otp data-perkara="lacak"' : '' ?>>
          <?= csrf_field() ?>
          <?php if ($otpAktif): ?>
            <input type="hidden" name="perkara" value="lacak">
            <input type="hidden" name="kembali" value="<?= e($otpKembali) ?>">
          <?php endif; ?>
          <div class="field">
            <label for="kode">Kode pesanan</label>
            <input class="input" id="kode" name="kode" type="text" value="<?= e($kode) ?>" placeholder="BU-2611-0001" required autocomplete="off" style="text-transform:uppercase">
          </div>
          <div class="field">
            <label for="wa">Nomor WhatsApp</label>
            <div class="otp-row">
              <input class="input" id="wa" name="wa" type="tel" inputmode="numeric" placeholder="08xxxxxxxxxx" value="<?= e(old_get('wa')) ?>" required autocomplete="tel">
              <?php if ($otpAktif): ?>
                <button class="btn btn-line btn-sm" type="submit" formaction="otp.php" formnovalidate name="aksi" value="kirim" data-otp-kirim><?= icon('phone', 14) ?> Kirim kode</button>
              <?php endif; ?>
            </div>
            <?php if ($otpAktif): ?>
              <p class="small dim" style="margin-top:6px" data-otp-status><?= $otpWa !== ''
                ? 'Nomor ' . e(mask_wa($otpWa)) . ' sudah terverifikasi. Kirim ulang bila nomor berubah.'
                : 'Untuk keamanan, kami kirim kode ' . OTP_PANJANG . ' digit ke nomor ini lewat WhatsApp.' ?></p>
            <?php endif; ?>
          </div>
          <?php if ($otpAktif): ?>
            <div class="field">
              <label for="otp_kode">Kode OTP WhatsApp</label>
              <input class="input" id="otp_kode" name="otp_kode" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="<?= OTP_PANJANG ?>" placeholder="<?= OTP_PANJANG ?> digit dari WhatsApp" data-otp-kode>
            </div>
          <?php endif; ?>
          <?= turnstile_widget() ?>
          <button class="btn btn-gold btn-block" type="submit"><?= icon('search', 16) ?> Lacak pesanan</button>
          <p class="small dim" style="margin-top:14px">Kode pesanan dan nomor WhatsApp harus cocok dengan data saat pemesanan.</p>
        </form>

        <?php if ($o): ?>
          <?php
          $status = $o['status'];
          $langkah = [
              ['k' => 'dibuat', 't' => 'Pesanan dibuat', 's' => tanggal_singkat($o['created_at']) . ' · ' . count($o['kupon']) . ' kupon terbit'],
              ['k' => 'bayar',  't' => 'Bukti pembayaran', 's' => $o['bukti'] !== '' ? 'Bukti sudah diunggah' : 'Belum ada bukti diunggah'],
              ['k' => 'verif',  't' => 'Verifikasi pengelola', 's' => in_array($status, ['dibayar', 'dikirim', 'selesai'], true) ? 'Pembayaran sah' . ($o['verified_at'] !== '' ? ' · ' . tanggal_singkat($o['verified_at']) : '') : ($status === 'refund' ? 'Dana dikembalikan' . ($o['refund_at'] !== '' ? ' · ' . tanggal_singkat($o['refund_at']) : '') : ($status === 'ditolak' ? 'Ditolak: ' . ($o['catatan_admin'] !== '' ? $o['catatan_admin'] : 'lihat catatan pengelola') : 'Menunggu pemeriksaan'))],
              ['k' => 'kirim',  't' => 'Pengiriman', 's' => $o['resi'] !== '' ? 'Resi ' . $o['resi'] : (in_array($status, ['dikirim', 'selesai'], true) ? 'Sedang dikirim' : 'Belum dikirim')],
              ['k' => 'selesai', 't' => 'Selesai & ikut undian', 's' => $status === 'selesai' ? 'Pesanan selesai' : ($status === 'refund' ? 'Kupon tidak ikut undian (dana dikembalikan)' : 'Kupon menunggu putaran ditutup')],
          ];
          $pos = ['menunggu' => 1, 'dibayar' => 2, 'dikirim' => 3, 'selesai' => 4, 'ditolak' => 2, 'refund' => 2][$status] ?? 0;
          ?>
          <div class="panel mt">
            <div class="row-between" style="margin-bottom:18px">
              <div>
                <p class="eyebrow" style="margin-bottom:6px">Pesanan <?= e((string) $o['kode']) ?></p>
                <h2 style="font-size:22px;margin:0"><?= e((string) $o['produk_nama']) ?></h2>
                <p class="small dim" style="margin-top:4px"><?= (int) $o['jumlah_kupon'] ?> kupon × <?= rp((int) $o['harga_kupon']) ?> · total <?= rp((int) $o['total']) ?></p>
              </div>
              <?= badge_status($status) ?>
            </div>

            <ul class="tl">
              <?php foreach ($langkah as $i => $l): ?>
                <?php
                $cls = '';
                if (in_array($status, ['ditolak', 'refund'], true) && $i >= 2) {
                    $cls = $i === 2 ? ' is-now' : '';
                } elseif ($i <= $pos) {
                    $cls = $i === $pos ? ' is-now is-done' : ' is-done';
                }
                ?>
                <li class="<?= trim($cls) ?>">
                  <span class="tl-dot" aria-hidden="true"></span>
                  <strong><?= e($l['t']) ?></strong>
                  <small><?= e($l['s']) ?></small>
                </li>
              <?php endforeach; ?>
            </ul>

            <div class="divider"></div>
            <p class="small muted" style="margin-bottom:10px">Nomor kupon Anda (putaran <?= (int) $o['putaran'] ?>):</p>
            <?= kupon_chips($o['kupon']) ?>
            <p class="small dim" style="margin-top:14px">Hadiah putaran: <strong class="strong"><?= e((string) ($o['hadiah'] !== '' ? $o['hadiah'] : '—')) ?></strong></p>

            <div class="row-between" style="margin-top:22px">
              <a class="btn btn-line btn-sm" href="bayar.php?kode=<?= e(rawurlencode((string) $o['kode'])) ?>"><?= icon('file', 14) ?> Halaman pembayaran</a>
              <a class="btn btn-ghost btn-sm" href="<?= e(wa_link_dari(site_wa(), 'Halo, saya ingin menanyakan pesanan ' . $o['kode'])) ?>" target="_blank" rel="noopener"><?= wa_icon(14) ?> Tanya pengelola</a>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <aside>
        <div class="side-card">
          <h3>Di mana kode pesanan saya?</h3>
          <ul class="side-list">
            <li><?= icon('check', 15) ?><span>Tertera di halaman pembayaran tepat setelah pesanan dibuat.</span></li>
            <li><?= icon('check', 15) ?><span>Dikirim pengelola lewat WhatsApp bila Anda memesan manual.</span></li>
            <li><?= icon('check', 15) ?><span>Formatnya <strong class="strong">BU-BULANTAHUN-NOMOR</strong>.</span></li>
          </ul>
        </div>
        <div class="side-card">
          <h3>Nomor kupon belum muncul?</h3>
          <p class="small muted">Nomor kupon terbit saat pesanan dibuat, tetapi baru dianggap sah setelah pembayaran diverifikasi pengelola.</p>
          <a class="btn btn-line btn-block btn-sm" href="tentang.php#faq">Baca pertanyaan umum</a>
        </div>
      </aside>
    </div>
  </div>
</section>

<?php require __DIR__ . '/inc/footer.php'; ?>
