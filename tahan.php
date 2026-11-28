<?php
/** BisaUntung.com — tahan / lepas nomor kupon pilihan pembeli (dipanggil JS halaman produk). */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$jawab = static function (array $d, int $kode = 200): never {
    http_response_code($kode);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    $jawab(['ok' => false, 'error' => 'Metode tidak didukung.'], 405);
}
if (!csrf_ok()) {
    $jawab(['ok' => false, 'error' => 'Sesi kedaluwarsa. Muat ulang halaman.'], 403);
}
$p = produk_get((string) ($_POST['p'] ?? ''));
if (!$p) {
    $jawab(['ok' => false, 'error' => 'Produk tidak ditemukan.'], 404);
}
try {
    $res = tahan_ubah($p, (int) ($_POST['nomor'] ?? 0), ($_POST['aksi'] ?? '') !== 'lepas', tahan_token(), (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $res['terpakai'] = array_values(array_diff(range(1, (int) $p['jumlah_kupon']), kupon_bebas($p), $res['saya']));
} catch (Throwable $e) {
    error_log('[bisauntung] tahan nomor gagal: ' . $e->getMessage());
    $jawab(['ok' => false, 'error' => 'Nomor belum bisa ditahan. Coba lagi sebentar.', 'saya' => []], 500);
}
$jawab($res);
