<?php
/**
 * Beacon acak publik eksternal (drand / League of Entropy) untuk undian.
 *
 * Cara kerjanya:
 *   1. Saat undian pertama dijalankan, sistem mencatat ("mengunci") satu nomor putaran beacon
 *      berikutnya yang BELUM terbit. Nilainya tidak diketahui siapa pun saat itu — termasuk
 *      pengelola — sehingga tidak bisa dipilih agar menguntungkan pihak tertentu.
 *   2. Pemenang dihitung dari seed rahasia + nilai acak publik putaran tersebut + daftar kupon sah.
 *   3. Nilai dan tanda tangannya dicatat, sehingga siapa saja bisa memeriksa ulang lewat
 *      https://api.drand.sh/public/<putaran>.
 *
 * Pemakaian bisa dimatikan lewat panel (khusus pemilik). Bila dimatikan, undian kembali memakai
 * rumus lama (seed + daftar kupon) dan halaman hasil menyebutkan bahwa beacon tidak dipakai.
 */

declare(strict_types=1);

/** Pemakaian beacon eksternal aktif? (pengaturan panel, bawaan mengikuti BEACON_AKTIF) */
function beacon_on(): bool
{
    $v = settings_get('beacon_aktif');
    if ($v === '') {
        return defined('BEACON_AKTIF') && BEACON_AKTIF;
    }
    return $v === '1';
}

/** Batas waktu satu permintaan tunggal (detik). */
function beacon_timeout(): float
{
    $t = defined('BEACON_TIMEOUT') ? (int) BEACON_TIMEOUT : 8;
    return (float) max(2, min(15, $t));
}

/** Panjang satu putaran beacon (detik), untuk pesan tunggu ke pengelola. */
function beacon_periode(): int
{
    return defined('BEACON_PERIODE') ? (int) BEACON_PERIODE : 30;
}

/** Susun opsi curl untuk satu URL beacon. */
function beacon_opsi(string $url, float $batas): array
{
    $sisa = max(2.0, $batas);
    return [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => (int) min(4, max(2, (int) $sisa)),
        CURLOPT_TIMEOUT        => (int) max(2, (int) ceil($sisa)),
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT      => 'BisaUntung/1.0 (+https://bisauntung.com)',
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
    ];
}

/**
 * Ambil satu URL JSON secara langsung.
 * null bila gagal / bukan HTTP 200 / bukan JSON.
 */
function beacon_json(string $url, ?float $batas = null): ?array
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init();
    curl_setopt_array($ch, beacon_opsi($url, $batas ?? beacon_timeout()));
    $body = curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    // PHP 8.5: curl_close() sudah usang (tidak perlu); handle dilepas otomatis.
    if (!is_string($body) || $kode !== 200) {
        return null;
    }
    $d = json_decode($body, true);
    return is_array($d) ? $d : null;
}

/**
 * Ambil beberapa URL sekaligus (paralel) dengan batas waktu keseluruhan.
 * @param list<string> $urls
 * @return array<string,array{d:array|null,dt:float}> url => ['d' => JSON|null, 'dt' => detik]
 */
function beacon_minta(array $urls): array
{
    $hasil = [];
    if ($urls === []) {
        return $hasil;
    }
    if (!function_exists('curl_multi_init')) {
        foreach ($urls as $u) {
            $t0 = microtime(true);
            $hasil[$u] = ['d' => beacon_json($u), 'dt' => microtime(true) - $t0];
        }
        return $hasil;
    }

    $batas = beacon_timeout();
    $mh    = curl_multi_init();
    $handle = [];
    foreach ($urls as $u) {
        $ch = curl_init();
        curl_setopt_array($ch, beacon_opsi($u, $batas));
        curl_multi_add_handle($mh, $ch);
        $handle[$u] = $ch;
    }

    $mulai = microtime(true);
    do {
        $st = curl_multi_exec($mh, $aktif);
        if ($aktif > 0) {
            curl_multi_select($mh, 0.5);
        }
        if (microtime(true) - $mulai > $batas + 1.0) {
            break;
        }
    } while ($aktif > 0 && $st === CURLM_OK);

    foreach ($handle as $u => $ch) {
        $body = curl_multi_getcontent($ch);
        $kode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $dt   = (float) curl_getinfo($ch, CURLINFO_TOTAL_TIME);
        $d    = ($kode === 200 && is_string($body)) ? json_decode($body, true) : null;
        $hasil[$u] = ['d' => is_array($d) ? $d : null, 'dt' => $dt];
        curl_multi_remove_handle($mh, $ch);
    }
    curl_multi_close($mh);
    return $hasil;
}

/** Semua endpoint, apa adanya. */
function beacon_endpoint(): array
{
    $semua = defined('BEACON_ENDPOINT') ? (array) BEACON_ENDPOINT : [];
    $bersih = [];
    foreach ($semua as $b) {
        $b = rtrim((string) $b, '/');
        if ($b !== '') {
            $bersih[] = $b;
        }
    }
    return $bersih;
}

/**
 * Putaran beacon terbaru yang terlihat dari semua endpoint.
 * Dipakai round TERTINGGI, supaya putaran +1 yang dikunci pasti belum terbit.
 * 'cepat' = endpoint yang paling sigap menjawab (dipakai untuk menunggu terbitnya nilai).
 * @return array{round:int,sumber:int,cepat:string}
 */
function beacon_terbaru(): array
{
    $urls = [];
    foreach (beacon_endpoint() as $b) {
        $urls[] = $b . '/public/latest';
    }
    $res = beacon_minta($urls);

    $round  = 0;
    $sumber = 0;
    $cepat  = '';
    $dtMin  = null;
    foreach ($res as $u => $r) {
        $d = $r['d'];
        if ($d === null || !isset($d['round']) || !is_numeric($d['round'])) {
            continue;
        }
        $sumber++;
        $round = max($round, (int) $d['round']);
        $dt = (float) $r['dt'];
        if ($dt > 0 && ($dtMin === null || $dt < $dtMin)) {
            $dtMin = $dt;
            $cepat = substr($u, 0, -strlen('/public/latest'));
        }
    }
    return ['round' => $round, 'sumber' => $sumber, 'cepat' => $cepat];
}

/**
 * Nilai acak satu putaran beacon. Semua endpoint dibandingkan; bila lebih dari satu
 * menjawab, nilainya wajib sepakat. null bila belum terbit atau tidak bisa diverifikasi.
 * @return array{round:int,random:string,signature:string,sumber:int,setuju:int}|null
 */
function beacon_putaran(int $round): ?array
{
    if ($round <= 0) {
        return null;
    }
    $urls = [];
    foreach (beacon_endpoint() as $b) {
        $urls[] = $b . '/public/' . $round;
    }
    $res = beacon_minta($urls);

    $hitung = [];
    $sig    = [];
    $sumber = 0;
    foreach ($res as $r) {
        $d = $r['d'];
        if ($d === null || (int) ($d['round'] ?? 0) !== $round) {
            continue;
        }
        $rand = strtolower(trim((string) ($d['randomness'] ?? '')));
        if (!preg_match('/^[0-9a-f]{64}$/', $rand)) {
            continue;
        }
        $sumber++;
        $hitung[$rand] = ($hitung[$rand] ?? 0) + 1;
        $s = strtolower(trim((string) ($d['signature'] ?? '')));
        if ($s !== '') {
            $sig[$s] = true;
        }
    }
    if ($sumber === 0) {
        return null;
    }
    arsort($hitung);
    $rand   = (string) array_key_first($hitung);
    $setuju = (int) $hitung[$rand];
    // Lebih dari satu endpoint menjawab tetapi tidak sepakat → jangan dipakai.
    if ($setuju < 2 && $sumber > 1) {
        return null;
    }
    return [
        'round'     => $round,
        'random'    => $rand,
        'signature' => (string) (array_key_first($sig) ?? ''),
        'sumber'    => $sumber,
        'setuju'    => $setuju,
    ];
}

/** Kunci beacon yang sudah tersimpan untuk satu putaran undian (null bila belum ada). */
function beacon_tersimpan(string $produkId, int $putaran): ?array
{
    $d = json_decode((string) db_val(
        'SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?',
        ['beacon:' . $produkId . ':' . $putaran]
    ), true);
    return is_array($d) && (int) ($d['round'] ?? 0) > 0 ? $d : null;
}

/**
 * Siapkan beacon untuk satu undian.
 * Mengunci putaran sekali saja, lalu menunggu nilainya terbit (maksimal BEACON_TUNGGU detik).
 * $tunggu < 0 → pakai BEACON_TUNGGU; $tunggu = 0 → satu kali cek saja (untuk undian otomatis
 * yang dijalankan pada denyut halaman, supaya pengunjung tidak ikut menunggu).
 * Bila pemakaian beacon dimatikan, hasilnya ['ok' => true, 'beacon' => null].
 *
 * @return array{ok:bool,error?:string,belum?:bool,beacon?:array|null}
 */
function beacon_siapkan(string $produkId, int $putaran, int $tunggu = -1): array
{
    if (!beacon_on()) {
        return ['ok' => true, 'beacon' => null];
    }

    $kunci  = 'beacon:' . $produkId . ':' . $putaran;
    $simpul = beacon_tersimpan($produkId, $putaran);

    // Nilai sudah pernah terbit untuk putaran ini (mis. undian ulang): pakai tanpa jaringan.
    if ($simpul !== null && (string) ($simpul['random'] ?? '') !== '') {
        return ['ok' => true, 'beacon' => [
            'round'     => (int) $simpul['round'],
            'random'    => (string) $simpul['random'],
            'signature' => (string) ($simpul['signature'] ?? ''),
            'sumber'    => (int) ($simpul['sumber'] ?? 0),
            'jaringan'  => (string) ($simpul['jaringan'] ?? BEACON_JARINGAN),
        ]];
    }

    $cepat = '';
    // Kunci putaran berikutnya (belum terbit) sekali saja.
    if ($simpul === null) {
        $baru = beacon_terbaru();
        if ((int) $baru['round'] <= 0) {
            return ['ok' => false, 'error' => 'Beacon acak publik tidak dapat dihubungi. Undian belum dijalankan — periksa koneksi server, atau matikan pemakaian beacon di panel (khusus pemilik).'];
        }
        $cepat = (string) $baru['cepat'];
        db_run(
            'INSERT IGNORE INTO ' . t('settings') . ' (`k`, `v`) VALUES (?, ?)',
            [$kunci, (string) json_encode([
                'round'    => (int) $baru['round'] + 1,
                'jaringan' => BEACON_JARINGAN,
                'at'       => date('Y-m-d H:i:s'),
            ], JSON_UNESCAPED_UNICODE)]
        );
        // Proses lain bisa saja mengunci lebih dulu — pakai yang tersimpan.
        $simpul = beacon_tersimpan($produkId, $putaran);
    }
    if ($simpul === null) {
        return ['ok' => false, 'error' => 'Putaran beacon undian tidak dapat dikunci. Coba lagi.'];
    }

    $round = (int) $simpul['round'];
    if ($cepat === '') {
        $cepat = (string) (beacon_endpoint()[0] ?? '');
    }

    // Tunggu nilai terbit. Satu putaran beacon ±30 detik, jadi batas tunggu dinaikkan;
    // pengecekan awal memakai endpoint tercepat, lalu disepakati lewat semua endpoint.
    // $tunggu = 0 → hanya satu kali cek (dipakai undian otomatis pada denyut halaman).
    $tunggu = $tunggu < 0
        ? max(5, min(50, defined('BEACON_TUNGGU') ? (int) BEACON_TUNGGU : 35))
        : max(0, min(50, $tunggu));
    if ($tunggu > 0) {
        @set_time_limit($tunggu + 25);
    }

    $nilai = null;
    $batas = microtime(true) + $tunggu;
    while (true) {
        $d = beacon_json($cepat . '/public/' . $round, 6.0);
        if ($d !== null
            && (int) ($d['round'] ?? 0) === $round
            && preg_match('/^[0-9a-f]{64}$/', strtolower(trim((string) ($d['randomness'] ?? ''))))
        ) {
            // Nilai sudah terbit: cocokkan dengan endpoint lain sebelum dipakai.
            $nilai = beacon_putaran($round);
            if ($nilai !== null) {
                break;
            }
        }
        if (microtime(true) >= $batas) {
            break;
        }
        usleep(400000);
    }
    if ($nilai === null) {
        $sisa = 0;
        if ($tunggu > 0) {
            // Untuk pesan ke pengelola: perkirakan sisa waktu sampai putaran terbit.
            $kini = beacon_terbaru();
            if ((int) $kini['round'] > 0 && (int) $kini['round'] < $round) {
                $sisa = ($round - (int) $kini['round']) * beacon_periode();
            }
        }
        $pesan = 'Beacon publik putaran ' . $round . ' belum terbit';
        if ($sisa > 0) {
            $pesan .= ' (perkiraan ±' . $sisa . ' detik lagi)';
        }
        $pesan .= '. Undian belum dijalankan; penguncian putaran sudah tersimpan, jadi coba klik "Jalankan undian" lagi setelah nilainya terbit — hasilnya tidak berubah.';
        return ['ok' => false, 'belum' => true, 'error' => $pesan];
    }

    $simpul = $simpul + [
        'jaringan'  => BEACON_JARINGAN,
        'random'    => (string) $nilai['random'],
        'signature' => (string) $nilai['signature'],
        'sumber'    => (int) $nilai['sumber'],
        'nilai_at'  => date('Y-m-d H:i:s'),
    ];
    db_run(
        'UPDATE ' . t('settings') . ' SET `v` = ? WHERE `k` = ?',
        [(string) json_encode($simpul, JSON_UNESCAPED_UNICODE), $kunci]
    );

    return ['ok' => true, 'beacon' => [
        'round'     => $round,
        'random'    => (string) $nilai['random'],
        'signature' => (string) $nilai['signature'],
        'sumber'    => (int) $nilai['sumber'],
        'jaringan'  => BEACON_JARINGAN,
    ]];
}

/** Uji koneksi beacon dari panel: putaran terbaru + satu nilai yang sudah terbit. */
function beacon_uji(): array
{
    $baru = beacon_terbaru();
    if ((int) $baru['round'] <= 0) {
        return ['ok' => false, 'error' => 'Tidak ada endpoint beacon yang menjawab.'];
    }
    $nilai = beacon_putaran((int) $baru['round'] - 1);
    return [
        'ok'      => true,
        'round'   => (int) $baru['round'],
        'sumber'  => (int) $baru['sumber'],
        'contoh'  => $nilai,
    ];
}