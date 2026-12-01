<?php
/**
 * BisaUntung.com — verifikasi keamanan Cloudflare Turnstile untuk formulir publik.
 *
 * Alur:
 *  1. Widget Turnstile dirender di formulir (checkout, lacak pesanan, kirim OTP).
 *  2. Browser mengirim token rahasia pada kolom tersembunyi cf-turnstile-response.
 *  3. Server memeriksa token ke Cloudflare (siteverify) sebelum memproses data.
 *
 * Site key dan secret key disimpan di tabel settings (diisi lewat panel → Pengaturan)
 * dan tidak pernah dikirim ke browser. Selama sakelar mati atau kunci belum lengkap,
 * pemeriksaan dilewati (fail-open) sehingga situs tetap berjalan.
 */

declare(strict_types=1);

const TURNSTILE_VERIF = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

function turnstile_site(): string
{
    return trim(settings_get('turnstile_site'));
}

function turnstile_secret(): string
{
    return trim(settings_get('turnstile_secret'));
}

/** Turnstile siap dipakai: diaktifkan dan kedua kunci terisi. */
function turnstile_aktif(): bool
{
    return settings_get('turnstile_aktif') === '1'
        && turnstile_site() !== ''
        && turnstile_secret() !== '';
}

/** Skrip API Turnstile (dimuat sekali per halaman, hanya bila diperlukan). */
function turnstile_skrip(): string
{
    if (!turnstile_aktif()) {
        return '';
    }
    return '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
}

/**
 * Widget Turnstile. Diletakkan di dalam <form> agar token ikut terkirim.
 * data-theme="auto" mengikuti preferensi terang/gelap perangkat pengunjung.
 */
function turnstile_widget(string $kelas = 'ts-wrap'): string
{
    if (!turnstile_aktif()) {
        return '';
    }
    return '<div class="' . e($kelas) . '">'
        . '<div class="cf-turnstile"'
        . ' data-sitekey="' . e(turnstile_site()) . '"'
        . ' data-theme="auto"'
        . ' data-language="id"'
        . ' data-size="flexible"></div>'
        . '</div>';
}

/** @return array{ok: bool, codes: list<string>, network: bool, err: string} */
function turnstile_siteverify(string $token): array
{
    $body = [
        'secret'   => turnstile_secret(),
        'response' => $token,
    ];
    $ip = client_ip();
    if ($ip !== '') {
        $body['remoteip'] = $ip;
    }
    $payload = http_build_query($body);

    $raw = '';
    $err = '';
    if (function_exists('curl_init')) {
        $ch = curl_init(TURNSTILE_VERIF);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $res = curl_exec($ch);
        if ($res === false) {
            $err = (string) curl_error($ch);
        } else {
            $raw = (string) $res;
        }
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content'       => $payload,
            'timeout'       => 8,
            'ignore_errors' => true,
        ]]);
        $res = @file_get_contents(TURNSTILE_VERIF, false, $ctx);
        if ($res === false) {
            $err = 'koneksi gagal';
        } else {
            $raw = (string) $res;
        }
    }

    if ($err !== '' || $raw === '') {
        return ['ok' => false, 'codes' => [], 'network' => true, 'err' => $err !== '' ? $err : 'balasan kosong'];
    }

    $j = json_decode($raw, true);
    if (!is_array($j)) {
        return ['ok' => false, 'codes' => [], 'network' => true, 'err' => 'balasan bukan JSON'];
    }
    $codes = array_values(array_filter(array_map('strval', (array) ($j['error-codes'] ?? []))));
    return ['ok' => !empty($j['success']), 'codes' => $codes, 'network' => false, 'err' => ''];
}

/**
 * Periksa token dari formulir. Mengembalikan ['ok' => bool, 'error' => pesan].
 * Bila fitur tidak aktif, selalu lolos.
 *
 * @return array{ok: bool, error: string}
 */
function turnstile_periksa(?string $token = null): array
{
    if (!turnstile_aktif()) {
        return ['ok' => true, 'error' => ''];
    }
    if ($token === null) {
        $token = (string) ($_POST['cf-turnstile-response'] ?? '');
    }
    $token = trim($token);
    if ($token === '' || strlen($token) > 4096) {
        return ['ok' => false, 'error' => 'Selesaikan verifikasi keamanan (Turnstile) lebih dulu, lalu kirim lagi.'];
    }

    $r = turnstile_siteverify($token);
    if ($r['network']) {
        error_log('[bisauntung] Turnstile siteverify gagal: ' . $r['err']);
        return ['ok' => false, 'error' => 'Layanan verifikasi keamanan belum bisa dihubungi. Coba lagi sebentar lagi.'];
    }
    if ($r['ok']) {
        return ['ok' => true, 'error' => ''];
    }
    if (in_array('invalid-input-secret', $r['codes'], true) || in_array('missing-input-secret', $r['codes'], true)) {
        error_log('[bisauntung] Turnstile: secret key ditolak Cloudflare.');
        return ['ok' => false, 'error' => 'Verifikasi keamanan belum diatur dengan benar. Hubungi pengelola situs.'];
    }
    return ['ok' => false, 'error' => 'Verifikasi keamanan tidak sah atau sudah kedaluwarsa. Ulangi verifikasi lalu kirim lagi.'];
}

/**
 * Uji kunci dari panel tanpa token asli: token palsu selalu ditolak, tetapi
 * jenis penolakannya menunjukkan apakah secret key dikenali Cloudflare.
 *
 * @return array{ok: bool, pesan: string}
 */
function turnstile_tes(): array
{
    if (turnstile_site() === '' || turnstile_secret() === '') {
        return ['ok' => false, 'pesan' => 'Isi site key dan secret key lebih dulu.'];
    }
    $r = turnstile_siteverify('uji-' . bin2hex(random_bytes(8)));
    if ($r['network']) {
        return ['ok' => false, 'pesan' => 'Tidak dapat menghubungi Cloudflare: ' . $r['err']];
    }
    if ($r['ok']) {
        return ['ok' => true, 'pesan' => 'Secret key dikenali Cloudflare (kunci uji yang selalu lolos). Site key tetap perlu dicoba dari formulir publik.'];
    }
    $tolakKunci = ['invalid-input-secret', 'missing-input-secret'];
    $tokenSalah = ['invalid-input-response', 'timeout-or-duplicate', 'bad-request'];
    if (array_intersect($r['codes'], $tolakKunci)) {
        return ['ok' => false, 'pesan' => 'Secret key ditolak Cloudflare. Periksa kembali kunci dari dashboard.'];
    }
    if (array_intersect($r['codes'], $tokenSalah)) {
        return ['ok' => true, 'pesan' => 'Secret key dikenali Cloudflare. Widget belum bisa diuji dari panel — coba dari halaman checkout setelah fitur diaktifkan.'];
    }
    return ['ok' => false, 'pesan' => 'Jawaban Cloudflare tidak dikenal: ' . implode(', ', $r['codes'])];
}
