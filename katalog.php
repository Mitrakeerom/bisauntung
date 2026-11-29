<?php
/** BisaUntung.com — katalog produk & kupon. */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

$q      = trim((string) ($_GET['q'] ?? ''));
$kat    = trim((string) ($_GET['kategori'] ?? ''));
$sort   = (string) ($_GET['sort'] ?? 'baru');
$keadaan = (string) ($_GET['keadaan'] ?? '');
$pg     = max(1, (int) ($_GET['page'] ?? 1));
$per    = 12;

$rows   = produk_filter(['q' => $q, 'kategori' => $kat, 'sort' => $sort, 'keadaan' => $keadaan]);
$total  = count($rows);
$halaman = array_slice($rows, ($pg - 1) * $per, $per);

$page       = 'katalog';
$page_title = 'Produk & undian — ' . SITE_NAME;
$page_desc  = 'Daftar produk premium yang dijual dengan sistem kupon di BisaUntung.com. Satu kupon satu nomor undian, kupon habis langsung diundi.';

require __DIR__ . '/inc/header.php';
?>

<?php if ($halaman): ?>
<script type="application/ld+json">
<?= json_encode([
    '@context'        => 'https://schema.org',
    '@type'           => 'ItemList',
    'name'            => 'Produk kupon ' . SITE_NAME,
    'itemListElement' => array_map(static fn(array $p, int $i): array => [
        '@type'    => 'ListItem',
        'position' => $i + 1,
        'url'      => url_absolut('produk.php?p=' . rawurlencode((string) $p['slug'])),
        'name'     => (string) $p['nama'],
    ], $halaman, array_keys($halaman)),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>
</script>
<?php endif; ?>

<?= page_head('Katalog', 'Produk & kupon yang dibuka', 'Setiap produk dibagi menjadi beberapa kupon dengan harga tetap per kupon. Satu kupon memegang satu nomor undian; begitu kupon habis, produk ditutup dan diundi.') ?>

<section class="sec sec-tight" id="katalog">
  <div class="wrap">
    <form class="filter-bar" method="get" action="katalog.php" role="search">
      <div class="input-group">
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari produk atau hadiah…" aria-label="Cari produk">
        <button class="btn btn-gold btn-sm" type="submit"><?= icon('search', 15) ?> Cari</button>
      </div>
      <select class="select" name="sort" data-autosubmit aria-label="Urutkan">
        <option value="baru"<?= $sort === 'baru' ? ' selected' : '' ?>>Terbaru</option>
        <option value="hampir"<?= $sort === 'hampir' ? ' selected' : '' ?>>Hampir penuh</option>
        <option value="harga"<?= $sort === 'harga' ? ' selected' : '' ?>>Harga terendah</option>
        <option value="nama"<?= $sort === 'nama' ? ' selected' : '' ?>>Nama A–Z</option>
      </select>
      <?php if ($kat !== ''): ?><input type="hidden" name="kategori" value="<?= e($kat) ?>"><?php endif; ?>
      <?php if ($keadaan !== ''): ?><input type="hidden" name="keadaan" value="<?= e($keadaan) ?>"><?php endif; ?>
      <span class="filter-count"><?= num($total) ?> produk</span>
    </form>

    <?= chips_kategori($kat, 'katalog.php', ['q' => $q, 'sort' => $sort, 'keadaan' => $keadaan]) ?>

    <?php
    $pill = static function (string $kode, string $label) use ($q, $kat, $sort, $keadaan): string {
        $params = array_filter(['q' => $q, 'kategori' => $kat, 'sort' => $sort !== 'baru' ? $sort : '', 'keadaan' => $kode]);
        $on = $keadaan === $kode ? ' is-on' : '';
        return '<a class="chip' . $on . '" href="katalog.php' . ($params ? '?' . http_build_query($params) : '') . '">' . e($label) . '</a>';
    };
    ?>
    <div class="chips" style="margin-top:10px" role="navigation" aria-label="Keadaan kupon">
      <?= $pill('', 'Semua keadaan') ?>
      <?= $pill('buka', 'Kupon tersedia') ?>
      <?= $pill('siap', 'Kupon habis · siap diundi') ?>
    </div>

    <div class="mt-lg">
      <?php if ($halaman): ?>
        <div class="pgrid pgrid-4">
          <?php foreach ($halaman as $p): ?>
            <?= kartu_produk($p) ?>
          <?php endforeach; ?>
        </div>
        <?= paginasi($pg, $total, $per, ['q' => $q, 'kategori' => $kat, 'sort' => $sort, 'keadaan' => $keadaan]) ?>
      <?php elseif ($q !== '' || $kat !== ''): ?>
        <?= kosong('Tidak ada produk yang cocok', 'Coba kata kunci lain atau pilih kategori "Semua".', 'Lihat semua produk', 'katalog.php') ?>
      <?php else: ?>
        <?= kosong('Belum ada produk dibuka', 'Pengelola belum menambahkan produk. Silakan kembali beberapa saat lagi.', 'Ke beranda', 'index.php') ?>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require __DIR__ . '/inc/footer.php'; ?>
