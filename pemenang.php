<?php
/** BisaUntung.com — daftar pemenang & putaran berjalan. */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

$semua = undian_all();
$total = count($semua);
$pg    = max(1, (int) ($_GET['page'] ?? 1));
$per   = 9;
$rows  = array_slice($semua, ($pg - 1) * $per, $per);
$jalan = produk_publik();

$page       = 'pemenang';
$page_title = 'Daftar pemenang undian — ' . SITE_NAME;
$page_desc  = 'Pemenang undian BisaUntung.com per putaran, dipublikasikan terbuka.';

require __DIR__ . '/inc/header.php';
?>

<?= page_head('Pemenang', 'Pemenang undian yang sudah diundi', 'Setiap putaran menghasilkan satu pemenang kupon dari seluruh kupon yang pembayarannya sah. Identitas ditampilkan sebagian untuk menjaga privasi pemenang.') ?>

<section class="sec sec-tight">
  <div class="wrap">
    <?php if ($jalan): ?>
      <div class="sec-head">
        <div>
          <p class="eyebrow">Sedang berjalan</p>
          <h2>Putaran yang belum diundi</h2>
          <p>Putaran ditutup otomatis ketika seluruh kupon habis, lalu pengelola mengundi satu nomor kupon pemenang.</p>
        </div>
      </div>
      <div class="pgrid">
        <?php foreach ($jalan as $p): ?>
          <?php $tersedia = produk_tersedia($p); ?>
          <article class="panel panel-tight">
            <p class="eyebrow" style="margin-bottom:8px">Putaran <?= (int) $p['putaran'] ?> · <?= e(kategori_nama((string) $p['kategori'])) ?></p>
            <h3 style="font-size:19px;margin-bottom:8px"><?= e((string) $p['nama']) ?></h3>
            <p class="small muted" style="margin-bottom:4px"><?= icon('trophy', 14) ?> <?= e((string) ($p['hadiah'] !== '' ? $p['hadiah'] : $p['nama'])) ?></p>
            <?= progress_kupon($p) ?>
            <div style="margin-top:14px"><?= badge_keadaan($p) ?></div>
            <a class="btn btn-line btn-sm btn-block" style="margin-top:14px" href="produk.php?p=<?= e(rawurlencode((string) $p['slug'])) ?>"><?= $tersedia ? 'Beli kupon' : 'Lihat produk' ?></a>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <?= kosong('Belum ada putaran berjalan', 'Semua produk sedang tidak dibuka. Silakan periksa kembali nanti.', 'Ke katalog', 'katalog.php') ?>
    <?php endif; ?>

    <div class="mt-lg">
      <div class="sec-head">
        <div>
          <p class="eyebrow">Arsip</p>
          <h2>Pemenang terdahulu</h2>
          <p><?= num($total) ?> putaran sudah diundi.</p>
        </div>
        <a class="sec-link" href="katalog.php">Ikut putaran baru <?= icon('arrow', 15) ?></a>
      </div>

      <?php if ($rows): ?>
        <div class="wgrid">
          <?php foreach ($rows as $u): ?>
            <?= kartu_pemenang($u) ?>
          <?php endforeach; ?>
        </div>
        <?= paginasi($pg, $total, $per, [], 'pemenang.php') ?>
      <?php else: ?>
        <?= kosong('Belum ada pemenang', 'Pemenang akan tampil di sini setelah putaran pertama diundi.', 'Lihat produk', 'katalog.php') ?>
      <?php endif; ?>
    </div>

    <div class="panel mt-lg">
      <div class="panel-head"><h2>Bagaimana pemenang dipilih?</h2></div>
      <div class="steps" style="gap:16px">
        <div>
          <h3 style="font-family:var(--font-body);font-size:15px;color:var(--gold-l)">1. Peserta dikumpulkan</h3>
          <p class="small muted" style="margin:0">Hanya pesanan dengan pembayaran yang sudah diverifikasi pengelola yang masuk daftar peserta.</p>
        </div>
        <div>
          <h3 style="font-family:var(--font-body);font-size:15px;color:var(--gold-l)">2. Satu nomor dipilih</h3>
          <p class="small muted" style="margin:0">Sebelum undian, kode komitmen (SHA-256 dari seed rahasia) tampil di halaman produk. Setelah undian, seed dibuka di sini sehingga siapa pun bisa menghitung ulang nomor pemenang dari daftar kupon sah. Jika penyelenggara memakai beacon acak publik, nilai beacon yang dipakai juga dicantumkan pada tiap hasil dan bisa diperiksa di layanan drand.</p>
        </div>
        <div>
          <h3 style="font-family:var(--font-body);font-size:15px;color:var(--gold-l)">3. Hasil dipublikasikan</h3>
          <p class="small muted" style="margin:0">Nomor kupon pemenang, tanggal, dan produk diumumkan di halaman ini. Pengelola menghubungi pemenang lewat WhatsApp.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/inc/footer.php'; ?>
