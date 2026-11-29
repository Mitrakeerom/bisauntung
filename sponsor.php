<?php
/** BisaUntung.com — sponsor: daftar mitra & halaman profil sponsor. */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

$slug = trim((string) ($_GET['s'] ?? ''));
$satu = $slug !== '' ? sponsor_get($slug) : null;

// Sponsor nonaktif / tidak ada → 404 yang ramah.
if ($slug !== '' && (!$satu || empty($satu['aktif']))) {
    http_response_code(404);
    $page       = 'sponsor';
    $noindex    = true;
    $page_title = 'Sponsor tidak ditemukan — ' . SITE_NAME;
    $page_desc  = 'Halaman sponsor yang diminta tidak tersedia.';
    require __DIR__ . '/inc/header.php';
    echo '<section class="sec"><div class="wrap">'
        . kosong('Sponsor tidak ditemukan', 'Halaman sponsor ini mungkin sudah tidak aktif. Lihat daftar mitra yang mendukung kami.', 'Daftar sponsor', 'sponsor.php')
        . '</div></section>';
    require __DIR__ . '/inc/footer.php';
    exit;
}

$daftar = sponsor_aktif();

if ($satu) {
    $page       = 'sponsor';
    $page_title = $satu['nama'] . ' — Sponsor ' . SITE_NAME;
    $page_desc  = cut((string) ($satu['teks'] !== '' ? $satu['teks'] : $satu['deskripsi']), 160);
    if (img_valid((string) $satu['gambar'])) {
        $og_image = img_src((string) $satu['gambar']);
    }
} else {
    $page       = 'sponsor';
    $page_title = 'Sponsor & mitra — ' . SITE_NAME;
    $page_desc  = 'Para sponsor yang mendukung program kupon berhadiah ' . SITE_NAME . '.';
}

require __DIR__ . '/inc/header.php';
?>

<?php if ($satu): ?>
<script type="application/ld+json">
<?php
$sponLd = array_filter([
    '@context'    => 'https://schema.org',
    '@type'       => 'Organization',
    'name'        => (string) $satu['nama'],
    'url'         => $canonical,
    'description' => cut(trim((string) ($satu['deskripsi'] !== '' ? $satu['deskripsi'] : $satu['teks'])), 300),
    'logo'        => img_valid((string) $satu['gambar'])
        ? ['@type' => 'ImageObject', 'url' => url_absolut(img_src((string) $satu['gambar']))]
        : null,
    'sameAs'      => sponsor_tautan_valid((string) $satu['tautan']) && preg_match('#^https?://#i', (string) $satu['tautan'])
        ? (string) $satu['tautan']
        : null,
], static fn($v): bool => $v !== null && $v !== '');
?>
<?= json_encode($sponLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>
</script>
<script type="application/ld+json">
<?= json_encode([
    '@context'        => 'https://schema.org',
    '@type'           => 'BreadcrumbList',
    'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => url_absolut('index.php')],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Sponsor & mitra', 'item' => url_absolut('sponsor.php')],
        ['@type' => 'ListItem', 'position' => 3, 'name' => (string) $satu['nama']],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>
</script>
<?php elseif ($daftar): ?>
<script type="application/ld+json">
<?= json_encode([
    '@context'        => 'https://schema.org',
    '@type'           => 'ItemList',
    'itemListElement' => array_map(static fn(array $s, int $i): array => [
        '@type'    => 'ListItem',
        'position' => $i + 1,
        'url'      => url_absolut(sponsor_url($s)),
        'name'     => (string) $s['nama'],
    ], $daftar, array_keys($daftar)),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>
</script>
<?php endif; ?>

<?php if (!$satu): ?>
  <?= page_head('Sponsor & mitra', 'Didukung oleh sponsor kami', 'Terima kasih kepada para mitra yang ikut mendukung program kupon berhadiah ' . SITE_NAME . '.') ?>
  <section class="sec sec-tight">
    <div class="wrap">
      <?php if ($daftar): ?>
        <div class="spon-grid">
          <?php foreach ($daftar as $s): ?>
            <a class="spon-tile" href="<?= e(sponsor_url($s)) ?>">
              <span class="spon-media">
                <?php if (img_valid((string) $s['gambar'])): ?>
                  <img src="<?= e(img_src((string) $s['gambar'])) ?>" alt="<?= e((string) $s['nama']) ?>" loading="lazy" decoding="async">
                <?php else: ?>
                  <span class="spon-mono" aria-hidden="true"><?= e(sponsor_inisial((string) $s['nama'])) ?></span>
                <?php endif; ?>
              </span>
              <span class="spon-tile-txt">
                <strong><?= e((string) $s['nama']) ?></strong>
                <?php if ((string) $s['teks'] !== ''): ?><small><?= e(cut((string) $s['teks'], 70)) ?></small><?php endif; ?>
              </span>
              <?= icon('arrow', 15) ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <?= kosong('Belum ada sponsor', 'Daftar sponsor belum tersedia. Silakan kembali beberapa saat lagi.', 'Ke beranda', 'index.php') ?>
      <?php endif; ?>
    </div>
  </section>
<?php else: ?>
  <?php
  $teksParagraf = lines_raw((string) $satu['deskripsi']);
  if (!$teksParagraf) {
      $teksParagraf = [(string) ($satu['teks'] !== '' ? $satu['teks'] : 'Sponsor ini mendukung program kupon berhadiah ' . SITE_NAME . '.')];
  }
  $lain = array_values(array_filter($daftar, static fn(array $s): bool => $s['id'] !== $satu['id']));
  ?>
  <?= page_head('Sponsor', (string) $satu['nama'], (string) $satu['teks']) ?>
  <section class="sec sec-tight">
    <div class="wrap">
      <div class="spon-profile">
        <div class="spon-profile-cover">
          <?php if (img_valid((string) $satu['gambar'])): ?>
            <img src="<?= e(img_src((string) $satu['gambar'])) ?>" alt="<?= e((string) $satu['nama']) ?>" decoding="async">
          <?php else: ?>
            <span class="spon-mono" aria-hidden="true"><?= e(sponsor_inisial((string) $satu['nama'])) ?></span>
          <?php endif; ?>
        </div>

        <div class="spon-profile-body">
          <p class="eyebrow">Profil sponsor</p>
          <div class="spon-profile-text">
            <?php foreach ($teksParagraf as $par): ?>
              <p><?= e($par) ?></p>
            <?php endforeach; ?>
          </div>
          <div class="spon-profile-actions">
            <?php if ((string) $satu['tautan'] !== ''): ?>
              <a class="btn btn-gold" href="<?= e((string) $satu['tautan']) ?>" target="_blank" rel="noopener nofollow sponsored">Kunjungi sponsor <?= icon('arrow', 15) ?></a>
            <?php endif; ?>
            <a class="btn btn-line" href="sponsor.php"><?= icon('back', 15) ?> Semua sponsor</a>
          </div>
        </div>
      </div>

      <?php if ($lain): ?>
        <div class="sec-head" style="margin-top:56px">
          <div>
            <p class="eyebrow">Mitra lainnya</p>
            <h2>Sponsor lain</h2>
          </div>
        </div>
        <div class="spon-grid">
          <?php foreach ($lain as $s): ?>
            <a class="spon-tile" href="<?= e(sponsor_url($s)) ?>">
              <span class="spon-media">
                <?php if (img_valid((string) $s['gambar'])): ?>
                  <img src="<?= e(img_src((string) $s['gambar'])) ?>" alt="<?= e((string) $s['nama']) ?>" loading="lazy" decoding="async">
                <?php else: ?>
                  <span class="spon-mono" aria-hidden="true"><?= e(sponsor_inisial((string) $s['nama'])) ?></span>
                <?php endif; ?>
              </span>
              <span class="spon-tile-txt">
                <strong><?= e((string) $s['nama']) ?></strong>
                <?php if ((string) $s['teks'] !== ''): ?><small><?= e(cut((string) $s['teks'], 70)) ?></small><?php endif; ?>
              </span>
              <?= icon('arrow', 15) ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>
<?php endif; ?>

<?php require __DIR__ . '/inc/footer.php'; ?>