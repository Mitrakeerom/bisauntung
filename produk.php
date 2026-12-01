<?php
/** BisaUntung.com — detail produk + pembelian kupon. */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

$slug = trim((string) ($_GET['p'] ?? ''));
if ($slug === '') {
    redirect('katalog.php');
}
$p = produk_get($slug);
if (!$p || !in_array($p['status'], ['aktif', 'siap-undi', 'selesai', 'gagal'], true)) {
    http_response_code(404);
    $page       = 'katalog';
    $page_title = 'Produk tidak ditemukan — ' . SITE_NAME;
    $noindex    = true;
    require __DIR__ . '/inc/header.php';
    echo '<section class="sec"><div class="wrap">'
        . kosong('Produk tidak ditemukan', 'Produk yang Anda cari tidak tersedia atau tautannya salah.', 'Lihat produk lain', 'katalog.php')
        . '</div></section>';
    require __DIR__ . '/inc/footer.php';
    exit;
}

$tersedia = produk_tersedia($p);
$terjual  = kupon_terjual($p);
$sisa     = kupon_sisa($p);
$tersediaNomor = $tersedia ? kupon_tersedia($p) : [];
$maksBeli = $tersedia ? max(1, min(BELI_KUPON_MAKS, $sisa, (int) $p['maks_per_wa'] > 0 ? (int) $p['maks_per_wa'] : BELI_KUPON_MAKS)) : 0;
[$keadaan, , $keadaanPanjang] = produk_keadaan($p);
$pilihMode = $tersedia && $p['pilih_nomor'];
$nomorSaya = $pilihMode ? tahan_nomor_saya((string) $p['id'], (int) $p['putaran'], tahan_token()) : [];
$nomorOld  = array_map('intval', (array) ($_SESSION['old']['nomor'] ?? []));
$terpilih  = array_values(array_unique(array_merge($nomorSaya, array_intersect($nomorOld, $tersediaNomor))));
$tanya     = $p['pertanyaan'];
$cari      = trim((string) ($_GET['cari'] ?? ''));
$logKupon  = kupon_log($p, $cari);
$jmlMenang = (int) $p['jumlah_pemenang'];

// Verifikasi nomor WhatsApp (OTP) — hanya bila diaktifkan pengelola dan gateway siap.
$otpAktif   = otp_aktif('pesan');
$otpWa      = $otpAktif ? otp_sesi_wa('pesan') : '';
$otpKembali = 'produk.php?p=' . rawurlencode((string) $p['slug']);

$galeri = [];
foreach (array_merge([(string) $p['foto']], $p['galeri']) as $g) {
    if (img_valid($g) && !in_array($g, $galeri, true)) {
        $galeri[] = $g;
    }
}
$pemenang = undian_produk($p['id'], 3);
$lain     = [];
foreach (produk_publik() as $o) {
    if ($o['id'] !== $p['id']) {
        $lain[] = $o;
    }
    if (count($lain) >= 3) {
        break;
    }
}
$bankList = rekening_all();
$err      = cut((string) ($_GET['err'] ?? ''), 220);
$hadiah   = (string) ($p['hadiah'] !== '' ? $p['hadiah'] : $p['nama']);

$page       = 'katalog';
$page_title = $p['nama'] . ' — ' . num((int) $p['jumlah_kupon']) . ' kupon · ' . SITE_NAME;
$page_desc  = cut((string) ($p['ringkasan'] !== '' ? $p['ringkasan'] : $p['deskripsi']), 155);
if ($galeri) {
    $og_image = img_src((string) $galeri[0]);
}
// Muat skrip Turnstile hanya bila formulir pembelian tampil dan fitur aktif.
$turnstile_perlu = $tersedia && turnstile_aktif();

require __DIR__ . '/inc/header.php';
?>
<script type="application/ld+json">
<?= json_encode(array_filter([
    '@context'        => 'https://schema.org',
    '@type'           => 'Product',
    'name'            => (string) $p['nama'] . ' — kupon undian',
    'description'     => cut((string) ($p['ringkasan'] !== '' ? $p['ringkasan'] : $p['deskripsi']), 300),
    'sku'             => (string) $p['id'],
    'category'        => kategori_nama((string) $p['kategori']),
    'url'             => $canonical,
    'image'           => array_map(static fn(string $g): string => url_absolut(img_src($g)), $galeri),
    'offers'          => [
        '@type'          => 'Offer',
        'price'          => (string) $p['harga_kupon'],
        'priceCurrency'  => 'IDR',
        'itemCondition'  => 'https://schema.org/NewCondition',
        'availability'   => $tersedia ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut',
        'url'            => $canonical,
        'seller'         => ['@type' => 'Organization', 'name' => site_penyelenggara()],
    ],
], static fn($v): bool => $v !== null && $v !== [] && $v !== ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>
</script>
<script type="application/ld+json">
<?= json_encode([
    '@context'        => 'https://schema.org',
    '@type'           => 'BreadcrumbList',
    'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => url_absolut('index.php')],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Produk', 'item' => url_absolut('katalog.php')],
        ['@type' => 'ListItem', 'position' => 3, 'name' => kategori_nama((string) $p['kategori']), 'item' => url_absolut('katalog.php?kategori=' . rawurlencode((string) $p['kategori']))],
        ['@type' => 'ListItem', 'position' => 4, 'name' => (string) $p['nama']],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>
</script>

<section class="sec sec-tight">
  <div class="wrap">
    <nav class="crumb" aria-label="Breadcrumb">
      <a href="index.php">Beranda</a><span class="sep">/</span>
      <a href="katalog.php">Produk</a><span class="sep">/</span>
      <a href="katalog.php?kategori=<?= e((string) $p['kategori']) ?>"><?= e(kategori_nama((string) $p['kategori'])) ?></a><span class="sep">/</span>
      <span><?= e((string) $p['nama']) ?></span>
    </nav>

    <div class="pd-grid">
      <div class="pd-gal">
        <div class="pd-main">
          <?php if ($galeri): ?>
            <img id="pdMain" src="<?= e(img_src($galeri[0])) ?>" alt="Foto <?= e((string) $p['nama']) ?>" decoding="async">
          <?php else: ?>
            <?= icon(kategori_ikon((string) $p['kategori']), 92) ?>
          <?php endif; ?>
        </div>
        <?php if (count($galeri) > 1): ?>
          <div class="pd-thumbs">
            <?php foreach ($galeri as $i => $g): ?>
              <button class="pd-thumb<?= $i === 0 ? ' is-on' : '' ?>" type="button" data-thumb="<?= e(img_src($g)) ?>" aria-label="Lihat foto <?= $i + 1 ?>">
                <img src="<?= e(img_src($g)) ?>" alt="" loading="lazy">
              </button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="pd-info">
        <p class="eyebrow"><?= e(kategori_nama((string) $p['kategori'])) ?> · putaran <?= (int) $p['putaran'] ?></p>
        <h1><?= e((string) $p['nama']) ?></h1>
        <div class="pd-meta">
          <?= badge_keadaan($p) ?>
          <?php if (!empty($p['demo'])): ?><span class="badge b-demo"><?= icon('info', 12) ?> Produk contoh</span><?php endif; ?>
          <span class="badge"><?= icon('ticket', 12) ?> <?= num((int) $p['jumlah_kupon']) ?> kupon</span>
          <span class="badge"><?= icon('shield', 12) ?> pembayaran diverifikasi</span>
          <?php if ($jmlMenang > 1): ?><span class="badge b-gold"><?= icon('trophy', 12) ?> <?= $jmlMenang ?> pemenang</span><?php endif; ?>
        </div>
        <?php if ((string) $p['ringkasan'] !== ''): ?>
          <p class="pd-summary"><?= e((string) $p['ringkasan']) ?></p>
        <?php endif; ?>

        <div class="pd-price">
          <strong><?= rp((int) $p['harga_kupon']) ?></strong>
          <span class="pd-price-unit">/ kupon</span>
          <em>Nilai produk <?= rp((int) $p['nilai']) ?></em>
        </div>

        <div class="prize-box">
          <?= icon('trophy', 26) ?>
          <div>
            <span><?= $jmlMenang > 1 ? $jmlMenang . ' pemenang' : 'Pemenang' ?> putaran <?= (int) $p['putaran'] ?> membawa pulang</span>
            <strong><?= e($hadiah) ?></strong>
          </div>
        </div>

        <div class="kupon-stat">
          <div class="kupon-stat-grid">
            <div><span>Kupon terjual</span><strong><?= num($terjual) ?></strong></div>
            <div><span>Sisa kupon</span><strong><?= num($sisa) ?></strong></div>
            <div><span>Total kupon</span><strong><?= num((int) $p['jumlah_kupon']) ?></strong></div>
          </div>
          <?= progress_kupon($p) ?>
          <?= produk_hitung_mundur($p, 'cd-lg') ?>
          <ul class="gw-rules">
            <?php if ((string) $p['mulai'] !== ''): ?><li><?= icon('clock', 13) ?> Mulai <?= e(tanggal_id((string) $p['mulai'], true)) ?></li><?php endif; ?>
            <?php if ((string) $p['selesai'] !== ''): ?><li><?= icon('clock', 13) ?> Berakhir <?= e(tanggal_id((string) $p['selesai'], true)) ?> — diundi saat waktu habis atau kupon habis</li><?php endif; ?>
            <?php if ((int) $p['kupon_min'] > 0): ?><li><?= icon('info', 13) ?> Minimal <?= num((int) $p['kupon_min']) ?> kupon sah agar undian berlangsung</li><?php endif; ?>
            <?php if ((int) $p['maks_per_wa'] > 0): ?><li><?= icon('user', 13) ?> Maksimal <?= num((int) $p['maks_per_wa']) ?> kupon per pembeli</li><?php endif; ?>
          </ul>
          <?php if (in_array($p['status'], ['aktif', 'siap-undi'], true) && undian_komitmen((string) $p['id'], (int) $p['putaran']) !== ''): ?>
            <p class="small dim" style="margin:10px 0 0;word-break:break-all" title="SHA-256 dari seed rahasia putaran ini. Seed dibuka di halaman Pemenang setelah undian, sehingga siapa pun bisa menghitung ulang pemenangnya.">
              Kode komitmen undian putaran <?= (int) $p['putaran'] ?>: <code><?= e(undian_komitmen((string) $p['id'], (int) $p['putaran'])) ?></code>
            </p>
            <?php if (beacon_on()): ?>
              <?php $bKunciPub = beacon_tersimpan((string) $p['id'], (int) $p['putaran']); ?>
              <p class="small dim" style="margin:6px 0 0">
                Pemenang juga dihitung dari <strong>beacon acak publik drand</strong><?php if ($bKunciPub !== null): ?> putaran <?= (int) $bKunciPub['round'] ?><?php endif; ?> — nilai yang terbit setelah daftar peserta dikunci dan bisa diperiksa di <code>api.drand.sh</code>.
              </p>
            <?php endif; ?>
          <?php endif; ?>
        </div>

        <div class="order-card" data-order data-harga="<?= (int) $p['harga_kupon'] ?>" data-nomor='<?= json_encode(array_slice($tersediaNomor, 0, BELI_KUPON_MAKS)) ?>'>
          <?php if (!$tersedia && $keadaan === 'segera'): ?>
            <h2>Segera dibuka</h2>
            <p class="sub">Penjualan kupon undian ini dimulai <?= e(tanggal_id((string) $p['mulai'], true)) ?>.</p>
            <?= hitung_mundur((string) $p['mulai'], 'Dibuka dalam', 'cd-lg') ?>
          <?php elseif (!$tersedia && $keadaan === 'gagal'): ?>
            <h2>Undian tidak berlangsung</h2>
            <p class="sub"><?= e($keadaanPanjang) ?>. Pembeli yang sudah membayar akan dihubungi pengelola untuk pengembalian dana.</p>
          <?php elseif (!$tersedia && $keadaan === 'selesai'): ?>
            <h2>Undian ditutup</h2>
            <p class="sub">Putaran undian produk ini sudah selesai. Lihat hasilnya di halaman <a href="pemenang.php">Pemenang</a>.</p>
          <?php elseif (!$tersedia): ?>
            <h2><?= produk_waktu_habis($p) && kupon_sisa($p) > 0 ? 'Waktu undian berakhir' : 'Kupon sudah habis' ?></h2>
            <p class="sub"><?= e($keadaanPanjang) ?>. <?= $p['undi_otomatis'] ? 'Undian dijalankan otomatis begitu semua pembayaran selesai diverifikasi.' : 'Pengelola akan menjalankan undian.' ?></p>
            <div class="note is-warn"><?= icon('sparkle', 16) ?><div><strong>Siap diundi.</strong> Hasil undian diumumkan di halaman <a href="pemenang.php">Pemenang</a><?= $p['relist'] ? '. Setelah diundi, putaran baru dibuka dengan kupon nomor 001 kembali.' : '.' ?></div></div>
          <?php else: ?>
            <h2>Beli kupon</h2>
            <p class="sub">Satu kupon = satu nomor undian. Nomor langsung terbit setelah pesanan dibuat.</p>

            <?php if ($err !== ''): ?>
              <div class="note is-bad" style="margin-bottom:16px"><?= icon('info', 16) ?><div><?= e($err) ?></div></div>
            <?php endif; ?>

            <form method="post" action="pesan.php" novalidate<?= $otpAktif ? ' data-otp data-perkara="pesan"' : '' ?>>
              <?= csrf_field() ?>
              <input type="hidden" name="p" value="<?= e((string) $p['id']) ?>">
              <?php if ($otpAktif): ?>
                <input type="hidden" name="perkara" value="pesan">
                <input type="hidden" name="kembali" value="<?= e($otpKembali) ?>">
              <?php endif; ?>
              <div class="hidden" aria-hidden="true">
                <label for="hp_hp">Jangan diisi</label>
                <input id="hp_hp" type="text" name="hp_hp" tabindex="-1" autocomplete="off">
              </div>

              <?php if ($pilihMode): ?>
                <div class="pick" data-pick data-p="<?= e((string) $p['id']) ?>" data-maks="<?= $maksBeli ?>" data-csrf="<?= e(csrf_token()) ?>">
                  <div class="pick-head">
                    <strong>Pilih nomor kupon</strong>
                    <span class="small muted">maks <?= $maksBeli ?> · nomor ditahan <?= TAHAN_MENIT ?> menit · <span data-pick-count><?= count($terpilih) ?></span> dipilih</span>
                  </div>
                  <div class="pick-grid" role="group" aria-label="Nomor kupon">
                    <?php $bebasSet = array_flip($tersediaNomor); ?>
                    <?php for ($i = 1; $i <= (int) $p['jumlah_kupon']; $i++): ?>
                      <?php $milik = in_array($i, $terpilih, true); $bebas = isset($bebasSet[$i]) || $milik; ?>
                      <label class="pick-n<?= $bebas ? '' : ' is-off' ?><?= $milik ? ' is-on' : '' ?>">
                        <input type="checkbox" name="nomor[]" value="<?= $i ?>"<?= $milik ? ' checked' : '' ?><?= $bebas ? '' : ' disabled' ?>>
                        <span><?= str_pad((string) $i, 3, '0', STR_PAD_LEFT) ?></span>
                      </label>
                    <?php endfor; ?>
                  </div>
                  <p class="small dim" data-pick-msg style="margin:8px 0 0">Abu-abu = sudah diambil / sedang dipilih orang lain. Tidak memilih nomor? Biarkan kosong dan isi jumlah kupon — nomor diberikan otomatis.</p>
                </div>
              <?php endif; ?>

              <div class="qty-row"<?= $pilihMode && $terpilih ? ' hidden' : '' ?> data-qty-row>
                <div class="qty-box">
                  <button type="button" data-qty-step="-1" aria-label="Kurangi jumlah kupon">−</button>
                  <input type="number" name="jumlah" id="jumlah" value="<?= max(1, (int) old_get('jumlah', '1')) ?>" min="1" max="<?= $maksBeli ?>" data-qty-input inputmode="numeric" aria-label="Jumlah kupon">
                  <button type="button" data-qty-step="1" aria-label="Tambah jumlah kupon">+</button>
                </div>
                <span class="small muted">
                  Jumlah kupon · maks <?= $maksBeli ?> ·
                  nomor Anda: <strong class="gold-text" data-nomor-total>No. <?= str_pad((string) ($tersediaNomor[0] ?? 1), 3, '0', STR_PAD_LEFT) ?></strong>
                </span>
              </div>

              <div class="form-grid">
                <div class="field">
                  <label for="nama">Nama lengkap</label>
                  <input class="input" id="nama" name="nama" type="text" required minlength="3" maxlength="60" value="<?= e(old_get('nama')) ?>" placeholder="Nama sesuai identitas">
                </div>
                <div class="field">
                  <label for="wa">Nomor WhatsApp</label>
                  <div class="otp-row">
                    <input class="input" id="wa" name="wa" type="tel" required value="<?= e(old_get('wa')) ?>" placeholder="08xxxxxxxxxx" inputmode="numeric" autocomplete="tel">
                    <?php if ($otpAktif): ?>
                      <button class="btn btn-line btn-sm" type="submit" formaction="otp.php" formnovalidate name="aksi" value="kirim" data-otp-kirim><?= icon('phone', 14) ?> Kirim kode</button>
                    <?php endif; ?>
                  </div>
                  <?php if ($otpAktif): ?>
                    <p class="small dim" style="margin-top:6px" data-otp-status><?= $otpWa !== ''
                      ? 'Nomor ' . e(mask_wa($otpWa)) . ' sudah terverifikasi. Kirim ulang bila nomor berubah.'
                      : 'Kami kirim kode ' . OTP_PANJANG . ' digit lewat WhatsApp untuk memastikan nomor ini aktif.' ?></p>
                  <?php endif; ?>
                </div>
                <?php if ($otpAktif): ?>
                  <div class="field">
                    <label for="otp_kode">Kode OTP WhatsApp</label>
                    <input class="input" id="otp_kode" name="otp_kode" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="<?= OTP_PANJANG ?>" placeholder="<?= OTP_PANJANG ?> digit dari WhatsApp" data-otp-kode>
                  </div>
                <?php endif; ?>
                <div class="field col-2">
                  <label for="alamat">Alamat pengiriman (bila menang)</label>
                  <textarea class="textarea" id="alamat" name="alamat" required minlength="10" maxlength="240" rows="2" placeholder="Jalan, RT/RW, kelurahan, kecamatan, kabupaten/kota, provinsi"><?= e(old_get('alamat')) ?></textarea>
                </div>
                <div class="field">
                  <label for="bank">Bank transfer</label>
                  <select class="select" id="bank" name="bank">
                    <?php foreach ($bankList as $b): ?>
                      <option value="<?= e($b['bank']) ?>"<?= old_get('bank') === $b['bank'] ? ' selected' : '' ?>><?= e($b['bank']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="field">
                  <label for="catatan">Catatan (opsional)</label>
                  <input class="input" id="catatan" name="catatan" type="text" maxlength="200" value="<?= e(old_get('catatan')) ?>" placeholder="Mis. ukuran atau warna">
                </div>
              </div>

              <?php if ($tanya['soal'] !== ''): ?>
                <fieldset class="quiz">
                  <legend><?= icon('info', 14) ?> Pertanyaan undian</legend>
                  <p><?= e($tanya['soal']) ?></p>
                  <?php foreach ($tanya['opsi'] as $i => $opsi): ?>
                    <label class="check"><input type="radio" name="jawaban" value="<?= (int) $i ?>" required<?= old_get('jawaban', '-1') === (string) $i ? ' checked' : '' ?>><span><?= e($opsi) ?></span></label>
                  <?php endforeach; ?>
                  <p class="small dim" style="margin:6px 0 0">Jawaban salah membuat kupon tidak diterbitkan. Kesempatan menjawab: <?= SALAH_JAWAB_MAKS ?> kali.</p>
                </fieldset>
              <?php endif; ?>

              <label class="check" style="margin:6px 0 18px">
                <input type="checkbox" name="setuju" value="1" required>
                <span>Saya sudah membaca <a href="tentang.php#syarat">syarat &amp; ketentuan kupon</a>: kupon dikunci saat pesanan dibuat, dan dilepas kembali bila pesanan ditolak.</span>
              </label>

              <?= turnstile_widget() ?>
              <div class="total-line">
                <span class="muted">Total pembayaran</span>
                <strong data-total><?= rp((int) $p['harga_kupon']) ?></strong>
              </div>
              <button class="btn btn-gold btn-block btn-lg" type="submit"><?= icon('ticket', 17) ?> Pesan kupon</button>
              <p class="small dim center" style="margin-top:12px">Belum ada pembayaran pada langkah ini. Instruksi transfer muncul setelah pesanan dibuat.</p>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="pd-cols">
      <div>
        <?php if ((string) $p['deskripsi'] !== ''): ?>
          <div class="panel">
            <div class="panel-head"><h2>Detail produk</h2></div>
            <div class="prose">
              <?php foreach (lines_raw((string) $p['deskripsi']) as $par): ?>
                <p><?= e($par) ?></p>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <div class="panel mt">
          <div class="panel-head"><h2>Sistem kupon produk ini</h2></div>
          <div class="coupon-flow">
            <div class="cf-item"><span class="cf-num">1</span><div><strong>Nilai produk dibagi jadi kupon</strong><p>Nilai <?= rp((int) $p['nilai']) ?> dibagi <?= num((int) $p['jumlah_kupon']) ?> kupon → <?= rp((int) $p['harga_kupon']) ?> per kupon.</p></div></div>
            <div class="cf-item"><span class="cf-num">2</span><div><strong>Tiap kupon = 1 nomor undian</strong><p>Nomor kupon langsung terbit setelah pesanan dibuat, dan sah setelah pembayaran diverifikasi.</p></div></div>
            <div class="cf-item"><span class="cf-num">3</span><div><strong><?= (string) $p['selesai'] !== '' ? 'Kupon habis atau waktu habis → tutup' : 'Kupon habis → otomatis tutup' ?></strong><p>Begitu seluruh <?= num((int) $p['jumlah_kupon']) ?> kupon terjual<?= (string) $p['selesai'] !== '' ? ' atau waktu undian berakhir' : '' ?>, produk berhenti dijual dan masuk daftar siap diundi.<?= (int) $p['kupon_min'] > 0 ? ' Bila kupon sah kurang dari ' . num((int) $p['kupon_min']) . ', undian dinyatakan gagal.' : '' ?></p></div></div>
            <div class="cf-item"><span class="cf-num">4</span><div><strong><?= $jmlMenang > 1 ? $jmlMenang . ' pemenang' : 'Satu pemenang' ?> per putaran</strong><p><?= $jmlMenang > 1 ? $jmlMenang . ' nomor kupon berbeda' : 'Satu nomor kupon' ?> dipilih acak dengan rumus yang bisa diperiksa ulang, pemenang menerima <?= e($hadiah) ?><?= $p['relist'] ? ', lalu putaran baru dibuka' : '' ?>.</p></div></div>
          </div>
        </div>

        <div class="panel mt" id="log-kupon">
          <div class="panel-head"><h2>Log kupon putaran <?= (int) $p['putaran'] ?></h2><span class="small muted"><?= num(count(kupon_log($p))) ?> kupon</span></div>
          <form class="input-group" method="get" action="produk.php#log-kupon" style="margin-bottom:14px">
            <input type="hidden" name="p" value="<?= e((string) $p['slug']) ?>">
            <input class="input" type="search" name="cari" inputmode="numeric" value="<?= e($cari) ?>" placeholder="Cari nomor kupon, mis. 007" aria-label="Cari nomor kupon">
            <button class="btn btn-line btn-sm" type="submit"><?= icon('search', 14) ?> Cari</button>
            <?php if ($cari !== ''): ?><a class="btn btn-ghost btn-sm" href="produk.php?p=<?= e(rawurlencode((string) $p['slug'])) ?>#log-kupon">Reset</a><?php endif; ?>
          </form>
          <?php if ($logKupon): ?>
            <div class="tbl-wrap">
              <table class="tbl tbl-log">
                <thead><tr><th>Nomor</th><th>Pemilik</th><th>Status</th><th>Waktu</th></tr></thead>
                <tbody>
                  <?php foreach (array_slice($logKupon, 0, 100) as $l): ?>
                    <tr>
                      <td><strong class="gold-text"><?= str_pad((string) $l['nomor'], 3, '0', STR_PAD_LEFT) ?></strong></td>
                      <td><?= e($l['nama']) ?></td>
                      <td><?= $l['status'] === 'sah' ? '<span class="badge b-dibayar">Sah</span>' : '<span class="badge b-menunggu">Menunggu bayar</span>' ?></td>
                      <td class="small dim nowrap"><?= e(tanggal_singkat($l['at'])) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?php if (count($logKupon) > 100): ?><p class="small dim" style="margin-top:8px">Menampilkan 100 kupon terbaru. Gunakan pencarian untuk nomor tertentu.</p><?php endif; ?>
          <?php else: ?>
            <p class="muted small"><?= $cari !== '' ? 'Nomor ' . e($cari) . ' belum dimiliki siapa pun pada putaran ini.' : 'Belum ada kupon terjual pada putaran ini.' ?></p>
          <?php endif; ?>
        </div>

        <?php if ($p['spesifikasi']): ?>
          <div class="panel mt">
            <div class="panel-head"><h2>Spesifikasi</h2></div>
            <ul class="spec-list">
              <?php foreach ($p['spesifikasi'] as $s): ?>
                <li><?= icon('check', 15) ?><span><?= e((string) $s) ?></span></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <?php if ($pemenang): ?>
          <div class="panel mt">
            <div class="panel-head"><h2>Pemenang produk ini</h2><a class="sec-link" href="pemenang.php">Semua <?= icon('arrow', 14) ?></a></div>
            <div class="wgrid" style="grid-template-columns:repeat(auto-fill,minmax(220px,1fr))">
              <?php foreach ($pemenang as $u): ?>
                <?= kartu_pemenang($u) ?>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <aside>
        <div class="side-card">
          <h3>Ringkasan putaran <?= (int) $p['putaran'] ?></h3>
          <ul class="side-list">
            <li><?= icon('ticket', 15) ?><span><?= num((int) $p['jumlah_kupon']) ?> kupon · <?= rp((int) $p['harga_kupon']) ?> per kupon</span></li>
            <li><?= icon('check-circle', 15) ?><span><?= num($terjual) ?> kupon terjual · sisa <?= num($sisa) ?></span></li>
            <li><?= icon('trophy', 15) ?><span>Hadiah: <?= e($hadiah) ?></span></li>
            <li><?= icon('sparkle', 15) ?><span>Status: <?= e(strtolower(produk_keadaan($p)[1])) ?></span></li>
            <li><?= icon('trophy', 15) ?><span><?= $jmlMenang ?> pemenang · <?= $p['undi_otomatis'] ? 'diundi otomatis' : 'diundi pengelola' ?></span></li>
          </ul>
        </div>

        <div class="side-card">
          <h3>Rekening tujuan</h3>
          <ul class="side-list">
            <?php foreach ($bankList as $b): ?>
              <li><?= icon('pin', 15) ?><span><strong class="strong"><?= e($b['bank']) ?></strong> <?= e($b['nomor']) ?><br><span class="dim">a.n. <?= e($b['nama']) ?></span></span></li>
            <?php endforeach; ?>
          </ul>
          <p class="small dim" style="margin-top:12px">Rekening resmi hanya yang tampil di halaman pembayaran pesanan Anda.</p>
        </div>

        <div class="side-card">
          <h3>Butuh bantuan?</h3>
          <p class="small muted">Tanyakan kode pesanan Anda lewat WhatsApp pengelola, <?= e(site_jam()) ?>.</p>
          <a class="btn btn-line btn-block btn-sm" href="<?= e(site_wa_link()) ?>" target="_blank" rel="noopener"><?= wa_icon(14) ?> Hubungi pengelola</a>
        </div>
      </aside>
    </div>

    <?php if ($lain): ?>
      <div class="mt-lg">
        <div class="sec-head">
          <div><p class="eyebrow">Pilihan lain</p><h2>Produk lain yang sedang dibuka</h2></div>
          <a class="sec-link" href="katalog.php">Semua produk <?= icon('arrow', 15) ?></a>
        </div>
        <div class="pgrid">
          <?php foreach ($lain as $o): ?>
            <?= kartu_produk($o) ?>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/inc/footer.php'; ?>
