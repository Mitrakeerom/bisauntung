<?php
/** BisaUntung.com — beranda: produk pilihan + penjelasan sistem kupon. */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

$st      = statistik();
$utama   = $st['unggulan'];
$produk  = produk_aktif();
$katalog = array_slice(produk_urut(produk_publik(), 'baru'), 0, 6);
$pemenang = array_slice(undian_all(), 0, 3);
$kup_total = 0;
foreach (produk_publik() as $p) {
    $kup_total += kupon_terjual($p);
}

/* ---- data untuk beranda versi HP (gaya toko online) ---- */
$mSemua = produk_publik();
$mFeed  = $mSemua;
usort($mFeed, static function (array $a, array $b): int {
    $sa = kupon_sisa($a) > 0 ? 0 : 1;
    $sb = kupon_sisa($b) > 0 ? 0 : 1;
    if ($sa !== $sb) {
        return $sa <=> $sb;
    }
    return persen(kupon_terjual($b), (int) $b['jumlah_kupon']) <=> persen(kupon_terjual($a), (int) $a['jumlah_kupon']);
});
$mFeed  = array_slice($mFeed, 0, 12);
$mHampir = array_values(array_filter($mSemua, static function (array $p): bool {
    return produk_tersedia($p) && kupon_sisa($p) > 0 && kupon_sisa($p) <= max(3, (int) ceil($p['jumlah_kupon'] * 0.45));
}));
// Lengkapi jadi minimal 2 kartu: tambahkan produk tersedia dengan sisa kupon paling sedikit.
if (count($mHampir) < 2) {
    $sisaUrut = array_values(array_filter($mSemua, static fn(array $p): bool => produk_tersedia($p) && kupon_sisa($p) > 0));
    usort($sisaUrut, static fn(array $a, array $b): int => kupon_sisa($a) <=> kupon_sisa($b));
    foreach ($sisaUrut as $p) {
        foreach ($mHampir as $ada) {
            if ($ada['id'] === $p['id']) {
                continue 2;
            }
        }
        $mHampir[] = $p;
        if (count($mHampir) >= 2) {
            break;
        }
    }
}
$mHampir = array_slice($mHampir, 0, 4);
$mSiap   = array_slice(array_values(array_filter($mSemua, static fn(array $p): bool => $p['status'] === 'siap-undi')), 0, 4);
$mMurah  = null;
foreach ($mSemua as $p) {
    $mMurah = $mMurah === null ? (int) $p['harga_kupon'] : min($mMurah, (int) $p['harga_kupon']);
}
$mBanner = array_slice($mSemua, 0, 3);

$page       = 'beranda';
$page_title = SITE_NAME . ' — ' . SITE_SUB . ' | Satu produk dibagi jadi kupon';
$page_desc  = SITE_DESC;

require __DIR__ . '/inc/header.php';
?>
<script type="application/ld+json">
<?php $seoRoot = rtrim(situs_url(), '/'); ?>
<?= json_encode([
    '@context' => 'https://schema.org',
    '@graph'   => [
        [
            '@type'            => 'WebSite',
            '@id'              => $seoRoot . '/#website',
            'url'              => $seoRoot . '/',
            'name'             => SITE_NAME . ' — ' . SITE_SUB,
            'description'      => SITE_DESC,
            'inLanguage'       => 'id',
            'publisher'        => ['@id' => $seoRoot . '/#organization'],
            'potentialAction'  => [
                '@type'       => 'SearchAction',
                'target'      => [
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => $seoRoot . '/katalog.php?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ],
        [
            '@type' => 'Organization',
            '@id'   => $seoRoot . '/#organization',
            'name'  => site_penyelenggara(),
            'url'   => $seoRoot . '/',
            'email' => site_email(),
        ],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>
</script>

<div class="d-home">
<section class="hero">
  <div class="hero-bg" aria-hidden="true"></div>
  <div class="wrap hero-in">
    <div class="hero-copy">
      <p class="eyebrow">Putaran berjalan · <?= num($kup_total) ?> kupon sudah terjual</p>
      <h1>Satu produk,<br>dibagi jadi <span class="gold-text serif-i">kupon</span>.</h1>
      <p class="lead">Nilai sebuah produk dipecah menjadi beberapa kupon berharga tetap. Satu kupon memegang satu nomor undian — begitu kupon habis, produk otomatis ditutup dan satu pemenang diundi.</p>
      <div class="hero-cta">
        <a class="btn btn-gold btn-lg" href="katalog.php"><?= icon('ticket', 17) ?> Ambil kupon sekarang</a>
        <a class="btn btn-line btn-lg" href="promo.php">Lihat promo</a>
      </div>
      <ul class="hero-facts">
        <li><strong><?= num($st['aktif']) ?></strong><span>produk dibuka</span></li>
        <li><strong><?= num($st['kupon']) ?></strong><span>kupon terjual</span></li>
        <li><strong><?= num($st['pemenang']) ?></strong><span>pemenang diundi</span></li>
      </ul>
    </div>

    <?php if ($utama): ?>
      <div class="hero-card">
        <div class="hc-frame">
          <span class="hc-tag"><?= icon('ticket', 12) ?> Putaran <?= (int) $utama['putaran'] ?></span>
          <?= foto_produk($utama, 'pc-media', false) ?>
        </div>
        <div class="hc-body">
          <p class="hc-eyebrow"><?= e(kategori_nama((string) $utama['kategori'])) ?> · produk unggulan</p>
          <h2 class="hc-title"><?= e((string) $utama['nama']) ?></h2>
          <p class="hc-prize"><?= icon('trophy', 14) ?> Nilai <strong><?= rp((int) $utama['nilai']) ?></strong> · <?= num((int) $utama['jumlah_kupon']) ?> kupon</p>
          <?= progress_kupon($utama) ?>
          <div class="hc-foot">
            <div class="hc-price"><?= rp((int) $utama['harga_kupon']) ?><s>per kupon</s></div>
            <a class="btn btn-gold btn-sm" href="produk.php?p=<?= e(rawurlencode((string) $utama['slug'])) ?>">Ambil kupon</a>
          </div>
        </div>
      </div>
    <?php else: ?>
      <div class="hero-card">
        <div class="hc-frame"><span class="hc-tag">Segera</span><?= icon('box', 64) ?></div>
        <div class="hc-body">
          <p class="hc-eyebrow">Produk pertama belum dibuka</p>
          <h2 class="hc-title">Putaran baru segera hadir</h2>
          <p class="muted small">Pengelola sedang menyiapkan produk dan hadiah utama. Silakan kembali beberapa saat lagi.</p>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="band">
  <div class="wrap band-in">
    <span class="band-item"><?= icon('shield', 15) ?> Diselenggarakan <?= e(site_penyelenggara()) ?> · izin lengkap</span>
    <span class="band-item"><?= icon('ticket', 15) ?> 1 kupon = 1 nomor undian</span>
    <span class="band-item"><?= icon('shield', 15) ?> Pembayaran diverifikasi manual oleh pengelola</span>
    <span class="band-item"><?= icon('lock', 15) ?> Kupon habis → produk otomatis ditutup</span>
    <span class="band-item"><?= icon('trophy', 15) ?> Pemenang diundi terbuka &amp; dipublikasikan</span>
    <span class="band-item"><?= icon('box', 15) ?> Pengiriman ke seluruh Indonesia</span>
  </div>
</section>

<section class="sec" id="cara">
  <div class="wrap">
    <div class="sec-head">
      <div>
        <p class="eyebrow">Tiga langkah</p>
        <h2>Bagaimana undiannya bekerja</h2>
        <p>Transparan dari awal: nomor kupon Anda terlihat tepat setelah pesanan dibuat, dan putaran ditutup otomatis saat kupon habis.</p>
      </div>
      <a class="sec-link" href="tentang.php">Selengkapnya <?= icon('arrow', 15) ?></a>
    </div>

    <div class="steps">
      <article class="step">
        <span class="step-num">I</span>
        <h3>Ambil kupon</h3>
        <p>Pilih produk, lihat harga per kupon dan sisa kuponnya. Contoh: jam nilai Rp 1.400.000 dibagi 10 kupon → Rp 140.000 per kupon.</p>
      </article>
      <article class="step">
        <span class="step-num">II</span>
        <h3>Bayar &amp; unggah bukti</h3>
        <p>Transfer ke rekening resmi, lalu unggah bukti pembayaran. Nomor kupon Anda terbit seketika dan menunggu verifikasi.</p>
      </article>
      <article class="step">
        <span class="step-num">III</span>
        <h3>Kupon habis → diundi</h3>
        <p>Setelah semua kupon terjual, produk otomatis ditutup dan masuk daftar siap diundi. Satu nomor kupon menang.</p>
      </article>
    </div>
  </div>
</section>

<?= sponsor_slider() ?>

<section class="sec sec-tight" id="produk">
  <div class="wrap">
    <div class="sec-head">
      <div>
        <p class="eyebrow">Katalog</p>
        <h2>Produk yang bisa diambil kuponnya</h2>
        <p>Harga per kupon tetap. Kupon yang sudah terjual tampil pada bilah kemajuan tiap produk.</p>
      </div>
      <a class="sec-link" href="katalog.php">Semua produk <?= icon('arrow', 15) ?></a>
    </div>

    <?php if ($katalog): ?>
      <div class="pgrid">
        <?php foreach ($katalog as $p): ?>
          <?= kartu_produk($p) ?>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <?= kosong('Belum ada produk dibuka', 'Katalog masih kosong. Pengelola dapat menambahkan produk dari panel.', 'Buka panel pengelola', 'admin.php') ?>
    <?php endif; ?>
  </div>
</section>

<?php
$siapUndi = array_values(array_filter(produk_publik(), static fn(array $p): bool => $p['status'] === 'siap-undi'));
?>
<?php if ($siapUndi): ?>
  <section class="sec sec-tight" id="siap-diundi">
    <div class="wrap">
      <div class="sec-head">
        <div>
          <p class="eyebrow">Kupon habis</p>
          <h2>Siap diundi</h2>
          <p>Produk berikut sudah terjual seluruh kuponnya sehingga otomatis ditutup. Satu nomor kupon akan dipilih sebagai pemenang.</p>
        </div>
        <a class="sec-link" href="pemenang.php">Daftar pemenang <?= icon('arrow', 15) ?></a>
      </div>
      <div class="pgrid">
        <?php foreach ($siapUndi as $p): ?>
          <?= kartu_produk($p) ?>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if ($pemenang): ?>
  <section class="sec sec-tight">
    <div class="wrap">
      <div class="sec-head">
        <div>
          <p class="eyebrow">Sudah diundi</p>
          <h2>Pemenang terbaru</h2>
          <p>Identitas pemenang ditampilkan sebagian untuk menjaga privasi.</p>
        </div>
        <a class="sec-link" href="pemenang.php">Semua pemenang <?= icon('arrow', 15) ?></a>
      </div>
      <div class="wgrid">
        <?php foreach ($pemenang as $u): ?>
          <?= kartu_pemenang($u) ?>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<section class="sec">
  <div class="wrap">
    <div class="cta-box">
      <div>
        <p class="eyebrow">Mulai dari satu kupon</p>
        <h2>Siap ambil kupon pertama?</h2>
        <p>Pilih produk, bayar lewat transfer bank, unggah bukti. Nomor kupon Anda langsung terbit dan bisa dilacak kapan saja.</p>
      </div>
      <div class="row-between" style="gap:12px">
        <a class="btn btn-gold btn-lg" href="katalog.php"><?= icon('cart', 17) ?> Lihat produk</a>
        <a class="btn btn-line btn-lg" href="lacak.php"><?= icon('search', 16) ?> Lacak pesanan</a>
      </div>
    </div>
  </div>
</section>
</div><!-- /d-home -->

<?php require __DIR__ . '/inc/home-mobile.php'; ?>

<?php require __DIR__ . '/inc/footer.php'; ?>
