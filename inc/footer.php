<?php
/** Layout bawah halaman publik. */
declare(strict_types=1);

$stat_foot = statistik();
?>
</main>

<footer class="site-foot">
  <div class="wrap foot-in">
    <div class="foot-brand">
      <a class="brand" href="index.php">
        <img class="brand-logo" src="<?= e(img_src('assets/img/logo.svg')) ?>" alt="" width="40" height="40">
        <span class="brand-text"><strong>BisaUntung<span class="dotcom">.com</span></strong><small>Kupon berhadiah</small></span>
      </a>
      <p>Toko produk pilihan dengan sistem kupon berhadiah. Nilai produk dibagi menjadi kupon, satu kupon satu nomor undian — kupon habis, produk ditutup dan satu pemenang diundi.</p>
      <div class="foot-trust">
        <span><?= icon('shield', 13) ?> <?= e(site_penyelenggara()) ?></span>
        <span><?= icon('check-circle', 13) ?> Izin lengkap</span>
        <span><?= icon('ticket', 13) ?> <?= num($stat_foot['undian']) ?> putaran selesai</span>
      </div>
    </div>

    <div class="foot-col">
      <h4>Jelajahi</h4>
      <ul>
        <li><a href="index.php">Beranda</a></li>
        <li><a href="promo.php">Promo kupon</a></li>
        <li><a href="katalog.php">Semua produk</a></li>
        <li><a href="pemenang.php">Daftar pemenang</a></li>
        <li><a href="sponsor.php">Sponsor &amp; mitra</a></li>
        <li><a href="tentang.php">Cara kerja undian</a></li>
      </ul>
    </div>

    <div class="foot-col">
      <h4>Bantuan</h4>
      <ul>
        <li><a href="lacak.php">Lacak pesanan</a></li>
        <li><a href="tentang.php#pembayaran">Cara pembayaran</a></li>
        <li><a href="tentang.php#faq">Pertanyaan umum</a></li>
        <li><a href="tentang.php#syarat">Syarat &amp; ketentuan</a></li>
      </ul>
    </div>

    <div class="foot-col">
      <h4>Hubungi</h4>
      <ul class="foot-kontak">
        <li><?= icon('mail', 14) ?> <a href="mailto:<?= e(site_email()) ?>"><?= e(site_email()) ?></a></li>
        <li><?= icon('phone', 14) ?> <a href="<?= e(site_wa_link()) ?>" target="_blank" rel="noopener"><?= e(site_wa_display()) ?></a></li>
        <li><?= icon('clock', 14) ?> <?= e(site_jam()) ?></li>
        <?php if (site_kantor() !== ''): ?><li><?= icon('pin', 14) ?> <?= e(site_kantor()) ?></li><?php endif; ?>
      </ul>
    </div>
  </div>

  <div class="wrap foot-legalbar">
    <div class="flb-item"><?= icon('shield', 14) ?><div><strong>Penyelenggara &amp; pemilik</strong><span><?= e(site_penyelenggara()) ?></span></div></div>
    <div class="flb-item"><?= icon('check-circle', 14) ?><div><strong>Perizinan</strong><span>Telah dipenuhi seluruhnya<?= site_nib() !== '' ? ' · NIB ' . e(site_nib()) : '' ?></span></div></div>
    <?php if (site_kantor() !== ''): ?>
      <div class="flb-item"><?= icon('pin', 14) ?><div><strong>Kedudukan usaha</strong><span><?= e(site_kantor()) ?></span></div></div>
    <?php else: ?>
      <div class="flb-item"><?= icon('file', 14) ?><div><strong>Bidang usaha</strong><span>Perdagangan barang &amp; penyelenggaraan undian berhadiah</span></div></div>
    <?php endif; ?>
  </div>

  <div class="wrap foot-bottom">
    <span>© <?= date('Y') ?> <?= e(SITE_NAME) ?> — hak milik <?= e(site_penyelenggara()) ?></span>
    <span class="foot-legal">Kupon hanya berlaku untuk putaran produk yang bersangkutan. Undian diselenggarakan oleh <?= e(site_penyelenggara()) ?>. <a href="tentang.php#penyelenggara">Penyelenggara &amp; perizinan</a></span>
    <a class="foot-admin" href="admin.php"><?= icon('lock', 12) ?> Panel pengelola</a>
  </div>
</footer>

<?php
$M_TAB = [
    ['k' => 'beranda',  'label' => 'Beranda',  'href' => 'index.php',    'icon' => 'home'],
    ['k' => 'katalog',  'label' => 'Katalog',  'href' => 'katalog.php',  'icon' => 'grid'],
    ['k' => 'pemenang', 'label' => 'Pemenang', 'href' => 'pemenang.php', 'icon' => 'trophy'],
    ['k' => 'pesanan',  'label' => 'Pesanan',  'href' => 'lacak.php',    'icon' => 'ticket'],
    ['k' => 'panel',    'label' => 'Panel',    'href' => 'admin.php',    'icon' => 'user'],
];
?>
<nav class="m-tabbar" aria-label="Menu bawah">
  <?php foreach ($M_TAB as $t): ?>
    <?php
    $aktifTab = ($page ?? '') === $t['k'] || ($t['k'] === 'katalog' && ($page ?? '') === 'promo');
    ?>
    <a class="m-tab<?= $aktifTab ? ' is-on' : '' ?>" href="<?= e($t['href']) ?>">
      <?= icon($t['icon'], 21) ?><span><?= e($t['label']) ?></span>
    </a>
  <?php endforeach; ?>
</nav>

<script src="assets/upload.js?v=<?= $up_v ?>" defer></script>
<script src="assets/app.js?v=<?= $js_v ?>" defer></script>
<script src="assets/tema.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/tema.js') ?>" defer></script>
</body>
</html>
