<?php
/**
 * BisaUntung.com — halaman Promo.
 * Slide produk (bisa digeser / auto-putar) + barisan promo kupon.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

$semua = produk_publik();

/* Slide promo: produk unggulan lebih dulu, lalu yang kuponnya paling cepat habis. */
$slides = $semua;
usort($slides, static function (array $a, array $b): int {
    $ua = $a['unggulan'] ? 1 : 0;
    $ub = $b['unggulan'] ? 1 : 0;
    if ($ua !== $ub) {
        return $ub <=> $ua;
    }
    $pa = persen(kupon_terjual($a), (int) $a['jumlah_kupon']);
    $pb = persen(kupon_terjual($b), (int) $b['jumlah_kupon']);
    if ($pa !== $pb) {
        return $pb <=> $pa;
    }
    return $a['harga_kupon'] <=> $b['harga_kupon'];
});
$slides = array_slice($slides, 0, 6);

/* Barisan "kupon termurah" */
$murah = $semua;
usort($murah, static fn(array $a, array $b): int => $a['harga_kupon'] <=> $b['harga_kupon']);
$murah = array_slice($murah, 0, 8);

/* Produk yang tinggal sedikit kuponnya */
$hampir = array_values(array_filter($semua, static function (array $p): bool {
    $sisa = kupon_sisa($p);
    return produk_tersedia($p) && $sisa > 0 && $sisa <= max(3, (int) ceil($p['jumlah_kupon'] * 0.4));
}));
usort($hampir, static fn(array $a, array $b): int => kupon_sisa($a) <=> kupon_sisa($b));
$hampir = array_slice($hampir, 0, 6);

/* Siap diundi */
$siap = array_values(array_filter($semua, static fn(array $p): bool => $p['status'] === 'siap-undi'));

$st        = statistik();
$kup_min   = null;
foreach ($semua as $p) {
    $kup_min = $kup_min === null ? (int) $p['harga_kupon'] : min($kup_min, (int) $p['harga_kupon']);
}

$page       = 'promo';
$page_title = 'Promo kupon — ' . SITE_NAME;
$page_desc  = 'Promo kupon BisaUntung.com: slide produk pilihan, kupon termurah, dan produk yang kuponnya hampir habis. Satu kupon satu nomor undian.';

require __DIR__ . '/inc/header.php';
?>

<section class="promo-top">
  <div class="wrap">
    <div class="promo-head">
      <p class="eyebrow">Promo &amp; kupon pilihan</p>
      <h1>Ambil kuponnya sebelum habis</h1>
      <p class="lead">Nilai produk dibagi menjadi kupon berharga tetap. Kupon habis → produk otomatis ditutup dan satu pemenang diundi.</p>
    </div>

    <?php if ($slides): ?>
      <div class="pslider" data-slider data-interval="6000" aria-roledescription="carousel" aria-label="Slide promo produk">
        <div class="pslides" data-slide-track>
          <?php foreach ($slides as $i => $p): ?>
            <?php
            $sisa   = kupon_sisa($p);
            $habis  = $sisa <= 0;
            $foto   = img_valid((string) $p['foto']) ? img_src((string) $p['foto']) : '';
            $persen = persen(kupon_terjual($p), (int) $p['jumlah_kupon']);
            $taut   = 'produk.php?p=' . rawurlencode((string) $p['slug']);
            ?>
            <article class="pslide" data-slide role="group" aria-label="Slide <?= $i + 1 ?> dari <?= count($slides) ?>"<?= $i > 0 ? ' aria-hidden="true"' : '' ?>>
              <a class="pslide-media" href="<?= e($taut) ?>" tabindex="<?= $i > 0 ? '-1' : '0' ?>">
                <?php if ($foto !== ''): ?>
                  <img src="<?= e($foto) ?>" alt="<?= e((string) $p['nama']) ?>" width="720" height="480"<?= $i === 0 ? '' : ' loading="lazy"' ?> decoding="async">
                <?php else: ?>
                  <span class="pslide-none"><?= icon(kategori_ikon((string) $p['kategori']), 54) ?></span>
                <?php endif; ?>
                <span class="pslide-tag"><?= icon('ticket', 12) ?> Promo kupon</span>
                <?php if ($habis): ?>
                  <span class="pslide-tag is-siap">Siap diundi</span>
                <?php elseif ($sisa <= 3): ?>
                  <span class="pslide-tag is-hot">Tinggal <?= num($sisa) ?> kupon</span>
                <?php endif; ?>
              </a>

              <div class="pslide-body">
                <p class="pslide-kat"><?= e(kategori_nama((string) $p['kategori'])) ?> · <?= num((int) $p['jumlah_kupon']) ?> kupon</p>
                <h2 class="pslide-title"><a href="<?= e($taut) ?>" tabindex="<?= $i > 0 ? '-1' : '0' ?>"><?= e((string) $p['nama']) ?></a></h2>
                <p class="pslide-desc"><?= e(cut((string) ($p['ringkasan'] !== '' ? $p['ringkasan'] : $p['deskripsi']), 110)) ?></p>

                <div class="pslide-price">
                  <strong><?= rp((int) $p['harga_kupon']) ?></strong>
                  <span>per kupon</span>
                  <em>nilai <?= rp((int) $p['nilai']) ?></em>
                </div>

                <div class="pslide-bar">
                  <div class="prog-bar"><span style="width:<?= $persen ?>%"></span></div>
                  <div class="prog-meta">
                    <span><?= num(kupon_terjual($p)) ?>/<?= num((int) $p['jumlah_kupon']) ?> kupon terjual</span>
                    <strong><?= $habis ? 'Kupon habis' : 'sisa ' . num($sisa) ?></strong>
                  </div>
                </div>

                <div class="pslide-cta">
                  <?php if ($habis): ?>
                    <a class="btn btn-line btn-sm" href="<?= e($taut) ?>" tabindex="<?= $i > 0 ? '-1' : '0' ?>">Lihat produk</a>
                  <?php else: ?>
                    <a class="btn btn-gold btn-sm" href="<?= e($taut) ?>" tabindex="<?= $i > 0 ? '-1' : '0' ?>"><?= icon('ticket', 14) ?> Ambil kupon</a>
                  <?php endif; ?>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>

        <button class="pslider-nav is-prev" type="button" data-slide-prev aria-label="Slide sebelumnya"><?= icon('back', 18) ?></button>
        <button class="pslider-nav is-next" type="button" data-slide-next aria-label="Slide berikutnya"><?= icon('arrow', 18) ?></button>
        <div class="pslider-dots" data-slide-dots role="tablist" aria-label="Pilih slide"></div>
      </div>
    <?php else: ?>
      <?= kosong('Belum ada produk promo', 'Pengelola belum membuka produk. Silakan kembali beberapa saat lagi.', 'Ke katalog', 'katalog.php') ?>
    <?php endif; ?>

    <div class="promo-facts">
      <span><?= icon('ticket', 14) ?> Kupon mulai <strong><?= $kup_min !== null ? rp($kup_min) : '—' ?></strong></span>
      <span><?= icon('box', 14) ?> <strong><?= num($st['aktif']) ?></strong> produk dibuka</span>
      <span><?= icon('sparkle', 14) ?> <strong><?= num($st['siap']) ?></strong> siap diundi</span>
    </div>
  </div>
</section>

<?php if ($murah): ?>
  <section class="sec sec-tight" id="termurah">
    <div class="wrap">
      <div class="sec-head">
        <div>
          <p class="eyebrow">Hemat</p>
          <h2>Kupon termurah</h2>
          <p>Mulai dari kupon paling ringan — cocok untuk mencoba peruntungan pertama.</p>
        </div>
        <a class="sec-link" href="katalog.php?sort=harga">Urutkan harga <?= icon('arrow', 15) ?></a>
      </div>

      <div class="hscroll" data-hscroll>
        <?php foreach ($murah as $p): ?>
          <?php
          $sisa = kupon_sisa($p);
          $foto = img_valid((string) $p['foto']) ? img_src((string) $p['foto']) : '';
          $taut = 'produk.php?p=' . rawurlencode((string) $p['slug']);
          ?>
          <a class="mcard" href="<?= e($taut) ?>">
            <span class="mcard-media">
              <?php if ($foto !== ''): ?>
                <img src="<?= e($foto) ?>" alt="<?= e((string) $p['nama']) ?>" loading="lazy" decoding="async">
              <?php else: ?>
                <?= icon(kategori_ikon((string) $p['kategori']), 34) ?>
              <?php endif; ?>
            </span>
            <span class="mcard-body">
              <strong class="mcard-name"><?= e(cut((string) $p['nama'], 42)) ?></strong>
              <span class="mcard-price"><?= rp((int) $p['harga_kupon']) ?><small>/kupon</small></span>
              <span class="mcard-meta"><?= $sisa > 0 ? 'sisa ' . num($sisa) . ' kupon' : 'kupon habis' ?></span>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if ($hampir): ?>
  <section class="sec sec-tight" id="hampir">
    <div class="wrap">
      <div class="sec-head">
        <div>
          <p class="eyebrow">Siapa cepat</p>
          <h2>Kupon hampir habis</h2>
          <p>Putaran berikutnya segera ditutup. Pilih kupon sekarang sebelum produk masuk daftar siap diundi.</p>
        </div>
        <a class="sec-link" href="katalog.php?sort=hampir">Lihat semua <?= icon('arrow', 15) ?></a>
      </div>

      <div class="hscroll">
        <?php foreach ($hampir as $p): ?>
          <?php
          $sisa = kupon_sisa($p);
          $foto = img_valid((string) $p['foto']) ? img_src((string) $p['foto']) : '';
          $taut = 'produk.php?p=' . rawurlencode((string) $p['slug']);
          ?>
          <a class="mcard is-hot" href="<?= e($taut) ?>">
            <span class="mcard-badge">Sisa <?= num($sisa) ?></span>
            <span class="mcard-media">
              <?php if ($foto !== ''): ?>
                <img src="<?= e($foto) ?>" alt="<?= e((string) $p['nama']) ?>" loading="lazy" decoding="async">
              <?php else: ?>
                <?= icon(kategori_ikon((string) $p['kategori']), 34) ?>
              <?php endif; ?>
            </span>
            <span class="mcard-body">
              <strong class="mcard-name"><?= e(cut((string) $p['nama'], 42)) ?></strong>
              <span class="mcard-price"><?= rp((int) $p['harga_kupon']) ?><small>/kupon</small></span>
              <span class="mcard-meta"><?= num(kupon_terjual($p)) ?>/<?= num((int) $p['jumlah_kupon']) ?> terjual</span>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<section class="sec sec-tight" id="produk-promo">
  <div class="wrap">
    <div class="sec-head">
      <div>
        <p class="eyebrow">Semua promo</p>
        <h2>Produk promo &amp; kuponnya</h2>
        <p>Harga per kupon tetap. Bilah kemajuan menunjukkan berapa kupon yang sudah terjual.</p>
      </div>
      <a class="sec-link" href="katalog.php">Katalog lengkap <?= icon('arrow', 15) ?></a>
    </div>

    <div class="chips" style="margin-bottom:18px" role="navigation" aria-label="Kategori produk">
      <a class="chip is-on" href="katalog.php"><?= icon('grid', 14) ?>Semua produk</a>
      <?php foreach (KATEGORI as $slug => [$namaK, $ikonK]): ?>
        <a class="chip" href="katalog.php?kategori=<?= e($slug) ?>"><?= icon($ikonK, 14) ?><?= e($namaK) ?></a>
      <?php endforeach; ?>
    </div>

    <?php if ($semua): ?>
      <div class="pgrid pgrid-4">
        <?php foreach ($semua as $p): ?>
          <?= kartu_produk($p) ?>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <?= kosong('Belum ada produk promo', 'Katalog masih kosong. Pengelola dapat menambahkan produk dari panel.', 'Buka panel pengelola', 'admin.php') ?>
    <?php endif; ?>
  </div>
</section>

<?php if ($siap): ?>
  <section class="sec sec-tight" id="siap">
    <div class="wrap">
      <div class="sec-head">
        <div>
          <p class="eyebrow">Kupon habis</p>
          <h2>Siap diundi</h2>
          <p>Produk berikut sudah terjual seluruh kuponnya, ditutup otomatis, dan menunggu undian.</p>
        </div>
        <a class="sec-link" href="pemenang.php">Daftar pemenang <?= icon('arrow', 15) ?></a>
      </div>
      <div class="pgrid">
        <?php foreach ($siap as $p): ?>
          <?= kartu_produk($p) ?>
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
        <h2>Siap ambil kupon promo?</h2>
        <p>Pilih produk, bayar lewat transfer bank, unggah bukti. Nomor kupon langsung terbit dan bisa dilacak kapan saja.</p>
      </div>
      <div class="row-between" style="gap:12px">
        <a class="btn btn-gold btn-lg" href="katalog.php"><?= icon('cart', 17) ?> Lihat katalog</a>
        <a class="btn btn-line btn-lg" href="tentang.php">Cara kerja kupon</a>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/inc/footer.php'; ?>
