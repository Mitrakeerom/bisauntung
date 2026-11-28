<?php
/**
 * BisaUntung.com — gateway WhatsApp Fonnte (api.fonnte.com).
 *
 * Token perangkat disimpan di tabel settings (kunci `fonnte_token`) dan diatur
 * dari panel → Pengaturan. Token tidak pernah ditampilkan kembali di formulir.
 * Seluruh panggilan memakai cURL dengan batas waktu pendek supaya halaman
 * pembeli tidak menggantung bila Fonnte lambat atau tidak terjangkau.
 */

declare(strict_types=1);

const FONNTE_API_SEND   = 'https://api.fonnte.com/send';
const FONNTE_API_DEVICE = 'https://api.fonnte.com/device';
const FONNTE_API_QR     = 'https://api.fonnte.com/qr';
const FONNTE_TIMEOUT    = 12;

/** Token perangkat Fonnte ('' bila belum diatur). */
function fonnte_token(): string
{
    return trim(settings_get('fonnte_token'));
}

/** Gateway siap dipakai (token sudah diisi). */
function fonnte_siap(): bool
{
    return fonnte_token() !== '';
}

/** 08xxx / 8xxx / 628xxx → 628xxx (format target Fonnte). */
function fonnte_target(string $wa): string
{
    $d = preg_replace('/\D+/', '', $wa) ?? '';
    if ($d === '') {
        return '';
    }
    if (str_starts_with($d, '0')) {
        return '62' . substr($d, 1);
    }
    if (str_starts_with($d, '8')) {
        return '62' . $d;
    }
    return $d;
}

/**
 * Panggil API Fonnte.
 *
 * @param array<string,string> $form parameter form; kosong = GET (kecuali $post = true)
 * @return array{ok:bool,http:int,json:?array,error:string}
 */
function fonnte_permintaan(string $url, array $form = [], int $timeout = FONNTE_TIMEOUT, bool $post = false): array
{
    $token = fonnte_token();
    if ($token === '') {
        return ['ok' => false, 'http' => 0, 'json' => null, 'error' => 'Token Tristan belum diisi.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'http' => 0, 'json' => null, 'error' => 'Ekstensi cURL tidak tersedia di server.'];
    }

    $ch = curl_init($url);
    $opsi = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Authorization: ' . $token, 'Accept: application/json'],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => max(5, $timeout),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT      => 'BisaUntung/' . SITE_NAME,
    ];
    if ($form !== [] || $post) {
        $opsi[CURLOPT_POST] = true;
        if ($form !== []) {
            $opsi[CURLOPT_POSTFIELDS] = http_build_query($form, '', '&', PHP_QUERY_RFC1738);
        }
    }
    curl_setopt_array($ch, $opsi);

    $raw  = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = (string) curl_error($ch);

    if ($raw === false || $err !== '') {
        return ['ok' => false, 'http' => $http, 'json' => null, 'error' => $err !== '' ? $err : 'Tidak dapat menghubungi gateway Tristan.'];
    }

    $json = json_decode((string) $raw, true);
    if (!is_array($json)) {
        return ['ok' => false, 'http' => $http, 'json' => null, 'error' => 'Balasan gateway Tristan tidak dikenali (HTTP ' . $http . ').'];
    }
    return ['ok' => true, 'http' => $http, 'json' => $json, 'error' => ''];
}

/** Apakah balasan Fonnte menyatakan sukses? */
function fonnte_sukses(?array $json): bool
{
    if (!is_array($json)) {
        return false;
    }
    if (array_key_exists('status', $json)) {
        return $json['status'] === true || $json['status'] === 'true' || $json['status'] === 1;
    }
    return !isset($json['reason']) && !isset($json['error']);
}

/** Ringkasan pesan galat dari balasan Fonnte. */
function fonnte_galat(?array $json): string
{
    if (!is_array($json)) {
        return '';
    }
    foreach (['reason', 'detail', 'message', 'error'] as $k) {
        $v = $json[$k] ?? null;
        if (is_string($v) && trim($v) !== '') {
            return cut(trim($v), 160);
        }
    }
    return '';
}

/**
 * Kirim satu pesan WhatsApp.
 *
 * @return array{ok:bool,error:string,http:int}
 */
function fonnte_kirim(string $wa, string $pesan): array
{
    $target = fonnte_target($wa);
    if ($target === '' || strlen($target) < 10) {
        return ['ok' => false, 'error' => 'Nomor WhatsApp tidak valid.', 'http' => 0];
    }
    if (!fonnte_siap()) {
        return ['ok' => false, 'error' => 'Gateway WhatsApp belum diatur.', 'http' => 0];
    }

    $r = fonnte_permintaan(FONNTE_API_SEND, [
        'target'  => $target,
        'message' => $pesan,
    ]);

    if (!$r['ok']) {
        error_log('[bisauntung] fonnte kirim gagal: ' . $r['error']);
        return ['ok' => false, 'error' => 'Gateway WhatsApp tidak dapat dihubungi.', 'http' => $r['http']];
    }
    if (!fonnte_sukses($r['json'])) {
        $g = fonnte_galat($r['json']);
        error_log('[bisauntung] fonnte menolak kirim: HTTP ' . $r['http'] . ' ' . $g);
        return ['ok' => false, 'error' => $g !== '' ? $g : 'Gateway WhatsApp menolak permintaan.', 'http' => $r['http']];
    }
    return ['ok' => true, 'error' => '', 'http' => $r['http']];
}

/**
 * Status perangkat Fonnte (untuk tombol "Tes koneksi" di panel).
 *
 * @return array{ok:bool,terhubung:bool,kuota:?int,perangkat:string,paket:string,kedaluwarsa:string,error:string}
 */
function fonnte_perangkat(): array
{
    $kosong = ['ok' => false, 'terhubung' => false, 'kuota' => null, 'perangkat' => '', 'paket' => '', 'kedaluwarsa' => '', 'error' => 'Token Tristan belum diisi.'];
    if (!fonnte_siap()) {
        return $kosong;
    }
    $r = fonnte_permintaan(FONNTE_API_DEVICE, [], 10, true);
    if (!$r['ok']) {
        return ['ok' => false, 'terhubung' => false, 'kuota' => null, 'perangkat' => '', 'paket' => '', 'kedaluwarsa' => '', 'error' => $r['error']];
    }

    $j      = (array) $r['json'];
    $status = strtolower((string) ($j['device_status'] ?? (($j['status'] ?? null) === true ? 'connected' : '')));
    $kuota  = isset($j['quota']) && is_numeric($j['quota']) ? (int) $j['quota'] : null;
    $nomor  = (string) ($j['device'] ?? ($j['number'] ?? ''));
    $paket  = (string) ($j['package'] ?? '');
    $akhir  = (string) ($j['expired'] ?? '');

    if (!fonnte_sukses($j)) {
        $g = fonnte_galat($j);
        return ['ok' => false, 'terhubung' => false, 'kuota' => $kuota, 'perangkat' => $nomor, 'paket' => $paket, 'kedaluwarsa' => $akhir, 'error' => $g !== '' ? $g : 'Perangkat Tristan tidak merespons.'];
    }
    // Fonnte memakai "connect" untuk perangkat yang tersambung; terima variasi lain juga.
    $terhubung = in_array($status, ['connect', 'connected', 'online', 'aktif', 'active'], true);
    return [
        'ok'          => true,
        'terhubung'   => $terhubung,
        'kuota'       => $kuota,
        'perangkat'   => $nomor,
        'paket'       => $paket,
        'kedaluwarsa' => $akhir,
        'error'       => '',
    ];
}

/**
 * Minta QR atau kode penautan perangkat dari Fonnte (POST /qr).
 *
 * Fonnte mengembalikan gambar QR sebagai base64 pada field `url` (bukan URL
 * gambar). Untuk type=code, kode penautan ada pada field `code`. Keduanya
 * hanya ditampilkan kepada pengelola yang sudah masuk panel.
 *
 * @return array{ok:bool,jenis:string,qr:string,kode:string,error:string}
 */
function fonnte_qr(string $jenis = 'qr', string $wa = ''): array
{
    $gagal = static fn(string $e): array => ['ok' => false, 'jenis' => $jenis, 'qr' => '', 'kode' => '', 'error' => $e];

    if (!fonnte_siap()) {
        return $gagal('Token Tristan belum diisi.');
    }
    $jenis = $jenis === 'code' ? 'code' : 'qr';

    $form = ['type' => $jenis];
    if ($jenis === 'code') {
        $target = fonnte_target($wa);
        if ($target === '' || strlen($target) < 10) {
            return $gagal('Nomor WhatsApp tidak valid. Contoh: 081234567890.');
        }
        $form['whatsapp'] = $target;
    }

    $r = fonnte_permintaan(FONNTE_API_QR, $form, 15);
    if (!$r['ok']) {
        return $gagal($r['error']);
    }
    $j = (array) $r['json'];
    if (!fonnte_sukses($j)) {
        $g = fonnte_galat($j);
        // Fonnte membalas "device already connect" bila perangkat masih tersambung.
        return $gagal($g !== '' ? $g : 'Gateway Tristan tidak mengembalikan QR.');
    }

    $qr   = trim((string) ($j['url'] ?? $j['qr'] ?? ''));
    $kode = trim((string) ($j['code'] ?? ''));
    if ($qr !== '') {
        // Terima juga data URI bila suatu saat dikirim dalam bentuk itu.
        $qr = preg_replace('#^data:image/[a-z0-9.+-]+;base64,#i', '', $qr) ?? '';
        // Batasi: hanya base64 yang wajar (png hasilnya selalu diawali "iVBOR").
        if (!preg_match('#^[A-Za-z0-9+/=]{100,}$#', $qr)) {
            $qr = '';
        }
    }
    if ($qr === '' && $kode === '') {
        return $gagal('Gateway Tristan tidak mengembalikan QR atau kode penautan.');
    }
    return ['ok' => true, 'jenis' => $jenis, 'qr' => $qr, 'kode' => $kode, 'error' => ''];
}