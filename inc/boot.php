<?php
/** Pemuatan awal semua halaman: konfigurasi, helper, data, auth, media, UI. */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/beacon.php';
require_once __DIR__ . '/fonnte.php';
require_once __DIR__ . '/tpl.php';
require_once __DIR__ . '/notif.php';
require_once __DIR__ . '/otp.php';
require_once __DIR__ . '/crm.php';
require_once __DIR__ . '/giveaway.php';
require_once __DIR__ . '/seed.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/slider.php';
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/suipay.php';
require_once __DIR__ . '/turnstile.php';

start_session();
if (!db_skema_siap()) {
    db_gagal('Skema database belum dipasang atau belum dimigrasi. Jalankan: php tools/migrasi.php');
}
// Lepas kupon dari pesanan yang lewat batas bayar tanpa bukti transfer.
try {
    pesanan_kedaluwarsa();
} catch (Throwable $e) {
    error_log('[bisauntung] pembatalan otomatis gagal: ' . $e->getMessage());
}
// Proses undian terjadwal (tutup saat waktu habis, undi otomatis, gagal, buka ulang).
try {
    if (basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) !== 'cron.php') {
        giveaway_cron_ringan();
        // Kirim antrean notifikasi WhatsApp (paling sering sekali per menit).
        notif_cron_ringan();
    }
} catch (Throwable $e) {
    error_log('[bisauntung] proses undian otomatis gagal: ' . $e->getMessage());
}
