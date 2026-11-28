<?php
/**
 * BisaUntung.com — pemicu proses undian terjadwal.
 *
 * Pasang di aaPanel → Cron (tiap 1 menit), salah satu:
 *   php /www/wwwroot/<situs>/cron.php
 *   curl -s "https://<domain>/cron.php?token=<token dari panel → Pengaturan>"
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

if (PHP_SAPI !== 'cli') {
    $kirim = (string) ($_GET['token'] ?? '');
    if ($kirim === '' || !hash_equals(cron_token(), $kirim)) {
        http_response_code(403);
        exit('Token salah.');
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
}

pesanan_kedaluwarsa();
$catat = giveaway_cron_ringan(true);
$antre = notif_proses(20);
echo date('Y-m-d H:i:s') . ' · ' . ($catat ? implode("\n", $catat) : 'tidak ada yang perlu diproses') . "\n";
echo 'notifikasi WhatsApp: ' . (int) $antre['terkirim'] . ' terkirim, ' . (int) $antre['tertunda'] . ' tertunda, ' . (int) $antre['gagal'] . " gagal\n";
