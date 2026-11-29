<?php
/** Komponen tampilan yang dipakai berulang. */

declare(strict_types=1);

/** Gambar produk: foto asli, atau kotak gradasi dengan ikon kategori. */
function foto_produk(array $p, string $cls = 'pc-media', bool $lazy = true): string
{
    $lazyAttr = $lazy ? ' loading="lazy" decoding="async"' : ' decoding="async"';
    if (img_valid((string) $p['foto'])) {
        return '<div class="' . e($cls) . '"><img src="' . e(img_src((string) $p['foto'])) . '" alt="' . e((string) $p['nama']) . '"' . $lazyAttr . '></div>';
    }
    return '<div class="' . e($cls) . ' is-empty">' . icon(kategori_ikon((string) $p['kategori']), 44) . '</div>';
}

/** Bilah kemajuan kupon: berapa kupon sudah terjual dari jumlah kupon. */
function progress_kupon(array $p, string $cls = ''): string
{
    $terjual = kupon_terjual($p);
    $total   = max(1, (int) $p['jumlah_kupon']);
    $pc      = persen($terjual, $total);
    $html  = '<div class="prog ' . e($cls) . '">';
    $html .= '<div class="prog-bar"><span style="width:' . $pc . '%"></span></div>';
    $html .= '<div class="prog-meta"><span>' . num($terjual) . ' / ' . num($total) . ' kupon terjual</span><strong>' . $pc . '%</strong></div>';
    $html .= '</div>';
    return $html;
}

/** Lencana keadaan produk (dibuka / kupon habis siap diundi / ditutup). */
function badge_keadaan(array $p): string
{
    [$kode, $teks] = produk_keadaan($p);
    $cls = match ($kode) {
        'buka'   => 'b-buka',
        'siap'   => 'b-siap',
        'segera' => 'b-segera',
        'gagal'  => 'b-ditolak',
        default  => 'b-selesai',
    };
    $ikon = match ($kode) {
        'buka'   => 'ticket',
        'siap'   => 'sparkle',
        'segera' => 'clock',
        'gagal'  => 'close-circle',
        default  => 'lock',
    };
    return '<span class="badge ' . $cls . '">' . icon($ikon, 11) . e($teks) . '</span>';
}

/** Kartu produk untuk katalog & beranda. */
function kartu_produk(array $p): string
{
    $url      = 'produk.php?p=' . rawurlencode((string) $p['slug']);
    $tersedia = produk_tersedia($p);
    [$kode]   = produk_keadaan($p);
    $sisa     = kupon_sisa($p);

    $html  = '<article class="pcard' . ($tersedia ? '' : ' is-closed') . '">';
    $html .= '<a class="pcard-link" href="' . e($url) . '">';
    $html .= '<div class="pcard-media">' . foto_produk($p);
    $html .= '<span class="pcard-cat">' . icon(kategori_ikon((string) $p['kategori']), 13) . e(kategori_nama((string) $p['kategori'])) . '</span>';
    if ($kode === 'siap') {
        $html .= '<span class="pcard-star is-siap">' . icon('sparkle', 12) . 'Siap diundi</span>';
    } elseif ($kode === 'segera') {
        $html .= '<span class="pcard-star is-siap">' . icon('clock', 12) . 'Segera dibuka</span>';
    } elseif ($p['unggulan'] && $tersedia) {
        $html .= '<span class="pcard-star">' . icon('star', 12) . 'Unggulan</span>';
    }
    $html .= '</div>';

    $html .= '<div class="pcard-body">';
    if (!empty($p['demo'])) {
        $html .= '<span class="badge b-demo">' . icon('info', 11) . 'Produk contoh</span> ';
    }
    $html .= '<h3 class="pcard-title">' . e((string) $p['nama']) . '</h3>';
    if ((string) $p['ringkasan'] !== '') {
        $html .= '<p class="pcard-desc">' . e(cut((string) $p['ringkasan'], 88)) . '</p>';
    }
    $html .= '<div class="pcard-prize">' . icon('trophy', 14) . '<span>Nilai ' . rp((int) $p['nilai']) . ' · <strong>' . num((int) $p['jumlah_kupon']) . ' kupon</strong></span></div>';
    $html .= progress_kupon($p);
    $html .= produk_hitung_mundur($p, 'cd-sm');
    $html .= '<div class="pcard-foot">';
    $html .= '<div class="pcard-price">' . rp((int) $p['harga_kupon']) . '<small>per kupon</small></div>';
    if ($tersedia) {
        $html .= '<span class="pcard-cta">' . icon('ticket', 15) . 'Beli kupon</span>';
    } elseif ($kode === 'segera') {
        $html .= '<span class="pcard-cta is-off">' . icon('clock', 14) . 'Segera dibuka</span>';
    } else {
        $html .= '<span class="pcard-cta is-off">' . icon('lock', 14) . ($kode === 'siap' ? 'Ditutup' : 'Kupon habis') . '</span>';
    }
    $html .= '</div>';
    if ($tersedia && $sisa <= 3) {
        $html .= '<p class="pcard-note">Tinggal ' . num($sisa) . ' kupon — segera ditutup</p>';
    } elseif (!$tersedia && $kode !== 'segera') {
        $html .= '<p class="pcard-note is-full">' . e(produk_keadaan($p)[2]) . '</p>';
    }
    $html .= '</div></a></article>';
    return $html;
}

/** Baris chip kategori untuk katalog. */
function chips_kategori(string $active, string $href = 'katalog.php', array $extra = []): string
{
    $link = static function (string $slug) use ($href, $extra): string {
        $params = $extra;
        if ($slug !== '') {
            $params['kategori'] = $slug;
        } else {
            unset($params['kategori']);
        }
        unset($params['page']);
        return $href . ($params ? '?' . http_build_query($params) : '');
    };
    $html  = '<div class="chips" role="navigation" aria-label="Kategori produk">';
    $html .= '<a class="chip' . ($active === '' ? ' is-on' : '') . '" href="' . e($link('')) . '">' . icon('grid', 14) . 'Semua</a>';
    foreach (KATEGORI as $slug => [$nama, $ikon]) {
        $html .= '<a class="chip' . ($active === $slug ? ' is-on' : '') . '" href="' . e($link($slug)) . '">' . icon($ikon, 14) . e($nama) . '</a>';
    }
    $html .= '</div>';
    return $html;
}

/** Paginasi dengan query string yang dipertahankan. */
function paginasi(int $pg, int $total, int $per, array $qs, string $file = 'katalog.php'): string
{
    $pages = max(1, (int) ceil($total / max(1, $per)));
    if ($pages <= 1) {
        return '';
    }
    $link = static function (int $n) use ($file, $qs): string {
        $qs['page'] = $n;
        return $file . '?' . http_build_query($qs);
    };
    $html = '<nav class="pager" aria-label="Halaman">';
    $html .= $pg > 1
        ? '<a class="pg-btn" href="' . e($link($pg - 1)) . '" rel="prev">' . icon('back', 15) . 'Sebelumnya</a>'
        : '<span class="pg-btn is-off">' . icon('back', 15) . 'Sebelumnya</span>';
    $from = max(1, min($pg - 2, $pages - 4));
    $to   = min($pages, $from + 4);
    $html .= '<div class="pg-nums">';
    for ($i = $from; $i <= $to; $i++) {
        $html .= $i === $pg
            ? '<span class="pg-num is-on" aria-current="page">' . $i . '</span>'
            : '<a class="pg-num" href="' . e($link($i)) . '">' . $i . '</a>';
    }
    $html .= '</div>';
    $html .= $pg < $pages
        ? '<a class="pg-btn" href="' . e($link($pg + 1)) . '" rel="next">Berikutnya' . icon('arrow', 15) . '</a>'
        : '<span class="pg-btn is-off">Berikutnya' . icon('arrow', 15) . '</span>';
    $html .= '</nav>';
    return $html;
}

/** Judul halaman dalam. */
function page_head(string $eyebrow, string $title, string $desc = ''): string
{
    $html  = '<section class="phead"><div class="wrap">';
    $html .= '<p class="eyebrow">' . e($eyebrow) . '</p>';
    $html .= '<h1 class="phead-title">' . e($title) . '</h1>';
    if ($desc !== '') {
        $html .= '<p class="phead-desc">' . e($desc) . '</p>';
    }
    $html .= '</div></section>';
    return $html;
}

function kosong(string $judul, string $pesan, string $cta = '', string $href = ''): string
{
    $html  = '<div class="empty">';
    $html .= '<span class="empty-ico" aria-hidden="true">' . icon('box', 30) . '</span>';
    $html .= '<h3>' . e($judul) . '</h3><p>' . e($pesan) . '</p>';
    if ($cta !== '') {
        $html .= '<a class="btn btn-line" href="' . e($href) . '">' . e($cta) . '</a>';
    }
    $html .= '</div>';
    return $html;
}

/** Lencana status pesanan. */
function badge_status(string $status): string
{
    $label = STATUS_PESANAN[$status][0] ?? $status;
    return '<span class="badge b-' . e($status) . '">' . e($label) . '</span>';
}

/** Deretan nomor kupon sebagai chip. */
function kupon_chips(array $nomor, int $maks = 40): string
{
    $html = '<div class="kupon-row">';
    foreach (array_slice($nomor, 0, $maks) as $n) {
        $html .= '<span class="kupon">' . str_pad((string) $n, 3, '0', STR_PAD_LEFT) . '</span>';
    }
    if (count($nomor) > $maks) {
        $html .= '<span class="kupon is-more">+' . (count($nomor) - $maks) . '</span>';
    }
    $html .= '</div>';
    return $html;
}

/** Daftar nomor kupon yang belum terisi (untuk pemilih kupon). */
function kupon_tersedia(array $p): array
{
    return kupon_bebas($p);
}

/** Kartu pemenang untuk halaman publik. */
function kartu_pemenang(array $u): string
{
    $html  = '<article class="win-card">';
    $html .= '<div class="win-head">';
    $html .= '<span class="win-kupon">' . icon('ticket', 14) . 'Kupon No. ' . str_pad((string) $u['kupon'], 3, '0', STR_PAD_LEFT)
        . ((int) ($u['peringkat'] ?? 1) > 1 || undian_jumlah_pemenang($u) > 1 ? ' · pemenang ke-' . (int) ($u['peringkat'] ?? 1) : '') . '</span>';
    $html .= '<span class="win-date">' . e(tanggal_id($u['tanggal'])) . '</span>';
    $html .= '</div>';
    if (!empty($u['demo'])) {
        $html .= '<p style="margin:0 0 8px"><span class="badge b-demo">' . icon('info', 11) . 'Contoh</span></p>';
    }
    $html .= '<h3 class="win-prize">' . e((string) ($u['hadiah'] !== '' ? $u['hadiah'] : $u['produk_nama'])) . '</h3>';
    $html .= '<p class="win-product">' . e((string) $u['produk_nama']) . ' · putaran ' . (int) $u['putaran'] . ' · ' . num((int) $u['jumlah_kupon']) . ' kupon</p>';
    $html .= '<div class="win-person">';
    $html .= '<span class="win-ava" aria-hidden="true">' . icon('trophy', 16) . '</span>';
    $html .= '<div><strong>' . e(mask_nama((string) $u['pemenang_nama'])) . '</strong>';
    $html .= '<small>' . e(mask_wa((string) $u['pemenang_wa'])) . '</small></div>';
    $html .= '</div>';
    $seed   = undian_seed_terbuka((string) $u['produk_id'], (int) $u['putaran']);
    $daftar = undian_peserta_tersimpan((string) $u['produk_id'], (int) $u['putaran']);
    if ($seed !== '' && $daftar !== '') {
        $kom    = undian_komitmen((string) $u['produk_id'], (int) $u['putaran']);
        $kom    = $kom !== '' ? $kom : hash('sha256', $seed);
        $html .= '<details class="small dim" style="margin-top:10px;word-break:break-all"><summary>Verifikasi hasil</summary>';
        $html .= '<p style="margin:6px 0 0">Komitmen (SHA-256 seed): <code>' . e($kom) . '</code></p>';
        $html .= '<p style="margin:4px 0 0">Seed: <code>' . e($seed) . '</code></p>';
        $html .= '<p style="margin:4px 0 0">Kupon sah: <code>' . e($daftar) . '</code></p>';
        if ((int) ($u['beacon_round'] ?? 0) > 0) {
            $html .= '<p style="margin:4px 0 0">Beacon publik (drand) putaran ' . (int) $u['beacon_round'] . ': <code>' . e((string) $u['beacon_random']) . '</code></p>';
            if ((string) ($u['beacon_sig'] ?? '') !== '') {
                $html .= '<p style="margin:4px 0 0">Tanda tangan beacon: <code>' . e((string) $u['beacon_sig']) . '</code></p>';
            }
            $html .= '<p style="margin:4px 0 0">Periksa di <code>https://api.drand.sh/public/' . (int) $u['beacon_round'] . '</code>'
                . ((int) ($u['beacon_sumber'] ?? 0) > 1 ? ' (disepakati ' . (int) $u['beacon_sumber'] . ' sumber)' : '') . '.</p>';
            $html .= '<p style="margin:4px 0 0">Rumus: h = SHA-256(seed + "|" + beacon + "|" + daftar kupon); indeks = 7 digit heksa pertama h (sebagai bilangan) mod jumlah kupon sah; pemenang = kupon ke-indeks (mulai 0).</p>';
        } else {
            $html .= '<p style="margin:4px 0 0">Rumus: h = SHA-256(seed + "|" + daftar kupon); indeks = 7 digit heksa pertama h (sebagai bilangan) mod jumlah kupon sah; pemenang = kupon ke-indeks (mulai 0).</p>';
            $html .= '<p style="margin:4px 0 0">Undian ini tidak memakai beacon acak eksternal.</p>';
        }
        if (undian_jumlah_pemenang($u) > 1) {
            $html .= '<p style="margin:4px 0 0">Pemenang ke-k (k ≥ 2): rumus yang sama dengan seed diganti seed + "|" + k, dan daftar kupon tanpa kupon pemenang sebelumnya.</p>';
        }
        $html .= '</details>';
    }
    $html .= '</article>';
    return $html;
}

/** Jumlah pemenang pada putaran undian yang sama dengan $u. */
function undian_jumlah_pemenang(array $u): int
{
    static $hitung = null;
    if ($hitung === null) {
        $hitung = [];
        foreach (undian_all() as $w) {
            $k = $w['produk_id'] . ':' . $w['putaran'];
            $hitung[$k] = ($hitung[$k] ?? 0) + 1;
        }
    }
    return $hitung[$u['produk_id'] . ':' . $u['putaran']] ?? 1;
}
