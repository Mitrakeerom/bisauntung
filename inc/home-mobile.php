<?php
/**
 * Beranda versi HP — tata letak gaya toko online (mengikuti referensi pemilik):
 * strip layanan → menu ikon → banner geser → dua kolom → feed produk.
 *
 * Hanya dirender untuk layar ≤820 px (CSS: .sb-home disembunyikan di desktop,
 * .d-home disembunyikan di HP). Variabel disiapkan di index.php.
 */

declare(strict_types=1);

/** @var array $mFeed @var array $mHampir @var array $mSiap @var array $mBanner @var int|null $mMurah @var array $st */
$mFeed    = $mFeed ?? [];
$mHampir  = $mHampir ?? [];
$mSiap    = $mSiap ?? [];
$mBanner  = $mBanner ?? [];
$mMurah   = $mMurah ?? null;
$st       = $st ?? statistik();
?>
<div class="sb-home">

  <?php /* ---------------- strip layanan ---------------- */ ?>
  <div class="sb-svc">
    <a class="sb-svc-item" href="katalog.php?sort=harga">
      <span class="sb-svc-ico"><?= icon('ticket', 16) ?></span>
      <span class="sb-svc-txt">
        <strong><?= $mMurah !== null ? rp($mMurah) : 'Kupon' ?></strong>
        <small>Kupon termurah</small>
      </span>
    </a>
    <a class="sb-svc-item" href="promo.php">
      <span class="sb-svc-ico is-gold"><?= icon('gift', 16) ?></span>
      <span class="sb-svc-txt">
        <strong>Klaim kupon</strong>
        <small><?= num($st['kupon']) ?> kupon terjual</small>
      </span>
    </a>
    <a class="sb-svc-item" href="tentang.php#pembayaran">
      <span class="sb-svc-ico is-green"><?= icon('shield', 16) ?></span>
      <span class="sb-svc-txt">
        <strong>Transfer bank</strong>
        <small>Diverifikasi manual</small>
      </span>
    </a>
  </div>

  <?php /* ---------------- menu ikon ---------------- */ ?>
  <div class="sb-menu">
    <a class="sb-menu-item" href="promo.php">
      <span class="sb-menu-ico"><span class="sb-menu-ribbon">PROMO</span><?= icon('ticket', 22) ?></span>
      <span class="sb-menu-label">Promo</span>
    </a>
    <a class="sb-menu-item" href="katalog.php?keadaan=buka">
      <span class="sb-menu-ico"><span class="sb-menu-ribbon is-gold">+KUPON</span><?= icon('gift', 22) ?></span>
      <span class="sb-menu-label">Kupon<br>Tersedia</span>
    </a>
    <a class="sb-menu-item" href="katalog.php?sort=hampir">
      <span class="sb-menu-ico"><span class="sb-menu-ribbon is-red">HOT</span><?= icon('flame', 22) ?></span>
      <span class="sb-menu-label">Hampir<br>Habis</span>
    </a>
    <a class="sb-menu-item" href="pemenang.php">
      <span class="sb-menu-ico"><span class="sb-menu-ribbon is-red">+DIUNDI</span><?= icon('trophy', 22) ?></span>
      <span class="sb-menu-label">Siap<br>Diundi</span>
    </a>
    <a class="sb-menu-item" href="lacak.php">
      <span class="sb-menu-ico"><?= icon('search', 22) ?></span>
      <span class="sb-menu-label">Lacak<br>Pesanan</span>
    </a>
    <a class="sb-menu-item" href="tentang.php">
      <span class="sb-menu-ico"><?= icon('info', 22) ?></span>
      <span class="sb-menu-label">Cara<br>Kerja</span>
    </a>
    <a class="sb-menu-item" href="tentang.php#penyelenggara">
      <span class="sb-menu-ico"><span class="sb-menu-ribbon is-gold">RESMI</span><?= icon('shield', 22) ?></span>
      <span class="sb-menu-label">Tentang<br>Kami</span>
    </a>
    <a class="sb-menu-item" href="katalog.php">
      <span class="sb-menu-ico"><?= icon('grid', 22) ?></span>
      <span class="sb-menu-label">Semua<br>Produk</span>
    </a>
  </div>

  <?php /* ---------------- banner geser ---------------- */ ?>
  <?php if ($mBanner): ?>
    <div class="sb-slider" data-slider data-interval="5000" aria-roledescription="carousel" aria-label="Banner promo">
      <div class="sb-slides" data-slide-track>
        <?php foreach ($mBanner as $i => $p): ?>
          <?php
          $foto = img_valid((string) $p['foto']) ? img_src((string) $p['foto']) : '';
          $sisa = kupon_sisa($p);
          $taut = 'produk.php?p=' . rawurlencode((string) $p['slug']);
          ?>
          <div class="sb-slide" data-slide aria-roledescription="slide" aria-label="Promo <?= $i + 1 ?> dari <?= count($mBanner) ?>">
            <a class="sb-banner sb-banner-<?= ($i % 3) + 1 ?>" href="<?= e($taut) ?>">
              <span class="sb-banner-txt">
                <span class="sb-banner-kicker">Kupon berhadiah</span>
                <strong class="sb-banner-title"><?= e(cut((string) $p['nama'], 34)) ?></strong>
                <span class="sb-banner-sub"><?= rp((int) $p['harga_kupon']) ?> / kupon · <?= num((int) $p['jumlah_kupon']) ?> kupon</span>
                <span class="sb-banner-btn">Ambil kupon <?= icon('arrow', 13) ?></span>
              </span>
              <span class="sb-banner-art">
                <?php if ($foto !== ''): ?>
                  <img src="<?= e($foto) ?>" alt=""<?= $i === 0 ? '' : ' loading="lazy"' ?> decoding="async">
                <?php else: ?>
                  <?= icon(kategori_ikon((string) $p['kategori']), 56) ?>
                <?php endif; ?>
                <span class="sb-banner-tag"><?= $sisa > 0 ? 'Sisa ' . num($sisa) : 'Siap diundi' ?></span>
              </span>
            </a>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="sb-dots" data-slide-dots role="tablist" aria-label="Pilih banner"></div>
    </div>
  <?php endif; ?>

  <?php /* ---------------- dua kolom: hampir habis & siap diundi ---------------- */ ?>
  <?php if ($mHampir || $mSiap): ?>
    <div class="sb-twocol">
      <?php if ($mHampir): ?>
        <section class="sb-panel">
          <a class="sb-panel-head" href="katalog.php?keadaan=buka">
            <strong>Kupon hampir habis</strong><?= icon('arrow', 14) ?>
          </a>
          <div class="sb-tiles">
            <?php foreach (array_slice($mHampir, 0, 2) as $p): ?>
              <?php $foto = img_valid((string) $p['foto']) ? img_src((string) $p['foto']) : ''; ?>
              <a class="sb-tile" href="produk.php?p=<?= e(rawurlencode((string) $p['slug'])) ?>">
                <?php if ($foto !== ''): ?>
                  <img src="<?= e($foto) ?>" alt="<?= e((string) $p['nama']) ?>" loading="lazy" decoding="async">
                <?php else: ?>
                  <span class="sb-tile-none"><?= icon(kategori_ikon((string) $p['kategori']), 26) ?></span>
                <?php endif; ?>
                <span class="sb-tile-badge"><?= icon('flame', 10) ?> Sisa <?= num(kupon_sisa($p)) ?></span>
                <span class="sb-tile-cap"><?= e(cut((string) $p['nama'], 22)) ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>

      <?php if ($mSiap): ?>
        <section class="sb-panel">
          <a class="sb-panel-head" href="pemenang.php">
            <strong>Siap diundi</strong><?= icon('arrow', 14) ?>
          </a>
          <div class="sb-tiles">
            <?php foreach (array_slice($mSiap, 0, 2) as $p): ?>
              <?php $foto = img_valid((string) $p['foto']) ? img_src((string) $p['foto']) : ''; ?>
              <a class="sb-tile" href="produk.php?p=<?= e(rawurlencode((string) $p['slug'])) ?>">
                <?php if ($foto !== ''): ?>
                  <img src="<?= e($foto) ?>" alt="<?= e((string) $p['nama']) ?>" loading="lazy" decoding="async">
                <?php else: ?>
                  <span class="sb-tile-none"><?= icon(kategori_ikon((string) $p['kategori']), 26) ?></span>
                <?php endif; ?>
                <span class="sb-tile-badge is-dark"><?= icon('sparkle', 10) ?> Kupon habis</span>
                <span class="sb-tile-cap"><?= e(cut((string) $p['nama'], 22)) ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </section>
      <?php elseif ($mHampir): ?>
        <section class="sb-panel">
          <a class="sb-panel-head" href="tentang.php#syarat">
            <strong>Cara menang</strong><?= icon('arrow', 14) ?>
          </a>
          <div class="sb-tiles">
            <span class="sb-tile is-info">
              <span class="sb-tile-info"><?= icon('ticket', 20) ?><b>1 kupon = 1 nomor</b><small>Kupon habis → diundi</small></span>
            </span>
            <span class="sb-tile is-info">
              <span class="sb-tile-info"><?= icon('trophy', 20) ?><b>1 pemenang</b><small>Dipilih acak terbuka</small></span>
            </span>
          </div>
        </section>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?= sponsor_slider() ?>

  <?php /* ---------------- feed produk ---------------- */ ?>
  <section class="sb-feed">
    <div class="sb-feed-head">
      <h2>Kupon pilihan untukmu</h2>
      <a href="katalog.php">Lihat semua <?= icon('arrow', 13) ?></a>
    </div>

    <?php if ($mFeed): ?>
      <div class="sb-grid">
        <?php foreach ($mFeed as $p): ?>
          <?php
          $foto   = img_valid((string) $p['foto']) ? img_src((string) $p['foto']) : '';
          $sisa   = kupon_sisa($p);
          $terjual = kupon_terjual($p);
          $pc     = persen($terjual, (int) $p['jumlah_kupon']);
          $taut   = 'produk.php?p=' . rawurlencode((string) $p['slug']);
          ?>
          <a class="sb-card" href="<?= e($taut) ?>">
            <span class="sb-card-media">
              <?php if ($foto !== ''): ?>
                <img src="<?= e($foto) ?>" alt="<?= e((string) $p['nama']) ?>" loading="lazy" decoding="async">
              <?php else: ?>
                <span class="sb-card-none"><?= icon(kategori_ikon((string) $p['kategori']), 34) ?></span>
              <?php endif; ?>
              <?php if ($sisa <= 0): ?>
                <span class="sb-card-corner is-dark">Siap diundi</span>
              <?php elseif ($sisa <= 3): ?>
                <span class="sb-card-corner">Sisa <?= num($sisa) ?></span>
              <?php else: ?>
                <span class="sb-card-corner is-soft"><?= $pc ?>%</span>
              <?php endif; ?>
              <span class="sb-card-promo">PROMO KUPON</span>
            </span>
            <span class="sb-card-body">
              <span class="sb-card-name"><?= e(cut((string) $p['nama'], 46)) ?></span>
              <span class="sb-card-price"><?= rp((int) $p['harga_kupon']) ?><small>/kupon</small></span>
              <span class="sb-card-meta"><?= num($terjual) ?>/<?= num((int) $p['jumlah_kupon']) ?> kupon terjual</span>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
      <a class="sb-more" href="katalog.php">Muat produk lain <?= icon('arrow', 14) ?></a>
    <?php else: ?>
      <?= kosong('Belum ada produk', 'Pengelola belum membuka produk. Silakan kembali beberapa saat lagi.', 'Buka panel pengelola', 'admin.php') ?>
    <?php endif; ?>
  </section>

</div>
