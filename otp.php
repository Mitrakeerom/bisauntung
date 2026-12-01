<?php
/**
 * BisaUntung.com — endpoint OTP WhatsApp (kirim & periksa kode).
 *
 * Dipakai dua cara:
 *  - AJAX (fetch) → balasan JSON, dipakai app.js di halaman checkout/lacak.
 *  - Form biasa (tanpa JavaScript) → kembali ke halaman asal dengan pesan flash.
 * Hanya menerima POST dan wajib membawa token CSRF dari formulir.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Metode tidak diizinkan.');
}

$mintaJson = str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
    || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

/** Hanya path relatif internal yang boleh dijadikan tujuan kembali. */
function otp_kembali(string $to): string
{
    $to = trim($to);
    if ($to === '' || strlen($to) > 300) {
        return 'index.php';
    }
    if (!preg_match('#^[A-Za-z0-9._/?=&%+~-]+$#', $to) || str_starts_with($to, '//') || str_contains($to, ':')) {
        return 'index.php';
    }
    return $to;
}

function otp_jawab(bool $json, array $hasil, string $kembali): never
{
    $hasil += ['ok' => false, 'error' => '', 'pesan' => '', 'sisa' => 0, 'kedaluwarsa' => 0];

    if ($json) {
        http_response_code(!empty($hasil['ok']) ? 200 : 400);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode([
            'ok'          => !empty($hasil['ok']),
            'error'       => (string) $hasil['error'],
            'pesan'       => (string) $hasil['pesan'],
            'sisa'        => (int) $hasil['sisa'],
            'kedaluwarsa' => (int) $hasil['kedaluwarsa'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if (!empty($hasil['ok'])) {
        flash_set('ok', (string) ($hasil['pesan'] !== '' ? $hasil['pesan'] : 'Kode OTP dikirim.'));
    } else {
        flash_set('bad', (string) ($hasil['error'] !== '' ? $hasil['error'] : 'Permintaan OTP gagal.'));
    }
    redirect($kembali);
}

$perkara = (string) ($_POST['perkara'] ?? 'pesan');
$perkara = isset(OTP_PERKARA[$perkara]) ? $perkara : 'pesan';
$aksi    = (string) ($_POST['aksi'] ?? '');
$wa      = (string) ($_POST['wa'] ?? '');
$kode    = (string) ($_POST['otp_kode'] ?? $_POST['kode_otp'] ?? '');
$kembali = otp_kembali((string) ($_POST['kembali'] ?? 'index.php'));

if (!csrf_ok()) {
    otp_jawab($mintaJson, ['ok' => false, 'error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.'], $kembali);
}

switch ($aksi) {
    case 'kirim':
        // Verifikasi keamanan Cloudflare Turnstile (bila diaktifkan pengelola).
        $tsOtp = turnstile_periksa();
        if (!$tsOtp['ok']) {
            otp_jawab($mintaJson, ['ok' => false, 'error' => (string) $tsOtp['error']], $kembali);
        }
        // Simpan isian formulir agar pembeli tidak perlu mengetik ulang setelah redirect (tanpa JS).
        if (!$mintaJson) {
            old_set($_POST);
        }
        $hasil = otp_kirim($wa, $perkara);
        break;

    case 'cek':
        $hasil = otp_cek($wa, $kode, $perkara);
        break;

    default:
        $hasil = ['ok' => false, 'error' => 'Aksi tidak dikenal.'];
}

otp_jawab($mintaJson, $hasil, $kembali);