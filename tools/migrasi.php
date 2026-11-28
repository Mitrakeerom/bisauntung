<?php
/**
 * BisaUntung.com — pasang skema database & pindahkan data lama (berkas JSON di data/) ke MySQL.
 *
 * Jalankan dari terminal server (bukan lewat browser):
 *   php tools/migrasi.php            → periksa saja (tidak mengubah apa pun)
 *   php tools/migrasi.php --jalankan → buat tabel + impor data
 *
 * Aman dijalankan berulang: bila tabel database sudah berisi data, impor dibatalkan.
 * Berkas lama di data/ tidak dihapus (tetap sebagai cadangan).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require_once $root . '/inc/config.php';
require_once $root . '/inc/helpers.php';
require_once $root . '/inc/store.php';
require_once $root . '/inc/crm.php';
require_once $root . '/inc/giveaway.php';
require_once $root . '/inc/seed.php';

$jalankan = in_array('--jalankan', $argv, true);
$dataDir  = $root . '/data';

function lama_baca(string $dir, string $name): ?array
{
    $f = $dir . '/' . $name . '.php';
    if (!is_file($f)) {
        return null;
    }
    $raw = (string) file_get_contents($f);
    $nl  = strpos($raw, "\n");
    $data = json_decode($nl === false ? '' : substr($raw, $nl + 1), true);
    if (!is_array($data)) {
        fwrite(STDERR, "PERINGATAN: data/$name.php tidak bisa dibaca sebagai JSON, dilewati.\n");
        return [];
    }
    return $data;
}

function tulis(string $s): void
{
    fwrite(STDOUT, $s . "\n");
}

/* ---------------- 1. baca data lama ---------------- */

$lama = [];
foreach (['settings', 'aktivitas', 'produk', 'pesanan', 'undian', 'kode', 'member'] as $n) {
    $lama[$n] = lama_baca($dataDir, $n);
}
$adaLama = $lama['produk'] !== null || $lama['pesanan'] !== null || $lama['settings'] !== null;

tulis('Database : ' . db_config()['name'] . ' (prefix tabel "' . db_config()['prefix'] . '")');
db(); // uji koneksi
tulis('Koneksi  : OK');
tulis('Data lama: ' . ($adaLama ? 'ditemukan di data/' : 'tidak ada (instalasi baru → data contoh)'));
foreach ($lama as $n => $d) {
    if ($d !== null) {
        tulis(sprintf('  - %-10s %d entri', $n, count($d)));
    }
}

/* ---------------- 2. cek tabel ---------------- */

$adaTabel = db_val(
    'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
    [db_config()['prefix'] . 'settings']
) !== null;
if ($adaTabel) {
    $isi = 0;
    foreach (['produk', 'pesanan', 'undian', 'member'] as $n) {
        try {
            $isi += (int) db_val('SELECT COUNT(*) FROM ' . t($n));
        } catch (PDOException $e) {
            // tabel belum ada
        }
    }
    $versi = db_versi_skema();
    if ($versi !== '' && $versi !== DB_SCHEMA_VERSION) {
        tulis('');
        tulis('Skema database versi ' . $versi . ' → perlu dinaikkan ke versi ' . DB_SCHEMA_VERSION . '.');
        if (!$jalankan) {
            tulis('Mode periksa. Jalankan ulang dengan --jalankan untuk menaikkan skema (data tetap utuh).');
            exit(0);
        }
        db_upgrade();
        tulis('Selesai  : skema dinaikkan ke versi ' . db_versi_skema() . '.');
        exit(0);
    }
    if ($isi > 0 || db_skema_siap()) {
        tulis('');
        tulis('Tabel database sudah berisi data / sudah dimigrasi. Tidak ada yang diubah.');
        exit(0);
    }
}

if (!$jalankan) {
    tulis('');
    tulis('Mode periksa. Jalankan ulang dengan --jalankan untuk membuat tabel dan mengimpor data.');
    exit(0);
}

/* ---------------- 3. pasang skema ---------------- */

db_install();
tulis('Skema    : tabel dibuat');

/* ---------------- 4. impor ---------------- */

if (!$adaLama) {
    seed_if_empty();
    settings_set(['schema_version' => DB_SCHEMA_VERSION, 'migrated_at' => date('Y-m-d H:i:s')]);
    tulis('Selesai  : data contoh dipasang.');
    exit(0);
}

$hitung = [];
db_tx(static function () use ($lama, &$hitung): void {
    // pengaturan
    $kv = [];
    foreach ((array) $lama['settings'] as $k => $v) {
        $kv[(string) $k] = is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE);
    }
    $kv['seeded'] = date('Y-m-d H:i:s');
    settings_set($kv);
    $hitung['settings'] = count($kv) - 1;

    // log aktivitas: berkas menyimpan terbaru di depan → sisipkan dari yang terlama
    $n = 0;
    foreach (array_reverse((array) $lama['aktivitas']) as $l) {
        if (!is_array($l)) {
            continue;
        }
        $at = (string) ($l['at'] ?? '');
        db_run(
            'INSERT INTO ' . t('aktivitas') . ' (`at`, `aksi`, `detail`) VALUES (?, ?, ?)',
            [strtotime($at) ? date('Y-m-d H:i:s', (int) strtotime($at)) : date('Y-m-d H:i:s'), substr((string) ($l['aksi'] ?? ''), 0, 32), (string) ($l['detail'] ?? '')]
        );
        $n++;
    }
    $hitung['aktivitas'] = $n;

    // produk (urutan berkas dipertahankan)
    $slugDipakai = [];
    $n = 0;
    foreach (array_values((array) $lama['produk']) as $i => $r) {
        if (!is_array($r)) {
            continue;
        }
        $p = produk_normalize($r);
        if ($p['id'] === '') {
            $p['id'] = 'p' . substr(bin2hex(random_bytes(5)), 0, 9);
        }
        $slug = $p['slug'] !== '' ? $p['slug'] : 'produk';
        $base = $slug;
        $k    = 2;
        while (isset($slugDipakai[$slug])) {
            $slug = $base . '-' . $k++;
        }
        $slugDipakai[$slug] = true;
        $p['slug'] = $slug;
        produk_tulis($p, $i);
        $n++;
    }
    $hitung['produk'] = $n;

    // pesanan
    $kodeDipakai = [];
    $n = 0;
    foreach ((array) $lama['pesanan'] as $o) {
        if (!is_array($o)) {
            continue;
        }
        $row = pesanan_normalize($o);
        if ($row['id'] === '') {
            $row['id'] = 'o' . substr(bin2hex(random_bytes(6)), 0, 10);
        }
        $kode = $row['kode'] !== '' ? $row['kode'] : 'TANPA-KODE';
        $base = $kode;
        $k    = 2;
        while (isset($kodeDipakai[$kode])) {
            $kode = $base . '-' . $k++;
        }
        $kodeDipakai[$kode] = true;
        $row['kode'] = $kode;
        pesanan_tulis_baru($row);
        $n++;
    }
    $hitung['pesanan'] = $n;

    // penghitung kode pesanan
    foreach ((array) $lama['kode'] as $prefix => $v) {
        db_run('INSERT INTO ' . t('kode_counter') . ' (`prefix`, `n`) VALUES (?, ?)', [(string) $prefix, (int) $v]);
    }

    // undian
    $n = 0;
    foreach ((array) $lama['undian'] as $u) {
        if (!is_array($u)) {
            continue;
        }
        $u += ['id' => '', 'tanggal' => ''];
        if ((string) $u['id'] === '') {
            $u['id'] = 'u' . substr(bin2hex(random_bytes(6)), 0, 10);
        }
        if ((string) $u['tanggal'] === '') {
            $u['tanggal'] = date('Y-m-d H:i:s');
        }
        $u += ['produk_id' => '', 'produk_slug' => '', 'produk_nama' => '', 'putaran' => 1, 'hadiah' => '', 'kupon' => 0,
            'jumlah_peserta' => 0, 'jumlah_kupon' => 0, 'pemenang_nama' => '', 'pemenang_wa' => '', 'pemenang_kota' => '', 'order_kode' => ''];
        undian_tulis_baru($u);
        $n++;
    }
    $hitung['undian'] = $n;

    // member CRM
    $n = 0;
    $nk = 0;
    foreach ((array) $lama['member'] as $wa => $m) {
        $wa = wa_normal((string) $wa);
        if ($wa === '' || !is_array($m)) {
            continue;
        }
        $m = member_meta_normalize($m, $wa);
        db_run(
            'INSERT INTO ' . t('member') . ' (`wa`, `nama`, `email`, `kota`, `status`, `tags`, `catatan`, `followup`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$wa, $m['nama'], $m['email'], $m['kota'], $m['status'], db_json($m['tags']), $m['catatan'], db_tgl($m['followup']), db_tgl($m['created_at']), db_tgl($m['updated_at'])]
        );
        foreach ($m['kontak'] as $k) {
            db_run(
                'INSERT INTO ' . t('member_kontak') . ' (`id`, `wa`, `tipe`, `isi`, `at`) VALUES (?, ?, ?, ?, ?)',
                [$k['id'] !== '' ? $k['id'] : 'k' . bin2hex(random_bytes(5)), $wa, $k['tipe'], $k['isi'], $k['at'] !== '' ? $k['at'] : date('Y-m-d H:i:s')]
            );
            $nk++;
        }
        $n++;
    }
    $hitung['member'] = $n;
    $hitung['member_kontak'] = $nk;

    // Tandai selesai di dalam transaksi yang sama: situs baru aktif bila semua impor berhasil.
    settings_set(['schema_version' => DB_SCHEMA_VERSION, 'migrated_at' => date('Y-m-d H:i:s')]);
});

/* ---------------- 5. verifikasi ---------------- */

tulis('');
tulis('Hasil impor (berkas → database):');
$beda = 0;
foreach ($hitung as $n => $jml) {
    $db = $n === 'settings'
        ? (int) db_val('SELECT COUNT(*) FROM ' . t('settings') . ' WHERE `k` NOT IN (?, ?, ?)', ['seeded', 'schema_version', 'migrated_at'])
        : (int) db_val('SELECT COUNT(*) FROM ' . t($n));
    $ok = $db === $jml;
    $beda += $ok ? 0 : 1;
    tulis(sprintf('  %-14s %5d → %5d  %s', $n, $jml, $db, $ok ? 'OK' : 'BEDA'));
}
tulis('');
tulis($beda ? 'Ada jumlah yang berbeda — periksa sebelum situs dipakai.' : 'Selesai. Berkas lama di data/ dibiarkan sebagai cadangan.');
exit($beda ? 1 : 0);
