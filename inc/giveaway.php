<?php
/**
 * BisaUntung.com — sistem undian (giveaway): jadwal, proses otomatis, penahanan nomor pilihan,
 * putaran gagal, buka ulang, dan log kupon publik.
 *
 * Alur satu putaran:
 *   (mulai) → aktif → [kupon habis / tanggal selesai lewat] → siap-undi
 *          → [tidak ada pesanan menunggu] → kupon sah ≥ minimum ? diundi (otomatis/manual) : gagal
 *          → buka ulang otomatis (putaran baru, jadwal digeser) atau ditutup.
 */

declare(strict_types=1);

require_once __DIR__ . '/store.php';

/* =========================== penahanan nomor pilihan =========================== */

/** Penanda pembeli untuk penahanan nomor (berbasis sesi browser, tidak bisa ditebak). */
function tahan_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    if (empty($_SESSION['tahan_token'])) {
        $_SESSION['tahan_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['tahan_token'];
}

/** Nomor yang sedang ditahan pembeli lain (belum kedaluwarsa). @return list<int> */
function tahan_nomor_lain(string $produkId, int $putaran, string $token): array
{
    return array_map('intval', array_column(db_all(
        'SELECT `nomor` FROM ' . t('kupon_tahan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `sampai` > ? AND `token` <> ?',
        [$produkId, $putaran, date('Y-m-d H:i:s'), $token]
    ), 'nomor'));
}

/** Nomor yang sedang ditahan pembeli ini. @return list<int> */
function tahan_nomor_saya(string $produkId, int $putaran, string $token): array
{
    if ($token === '') {
        return [];
    }
    $rows = db_all(
        'SELECT `nomor` FROM ' . t('kupon_tahan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `sampai` > ? AND `token` = ? ORDER BY `nomor`',
        [$produkId, $putaran, date('Y-m-d H:i:s'), $token]
    );
    return array_map('intval', array_column($rows, 'nomor'));
}

/**
 * Tahan atau lepas satu nomor untuk pembeli ini. Seluruh nomor yang ditahannya
 * diperpanjang TAHAN_MENIT menit setiap kali ia memilih.
 * @return array{ok:bool,error?:string,saya:list<int>,sampai?:string}
 */
function tahan_ubah(array $p, int $nomor, bool $tahan, string $token, string $ip = ''): array
{
    $ip = $ip !== '' ? sha1($ip) : '';
    if ($token === '') {
        return ['ok' => false, 'error' => 'Sesi browser tidak aktif. Muat ulang halaman.', 'saya' => []];
    }
    if (!$p['pilih_nomor'] || !produk_tersedia($p)) {
        return ['ok' => false, 'error' => 'Nomor kupon produk ini tidak bisa dipilih saat ini.', 'saya' => []];
    }
    if ($nomor < 1 || $nomor > (int) $p['jumlah_kupon']) {
        return ['ok' => false, 'error' => 'Nomor kupon tidak valid.', 'saya' => []];
    }
    $putaran = (int) $p['putaran'];
    $sampai  = date('Y-m-d H:i:s', time() + TAHAN_MENIT * 60);

    $hasil = db_tx(static function () use ($p, $nomor, $tahan, $token, $putaran, $sampai, $ip): array {
        // Kunci produk: berurutan dengan pembuatan pesanan, sehingga nomor tidak bisa direbut bersamaan.
        db_val('SELECT `id` FROM ' . t('produk') . ' WHERE `id` = ? FOR UPDATE', [$p['id']]);
        db_run('DELETE FROM ' . t('kupon_tahan') . ' WHERE `produk_id` = ? AND `sampai` <= ?', [$p['id'], date('Y-m-d H:i:s')]);

        if (!$tahan) {
            db_run('DELETE FROM ' . t('kupon_tahan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `nomor` = ? AND `token` = ?', [$p['id'], $putaran, $nomor, $token]);
            return ['ok' => true];
        }

        // Nomor dari pesanan ditolak/refund (dan pesanan contoh pada produk nyata) sudah bebas lagi.
        $bebas   = STATUS_BEBAS_KUPON;
        $demoSql = !empty($p['demo']) ? '' : ' AND `demo` = 0';
        foreach (db_all(
            'SELECT `kupon` FROM ' . t('pesanan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `status` NOT IN (' . implode(', ', array_fill(0, count($bebas), '?')) . ')' . $demoSql,
            [$p['id'], $putaran, ...$bebas]
        ) as $o) {
            if (in_array($nomor, array_map('intval', db_json_list($o['kupon'])), true)) {
                return ['ok' => false, 'error' => 'Nomor ' . str_pad((string) $nomor, 3, '0', STR_PAD_LEFT) . ' sudah diambil pembeli lain.'];
            }
        }
        $pemilik = db_val('SELECT `token` FROM ' . t('kupon_tahan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `nomor` = ?', [$p['id'], $putaran, $nomor]);
        if ($pemilik !== null && (string) $pemilik !== $token) {
            return ['ok' => false, 'error' => 'Nomor ' . str_pad((string) $nomor, 3, '0', STR_PAD_LEFT) . ' sedang dipilih pembeli lain.'];
        }
        $punya = (int) db_val(
            'SELECT COUNT(*) FROM ' . t('kupon_tahan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `token` = ?',
            [$p['id'], $putaran, $token]
        );
        $batas = (int) $p['maks_per_wa'] > 0 ? min(BELI_KUPON_MAKS, (int) $p['maks_per_wa']) : BELI_KUPON_MAKS;
        if ($pemilik === null && $punya >= $batas) {
            return ['ok' => false, 'error' => 'Maksimal ' . $batas . ' nomor per pesanan.'];
        }
        // Cegah satu perangkat/jaringan memborong nomor lewat banyak sesi.
        if ($pemilik === null && $ip !== '') {
            $perIp = (int) db_val(
                'SELECT COUNT(*) FROM ' . t('kupon_tahan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `ip` = ?',
                [$p['id'], $putaran, $ip]
            );
            if ($perIp >= TAHAN_PER_IP) {
                return ['ok' => false, 'error' => 'Terlalu banyak nomor sedang ditahan dari jaringan Anda. Selesaikan pesanan atau tunggu ' . TAHAN_MENIT . ' menit.'];
            }
        }
        db_run(
            'INSERT INTO ' . t('kupon_tahan') . ' (`produk_id`, `putaran`, `nomor`, `token`, `ip`, `sampai`) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE `sampai` = VALUES(`sampai`)',
            [$p['id'], $putaran, $nomor, $token, $ip, $sampai]
        );
        return ['ok' => true];
    });
    // Perpanjang semua nomor milik pembeli ini — hanya bila perubahan berhasil.
    // (Permintaan yang ditolak tidak boleh memperpanjang nomor lain miliknya.)
    if (!empty($hasil['ok']) && $tahan) {
        db_run('UPDATE ' . t('kupon_tahan') . ' SET `sampai` = ? WHERE `produk_id` = ? AND `putaran` = ? AND `token` = ?', [$sampai, $p['id'], $putaran, $token]);
    }
    $hasil['saya'] = tahan_nomor_saya((string) $p['id'], $putaran, $token);
    if (!empty($hasil['ok'])) {
        $hasil['sampai'] = $sampai;
    }
    return $hasil;
}

/* =========================== jadwal & status putaran =========================== */

/**
 * Jadwal putaran berikutnya saat dibuka ulang: durasi putaran lama digeser mulai sekarang.
 * Tanpa tanggal selesai → tetap tanpa jadwal. @return array{0:string,1:string}
 */
function undian_jadwal_berikut(array $p): array
{
    if ((string) $p['selesai'] === '') {
        return ['', ''];
    }
    $awal   = (string) $p['mulai'] !== '' ? (int) strtotime((string) $p['mulai']) : 0;
    $akhir  = (int) strtotime((string) $p['selesai']);
    $durasi = $awal > 0 && $akhir > $awal ? $akhir - $awal : 7 * 86400;
    return [date('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() + $durasi)];
}

/**
 * Tandai putaran berjalan "gagal" (kupon sah di bawah minimum).
 * Dengan buka ulang otomatis: putaran baru langsung dibuka. Tanpa itu: produk berstatus "gagal".
 * Pesanan sah putaran yang gagal perlu dikembalikan dananya oleh pengelola.
 */
function putaran_gagal(string $produkId): array
{
    $hasil = db_tx(static function () use ($produkId): array {
        $r = db_one('SELECT * FROM ' . t('produk') . ' WHERE `id` = ? FOR UPDATE', [$produkId]);
        if (!$r) {
            return ['ok' => false, 'error' => 'Produk tidak ditemukan.'];
        }
        $p = produk_normalize(produk_dari_db($r));
        if ($p['status'] !== 'siap-undi' || !produk_waktu_habis($p)) {
            return ['ok' => false, 'error' => 'Putaran ini belum ditutup karena waktu habis.'];
        }
        $putaran = (int) $p['putaran'];
        $demoSql = !empty($p['demo']) ? '' : ' AND `demo` = 0';
        // Periksa ulang dengan data terbaru (pembayaran bisa masuk tepat sebelum proses ini).
        $menunggu = (int) db_val(
            'SELECT COUNT(*) FROM ' . t('pesanan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `status` = ?' . $demoSql,
            [$p['id'], $putaran, 'menunggu']
        );
        if ($menunggu > 0) {
            return ['ok' => false, 'error' => 'Masih ada pesanan menunggu verifikasi.'];
        }
        $sah     = 0;
        $order   = 0;
        $sahList = STATUS_SAH;
        foreach (db_all(
            'SELECT `kupon` FROM ' . t('pesanan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `status` IN (' . implode(', ', array_fill(0, count($sahList), '?')) . ')' . $demoSql,
            [$p['id'], $putaran, ...$sahList]
        ) as $o) {
            $sah += count(db_json_list($o['kupon']));
            $order++;
        }
        if ($sah >= max(1, (int) $p['kupon_min'])) {
            return ['ok' => false, 'error' => 'Kupon sah sudah memenuhi minimum; putaran tidak gagal.'];
        }
        undian_tulis_baru([
            'id' => 'g' . substr(bin2hex(random_bytes(6)), 0, 10), 'produk_id' => $p['id'], 'produk_slug' => $p['slug'],
            'produk_nama' => $p['nama'], 'putaran' => $putaran, 'hadiah' => $p['hadiah'] !== '' ? $p['hadiah'] : $p['nama'],
            'kupon' => 0, 'jumlah_peserta' => $order, 'jumlah_kupon' => $sah, 'pemenang_nama' => '', 'pemenang_wa' => '',
            'pemenang_kota' => '', 'order_kode' => '', 'tanggal' => date('Y-m-d H:i:s'), 'peringkat' => 0, 'hasil' => 'gagal',
            'demo' => !empty($p['demo']),
        ]);
        if ($p['relist']) {
            [$mulai, $selesai] = undian_jadwal_berikut($p);
            db_run(
                'UPDATE ' . t('produk') . ' SET `putaran` = `putaran` + 1, `status` = ?, `mulai` = ?, `selesai` = ?, `tutup_manual` = 0, `updated_at` = ? WHERE `id` = ?',
                ['aktif', db_tgl($mulai), db_tgl($selesai), date('Y-m-d H:i:s'), $p['id']]
            );
        } else {
            db_run('UPDATE ' . t('produk') . ' SET `status` = ?, `updated_at` = ? WHERE `id` = ?', ['gagal', date('Y-m-d H:i:s'), $p['id']]);
        }
        return ['ok' => true, 'produk' => $p, 'sah' => $sah, 'pesanan' => $order];
    });
    if (empty($hasil['ok'])) {
        return $hasil;
    }
    $p = $hasil['produk'];
    produk_all(true);
    log_add('undian', 'Putaran ' . $p['putaran'] . ' ' . $p['nama'] . ' GAGAL: ' . $hasil['sah'] . ' kupon sah dari minimum ' . max(1, (int) $p['kupon_min'])
        . ($hasil['pesanan'] > 0 ? ' — ' . $hasil['pesanan'] . ' pesanan sah perlu dikembalikan dananya' : '')
        . ($p['relist'] ? ' · putaran baru dibuka otomatis' : ''));
    if ($p['relist']) {
        salah_jawab_bersih((string) $p['id'], (int) $p['putaran']);
        try {
            undian_seed((string) $p['id'], (int) $p['putaran'] + 1);
        } catch (PDOException $e) {
            error_log('[bisauntung] seed putaran baru gagal dibuat: ' . $e->getMessage());
        }
    }
    return ['ok' => true];
}

/** Buka putaran baru untuk produk yang gagal / sudah ditutup (manual dari panel). */
function produk_buka_ulang(string $produkId): array
{
    $p = produk_get($produkId);
    if (!$p || !in_array($p['status'], ['gagal', 'selesai'], true)) {
        return ['ok' => false, 'error' => 'Hanya produk berstatus Gagal atau Ditutup yang bisa dibuka ulang.'];
    }
    // Produk gagal: putarannya belum dinaikkan. Produk selesai (sudah diundi): putaran baru sudah disiapkan.
    $naik = $p['status'] === 'gagal' ? 1 : 0;
    [$mulai, $selesai] = undian_jadwal_berikut($p);
    db_run(
        'UPDATE ' . t('produk') . ' SET `putaran` = `putaran` + ?, `status` = ?, `tutup_manual` = 0, `mulai` = ?, `selesai` = ?, `updated_at` = ? WHERE `id` = ?',
        [$naik, 'aktif', db_tgl($mulai), db_tgl($selesai), date('Y-m-d H:i:s'), $p['id']]
    );
    produk_all(true);
    $p = (array) produk_get($produkId);
    undian_seed((string) $p['id'], (int) $p['putaran']);
    log_add('undian', 'Putaran ' . $p['putaran'] . ' ' . $p['nama'] . ' dibuka ulang oleh pengelola');
    return ['ok' => true, 'row' => $p];
}

/** Riwayat putaran gagal (terbaru dulu). */
function undian_gagal_all(): array
{
    return db_all('SELECT * FROM ' . t('undian') . ' WHERE `hasil` = ? ORDER BY `tanggal` DESC', ['gagal']);
}

/* =========================== proses otomatis (cron) =========================== */

/**
 * Jalankan semua pekerjaan terjadwal: tutup undian yang waktunya habis, undi otomatis,
 * tandai putaran gagal, buka ulang otomatis, dan bersihkan penahanan nomor yang kedaluwarsa.
 * @return list<string> catatan apa saja yang dikerjakan
 */
function giveaway_proses(): array
{
    $catat = [];
    db_run('DELETE FROM ' . t('kupon_tahan') . ' WHERE `sampai` <= ?', [date('Y-m-d H:i:s')]);
    pesanan_all(true);
    produk_sinkron_status();

    foreach (produk_all(true) as $p) {
        if ($p['status'] !== 'siap-undi') {
            continue;
        }
        try {
            $catatan = giveaway_proses_produk($p);
            if ($catatan !== '') {
                $catat[] = $catatan;
            }
        } catch (Throwable $e) {
            error_log('[bisauntung] proses undian ' . $p['id'] . ' gagal: ' . $e->getMessage());
            $catat[] = $p['nama'] . ': galat (' . get_class($e) . ')';
        }
    }
    settings_set(['cron_terakhir' => date('Y-m-d H:i:s')]);
    return $catat;
}

/** Proses satu produk berstatus siap-undi. @return string catatan ('' bila tidak ada yang dilakukan) */
function giveaway_proses_produk(array $p): string
{
    $putaran = (int) $p['putaran'];
    if (pesanan_menunggu_putaran($p['id'], $putaran) > 0) {
        return ''; // tunggu verifikasi / pembatalan otomatis pesanan yang belum dibayar
    }
    $sah      = kupon_sah($p['id'], $putaran);
    $minimum  = max(1, (int) $p['kupon_min']);
    $habis    = kupon_terjual($p) >= (int) $p['jumlah_kupon'];
    $terjadwal = produk_waktu_habis($p);

    if ($sah < $minimum) {
        // Kupon habis tapi sebagian ditolak → produk akan dibuka lagi oleh sinkron status.
        // Gagal hanya bila waktu undian sudah habis.
        if ($terjadwal) {
            $r = putaran_gagal($p['id']);
            return $p['nama'] . ': ' . (!empty($r['ok']) ? 'gagal (kupon sah ' . $sah . '/' . $minimum . ')' : (string) ($r['error'] ?? 'gagal diproses'));
        }
        return '';
    }
    if ($p['undi_otomatis'] && ($habis || $terjadwal)) {
        // $tungguBeacon = 0: jangan tunggu beacon terbit di dalam permintaan pengunjung.
        // Penguncian putaran sudah tersimpan, jadi denyut berikutnya menyelesaikan undian.
        $r = undian_undi($p['id'], false, 0);
        if (empty($r['ok']) && !empty($r['menunggu_beacon'])) {
            return ''; // belum terbit — coba lagi pada denyut berikutnya, tanpa catatan galat
        }
        return $p['nama'] . ': ' . (!empty($r['ok']) ? 'diundi otomatis' : (string) ($r['error'] ?? 'undian gagal'));
    }
    return '';
}

/**
 * Pemicu ringan di setiap permintaan halaman: menjalankan giveaway_proses paling sering
 * sekali per CRON_JEDA_DETIK, dan hanya satu proses pada satu waktu (kunci MySQL).
 * Untuk ketepatan waktu, pasang juga cron server yang memanggil cron.php tiap menit.
 */
function giveaway_cron_ringan(bool $paksa = false): array
{
    $terakhir = (string) settings_get('cron_terakhir');
    if (!$paksa && $terakhir !== '' && strtotime($terakhir) > time() - CRON_JEDA_DETIK) {
        return [];
    }
    // Nama kunci MySQL maksimal 64 karakter.
    $kunci = 'bu_cron_' . substr(sha1(db_config()['prefix'] . '|' . db_config()['name']), 0, 24);
    if ((int) db_val('SELECT GET_LOCK(?, ?)', [$kunci, $paksa ? 20 : 0]) !== 1) {
        return $paksa ? ['proses lain sedang berjalan'] : [];
    }
    try {
        // Catat dulu, supaya galat tidak membuat setiap permintaan mengulang proses.
        settings_set(['cron_terakhir' => date('Y-m-d H:i:s')]);
        return giveaway_proses();
    } finally {
        db_val('SELECT RELEASE_LOCK(?)', [$kunci]);
    }
}

/** Token rahasia untuk URL cron.php (dibuat sekali). */
function cron_token(): string
{
    $t = settings_get('cron_token');
    if ($t === '') {
        $t = bin2hex(random_bytes(20));
        settings_set(['cron_token' => $t]);
    }
    return $t;
}

/* =========================== pertanyaan sebelum membeli =========================== */

function salah_jawab_kunci(array $p, string $wa): string
{
    return 'salah:' . $p['id'] . ':' . (int) $p['putaran'] . ':' . wa_normal($wa);
}

/** Berapa kali nomor WA ini salah menjawab pada putaran berjalan. */
function salah_jawab_hitung(array $p, string $wa): int
{
    return (int) db_val('SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?', [salah_jawab_kunci($p, $wa)]);
}

function salah_jawab_tambah(array $p, string $wa): void
{
    db_run(
        'INSERT INTO ' . t('settings') . ' (`k`, `v`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `v` = CAST(`v` AS UNSIGNED) + 1',
        [salah_jawab_kunci($p, $wa), '1']
    );
}

/** Hapus penghitung salah jawab milik putaran yang sudah selesai/gagal (tidak dipakai lagi). */
function salah_jawab_bersih(string $produkId, int $putaran): void
{
    db_run(
        'DELETE FROM ' . t('settings') . ' WHERE `k` LIKE ?',
        ['salah:' . $produkId . ':' . $putaran . ':%']
    );
}

/* =========================== tampilan publik =========================== */

/**
 * Log kupon putaran berjalan untuk halaman produk (nama disamarkan).
 * @return list<array{nomor:int,nama:string,status:string,at:string}>
 */
function kupon_log(array $p, string $cari = ''): array
{
    $rows = [];
    foreach (pesanan_all() as $o) {
        if ($o['produk_id'] !== $p['id'] || $o['putaran'] !== (int) $p['putaran']) {
            continue;
        }
        // Pesanan ditolak/refund tidak lagi memakai nomor; pesanan contoh hanya tampil di produk contoh.
        if (in_array($o['status'], STATUS_BEBAS_KUPON, true)) {
            continue;
        }
        if (!empty($o['demo']) && empty($p['demo'])) {
            continue;
        }
        foreach ($o['kupon'] as $n) {
            $rows[] = [
                'nomor'  => (int) $n,
                'nama'   => mask_nama((string) $o['nama']),
                'status' => in_array($o['status'], STATUS_SAH, true) ? 'sah' : 'menunggu',
                'at'     => (string) $o['created_at'],
            ];
        }
    }
    $cari = ltrim(preg_replace('/\D+/', '', $cari) ?? '', '0');
    if ($cari !== '') {
        $rows = array_values(array_filter($rows, static fn(array $r): bool => (string) $r['nomor'] === $cari));
    }
    usort($rows, static fn(array $a, array $b): int => [$b['at'], $a['nomor']] <=> [$a['at'], $b['nomor']]);
    return $rows;
}

/** Hitung mundur: elemen yang diperbarui JS tiap detik (data-countdown = waktu tujuan ISO). */
function hitung_mundur(string $sampai, string $label, string $cls = ''): string
{
    $ts = strtotime($sampai);
    if ($ts === false) {
        return '';
    }
    return '<div class="cd ' . e($cls) . '" data-countdown="' . e(date('c', $ts)) . '" data-now="' . e(date('c')) . '">'
        . '<span class="cd-label">' . e($label) . '</span>'
        . '<span class="cd-val" data-cd-val>' . e(tanggal_id($sampai, true)) . '</span></div>';
}

/** Hitung mundur yang relevan untuk produk: ke tanggal mulai (belum dibuka) atau selesai (sedang berjalan). */
function produk_hitung_mundur(array $p, string $cls = ''): string
{
    if ($p['status'] !== 'aktif') {
        return '';
    }
    if (!produk_sudah_mulai($p)) {
        return hitung_mundur((string) $p['mulai'], 'Dibuka dalam', $cls);
    }
    if ((string) $p['selesai'] !== '' && !produk_waktu_habis($p)) {
        return hitung_mundur((string) $p['selesai'], 'Berakhir dalam', $cls);
    }
    return '';
}
