<?php
/** Layout atas halaman publik. Set $page, $page_title, $page_desc, $noindex sebelum include. */

declare(strict_types=1);

require_once __DIR__ . '/boot.php';

$page       = $page ?? 'beranda';
$page_title = $page_title ?? SITE_NAME . ' — ' . SITE_SUB;
$page_desc  = $page_desc ?? SITE_DESC;
$css_v      = (int) @filemtime(__DIR__ . '/../assets/style.css');
$pub_v      = (int) @filemtime(__DIR__ . '/../assets/public.css');
$js_v       = (int) @filemtime(__DIR__ . '/../assets/app.js');
$up_v       = (int) @filemtime(__DIR__ . '/../assets/upload.js');

$NAV = [
    ['slug' => 'beranda',  'label' => 'Beranda',        'href' => 'index.php'],
    ['slug' => 'promo',    'label' => 'Promo',          'href' => 'promo.php'],
    ['slug' => 'katalog',  'label' => 'Produk',         'href' => 'katalog.php'],
    ['slug' => 'pemenang', 'label' => 'Pemenang',       'href' => 'pemenang.php'],
    ['slug' => 'cara',     'label' => 'Cara kerja',     'href' => 'tentang.php'],
    ['slug' => 'kontak',   'label' => 'Bantuan',        'href' => 'tentang.php#faq'],
];
$flash = flash_get();
$m_pesanan = count((array) ($_SESSION['pesanan'] ?? []));
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($page_title) ?></title>
<meta name="description" content="<?= e($page_desc) ?>">
<meta name="theme-color" content="#EE4D2D">
<script>
/* Tema terang/gelap: dipasang sebelum halaman tergambar agar tidak berkedip.
   Bawaan: HP putih–oranye (terang), desktop navy–emas (gelap). */
(function () {
  var t = null;
  try { t = localStorage.getItem('bu-tema'); } catch (e) {}
  if (t !== 'terang' && t !== 'gelap') {
    t = (window.matchMedia && window.matchMedia('(max-width: 820px)').matches) ? 'terang' : 'gelap';
  }
  document.documentElement.setAttribute('data-tema', t);
})();
</script>
<?php
/* ---------------- SEO: canonical, Open Graph, robots ---------------- */
// $canonical / $og_image boleh diisi halaman sebelum include ini.
$seo_script = basename(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php')));
$seo_base   = rtrim(situs_url(), '/');
$seo_qs     = [];
switch ($seo_script) {
    case 'index.php':
        $seo_url = $seo_base . '/';
        break;
    case 'katalog.php':
        // Hasil pencarian tidak perlu masuk indeks; filter kategori/keadaan tetap.
        if (trim((string) ($_GET['q'] ?? '')) !== '') {
            $noindex = true;
        }
        if (!empty($_GET['kategori'])) {
            $seo_qs['kategori'] = (string) $_GET['kategori'];
        }
        if (!empty($_GET['keadaan'])) {
            $seo_qs['keadaan'] = (string) $_GET['keadaan'];
        }
        $seo_pg = (int) ($_GET['page'] ?? 1);
        if ($seo_pg > 1) {
            $seo_qs['page'] = $seo_pg;
        }
        $seo_url = $seo_base . '/katalog.php' . ($seo_qs ? '?' . http_build_query($seo_qs) : '');
        break;
    case 'produk.php':
        if (!empty($_GET['p'])) {
            $seo_qs['p'] = (string) $_GET['p'];
        }
        $seo_url = $seo_base . '/produk.php' . ($seo_qs ? '?' . http_build_query($seo_qs) : '');
        break;
    case 'sponsor.php':
        if (!empty($_GET['s'])) {
            $seo_qs['s'] = (string) $_GET['s'];
        }
        $seo_url = $seo_base . '/sponsor.php' . ($seo_qs ? '?' . http_build_query($seo_qs) : '');
        break;
    case 'pemenang.php':
        $seo_pg = (int) ($_GET['page'] ?? 1);
        if ($seo_pg > 1) {
            $seo_qs['page'] = $seo_pg;
        }
        $seo_url = $seo_base . '/pemenang.php' . ($seo_qs ? '?' . http_build_query($seo_qs) : '');
        break;
    default:
        $seo_url = $seo_base . '/' . $seo_script;
}
$canonical = trim((string) ($canonical ?? '')) !== '' ? trim((string) $canonical) : $seo_url;
$og_image  = trim((string) ($og_image ?? '')) !== ''
    ? url_absolut((string) $og_image)
    : url_absolut('assets/img/og-cover.png');
?>
<title><?= e($page_title) ?></title>
<meta name="description" content="<?= e($page_desc) ?>">
<meta name="robots" content="<?= !empty($noindex) ? 'noindex, nofollow' : 'index, follow, max-image-preview:large' ?>">
<link rel="canonical" href="<?= e($canonical) ?>">
<meta property="og:type" content="website">
<meta property="og:locale" content="id_ID">
<meta property="og:site_name" content="<?= e(SITE_NAME) ?>">
<meta property="og:title" content="<?= e($page_title) ?>">
<meta property="og:description" content="<?= e($page_desc) ?>">
<meta property="og:url" content="<?= e($canonical) ?>">
<meta property="og:image" content="<?= e($og_image) ?>">
<meta property="og:image:alt" content="<?= e($page_title) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($page_title) ?>">
<meta name="twitter:description" content="<?= e($page_desc) ?>">
<meta name="twitter:image" content="<?= e($og_image) ?>">
<link rel="icon" href="assets/img/logo.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="assets/img/logo.svg">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=<?= $css_v ?>">
<link rel="stylesheet" href="assets/public.css?v=<?= $pub_v ?>">
<link rel="stylesheet" href="assets/mobile.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/mobile.css') ?>">
<?php $promo_v = (int) @filemtime(__DIR__ . '/../assets/promo.css'); ?>
<link rel="stylesheet" href="assets/promo.css?v=<?= $promo_v ?>">
<?php $hm_v = (int) @filemtime(__DIR__ . '/../assets/home-shopee.css'); ?>
<link rel="stylesheet" href="assets/home-shopee.css?v=<?= $hm_v ?>">
<?php $spon_v = (int) @filemtime(__DIR__ . '/../assets/sponsor.css'); ?>
<link rel="stylesheet" href="assets/sponsor.css?v=<?= $spon_v ?>">
<?php $tema_v = (int) @filemtime(__DIR__ . '/../assets/tema.css'); ?>
<link rel="stylesheet" href="assets/tema.css?v=<?= $tema_v ?>">
<?php if (!empty($turnstile_perlu)): ?><?= turnstile_skrip() ?><?php endif; ?>
</head>
<body class="p-<?= e($page) ?>">

<a class="skip" href="#konten">Lewati ke konten</a>

<?php if (produk_demo_count() > 0): ?>
  <div class="devbar">
    <div class="wrap devbar-in"><?= icon('info', 14) ?><span>Tahap pengembangan — produk, harga, dan rekening di situs ini masih <strong>data contoh</strong>, belum untuk transaksi nyata.</span></div>
  </div>
<?php endif; ?>

<!-- Header khusus HP (gaya toko online) -->
<div class="m-head">
  <div class="m-head-row">
    <a class="m-brand" href="index.php" aria-label="<?= e(SITE_NAME) ?> — beranda">
      <img class="m-logo" src="<?= e(img_src('assets/img/logo.svg')) ?>" alt="" width="30" height="30">
      <span><strong>BisaUntung<span class="dotcom">.com</span></strong><small>Kupon berhadiah</small></span>
    </a>
    <button class="m-ic tema-btn" type="button" data-tema-toggle aria-pressed="false" aria-label="Ganti tema" title="Ganti tema">
      <span class="i-sun"><?= icon('sun', 18) ?></span><span class="i-moon"><?= icon('moon', 17) ?></span>
    </button>
    <a class="m-ic" href="pemenang.php" aria-label="Pemenang undian"><?= icon('trophy', 19) ?></a>
    <a class="m-ic" href="katalog.php" aria-label="Katalog kupon"><?= icon('cart', 20) ?></a>
    <a class="m-ic" href="lacak.php" aria-label="Pesanan saya">
      <?= icon('ticket', 20) ?>
      <?php if ($m_pesanan > 0): ?><span class="m-badge"><?= (int) min(99, $m_pesanan) ?></span><?php endif; ?>
    </a>
    <a class="m-ic" href="<?= e(site_wa_link()) ?>" target="_blank" rel="noopener" aria-label="Chat WhatsApp"><?= wa_icon(19) ?></a>
  </div>
  <form class="m-search" action="katalog.php" method="get" role="search">
    <?= icon('search', 16) ?>
    <input type="search" name="q" placeholder="Cari jam, tas, kopi…" aria-label="Cari produk kupon" enterkeyhint="search">
    <a class="m-cam" href="promo.php" aria-label="Lihat promo"><?= icon('camera', 18) ?></a>
    <button type="submit" aria-label="Cari">Cari</button>
  </form>
  <div class="m-quick">
    <a href="promo.php">Promo kupon</a>
    <a href="katalog.php?keadaan=buka">Kupon tersedia</a>
    <a href="katalog.php?keadaan=siap">Siap diundi</a>
    <a href="katalog.php?sort=hampir">Hampir habis</a>
    <a href="tentang.php">Cara kerja</a>
  </div>
</div>

<div class="topbar">
  <div class="wrap topbar-in">
    <p class="topbar-note"><?= icon('shield', 13) ?> Undian diundi terbuka &amp; pemenang dipublikasikan · pengiriman seluruh Indonesia</p>
    <a class="topbar-wa" href="<?= e(site_wa_link()) ?>" target="_blank" rel="noopener"><?= wa_icon(13) ?> <?= e(site_wa_display()) ?></a>
  </div>
</div>

<header class="site-head" id="siteHead">
  <div class="wrap head-in">
    <a class="brand" href="index.php" aria-label="<?= e(SITE_NAME) ?> — beranda">
      <img class="brand-logo" src="<?= e(img_src('assets/img/logo.svg')) ?>" alt="" width="40" height="40">
      <span class="brand-text">
        <strong>BisaUntung<span class="dotcom">.com</span></strong>
        <small>Kupon berhadiah</small>
      </span>
    </a>

    <nav class="nav" id="nav" aria-label="Menu utama">
      <?php foreach ($NAV as $item): ?>
        <a class="nav-link<?= $page === $item['slug'] ? ' is-on' : '' ?>" href="<?= e($item['href']) ?>"><?= e($item['label']) ?></a>
      <?php endforeach; ?>
    </nav>

    <div class="head-actions">
      <a class="btn btn-line btn-sm head-track" href="lacak.php"><?= icon('search', 14) ?> Lacak pesanan</a>
      <a class="btn btn-gold btn-sm head-buy" href="katalog.php"><?= icon('cart', 15) ?> Beli &amp; ikut undian</a>
      <button class="tema-btn" type="button" data-tema-toggle aria-pressed="false" aria-label="Ganti tema" title="Ganti tema">
        <span class="i-sun"><?= icon('sun', 17) ?></span><span class="i-moon"><?= icon('moon', 16) ?></span>
      </button>
      <button class="burger" id="burger" type="button" aria-expanded="false" aria-controls="nav" aria-label="Buka menu">
        <?= icon('menu', 22) ?>
      </button>
    </div>
  </div>
</header>

<?php if ($flash): ?>
  <div class="wrap flash-wrap">
    <div class="flash is-<?= e((string) $flash['type']) ?>" role="status">
      <?= icon($flash['type'] === 'ok' ? 'check-circle' : 'info', 17) ?>
      <span><?= e((string) $flash['msg']) ?></span>
    </div>
  </div>
<?php endif; ?>

<main id="konten">
