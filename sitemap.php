<?php
/**
 * BisaUntung.com — sitemap XML dinamis untuk mesin pencari.
 * Berisi halaman statis, produk yang tampil publik, dan sponsor aktif.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

header('Content-Type: application/xml; charset=utf-8');

$base = rtrim(situs_url(), '/');
$urls = [];
$add  = static function (string $path, string $lastmod = '', string $freq = 'weekly', string $prio = '0.6') use (&$urls, $base): void {
    $urls[] = ['loc' => $base . $path, 'lastmod' => $lastmod, 'freq' => $freq, 'prio' => $prio];
};

$hari = date('Y-m-d');
$add('/', $hari, 'daily', '1.0');
$add('/katalog.php', $hari, 'daily', '0.9');
$add('/promo.php', $hari, 'daily', '0.8');
$add('/pemenang.php', $hari, 'weekly', '0.7');
$add('/sponsor.php', $hari, 'weekly', '0.6');
$add('/tentang.php', '', 'monthly', '0.6');

foreach (produk_publik() as $p) {
    $add(
        '/produk.php?p=' . rawurlencode((string) $p['slug']),
        substr((string) $p['updated_at'], 0, 10),
        'weekly',
        '0.8'
    );
}

foreach (sponsor_aktif() as $s) {
    $add(
        '/sponsor.php?s=' . rawurlencode((string) $s['slug']),
        substr((string) $s['updated_at'], 0, 10),
        'monthly',
        '0.5'
    );
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo '  <url>' . "\n";
    echo '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>' . "\n";
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $u['lastmod'])) {
        echo '    <lastmod>' . $u['lastmod'] . '</lastmod>' . "\n";
    }
    echo '    <changefreq>' . $u['freq'] . '</changefreq>' . "\n";
    echo '    <priority>' . $u['prio'] . '</priority>' . "\n";
    echo '  </url>' . "\n";
}
echo '</urlset>' . "\n";