<?php
/**
 * Unggah berkas (foto produk, bukti transfer) ke proxy media platform.
 *
 * Token media dibaca dari `.vibecoder-media-token` di folder aplikasi dan HANYA
 * dipakai di sisi server — tidak pernah dicetak ke HTML/JS.
 */

declare(strict_types=1);

const MEDIA_UPLOAD_ENDPOINT = 'http://127.0.0.1:4310/api/app-media/upload';
const MEDIA_IMG_EXT  = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
const MEDIA_DOC_EXT  = ['pdf'];
const MEDIA_MAX_IMG  = 15 * 1024 * 1024;
const MEDIA_MAX_DOC  = 50 * 1024 * 1024;

/** Batas unggah efektif PHP saat ini (byte). */
function media_php_limit(): int
{
    $parse = static function (string $v): int {
        $v = trim($v);
        if ($v === '' || $v === '-1') {
            return PHP_INT_MAX;
        }
        $unit = strtolower(substr($v, -1));
        $num  = (float) $v;
        return (int) match ($unit) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => $num,
        };
    };
    return min($parse((string) ini_get('upload_max_filesize')), $parse((string) ini_get('post_max_size')));
}

function media_limit_text(): string
{
    $lim = media_php_limit();
    if ($lim === PHP_INT_MAX) {
        return '15 MB';
    }
    return $lim >= 1024 * 1024 ? round($lim / 1024 / 1024, 1) . ' MB' : round($lim / 1024) . ' KB';
}

function media_file_selected(?array $file): bool
{
    return is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

/**
 * Unggah satu berkas.
 * @param array{tmp_name?:string,name?:string,error?:int,size?:int} $file
 * @param bool $bolehPdf bukti transfer boleh berupa PDF
 * @return array{ok:bool,url?:string,error?:string}
 */
function media_upload(array $file, bool $bolehPdf = false): array
{
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        $map = [
            UPLOAD_ERR_INI_SIZE   => 'Ukuran berkas melebihi batas server (' . media_limit_text() . '). Kecilkan dulu berkasnya.',
            UPLOAD_ERR_FORM_SIZE  => 'Ukuran berkas melebihi batas formulir.',
            UPLOAD_ERR_PARTIAL    => 'Unggahan terputus, silakan coba lagi.',
            UPLOAD_ERR_NO_FILE    => 'Tidak ada berkas yang dipilih.',
            UPLOAD_ERR_NO_TMP_DIR => 'Server tidak memiliki folder sementara.',
            UPLOAD_ERR_CANT_WRITE => 'Server gagal menyimpan berkas sementara.',
            UPLOAD_ERR_EXTENSION  => 'Unggahan dihentikan oleh ekstensi PHP.',
        ];
        return ['ok' => false, 'error' => $map[$err] ?? ('Gagal mengunggah (kode ' . $err . ').')];
    }

    $tmp  = (string) ($file['tmp_name'] ?? '');
    $name = (string) ($file['name'] ?? 'berkas.jpg');
    if ($tmp === '' || !is_file($tmp)) {
        return ['ok' => false, 'error' => 'Berkas sementara tidak ditemukan.'];
    }
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $izin = $bolehPdf ? array_merge(MEDIA_IMG_EXT, MEDIA_DOC_EXT) : MEDIA_IMG_EXT;
    if (!in_array($ext, $izin, true)) {
        return ['ok' => false, 'error' => $bolehPdf
            ? 'Berkas harus berupa gambar JPG/PNG/WEBP/GIF atau PDF.'
            : 'Foto harus berformat JPG, PNG, WEBP, atau GIF.'];
    }
    $size = (int) filesize($tmp);
    if ($size <= 0) {
        return ['ok' => false, 'error' => 'Berkas kosong.'];
    }
    $max = in_array($ext, MEDIA_DOC_EXT, true) ? MEDIA_MAX_DOC : MEDIA_MAX_IMG;
    if ($size > $max) {
        return ['ok' => false, 'error' => 'Ukuran berkas melebihi ' . ($max / 1024 / 1024) . ' MB.'];
    }
    // Berkas gambar harus benar-benar gambar (kecuali SVG yang tidak didukung di sini).
    if (in_array($ext, MEDIA_IMG_EXT, true)) {
        $info = @getimagesize($tmp);
        if (!is_array($info) || empty($info[0])) {
            return ['ok' => false, 'error' => 'Berkas itu bukan gambar yang sah.'];
        }
    }

    $tokenFile = __DIR__ . '/../.vibecoder-media-token';
    $token = is_file($tokenFile) ? trim((string) @file_get_contents($tokenFile)) : '';
    if ($token === '') {
        return ['ok' => false, 'error' => 'Layanan unggah belum siap di server ini. Coba lagi setelah situs terbit, atau hubungi pengelola.'];
    }

    $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', $name) ?? ('berkas.' . $ext);
    $url      = MEDIA_UPLOAD_ENDPOINT . '?filename=' . rawurlencode($safeName);
    $body     = (string) @file_get_contents($tmp);
    if ($body === '') {
        return ['ok' => false, 'error' => 'Gagal membaca berkas.'];
    }

    $ctx = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "X-App-Media-Token: {$token}\r\n"
                . "Content-Type: application/octet-stream\r\n"
                . 'Content-Length: ' . strlen($body) . "\r\n",
            'content'       => $body,
            'timeout'       => 120,
            'ignore_errors' => true,
        ],
    ]);
    $raw  = @file_get_contents($url, false, $ctx);
    $code = 0;
    $hdr  = http_get_last_response_headers() ?? []; // PHP >= 8.4
    if (isset($hdr[0]) && preg_match('#\s(\d{3})\s#', (string) $hdr[0], $m)) {
        $code = (int) $m[1];
    }
    if ($raw === false) {
        return ['ok' => false, 'error' => 'Gagal menghubungi layanan unggah (HTTP ' . $code . ').'];
    }
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        return ['ok' => false, 'error' => 'Respons layanan unggah tidak dikenali.'];
    }
    if (empty($json['ok']) || empty($json['url'])) {
        $msg = (string) ($json['message'] ?? $json['error'] ?? 'Unggahan ditolak layanan media.');
        return ['ok' => false, 'error' => $msg];
    }
    return ['ok' => true, 'url' => (string) $json['url']];
}

/**
 * Ubah $_FILES bertingkat (name[]) menjadi daftar berkas tunggal.
 * @return list<array{name:string,type:string,tmp_name:string,error:int,size:int}>
 */
function media_files(array $files, string $key): array
{
    if (!isset($files[$key]) || !is_array($files[$key]['name'] ?? null)) {
        return [];
    }
    $out = [];
    foreach (array_keys($files[$key]['name']) as $i) {
        $out[] = [
            'name'     => (string) $files[$key]['name'][$i],
            'type'     => (string) ($files[$key]['type'][$i] ?? ''),
            'tmp_name' => (string) ($files[$key]['tmp_name'][$i] ?? ''),
            'error'    => (int) ($files[$key]['error'][$i] ?? UPLOAD_ERR_NO_FILE),
            'size'     => (int) ($files[$key]['size'][$i] ?? 0),
        ];
    }
    return $out;
}
