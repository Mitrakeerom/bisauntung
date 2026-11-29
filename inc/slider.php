<?php
/**
 * BisaUntung.com — sponsor & slider beranda.
 *
 * Sponsor dikelola dari panel → tab "Slider sponsor". Slide yang aktif tampil
 * di bagian paling atas beranda (desktop & HP), dan setiap sponsor punya
 * halaman profil publik: sponsor.php?s=<slug>.
 */

declare(strict_types=1);

/** Batas jumlah sponsor yang dikelola dari panel. */
const SPONSOR_MAKS = 24;

/** Semua sponsor, urut sesuai panel. */
function sponsor_all(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $rows = [];
        foreach (db_all('SELECT * FROM ' . t('sponsor') . ' ORDER BY `urutan` ASC, `created_at` ASC') as $r) {
            $rows[] = sponsor_normalize($r);
        }
        $cache = $rows;
    }
    return $cache;
}

/** @return array<string,mixed> */
function sponsor_normalize(array $r): array
{
    return [
        'id'         => (string) ($r['id'] ?? ''),
        'slug'       => (string) ($r['slug'] ?? slugify((string) ($r['nama'] ?? 'sponsor'))),
        'nama'       => (string) ($r['nama'] ?? 'Sponsor'),
        'teks'       => (string) ($r['teks'] ?? ''),
        'deskripsi'  => (string) ($r['deskripsi'] ?? ''),
        'gambar'     => (string) ($r['gambar'] ?? ''),
        'tautan'     => (string) ($r['tautan'] ?? ''),
        'aktif'      => (bool) ($r['aktif'] ?? true),
        'urutan'     => (int) ($r['urutan'] ?? 0),
        'created_at' => (string) ($r['created_at'] ?? ''),
        'updated_at' => (string) ($r['updated_at'] ?? ''),
    ];
}

/** Sponsor yang tampil di publik, urut sesuai panel. */
function sponsor_aktif(): array
{
    return array_values(array_filter(sponsor_all(), static fn(array $s): bool => !empty($s['aktif'])));
}

/** Cari sponsor dari id atau slug. */
function sponsor_get(string $key): ?array
{
    $key = trim($key);
    if ($key === '') {
        return null;
    }
    foreach (sponsor_all() as $s) {
        if ($s['id'] === $key || $s['slug'] === $key) {
            return $s;
        }
    }
    return null;
}

/** Slug unik untuk sponsor (tidak bentrok dengan sponsor lain). */
function sponsor_slug_unik(string $slug, string $exceptId = ''): string
{
    $dasar = substr(slugify($slug), 0, 150);
    if ($dasar === '') {
        $dasar = 'sponsor';
    }
    $slug = $dasar;
    $n    = 2;
    while (true) {
        $bentrok = false;
        foreach (sponsor_all() as $s) {
            if ($s['id'] !== $exceptId && $s['slug'] === $slug) {
                $bentrok = true;
                break;
            }
        }
        if (!$bentrok) {
            return $slug;
        }
        $slug = $dasar . '-' . $n;
        $n++;
    }
}

/** Tautan sponsor: http(s) absolut atau halaman internal situs. */
function sponsor_tautan_valid(string $v): bool
{
    $v = trim($v);
    if ($v === '') {
        return true;
    }
    if (url_valid($v)) {
        return true;
    }
    // Halaman internal (produk.php?p=…, katalog.php, dsb.). Skema seperti
    // javascript:/data: tidak lolos karena ":" tidak diizinkan.
    return (bool) preg_match('#^[A-Za-z0-9][A-Za-z0-9._~/?=&%#+-]*$#', $v);
}

/** Simpan (tambah/ubah) sponsor. */
function sponsor_save(array $in, string $id = ''): array
{
    $nama = trim((string) ($in['nama'] ?? ''));
    if ($nama === '') {
        return ['ok' => false, 'error' => 'Nama sponsor wajib diisi.'];
    }
    if (slen($nama) > 120) {
        return ['ok' => false, 'error' => 'Nama sponsor maksimal 120 karakter.'];
    }
    $tautan = trim((string) ($in['tautan'] ?? ''));
    if (!sponsor_tautan_valid($tautan)) {
        return ['ok' => false, 'error' => 'Tautan harus berupa alamat http(s) atau halaman situs, contoh https://contoh.com atau produk.php?p=nama.'];
    }

    $existing = $id !== '' ? sponsor_get($id) : null;
    if ($id !== '' && !$existing) {
        return ['ok' => false, 'error' => 'Sponsor tidak ditemukan.'];
    }
    if (!$existing && count(sponsor_all()) >= SPONSOR_MAKS) {
        return ['ok' => false, 'error' => 'Jumlah sponsor sudah mencapai batas ' . SPONSOR_MAKS . '. Hapus sponsor lama dulu.'];
    }

    $urutan = max(0, (int) ($in['urutan'] ?? 0));
    if (!$existing && $urutan <= 0) {
        $maks = 0;
        foreach (sponsor_all() as $s) {
            $maks = max($maks, (int) $s['urutan']);
        }
        $urutan = $maks + 1;
    }

    $now = date('Y-m-d H:i:s');
    $row = [
        'id'         => $existing['id'] ?? ('s' . substr(bin2hex(random_bytes(5)), 0, 9)),
        'slug'       => sponsor_slug_unik((string) ($in['slug'] ?? '') !== '' ? (string) $in['slug'] : $nama, $existing['id'] ?? ''),
        'nama'       => cut($nama, 120),
        'teks'       => cut((string) ($in['teks'] ?? ''), 240),
        'deskripsi'  => trim((string) ($in['deskripsi'] ?? '')),
        'gambar'     => img_valid((string) ($in['gambar'] ?? '')) ? trim((string) $in['gambar']) : '',
        'tautan'     => $tautan,
        'aktif'      => !empty($in['aktif']),
        'urutan'     => $urutan,
        'created_at' => $existing['created_at'] ?? $now,
        'updated_at' => $now,
    ];
    $kol = [
        'urutan' => $row['urutan'], 'slug' => $row['slug'], 'nama' => $row['nama'], 'teks' => $row['teks'],
        'deskripsi' => $row['deskripsi'], 'gambar' => $row['gambar'], 'tautan' => $row['tautan'],
        'aktif' => $row['aktif'] ? 1 : 0, 'created_at' => $row['created_at'], 'updated_at' => $row['updated_at'],
    ];
    try {
        $ada = db_val('SELECT 1 FROM ' . t('sponsor') . ' WHERE `id` = ?', [$row['id']]) !== null;
        if ($ada) {
            $set = implode(', ', array_map(static fn(string $k): string => '`' . $k . '` = ?', array_keys($kol)));
            db_run('UPDATE ' . t('sponsor') . ' SET ' . $set . ' WHERE `id` = ?', [...array_values($kol), $row['id']]);
        } else {
            $kol = ['id' => $row['id']] + $kol;
            db_run(
                'INSERT INTO ' . t('sponsor') . ' (`' . implode('`, `', array_keys($kol)) . '`) VALUES (' . implode(', ', array_fill(0, count($kol), '?')) . ')',
                array_values($kol)
            );
        }
    } catch (PDOException $e) {
        error_log('[bisauntung] simpan sponsor gagal: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Sponsor gagal disimpan ke database. Coba lagi.'];
    }
    sponsor_all(true);
    return ['ok' => true, 'row' => $row];
}

/** Hapus satu sponsor. */
function sponsor_hapus(string $id): array
{
    $s = sponsor_get($id);
    if (!$s) {
        return ['ok' => false, 'error' => 'Sponsor tidak ditemukan.'];
    }
    db_run('DELETE FROM ' . t('sponsor') . ' WHERE `id` = ?', [$s['id']]);
    sponsor_all(true);
    return ['ok' => true];
}

/** Aktifkan / nonaktifkan sponsor. */
function sponsor_set_aktif(string $id, bool $aktif): array
{
    $s = sponsor_get($id);
    if (!$s) {
        return ['ok' => false, 'error' => 'Sponsor tidak ditemukan.'];
    }
    db_run('UPDATE ' . t('sponsor') . ' SET `aktif` = ? WHERE `id` = ?', [$aktif ? 1 : 0, $s['id']]);
    sponsor_all(true);
    return ['ok' => true];
}

/** Geser sponsor naik (-1) atau turun (+1) satu posisi di slider. */
function sponsor_geser(string $id, int $arah): array
{
    $rows = sponsor_all(true);
    $idx  = null;
    foreach ($rows as $i => $s) {
        if ($s['id'] === $id) {
            $idx = $i;
            break;
        }
    }
    if ($idx === null) {
        return ['ok' => false, 'error' => 'Sponsor tidak ditemukan.'];
    }
    $tukar = $idx + ($arah < 0 ? -1 : 1);
    if ($tukar < 0 || $tukar >= count($rows)) {
        return ['ok' => true];
    }
    $order = array_column($rows, 'id');
    [$order[$idx], $order[$tukar]] = [$order[$tukar], $order[$idx]];
    $st = db()->prepare('UPDATE ' . t('sponsor') . ' SET `urutan` = ? WHERE `id` = ?');
    db_tx(static function () use ($st, $order): void {
        foreach ($order as $i => $sid) {
            $st->execute([$i, $sid]);
        }
    });
    sponsor_all(true);
    return ['ok' => true];
}

/* ---------------- pengaturan slider ---------------- */

/** @return array{aktif:bool,interval:int,judul:string,sub:string} */
function slider_setelan(): array
{
    $interval = (int) settings_get('slider_interval', '6');
    return [
        'aktif'    => settings_get('slider_aktif', '1') === '1',
        'interval' => max(3, min(15, $interval)),
        'judul'    => settings_get('slider_judul', 'Didukung oleh sponsor kami'),
        'sub'      => settings_get('slider_sub', 'Terima kasih kepada para mitra yang mendukung program kupon berhadiah ' . SITE_NAME . '.'),
    ];
}

/** Huruf awal nama sponsor untuk kartu tanpa gambar. */
function sponsor_inisial(string $nama): string
{
    $nama = trim($nama);
    if ($nama === '') {
        return 'S';
    }
    return function_exists('mb_substr') ? mb_strtoupper(mb_substr($nama, 0, 1)) : strtoupper(substr($nama, 0, 1));
}

/** URL halaman profil satu sponsor. */
function sponsor_url(array $s): string
{
    return 'sponsor.php?s=' . rawurlencode((string) $s['slug']);
}

/**
 * Slider sponsor untuk bagian paling atas beranda.
 * Kosong bila slider dimatikan atau belum ada sponsor aktif.
 */
function sponsor_slider(): string
{
    $set = slider_setelan();
    if (!$set['aktif']) {
        return '';
    }
    $rows = sponsor_aktif();
    if (!$rows) {
        return '';
    }
    $total    = count($rows);
    $interval = $set['interval'] * 1000;

    $html  = '<section class="spon-sec" aria-label="Sponsor">';
    $html .= '<div class="wrap">';
    $html .= '<div class="spon-head">';
    $html .= '<p class="eyebrow">Sponsor</p>';
    $html .= '<h2>' . e($set['judul']) . '</h2>';
    if ($set['sub'] !== '') {
        $html .= '<p class="spon-sub">' . e($set['sub']) . '</p>';
    }
    $html .= '</div>';

    $html .= '<div class="spon-slider" data-slider data-interval="' . $interval . '" aria-roledescription="carousel" aria-label="Slide sponsor">';
    $html .= '<div class="spon-view">';
    $html .= '<div class="spon-track" data-slide-track>';
    foreach ($rows as $i => $s) {
        $html .= '<div class="spon-slide" data-slide role="group" aria-roledescription="slide" aria-label="Sponsor ' . ($i + 1) . ' dari ' . $total . '"' . ($i > 0 ? ' aria-hidden="true"' : '') . '>';
        $html .= '<a class="spon-card" href="' . e(sponsor_url($s)) . '"' . ($i > 0 ? ' tabindex="-1"' : '') . '>';
        $html .= '<span class="spon-media">';
        if (img_valid((string) $s['gambar'])) {
            $html .= '<img src="' . e(img_src((string) $s['gambar'])) . '" alt="' . e((string) $s['nama']) . '"' . ($i === 0 ? '' : ' loading="lazy"') . ' decoding="async">';
        } else {
            $html .= '<span class="spon-mono" aria-hidden="true">' . e(sponsor_inisial((string) $s['nama'])) . '</span>';
        }
        $html .= '</span>';
        $html .= '<span class="spon-body">';
        $html .= '<span class="spon-kicker">' . icon('star', 12) . ' Sponsor resmi</span>';
        $html .= '<strong class="spon-name">' . e((string) $s['nama']) . '</strong>';
        if ((string) $s['teks'] !== '') {
            $html .= '<span class="spon-note">' . e(cut((string) $s['teks'], 150)) . '</span>';
        }
        $html .= '</span>';
        $html .= '<span class="spon-cta">Lihat profil ' . icon('arrow', 14) . '</span>';
        $html .= '</a></div>';
    }
    $html .= '</div></div>';
    if ($total > 1) {
        $html .= '<button class="spon-nav is-prev" type="button" data-slide-prev aria-label="Sponsor sebelumnya">' . icon('back', 18) . '</button>';
        $html .= '<button class="spon-nav is-next" type="button" data-slide-next aria-label="Sponsor berikutnya">' . icon('arrow', 18) . '</button>';
        $html .= '<div class="spon-dots" data-slide-dots role="tablist" aria-label="Pilih sponsor"></div>';
    }
    $html .= '</div></div></section>';

    return $html;
}