<?php
/** BisaUntung.com — instruksi pembayaran, unggah bukti transfer, dan status pesanan. */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

$kode = trim((string) ($_GET['kode'] ?? $_POST['kode'] ?? ''));
$o    = pesanan_get($kode);
$aksi = (string) ($_POST['aksi'] ?? '');

/* POST kosong = kiriman melebihi post_max_size (PHP membuang isinya tanpa error). */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash_set('bad', 'Berkas terlalu besar untuk dikirim (batas server ' . media_limit_text() . '). Kecilkan foto atau unggah bukti berukuran lebih kecil.');
    redirect('bayar.php?kode=' . rawurlencode($kode));
}

$page       = 'pesanan';
$page_title = 'Pembayaran pesanan — ' . SITE_NAME;
$page_desc  = 'Instruksi transfer dan unggah bukti pembayaran pesanan BisaUntung.com.';
$noindex    = true;

/* ---------------- akses: sesi pembeli atau verifikasi nomor WA ---------------- */
$milik = false;
if ($o) {
    start_session();
    $milik = in_array($o['id'], (array) ($_SESSION['pesanan'] ?? []), true);
    if (!$milik && $aksi === 'buka' && csrf_ok()) {
        if (wa_normal((string) ($_POST['wa'] ?? '')) === $o['wa']) {
            $milik = true;
            $_SESSION['pesanan'][] = $o['id'];
        } else {
            flash_set('bad', 'Nomor WhatsApp tidak cocok dengan pesanan ini.');
        }
    }
}

/* ---------------- unggah bukti pembayaran ---------------- */
if ($o && $milik && $aksi === 'bukti') {
    if (!csrf_ok()) {
        flash_set('bad', 'Sesi formulir kedaluwarsa. Coba unggah ulang.');
        redirect('bayar.php?kode=' . rawurlencode($o['kode']));
    }
    if ($o['status'] !== 'menunggu') {
        flash_set('bad', 'Bukti pembayaran tidak bisa diubah karena pesanan sudah diproses pengelola.');
        redirect('bayar.php?kode=' . rawurlencode($o['kode']));
    }
    $file = $_FILES['bukti'] ?? null;
    if (!media_file_selected(is_array($file) ? $file : null)) {
        flash_set('bad', 'Pilih berkas bukti transfer lebih dulu.');
        redirect('bayar.php?kode=' . rawurlencode($o['kode']));
    }
    $up = media_upload((array) $file, true);
    if (empty($up['ok'])) {
        flash_set('bad', (string) ($up['error'] ?? 'Bukti gagal diunggah.'));
        redirect('bayar.php?kode=' . rawurlencode($o['kode']));
    }
    pesanan_set_bukti($o['id'], (string) $up['url']);
    $o = pesanan_get($o['kode']);
    flash_set('ok', 'Bukti pembayaran terkirim. Pengelola akan memverifikasi maksimal 1×24 jam pada hari kerja.');
    redirect('bayar.php?kode=' . rawurlencode($o['kode']));
}

/* ---------------- pembayaran otomatis SUI PAY ---------------- */
if ($o && $milik && ($aksi === 'suipay' || $aksi === 'suipay_cek')) {
    if (!csrf_ok()) {
        flash_set('bad', 'Sesi formulir kedaluwarsa. Coba lagi.');
        redirect('bayar.php?kode=' . rawurlencode($o['kode']));
    }
    if ($aksi === 'suipay') {
        $res = suipay_buat($o, (string) ($_POST['metode'] ?? ''));
        if (empty($res['ok'])) {
            flash_set('bad', (string) $res['error']);
        }
    } else {
        $res = suipay_cek($o);
        if ($res['pesan'] !== '') {
            flash_set($res['level'] === 'ok' ? 'ok' : 'bad', $res['pesan']);
        }
    }
    redirect('bayar.php?kode=' . rawurlencode($o['kode']) . '#bayar-otomatis');
}

/* Cek status otomatis saat halaman dibuka (mis. kembali dari halaman pembayaran), dibatasi tiap SUIPAY_CEK_DET detik. */
$tagihan = null;
if ($o && $milik && suipay_aktif()) {
    try {
        $tagihan = suipay_terakhir($o['id']);
        if (suipay_pending($o['id']) && in_array($o['status'], ['menunggu', 'ditolak'], true)) {
            $cek = suipay_cek($o, false);
            if ($cek['pesan'] !== '' && in_array($cek['level'], ['ok', 'bad'], true) && !empty($cek['ok'])) {
                flash_set($cek['level'], $cek['pesan']);
            }
            pesanan_all(true);
            $o       = pesanan_get($o['kode']) ?? $o;
            $tagihan = suipay_terakhir($o['id']);
        }
    } catch (Throwable $e) {
        error_log('[bisauntung] cek SUI PAY gagal: ' . $e->getMessage());
    }
}

require __DIR__ . '/inc/header.php';
?>

<?php if (!$o): ?>
  <section class="sec">
    <div class="wrap">
      <?= kosong('Pesanan tidak ditemukan', 'Periksa kembali kode pesanan Anda (contoh: BU-2611-0001).', 'Lacak pesanan', 'lacak.php') ?>
    </div>
  </section>
<?php elseif (!$milik): ?>
  <section class="sec">
    <div class="wrap" style="max-width:560px">
      <div class="panel">
        <p class="eyebrow">Verifikasi</p>
        <h1 style="font-size:28px">Buka pesanan Anda</h1>
        <p class="muted">Masukkan nomor WhatsApp yang dipakai saat memesan untuk melihat rinciannya.</p>
        <form method="post" action="bayar.php?kode=<?= e(rawurlencode((string) $o['kode'])) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="buka">
          <input type="hidden" name="kode" value="<?= e((string) $o['kode']) ?>">
          <div class="field">
            <label for="wa">Nomor WhatsApp</label>
            <input class="input" id="wa" name="wa" type="tel" inputmode="numeric" placeholder="08xxxxxxxxxx" required autofocus>
          </div>
          <button class="btn btn-gold btn-block" type="submit">Buka pesanan</button>
          <p class="small dim center" style="margin-top:12px">Kode pesanan: <strong class="strong"><?= e((string) $o['kode']) ?></strong></p>
        </form>
      </div>
    </div>
  </section>
<?php else: ?>
  <?php
  $p         = produk_get($o['produk_id']);
  $bankList  = rekening_all();
  $batas     = strtotime($o['created_at']) + BATAS_BAYAR_JAM * 3600;
  $lewat     = time() > $batas && $o['status'] === 'menunggu';
  $statusLbl = STATUS_PESANAN[$o['status']][0] ?? $o['status'];
  ?>
  <section class="sec sec-tight">
    <div class="wrap">
      <nav class="crumb"><a href="index.php">Beranda</a><span class="sep">/</span><a href="katalog.php">Produk</a><span class="sep">/</span><span>Pesanan <?= e((string) $o['kode']) ?></span></nav>

      <div class="row-between" style="margin-bottom:24px">
        <div>
          <p class="eyebrow">Pesanan <?= e((string) $o['kode']) ?></p>
          <h1 style="font-size:clamp(1.7rem,3vw,2.4rem);margin:0"><?= e((string) $statusLbl) ?></h1>
        </div>
        <a class="btn btn-line btn-sm" href="lacak.php?kode=<?= e(rawurlencode((string) $o['kode'])) ?>"><?= icon('search', 14) ?> Lacak pesanan</a>
      </div>

      <?php if ($o['status'] === 'ditolak'): ?>
        <div class="note is-bad" style="margin-bottom:22px"><?= icon('close-circle', 17) ?><div><strong>Pembayaran ditolak pengelola.</strong><br><?= e((string) ($o['catatan_admin'] !== '' ? $o['catatan_admin'] : 'Hubungi pengelola lewat WhatsApp untuk penjelasan lebih lanjut.')) ?></div></div>
      <?php elseif ($o['status'] === 'refund'): ?>
        <div class="note is-warn" style="margin-bottom:22px"><?= icon('refresh', 17) ?><div><strong>Dana pesanan ini sudah dikembalikan.</strong><br>Kupon pesanan ini tidak ikut undian.<?= $o['refund_at'] !== '' ? ' Dicatat ' . e(tanggal_singkat((string) $o['refund_at'])) . '.' : '' ?><?= $o['catatan_admin'] !== '' ? ' ' . e((string) $o['catatan_admin']) : ' Hubungi pengelola bila dana belum Anda terima.' ?></div></div>
      <?php elseif ($o['status'] !== 'menunggu'): ?>
        <div class="note is-ok" style="margin-bottom:22px"><?= icon('check-circle', 17) ?><div><strong>Pembayaran sudah diverifikasi.</strong> <?= e((string) $o['status'] === 'dikirim' ? 'Paket sedang dikirim' . ($o['resi'] !== '' ? ' · resi ' . $o['resi'] : '') . '.' : 'Pesanan Anda masuk dalam daftar peserta undian.') ?></div></div>
      <?php elseif ($o['bukti'] !== ''): ?>
        <div class="note is-warn" style="margin-bottom:22px"><?= icon('clock', 17) ?><div>Bukti pembayaran sudah diterima dan menunggu verifikasi pengelola. Nomor undian Anda tetap tercatat.</div></div>
      <?php else: ?>
        <div class="note is-warn" style="margin-bottom:22px"><?= icon('clock', 17) ?><div>Selesaikan pembayaran sebelum <strong><?= e(tanggal_singkat(date('Y-m-d H:i:s', $batas))) ?></strong><?= $lewat ? ' (batas waktu sudah lewat — hubungi pengelola)' : '' ?>. Pesanan tanpa bukti bayar tidak masuk undian.</div></div>
      <?php endif; ?>

      <div class="co-grid">
        <div>
          <div class="sum-card">
            <div class="sum-item">
              <div class="sum-thumb">
                <?php if ($p && img_valid((string) $p['foto'])): ?><img src="<?= e(img_src((string) $p['foto'])) ?>" alt=""><?php else: ?><?= icon('box', 26) ?><?php endif; ?>
              </div>
              <div>
                <h3><?= e((string) $o['produk_nama']) ?></h3>
                <p><?= (int) $o['jumlah_kupon'] ?> kupon × <?= rp((int) $o['harga_kupon']) ?> · putaran <?= (int) $o['putaran'] ?></p>
              </div>
            </div>
            <div class="total-line"><span class="muted">Total tagihan</span><strong><?= rp((int) $o['total']) ?></strong></div>
            <div class="total-line" style="border-top:1px dashed rgba(255,255,255,.08)"><span class="muted">Nomor kupon Anda</span><span class="badge b-gold"><?= count($o['kupon']) ?> kupon</span></div>
            <?= kupon_chips($o['kupon'], 30) ?>
            <p class="small dim" style="margin-top:14px">Hadiah putaran ini: <strong class="strong"><?= e((string) ($o['hadiah'] !== '' ? $o['hadiah'] : '—')) ?></strong></p>
            <?php $pProduk = produk_get($o['produk_id']); ?>
            <?php if ($pProduk): ?>
              <p class="small dim" style="margin-top:6px"><?= $pProduk['status'] === 'siap-undi' ? 'Seluruh kupon putaran ini sudah habis — produk otomatis ditutup dan menunggu undian.' : 'Sisa kupon putaran ini: ' . num(kupon_sisa($pProduk)) . ' dari ' . num((int) $pProduk['jumlah_kupon']) . '.' ?></p>
            <?php endif; ?>
          </div>

          <div class="sum-card mt">
            <div class="panel-head"><h2>Data penerima</h2><a class="small" href="lacak.php?kode=<?= e(rawurlencode((string) $o['kode'])) ?>">Lihat status</a></div>
            <ul class="side-list">
              <li><?= icon('user', 15) ?><span><strong class="strong"><?= e((string) $o['nama']) ?></strong></span></li>
              <li><?= icon('phone', 15) ?><span><?= e((string) $o['wa']) ?></span></li>
              <li><?= icon('pin', 15) ?><span><?= e((string) $o['alamat']) ?></span></li>
              <?php if ($o['catatan'] !== ''): ?><li><?= icon('info', 15) ?><span>Catatan: <?= e((string) $o['catatan']) ?></span></li><?php endif; ?>
            </ul>
          </div>

          <div class="sum-card mt">
            <div class="panel-head"><h2>Bukti pembayaran</h2></div>
            <?php if ($o['bukti'] !== ''): ?>
              <div class="upload-prev">
                <p class="small muted">Bukti yang sudah diunggah:</p>
                <?php $pdf = str_ends_with(strtolower((string) $o['bukti']), '.pdf'); ?>
                <?php if ($pdf): ?>
                  <a class="btn btn-line btn-sm" href="<?= e((string) $o['bukti']) ?>" target="_blank" rel="noopener"><?= icon('file', 14) ?> Buka berkas bukti (PDF)</a>
                <?php else: ?>
                  <a href="<?= e((string) $o['bukti']) ?>" target="_blank" rel="noopener"><img src="<?= e((string) $o['bukti']) ?>" alt="Bukti pembayaran" loading="lazy"></a>
                <?php endif; ?>
              </div>
              <?php if ($o['status'] === 'menunggu'): ?>
                <p class="small dim" style="margin-top:14px">Salah berkas? Unggah ulang bukti yang benar di bawah ini.</p>
              <?php endif; ?>
            <?php endif; ?>

            <?php if ($o['status'] === 'menunggu'): ?>
              <form method="post" action="bayar.php?kode=<?= e(rawurlencode((string) $o['kode'])) ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="bukti">
                <input type="hidden" name="kode" value="<?= e((string) $o['kode']) ?>">
                <div class="upload-box">
                  <?= icon('upload', 24) ?>
                  <p>Unggah tangkapan layar / foto bukti transfer (JPG, PNG, WEBP) atau PDF.<br><span class="dim">Maksimal 15 MB · foto besar otomatis dikecilkan di perangkat Anda.</span></p>
                  <input class="input" type="file" name="bukti" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" data-compress="1" data-prev="#buktiPrev" required>
                  <div id="buktiPrev" class="upload-prev"></div>
                </div>
                <button class="btn btn-gold btn-block mt" type="submit"><?= icon('upload', 16) ?> Kirim bukti pembayaran</button>
              </form>
            <?php endif; ?>
          </div>
        </div>

        <aside>
          <div class="code-box">
            <div>
              <small>Kode pesanan</small>
              <strong id="kodePesanan"><?= e((string) $o['kode']) ?></strong>
            </div>
            <button class="btn btn-line btn-sm" type="button" data-copy-target="#kodePesanan">Salin</button>
          </div>

          <?php
          $bisaOtomatis = suipay_aktif() && $o['status'] === 'menunggu' && (int) $o['total'] >= SUIPAY_MIN && suipay_metode_aktif();
          $tagihanJalan = $tagihan && $tagihan['status'] === 'pending' && $o['status'] === 'menunggu' ? $tagihan : null;
          ?>
          <?php if ($bisaOtomatis): ?>
            <div class="bank-card" id="bayar-otomatis">
              <p class="eyebrow" style="margin-bottom:6px">Bayar otomatis</p>
              <p class="small muted" style="margin:0 0 14px">QRIS, Virtual Account, atau e-wallet. Tidak perlu unggah bukti — kupon langsung sah begitu pembayaran diterima.</p>

              <?php if ($tagihanJalan): ?>
                <?php $mt = SUIPAY_METODE[(string) $tagihanJalan['metode']] ?? null; ?>
                <p class="small" style="margin:0 0 10px"><strong class="strong"><?= e($mt[2] ?? (string) $tagihanJalan['metode']) ?></strong> · <?= rp((int) $tagihanJalan['amount']) ?></p>
                <?php if ((string) $tagihanJalan['qris'] !== ''): ?>
                  <div style="background:#fff;padding:12px;border-radius:12px;display:flex;justify-content:center;margin-bottom:10px">
                    <div id="qrisBox" data-qris="<?= e((string) $tagihanJalan['qris']) ?>" style="width:220px;height:220px"></div>
                  </div>
                  <p class="small dim" style="margin:0 0 12px">Pindai dengan aplikasi bank atau e-wallet apa pun yang mendukung QRIS. Pastikan nominal <?= rp((int) $tagihanJalan['amount']) ?>.</p>
                <?php endif; ?>
                <?php if ((string) $tagihanJalan['link'] !== ''): ?>
                  <a class="btn btn-gold btn-block" href="<?= e((string) $tagihanJalan['link']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('arrow', 15) ?> Buka halaman pembayaran</a>
                  <p class="small dim" style="margin:8px 0 12px">Nomor Virtual Account / tombol bayar e-wallet tampil di halaman tersebut.</p>
                <?php endif; ?>
                <form method="post" action="bayar.php?kode=<?= e(rawurlencode((string) $o['kode'])) ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="aksi" value="suipay_cek">
                  <input type="hidden" name="kode" value="<?= e((string) $o['kode']) ?>">
                  <button class="btn btn-line btn-block btn-sm" type="submit"><?= icon('refresh', 14) ?> Saya sudah bayar — cek status</button>
                </form>
                <div class="divider"></div>
                <p class="small dim" style="margin:0 0 8px">Ganti metode pembayaran:</p>
              <?php endif; ?>

              <form method="post" action="bayar.php?kode=<?= e(rawurlencode((string) $o['kode'])) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="suipay">
                <input type="hidden" name="kode" value="<?= e((string) $o['kode']) ?>">
                <div class="field">
                  <label for="metode">Metode pembayaran</label>
                  <select class="input" id="metode" name="metode" required>
                    <?php foreach (suipay_metode_aktif() as $k): ?>
                      <option value="<?= e($k) ?>"<?= $tagihanJalan && $tagihanJalan['metode'] === $k ? ' selected' : '' ?>><?= e(SUIPAY_METODE[$k][2]) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <button class="btn <?= $tagihanJalan ? 'btn-line' : 'btn-gold' ?> btn-block" type="submit"><?= icon('check', 15) ?> <?= $tagihanJalan ? 'Buat tagihan baru' : 'Bayar ' . rp((int) $o['total']) ?></button>
              </form>
            </div>
            <?php if ($tagihanJalan && (string) $tagihanJalan['qris'] !== ''): ?>
              <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" integrity="sha512-CNgIRecGo7nphbeZ04Sc13ka07paqdeTu0WR1IM4kNcpmBAUSHSQX0FslNhTDadL4O5SAGapGt4FodqL8My0mA==" crossorigin="anonymous" referrerpolicy="no-referrer" defer></script>
              <script>
                window.addEventListener('load', function () {
                  var box = document.getElementById('qrisBox');
                  if (!box) { return; }
                  try {
                    new QRCode(box, { text: box.getAttribute('data-qris'), width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M });
                  } catch (err) {
                    box.style.height = 'auto';
                    box.innerHTML = '<p style="color:#333;font-size:13px;margin:0">QR gagal ditampilkan. Pilih metode lain atau muat ulang halaman.</p>';
                  }
                });
              </script>
            <?php endif; ?>
            <?php if ($tagihanJalan): ?>
              <script>
                // Muat ulang tiap 30 detik agar status pembayaran ikut diperbarui (cek ke SUI PAY dibatasi di server).
                // Berhenti begitu pembeli mulai mengisi/mengirim formulir apa pun di halaman ini.
                (function () {
                  var t = setTimeout(function () { if (!document.hidden) { location.reload(); } }, 30000);
                  var stop = function () { clearTimeout(t); };
                  ['input', 'change', 'submit', 'focusin'].forEach(function (ev) {
                    document.addEventListener(ev, function (e) {
                      if (ev !== 'focusin' || (e.target && /^(INPUT|SELECT|TEXTAREA)$/.test(e.target.tagName))) { stop(); }
                    }, true);
                  });
                })();
              </script>
            <?php endif; ?>
          <?php endif; ?>

          <div class="bank-card">
            <p class="eyebrow" style="margin-bottom:14px"><?= $bisaOtomatis ? 'Atau transfer manual ke rekening resmi' : 'Transfer ke rekening resmi' ?></p>
            <?php foreach ($bankList as $b): ?>
              <div class="bank-row">
                <div>
                  <div class="bank-name"><?= e($b['bank']) ?></div>
                  <div class="bank-num" id="rek<?= e(substr(md5($b['nomor']), 0, 6)) ?>"><?= e($b['nomor']) ?></div>
                  <div class="bank-owner">a.n. <?= e($b['nama']) ?></div>
                </div>
                <button class="btn btn-ghost btn-sm" type="button" data-copy-target="#rek<?= e(substr(md5($b['nomor']), 0, 6)) ?>">Salin</button>
              </div>
            <?php endforeach; ?>
            <div class="divider"></div>
            <p class="small muted">Nominal transfer harus tepat <strong class="gold-text"><?= rp((int) $o['total']) ?></strong> agar mudah diverifikasi.</p>
            <div class="divider"></div>
            <p class="small dim" style="margin:0">
              <?= icon('shield', 12) ?> Transaksi ini diproses oleh <strong class="strong"><?= e(site_penyelenggara()) ?></strong> — penyelenggara undian dengan perizinan lengkap.
            </p>
          </div>

          <div class="side-card">
            <h3>Catatan pembayaran</h3>
            <p class="small muted"><?= nl2br(e(pembayaran_catatan())) ?></p>
          </div>

          <div class="side-card">
            <h3>Butuh bantuan?</h3>
            <p class="small muted">Sertakan kode <strong class="strong"><?= e((string) $o['kode']) ?></strong> saat menghubungi pengelola.</p>
            <a class="btn btn-line btn-block btn-sm" href="<?= e(wa_link_dari(site_wa(), 'Halo, saya ingin menanyakan pesanan ' . $o['kode'])) ?>" target="_blank" rel="noopener"><?= wa_icon(14) ?> WhatsApp pengelola</a>
          </div>
        </aside>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php require __DIR__ . '/inc/footer.php'; ?>
