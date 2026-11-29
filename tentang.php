<?php
/** BisaUntung.com — tentang, cara kerja, pembayaran, syarat undian, FAQ. */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

$st       = statistik();
$bankList = rekening_all();

$page       = 'tentang';
$page_title = 'Cara kerja sistem kupon — ' . SITE_NAME;
$page_desc  = 'Penjelasan lengkap sistem kupon BisaUntung.com: nilai produk dibagi menjadi kupon, satu kupon satu nomor undian, kupon habis otomatis ditutup, lalu diundi.';

$FAQ = [
    ['Apa maksud sistem kupon?', 'Nilai sebuah produk dibagi menjadi beberapa kupon dengan harga sama. Contoh: jam seharga Rp 1.400.000 dijual menjadi 10 kupon, sehingga satu kupon Rp 140.000. Satu kupon memegang satu nomor undian.'],
    ['Berapa kupon yang boleh saya ambil?', 'Bisa 1 kupon atau beberapa sekaligus, maksimal ' . BELI_KUPON_MAKS . ' kupon per pesanan dan tidak melebihi sisa kupon putaran itu. Semakin banyak kupon, semakin besar peluang menang.'],
    ['Kapan nomor kupon saya keluar?', 'Begitu pesanan dibuat. Nomor tampil di halaman pembayaran dan halaman lacak. Kupon menjadi sah setelah pembayaran diverifikasi pengelola.'],
    ['Apa yang terjadi saat kupon habis?', 'Produk otomatis ditutup: tidak bisa dipesan lagi dan masuk daftar "siap diundi". Pengelola menjalankan undian, satu nomor kupon dipilih acak, lalu putaran baru dibuka dengan kupon nomor 001 kembali.'],
    ['Bagaimana kalau saya tidak mengunggah bukti transfer?', 'Pesanan tanpa bukti transfer dibatalkan otomatis setelah ' . BATAS_BAYAR_JAM . ' jam; kuponnya dilepas, bisa diambil pembeli lain, dan tidak masuk pengundian. Bila sudah mentransfer tetapi terlambat, segera hubungi pengelola.'],
    ['Apakah kupon saya berlaku untuk produk lain?', 'Tidak. Kupon hanya berlaku untuk putaran produk yang Anda beli. Kupon dari produk lain tidak digabung.'],
    ['Kalau saya menang, apakah tetap dapat barangnya?', 'Ya. Pemenang menerima produk yang kuponnya diundi, dikirim ke alamat pada pesanan. Biaya kirim hadiah ditanggung pengelola kecuali diumumkan lain.'],
    ['Apakah data pemenang ditampilkan lengkap?', 'Tidak. Halaman publik hanya menampilkan nama yang disingkat dan nomor WhatsApp yang disamarkan. Pengelola menghubungi pemenang secara langsung.'],
    ['Siapa penyelenggara undian ini?', 'Situs beserta seluruh undiannya dikelola dan dimiliki oleh ' . site_penyelenggara() . '. Seluruh perizinan usaha dan penyelenggaraan undian berhadiah telah dipenuhi; rinciannya ada pada bagian Penyelenggara di halaman ini.'],
    ['Bagaimana cara menghubungi pengelola?', 'Lewat WhatsApp ' . site_wa_display() . ' atau email ' . site_email() . ', ' . site_jam() . '. Sertakan kode pesanan bila menanyakan pesanan.'],
];

require __DIR__ . '/inc/header.php';
?>
<script type="application/ld+json">
<?php
$orgLd = array_filter([
    '@context'   => 'https://schema.org',
    '@type'      => 'Organization',
    'name'       => site_penyelenggara(),
    'description'=> site_izin_note(),
    'email'      => site_email(),
    'telephone'  => site_wa_display(),
    'address'    => site_kantor() !== '' ? ['@type' => 'PostalAddress', 'streetAddress' => site_kantor()] : null,
    'identifier' => site_nib() !== '' ? ['@type' => 'PropertyValue', 'propertyID' => 'NIB', 'value' => site_nib()] : null,
], static fn($v): bool => $v !== null && $v !== '');
?>
<?= json_encode($orgLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>
</script>
<script type="application/ld+json">
<?= json_encode([
    '@context'   => 'https://schema.org',
    '@type'      => 'FAQPage',
    'mainEntity' => array_map(static fn(array $f): array => [
        '@type'          => 'Question',
        'name'           => $f[0],
        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
    ], $FAQ),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>
</script>

<?= page_head('Tentang', 'Produk dijual dengan sistem kupon', 'Nilai produk dipecah menjadi beberapa kupon berharga tetap. Saat seluruh kupon habis, produk otomatis ditutup dan satu nomor kupon diundi sebagai pemenang. Semua aturannya ditulis terbuka di halaman ini.') ?>

<section class="sec sec-tight">
  <div class="wrap">
    <div class="steps">
      <article class="step">
        <span class="step-num">01</span>
        <h3>Kupon berharga tetap</h3>
        <p>Nilai produk dibagi rata menjadi kupon. Jam Rp 1.400.000 → 10 kupon × Rp 140.000. Tiap kupon satu nomor undian.</p>
      </article>
      <article class="step">
        <span class="step-num">02</span>
        <h3>Pembayaran manual</h3>
        <p>Transfer ke rekening resmi, unggah bukti. Pengelola memverifikasi maksimal 1×24 jam kerja.</p>
      </article>
      <article class="step">
        <span class="step-num">03</span>
        <h3>Habis → ditutup &amp; diundi</h3>
        <p>Kupon habis, produk otomatis berhenti dijual dan masuk daftar siap diundi. Satu nomor kupon menang.</p>
      </article>
    </div>
  </div>
</section>

<section class="sec sec-tight" id="penyelenggara">
  <div class="wrap">
    <div class="sec-head">
      <div>
        <p class="eyebrow">Penyelenggara</p>
        <h2>Siapa yang mengelola dan memiliki undian ini</h2>
        <p>Situs dan seluruh undian di dalamnya diselenggarakan serta dimiliki oleh badan usaha berikut.</p>
      </div>
    </div>

    <div class="panel">
      <div class="legal-badge"><?= icon('check-circle', 15) ?> Perizinan telah dipenuhi seluruhnya</div>
      <div class="legal-grid">
        <div class="legal-item is-wide">
          <span>Penyelenggara &amp; pemilik</span>
          <strong><?= e(site_penyelenggara()) ?></strong>
        </div>
        <?php if (site_nib() !== ''): ?>
          <div class="legal-item"><span>NIB / Nomor Induk Berusaha</span><strong><?= e(site_nib()) ?></strong></div>
        <?php endif; ?>
        <?php if (site_akta() !== ''): ?>
          <div class="legal-item"><span>Akta pendirian / SK</span><strong><?= e(site_akta()) ?></strong></div>
        <?php endif; ?>
        <?php if (site_kantor() !== ''): ?>
          <div class="legal-item is-wide"><span>Alamat kedudukan usaha</span><strong><?= e(site_kantor()) ?></strong></div>
        <?php endif; ?>
        <div class="legal-item is-wide">
          <span>Bidang usaha</span>
          <strong style="font-family:var(--font-body);font-weight:500;font-size:14px;line-height:1.6">Perdagangan barang dan penyelenggaraan undian berhadiah</strong>
        </div>
        <div class="legal-item is-wide">
          <span>Status perizinan</span>
          <strong style="font-family:var(--font-body);font-weight:500;font-size:14px;line-height:1.6"><?= e(site_izin_note()) ?></strong>
        </div>
      </div>

      <ul class="spec-list" style="margin-top:20px">
        <li><?= icon('check', 15) ?><span>Undian dijalankan atas nama <strong class="strong"><?= e(site_penyelenggara()) ?></strong>, bukan perorangan.</span></li>
        <li><?= icon('check', 15) ?><span>Seluruh kewajiban perizinan usaha dan penyelenggaraan undian berhadiah telah dipenuhi penyelenggara.</span></li>
        <li><?= icon('check', 15) ?><span>Dokumen perizinan dapat ditunjukkan kepada pembeli atau pihak berwenang yang memerlukan.</span></li>
        <li><?= icon('check', 15) ?><span>Pertanyaan seputar legalitas dan perizinan: <a href="mailto:<?= e(site_email()) ?>"><?= e(site_email()) ?></a> atau WhatsApp <?= e(site_wa_display()) ?>.</span></li>
      </ul>
    </div>
  </div>
</section>

<section class="sec sec-tight" id="pembayaran">
  <div class="wrap">
    <div class="co-grid">
      <div class="panel">
        <div class="panel-head"><h2>Cara pembayaran</h2></div>
        <div class="prose">
          <p>Setelah menekan <strong>Pesan kupon</strong>, Anda menerima kode pesanan dan nomor kupon. Pada halaman pembayaran, transfer dengan nominal tepat ke salah satu rekening berikut:</p>
          <ul class="spec-list" style="margin-bottom:18px">
            <?php foreach ($bankList as $b): ?>
              <li><?= icon('pin', 15) ?><span><strong class="strong"><?= e($b['bank']) ?></strong> · <?= e($b['nomor']) ?> · a.n. <?= e($b['nama']) ?></span></li>
            <?php endforeach; ?>
          </ul>
          <p>Lalu unggah bukti transfer melalui halaman pembayaran pesanan Anda. Bukti bisa berupa foto, tangkapan layar, atau PDF. Cantumkan kode pesanan pada berita transfer agar pemeriksaan lebih cepat.</p>
          <p><?= e(pembayaran_catatan()) ?></p>
          <div class="note is-warn"><?= icon('info', 16) ?><div>Pengelola tidak pernah meminta transfer ke rekening selain yang tampil di halaman pembayaran pesanan Anda.</div></div>
        </div>
      </div>
      <aside>
        <div class="side-card">
          <h3>Ringkasan toko</h3>
          <ul class="side-list">
            <li><?= icon('box', 15) ?><span><?= num($st['aktif']) ?> produk dibuka</span></li>
            <li><?= icon('ticket', 15) ?><span><?= num($st['kupon']) ?> kupon terjual di putaran berjalan</span></li>
            <li><?= icon('sparkle', 15) ?><span><?= num($st['siap']) ?> produk siap diundi (kupon habis)</span></li>
            <li><?= icon('trophy', 15) ?><span><?= num($st['pemenang']) ?> putaran sudah diundi</span></li>
            <li><?= icon('clock', 15) ?><span><?= e(site_jam()) ?></span></li>
          </ul>
        </div>
        <div class="side-card">
          <h3>Penyelenggara</h3>
          <ul class="side-list">
            <li><?= icon('shield', 15) ?><span><strong class="strong"><?= e(site_penyelenggara()) ?></strong><br>Perizinan lengkap</span></li>
            <?php if (site_nib() !== ''): ?><li><?= icon('file', 15) ?><span>NIB <?= e(site_nib()) ?></span></li><?php endif; ?>
          </ul>
          <a class="btn btn-line btn-block btn-sm" style="margin-top:12px" href="#penyelenggara">Lihat detail penyelenggara</a>
        </div>

        <div class="side-card">
          <h3>Kontak</h3>
          <ul class="side-list">
            <li><?= icon('mail', 15) ?><span><a href="mailto:<?= e(site_email()) ?>"><?= e(site_email()) ?></a></span></li>
            <li><?= icon('phone', 15) ?><span><a href="<?= e(site_wa_link()) ?>" target="_blank" rel="noopener"><?= e(site_wa_display()) ?></a></span></li>
          </ul>
        </div>
      </aside>
    </div>
  </div>
</section>

<section class="sec sec-tight" id="syarat">
  <div class="wrap">
    <div class="sec-head">
      <div>
        <p class="eyebrow">Syarat &amp; ketentuan</p>
        <h2>Aturan undian</h2>
        <p>Dengan memesan, pembeli dianggap menyetujui ketentuan berikut.</p>
      </div>
    </div>
    <div class="panel">
      <ul class="spec-list">
        <li><?= icon('check', 15) ?><span>Satu kupon = satu nomor undian. Harga per kupon tercantum pada tiap produk.</span></li>
        <li><?= icon('check', 15) ?><span>Kupon dikunci saat pesanan dibuat. Kupon hanya sah bila pembayaran sudah diverifikasi pengelola.</span></li>
        <li><?= icon('check', 15) ?><span>Kupon berlaku hanya untuk putaran produk yang bersangkutan dan tidak dapat dipindahtangankan.</span></li>
        <li><?= icon('check', 15) ?><span>Pesanan yang belum mengunggah bukti pembayaran dalam <?= (int) BATAS_BAYAR_JAM ?> jam dibatalkan otomatis; kuponnya dilepas untuk pembeli lain dan tidak diikutkan dalam pengundian.</span></li>
        <li><?= icon('check', 15) ?><span>Satu putaran menghasilkan satu pemenang. Pemenang dihubungi lewat nomor WhatsApp yang tercatat pada pesanan.</span></li>
        <li><?= icon('check', 15) ?><span>Hadiah dikirim ke alamat penerima pada pesanan; biaya kirim hadiah ditanggung pengelola, kecuali diumumkan lain.</span></li>
        <li><?= icon('check', 15) ?><span>Produk otomatis ditutup saat seluruh kuponnya terjual. Pengelola berhak menutup putaran lebih awal bila diperlukan, dengan tetap mengundi dari kupon yang sudah sah.</span></li>
        <li><?= icon('check', 15) ?><span>Undian diselenggarakan oleh <strong class="strong"><?= e(site_penyelenggara()) ?></strong> yang telah memenuhi seluruh perizinan yang dipersyaratkan.</span></li>
        <li><?= icon('check', 15) ?><span>Keputusan hasil undian bersifat final; hasil selalu dipublikasikan di halaman Pemenang.</span></li>
      </ul>
    </div>
  </div>
</section>

<section class="sec sec-tight" id="foto">
  <div class="wrap">
    <div class="panel">
      <div class="panel-head"><h2>Tentang foto contoh</h2></div>
      <p class="small muted" style="margin:0 0 10px">
        Foto produk pada data contoh di situs ini memakai foto asli berlisensi bebas, hanya untuk
        memperlihatkan tampilan katalog. Foto barang yang benar-benar dijual nanti diunggah sendiri
        oleh pengelola lewat panel.
      </p>
      <ul class="side-list">
        <li><?= icon('check', 14) ?><span>Jam tangan, kamera, kopi — Wikimedia Commons (CC0 / domain publik)</span></li>
        <li><?= icon('check', 14) ?><span>Headphone — “Audio Technica ATH-M50 Headphones” oleh Fletcher6, Wikimedia Commons (CC BY 4.0)</span></li>
        <li><?= icon('check', 14) ?><span>Ponsel — “Smartphone Mobile” oleh Negative Space, StockSnap.io (CC0)</span></li>
        <li><?= icon('check', 14) ?><span>Tas kulit &amp; sepeda lipat — Public Domain Photos / pd.w.org (CC0)</span></li>
      </ul>
    </div>
  </div>
</section>

<section class="sec sec-tight" id="faq">
  <div class="wrap">
    <div class="sec-head">
      <div><p class="eyebrow">FAQ</p><h2>Pertanyaan yang sering diajukan</h2></div>
      <a class="sec-link" href="<?= e(site_wa_link()) ?>" target="_blank" rel="noopener"><?= wa_icon(14) ?> Tanya langsung</a>
    </div>
    <div class="grid-faq">
      <?php foreach ($FAQ as [$tanya, $jawab]): ?>
        <details class="faq">
          <summary><?= e($tanya) ?></summary>
          <p><?= e($jawab) ?></p>
        </details>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="sec">
  <div class="wrap">
    <div class="cta-box">
      <div>
        <p class="eyebrow">Siap mencoba</p>
        <h2>Ambil kupon, tunggu kupon habis, diundi.</h2>
        <p>Semua produk menampilkan nilai produk, jumlah kupon, harga per kupon, dan sisa kupon secara terbuka.</p>
      </div>
      <a class="btn btn-gold btn-lg" href="katalog.php"><?= icon('cart', 17) ?> Lihat katalog</a>
    </div>
  </div>
</section>

<?php require __DIR__ . '/inc/footer.php'; ?>
