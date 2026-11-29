<?php
/**
 * BisaUntung.com — integrasi payment gateway SUI PAY (https://suipay.space/docs).
 *
 * Alur:
 *  1. Pembeli memilih metode (QRIS / Virtual Account / e-wallet) di halaman pembayaran.
 *  2. suipay_buat() memanggil POST /payin dan menyimpan tagihan di tabel `pembayaran`.
 *  3. SUI PAY mengirim webhook ke suipay-callback.php; signature diverifikasi dengan Webhook Signing Secret,
 *     lalu pesanan otomatis berstatus "dibayar" (sah, ikut undian).
 *  4. Cadangan bila webhook terlewat: suipay_cek() memanggil POST /query-order.
 *
 * API key & Webhook Signing Secret disimpan di tabel settings (diisi lewat panel → Pengaturan),
 * tidak pernah dikirim ke browser.
 */

declare(strict_types=1);

const SUIPAY_BASE    = 'https://api.suipay.space/api/merchant';
const SUIPAY_MIN     = 10000;   // nominal minimum payin (IDR)
const SUIPAY_CEK_DET = 20;      // jeda minimal (detik) cek status otomatis saat halaman dibuka
const SUIPAY_TAGIHAN_JAM = 24;  // selama ini tagihan dianggap masih bisa dibayar (pesanan tidak dibatalkan otomatis)
const SUIPAY_MAKS_TAGIHAN = 5;  // maksimal tagihan baru per pesanan per jam

/** Potong teks UTF-8 tanpa mbstring (tidak tersedia di runtime ini). */
function suipay_potong(string $s, int $n): string
{
    if (preg_match('/^.{0,' . max(0, $n) . '}/us', $s, $m)) {
        return $m[0];
    }
    return substr($s, 0, $n);
}

/** Metode yang didukung: kode => [pay_method, bank_code, label, jenis]. */
const SUIPAY_METODE = [
    'QRIS'         => ['ID_QRIS', 'QRIS', 'QRIS (semua bank & e-wallet)', 'qris'],
    'VA_BCA'       => ['ID_VA', 'BCA', 'Virtual Account BCA', 'va'],
    'VA_BRI'       => ['ID_VA', 'BRI', 'Virtual Account BRI', 'va'],
    'VA_MANDIRI'   => ['ID_VA', 'MANDIRI', 'Virtual Account Mandiri', 'va'],
    'VA_BNI'       => ['ID_VA', 'BNI', 'Virtual Account BNI', 'va'],
    'VA_BSI'       => ['ID_VA', 'BSI', 'Virtual Account BSI', 'va'],
    'VA_PERMATA'   => ['ID_VA', 'PERMATA', 'Virtual Account Permata', 'va'],
    'VA_CIMB'      => ['ID_VA', 'CIMB', 'Virtual Account CIMB Niaga', 'va'],
    'VA_DANAMON'   => ['ID_VA', 'DANAMON', 'Virtual Account Danamon', 'va'],
    'VA_OCBC'      => ['ID_VA', 'OCBC', 'Virtual Account OCBC', 'va'],
    'VA_HANA'      => ['ID_VA', 'HANA', 'Virtual Account Hana', 'va'],
    'GOPAY'        => ['ID_GOPAY', 'GOPAY', 'GoPay', 'ewallet'],
    'OVO'          => ['ID_OVO', 'OVO', 'OVO', 'ewallet'],
    'DANA'         => ['ID_DANA', 'DANA', 'DANA', 'ewallet'],
    'SHOPEEPAY'    => ['ID_SHOPEEPAY', 'SHOPEEPAY', 'ShopeePay', 'ewallet'],
    'LINKAJA'      => ['ID_LINKAJA', 'LINKAJA', 'LinkAja', 'ewallet'],
];

/** Metode bawaan saat pertama diaktifkan. */
const SUIPAY_METODE_DEF = ['QRIS', 'VA_BCA', 'VA_BRI', 'VA_MANDIRI', 'VA_BNI', 'DANA', 'SHOPEEPAY'];

/* =========================== pengaturan =========================== */

function suipay_api_key(): string
{
    return settings_get('suipay_api_key');
}

function suipay_webhook_secret(): string
{
    return settings_get('suipay_webhook_secret');
}

/** Gateway siap dipakai: diaktifkan dan kredensial lengkap. */
function suipay_aktif(): bool
{
    return settings_get('suipay_aktif') === '1' && suipay_api_key() !== '' && suipay_webhook_secret() !== '';
}

/** @return list<string> kode metode yang diaktifkan pengelola */
function suipay_metode_aktif(): array
{
    $raw = settings_get('suipay_metode');
    $out = [];
    foreach ($raw === '' ? SUIPAY_METODE_DEF : explode(',', $raw) as $k) {
        $k = trim($k);
        if (isset(SUIPAY_METODE[$k])) {
            $out[] = $k;
        }
    }
    return $out;
}

/** URL dasar situs (https://domain/subpath) — dari pengaturan, atau ditebak dari permintaan. */
function situs_url(): string
{
    $set = rtrim(settings_get('site_url'), '/');
    if ($set !== '') {
        return $set;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?? 'localhost';
    $dir  = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

function suipay_callback_url(): string
{
    return situs_url() . '/suipay-callback.php';
}

/* =========================== tabel pembayaran =========================== */

/** Tabel pembayaran sudah pernah dibuat? (ditandai di settings, supaya tidak ada DDL di setiap permintaan) */
function suipay_tabel_ada(): bool
{
    return settings_get('suipay_tabel') === '1';
}

/** Buat tabel pembayaran bila belum ada — hanya saat tagihan pertama dibuat (tidak perlu migrasi). */
function suipay_tabel(): void
{
    static $siap = false;
    if ($siap || suipay_tabel_ada()) {
        $siap = true;
        return;
    }
    db()->exec('CREATE TABLE IF NOT EXISTS ' . t('pembayaran') . ' (
        `ref` VARCHAR(64) NOT NULL,
        `pesanan_id` VARCHAR(24) NOT NULL,
        `kode` VARCHAR(40) NOT NULL DEFAULT \'\',
        `metode` VARCHAR(20) NOT NULL DEFAULT \'\',
        `amount` BIGINT NOT NULL DEFAULT 0,
        `real_amount` BIGINT NOT NULL DEFAULT 0,
        `status` VARCHAR(12) NOT NULL DEFAULT \'pending\',
        `order_status` INT NOT NULL DEFAULT 0,
        `trx_id` VARCHAR(80) NOT NULL DEFAULT \'\',
        `qris` TEXT NOT NULL,
        `link` VARCHAR(1000) NOT NULL DEFAULT \'\',
        `catatan` VARCHAR(255) NOT NULL DEFAULT \'\',
        `created_at` DATETIME NOT NULL,
        `updated_at` DATETIME NOT NULL,
        `checked_at` DATETIME NULL DEFAULT NULL,
        PRIMARY KEY (`ref`),
        KEY `pesanan` (`pesanan_id`, `created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    settings_set(['suipay_tabel' => '1']);
    $siap = true;
}

function suipay_get(string $ref, bool $kunci = false): ?array
{
    if (!suipay_tabel_ada()) {
        return null;
    }
    return db_one('SELECT * FROM ' . t('pembayaran') . ' WHERE `ref` = ?' . ($kunci ? ' FOR UPDATE' : ''), [$ref]);
}

/** Tagihan gateway terakhir milik satu pesanan (atau null). */
function suipay_terakhir(string $pesananId): ?array
{
    if (!suipay_tabel_ada()) {
        return null;
    }
    return db_one('SELECT * FROM ' . t('pembayaran') . ' WHERE `pesanan_id` = ? ORDER BY `created_at` DESC LIMIT 1', [$pesananId]);
}

/** @return list<array> semua tagihan gateway milik satu pesanan, terbaru dulu */
function suipay_riwayat(string $pesananId): array
{
    if (!suipay_tabel_ada()) {
        return [];
    }
    return db_all('SELECT * FROM ' . t('pembayaran') . ' WHERE `pesanan_id` = ? ORDER BY `created_at` DESC', [$pesananId]);
}

/** @return list<array> tagihan "pending" yang masih mungkin dibayar, terbaru dulu */
function suipay_pending(string $pesananId): array
{
    if (!suipay_tabel_ada()) {
        return [];
    }
    return db_all(
        'SELECT * FROM ' . t('pembayaran') . ' WHERE `pesanan_id` = ? AND `status` = ? AND `created_at` > ? ORDER BY `created_at` DESC LIMIT 5',
        [$pesananId, 'pending', date('Y-m-d H:i:s', time() - 2 * SUIPAY_TAGIHAN_JAM * 3600)]
    );
}

/* =========================== HTTP =========================== */

/**
 * Panggil API SUI PAY.
 * @return array{ok:bool,http:int,data:array,error:string}
 */
function suipay_api(string $method, string $path, ?array $body = null, ?string $apiKey = null, int $timeout = 25): array
{
    $key = $apiKey ?? suipay_api_key();
    if ($key === '') {
        return ['ok' => false, 'http' => 0, 'data' => [], 'error' => 'API key SUI PAY belum diisi.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'http' => 0, 'data' => [], 'error' => 'Ekstensi PHP cURL tidak aktif di server.'];
    }
    $ch = curl_init(SUIPAY_BASE . $path);
    $headers = ['Accept: application/json', 'X-Api-Key: ' . $key];
    $opt = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        $opt[CURLOPT_POSTFIELDS] = (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    $opt[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opt);
    $raw  = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err  = curl_error($ch);

    if ($raw === false) {
        error_log('[bisauntung] SUI PAY ' . $path . ' gagal terhubung: ' . $err);
        return ['ok' => false, 'http' => 0, 'data' => [], 'error' => 'Gagal terhubung ke SUI PAY. Coba lagi sebentar lagi.'];
    }
    $data = json_decode((string) $raw, true);
    $data = is_array($data) ? $data : [];
    $kode = (int) ($data['status_code'] ?? $http);
    if ($http < 200 || $http >= 300 || ($kode !== 0 && ($kode < 200 || $kode >= 300))) {
        $pesan = (string) ($data['status_message'] ?? ('HTTP ' . $http));
        error_log('[bisauntung] SUI PAY ' . $path . ' ditolak (' . $http . '): ' . $pesan);
        return ['ok' => false, 'http' => $http, 'data' => $data, 'error' => 'SUI PAY: ' . $pesan];
    }
    return ['ok' => true, 'http' => $http, 'data' => $data, 'error' => ''];
}

/* =========================== buat tagihan =========================== */

/**
 * Buat (atau pakai ulang) tagihan gateway untuk satu pesanan.
 * @return array{ok:bool,row?:array,error?:string}
 */
function suipay_buat(array $o, string $metode): array
{
    if (!suipay_aktif()) {
        return ['ok' => false, 'error' => 'Pembayaran otomatis sedang tidak tersedia.'];
    }
    if (!in_array($metode, suipay_metode_aktif(), true)) {
        return ['ok' => false, 'error' => 'Metode pembayaran tidak tersedia.'];
    }
    if ($o['status'] !== 'menunggu') {
        return ['ok' => false, 'error' => 'Pesanan ini sudah tidak menunggu pembayaran.'];
    }
    if ((int) $o['total'] < SUIPAY_MIN) {
        return ['ok' => false, 'error' => 'Pembayaran otomatis minimal ' . rp(SUIPAY_MIN) . '. Silakan transfer manual.'];
    }
    // Tagihan baru hanya dalam batas waktu bayar pesanan, agar kupon tidak bisa ditahan terus-menerus.
    if (strtotime((string) $o['created_at']) + BATAS_BAYAR_JAM * 3600 < time()) {
        return ['ok' => false, 'error' => 'Batas waktu pembayaran pesanan ini sudah lewat. Hubungi pengelola atau buat pesanan baru.'];
    }

    // Pakai ulang tagihan yang masih berjalan dengan metode & nominal sama (hindari tagihan ganda).
    $lama = suipay_terakhir((string) $o['id']);
    if ($lama && $lama['status'] === 'pending' && $lama['metode'] === $metode && (int) $lama['amount'] === (int) $o['total']
        && ((string) $lama['qris'] !== '' || (string) $lama['link'] !== '')
        && strtotime((string) $lama['created_at']) > time() - 3600) {
        return ['ok' => true, 'row' => $lama];
    }
    // Batasi jumlah tagihan baru per pesanan.
    if ($lama && (int) db_val(
        'SELECT COUNT(*) FROM ' . t('pembayaran') . ' WHERE `pesanan_id` = ? AND `created_at` > ?',
        [$o['id'], date('Y-m-d H:i:s', time() - 3600)]
    ) >= SUIPAY_MAKS_TAGIHAN) {
        return ['ok' => false, 'error' => 'Terlalu banyak tagihan dibuat untuk pesanan ini. Selesaikan tagihan yang ada atau coba lagi satu jam lagi.'];
    }
    if (settings_get('site_url') === '') {
        return ['ok' => false, 'error' => 'Pembayaran otomatis belum siap (alamat situs belum diatur pengelola).'];
    }
    suipay_tabel();

    [$payMethod, $bankCode, $label] = SUIPAY_METODE[$metode];
    $ref = substr((string) $o['kode'], 0, 40) . '-' . bin2hex(random_bytes(4));
    $hp  = wa_normal((string) $o['wa']);
    $body = [
        'order_id'     => $ref,
        'amount'       => (int) $o['total'],
        'currency'     => 'IDR',
        'pay_method'   => $payMethod,
        'bank_code'    => $bankCode,
        'customer'     => array_filter([
            'name'  => suipay_potong(trim((string) $o['nama']) !== '' ? trim((string) $o['nama']) : 'Pembeli', 60),
            'phone' => preg_match('/^08\d{7,13}$/', $hp) ? $hp : null,
        ]),
        'callback_url' => suipay_callback_url(),
        'return_url'   => situs_url() . '/bayar.php?kode=' . rawurlencode((string) $o['kode']),
        'description'  => 'Pesanan ' . $o['kode'] . ' - ' . suipay_potong((string) $o['produk_nama'], 60),
    ];
    $res = suipay_api('POST', '/payin', $body);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => $res['error']];
    }
    $d    = $res['data'];
    $link = (string) ($d['payment_link'] ?? '');
    if ($link === '' && isset($d['actions'][0]['url'])) {
        $link = (string) $d['actions'][0]['url'];
    }
    if ($link !== '' && !preg_match('#^https://#i', $link)) {
        $link = '';
    }
    $qris = (string) ($d['qris_content'] ?? '');
    if ($qris === '' && $link === '') {
        return ['ok' => false, 'error' => 'SUI PAY tidak mengembalikan instruksi pembayaran. Coba metode lain.'];
    }
    $now = date('Y-m-d H:i:s');
    suipay_tabel();
    db_run(
        'INSERT INTO ' . t('pembayaran') . ' (`ref`, `pesanan_id`, `kode`, `metode`, `amount`, `status`, `trx_id`, `qris`, `link`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$ref, $o['id'], $o['kode'], $metode, (int) $o['total'], 'pending', suipay_potong((string) ($d['transaction_id'] ?? ''), 80), $qris, suipay_potong($link, 1000), $now, $now]
    );
    log_add('pembayaran', 'Tagihan SUI PAY ' . $ref . ' (' . $label . ') dibuat untuk ' . $o['kode'] . ' · ' . rp((int) $o['total']));
    return ['ok' => true, 'row' => suipay_get($ref)];
}

/* =========================== status & webhook =========================== */

/** Kelompok status SUI PAY: 2/3 sukses, -1/-2/-3 gagal, lainnya pending. */
function suipay_kelompok(int $orderStatus): string
{
    if ($orderStatus === 2 || $orderStatus === 3) {
        return 'sukses';
    }
    if (in_array($orderStatus, [-1, -2, -3], true)) {
        return 'gagal';
    }
    return 'pending';
}

/**
 * Terapkan status dari webhook / query-order ke tagihan & pesanan. Aman dipanggil berulang (idempoten).
 * @return array{ok:bool,pesan:string}
 */
function suipay_terapkan(string $ref, int $orderStatus, int $realAmount): array
{
    if (!suipay_tabel_ada()) {
        return ['ok' => false, 'level' => 'bad', 'pesan' => 'Tagihan ' . $ref . ' tidak dikenal.'];
    }
    $kel = suipay_kelompok($orderStatus);

    // Semua langkah dalam satu transaksi: bila ada yang gagal, tagihan tetap "pending" sehingga
    // webhook yang dikirim ulang / cek status berikutnya memprosesnya lagi. Urutan kunci:
    // pembayaran → produk → pesanan (sama dengan pesanan_set_status: produk → pesanan).
    return db_tx(static function () use ($ref, $orderStatus, $realAmount, $kel): array {
        $now = date('Y-m-d H:i:s');
        $pay = suipay_get($ref, true);
        if (!$pay) {
            return ['ok' => false, 'level' => 'bad', 'pesan' => 'Tagihan ' . $ref . ' tidak dikenal.'];
        }
        if ($pay['status'] === 'sukses') {
            return ['ok' => true, 'level' => 'ok', 'pesan' => 'Pembayaran sudah tercatat lunas.'];
        }
        $catat = static function (string $status, string $catatan = '') use ($ref, $orderStatus, $realAmount, $now): void {
            db_run(
                'UPDATE ' . t('pembayaran') . ' SET `status` = ?, `order_status` = ?, `real_amount` = ?, `catatan` = IF(? = \'\', `catatan`, ?), `updated_at` = ?, `checked_at` = ? WHERE `ref` = ?',
                [$status, $orderStatus, max(0, $realAmount), $catatan, suipay_potong($catatan, 255), $now, $now, $ref]
            );
        };

        if ($kel !== 'sukses') {
            $catat($kel);
            if ($kel === 'gagal') {
                if ($pay['status'] !== 'gagal') {
                    log_add('pembayaran', 'Tagihan SUI PAY ' . $ref . ' gagal/kedaluwarsa (status ' . $orderStatus . ')');
                }
                return ['ok' => true, 'level' => 'bad', 'pesan' => 'Tagihan gagal atau kedaluwarsa. Silakan buat tagihan baru.'];
            }
            return ['ok' => true, 'level' => 'info', 'pesan' => 'Pembayaran belum diterima.'];
        }

        // ---- lunas di gateway ----
        $bayar = $realAmount > 0 ? $realAmount : (int) $pay['amount'];
        $pid   = (string) (db_val('SELECT `produk_id` FROM ' . t('pesanan') . ' WHERE `id` = ?', [(string) $pay['pesanan_id']]) ?? '');
        if ($pid !== '') {
            db_one('SELECT `id` FROM ' . t('produk') . ' WHERE `id` = ? FOR UPDATE', [$pid]);
        }
        $r = db_one('SELECT * FROM ' . t('pesanan') . ' WHERE `id` = ? FOR UPDATE', [(string) $pay['pesanan_id']]);
        if (!$r) {
            $catat('sukses', 'Perlu refund: pesanan sudah dihapus');
            log_add('pembayaran', 'PERLU REFUND: dana ' . $ref . ' masuk (' . rp($bayar) . ') tetapi pesanannya sudah dihapus.');
            return ['ok' => true, 'level' => 'bad', 'pesan' => 'Pembayaran diterima, tetapi pesanan tidak ditemukan. Pengelola akan menghubungi Anda.'];
        }
        $o = pesanan_normalize(pesanan_dari_db($r));

        if ($bayar < (int) $pay['amount']) {
            $catat('sukses', 'Perlu dicek: dibayar ' . $bayar . ' dari ' . $pay['amount']);
            log_add('pembayaran', 'PERLU DICEK: ' . $o['kode'] . ' dibayar ' . rp($bayar) . ' via SUI PAY, kurang dari tagihan ' . rp((int) $pay['amount']) . '.');
            return ['ok' => true, 'level' => 'bad', 'pesan' => 'Nominal pembayaran kurang dari tagihan; pengelola akan memeriksa.'];
        }
        if (in_array($o['status'], STATUS_SAH, true)) {
            // Sudah sah lewat tagihan lain atau transfer manual → dana ini ganda.
            $catat('sukses', 'Pembayaran ganda — perlu refund');
            log_add('pembayaran', 'PERLU REFUND: ' . $o['kode'] . ' sudah sah, tetapi dibayar lagi ' . rp($bayar) . ' via SUI PAY (ref ' . $ref . ').');
            return ['ok' => true, 'level' => 'bad', 'pesan' => 'Pesanan ini sudah lunas sebelumnya. Pembayaran tambahan akan dikembalikan pengelola.'];
        }
        // Pesanan yang ditolak manual oleh pengelola (bukan pembatalan otomatis) tidak dihidupkan lagi.
        if ($o['status'] === 'ditolak' && !str_starts_with($o['catatan_admin'], 'Dibatalkan otomatis')) {
            $catat('sukses', 'Perlu refund: pesanan ditolak pengelola');
            log_add('pembayaran', 'PERLU REFUND: ' . $o['kode'] . ' ditolak pengelola, tetapi dibayar ' . rp($bayar) . ' via SUI PAY (ref ' . $ref . ').');
            return ['ok' => true, 'level' => 'bad', 'pesan' => 'Pesanan ini sudah ditolak. Pengelola akan menghubungi Anda untuk pengembalian dana.'];
        }

        // Pesanan yang dananya sudah dikembalikan tidak boleh hidup lagi lewat pembayaran baru.
        if ($o['status'] === 'refund') {
            $catat('sukses', 'Perlu dicek: pesanan sudah refund, dana masuk lagi');
            log_add('pembayaran', 'PERLU DICEK: ' . $o['kode'] . ' statusnya sudah refund, tetapi dibayar ' . rp($bayar) . ' via SUI PAY (ref ' . $ref . ').');
            return ['ok' => true, 'level' => 'bad', 'pesan' => 'Dana pesanan ini sudah dikembalikan. Pembayaran baru akan diperiksa pengelola.'];
        }

        $label   = SUIPAY_METODE[(string) $pay['metode']][2] ?? (string) $pay['metode'];
        $catatan = trim($o['catatan_admin'] . ($o['catatan_admin'] !== '' ? ' · ' : '') . 'Lunas otomatis via SUI PAY (' . $label . ') · ref ' . $ref);
        $res     = pesanan_set_status((string) $o['id'], 'dibayar', $catatan, $o['resi']);
        if (empty($res['ok'])) {
            // Mis. pesanan dibatalkan otomatis dan nomor kuponnya terlanjur dipakai pembeli lain.
            $catat('sukses', 'Perlu refund: ' . (string) $res['error']);
            log_add('pembayaran', 'PERLU REFUND: ' . $o['kode'] . ' lunas via SUI PAY (' . rp($bayar) . ') tetapi tidak bisa disahkan — ' . (string) $res['error']);
            return ['ok' => true, 'level' => 'bad', 'pesan' => 'Pembayaran diterima, tetapi pesanan tidak bisa diaktifkan lagi. Pengelola akan menghubungi Anda untuk pengembalian dana.'];
        }
        $catat('sukses');
        return ['ok' => true, 'level' => 'ok', 'pesan' => 'Pembayaran diterima. Kupon Anda sudah sah dan ikut undian.'];
    });
}

/**
 * Cek status tagihan yang masih berjalan lewat POST /query-order (cadangan bila webhook terlewat).
 * Semua tagihan pending pesanan itu ikut dicek — pembeli bisa saja membayar tagihan lama.
 * @return array{ok:bool,level:string,pesan:string}
 */
function suipay_cek(array $o, bool $paksa = true): array
{
    $list = suipay_pending((string) $o['id']);
    if (!$list) {
        return ['ok' => false, 'level' => 'info', 'pesan' => 'Tidak ada tagihan otomatis yang sedang berjalan.'];
    }
    $hasil = ['ok' => true, 'level' => 'info', 'pesan' => ''];
    // Cek otomatis saat halaman dibuka: hanya tagihan terbaru dengan batas waktu pendek, agar halaman tidak macet.
    if (!$paksa) {
        $list = array_slice($list, 0, 1);
    }
    foreach ($list as $pay) {
        if (!$paksa && $pay['checked_at'] !== null && strtotime((string) $pay['checked_at']) > time() - SUIPAY_CEK_DET) {
            continue;
        }
        db_run('UPDATE ' . t('pembayaran') . ' SET `checked_at` = ? WHERE `ref` = ?', [date('Y-m-d H:i:s'), $pay['ref']]);
        $res = suipay_api('POST', '/query-order', ['order_id' => (string) $pay['ref'], 'type' => 'payin'], null, $paksa ? 20 : 8);
        if (!$res['ok']) {
            $hasil = ['ok' => false, 'level' => 'bad', 'pesan' => $res['error']];
            if ($res['http'] === 0) {
                break; // SUI PAY tidak bisa dihubungi — jangan coba tagihan lain
            }
            continue;
        }
        $d = $res['data'];
        if ((string) ($d['order_id'] ?? $pay['ref']) !== (string) $pay['ref']) {
            continue;
        }
        $r = suipay_terapkan((string) $pay['ref'], (int) ($d['order_status'] ?? 0), (int) round((float) ($d['real_amount'] ?? 0)));
        // Hasil terpenting yang dilaporkan: lunas/masalah > belum dibayar.
        if ($r['level'] !== 'info' || $hasil['pesan'] === '') {
            $hasil = $r + ['level' => 'info'];
        }
        if ($r['level'] === 'ok') {
            break;
        }
    }
    return $hasil;
}

/* ---------------------- verifikasi signature webhook ---------------------- */

/** Nilai field → teks, meniru `${value}` JavaScript seperti contoh resmi SUI PAY. */
function suipay_teks($v): string
{
    if (is_bool($v)) {
        return $v ? 'true' : 'false';
    }
    if (is_float($v)) {
        // JS: 10000.0 → "10000", 0.1 → "0.1".
        if (is_finite($v) && floor($v) === $v && abs($v) < 1e21) {
            return number_format($v, 0, '.', '');
        }
        $lama = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        $s = var_export($v, true);
        ini_set('serialize_precision', (string) $lama);
        return $s;
    }
    if (is_array($v)) {
        // JS: array → "a,b", objek → "[object Object]".
        return array_is_list($v) ? implode(',', array_map('suipay_teks', $v)) : '[object Object]';
    }
    return (string) $v;
}

/** SHA-256 dari key1=value1&...&key=<secret> (tanpa field sign/kosong, urut key naik). */
function suipay_tanda(array $payload, string $secret): string
{
    unset($payload['sign']);
    $payload = array_filter($payload, static fn($v): bool => $v !== null && $v !== '');
    ksort($payload, SORT_STRING);
    $parts = [];
    foreach ($payload as $k => $v) {
        $parts[] = $k . '=' . suipay_teks($v);
    }
    $parts[] = 'key=' . $secret;
    return hash('sha256', implode('&', $parts));
}

function suipay_tanda_sah(array $payload, string $secret): bool
{
    $sign = strtolower(trim((string) ($payload['sign'] ?? '')));
    return $secret !== '' && $sign !== '' && hash_equals(suipay_tanda($payload, $secret), $sign);
}

/* =========================== saldo & penarikan (payout) =========================== */

const SUIPAY_PAYOUT_MIN  = 10000; // nominal minimum payout (IDR)
const SUIPAY_SALDO_DETIK = 60;    // umur cache saldo sebelum diambil ulang

/** Bank & e-wallet tujuan payout yang diterima SUI PAY: kode => label. */
const SUIPAY_BANK_PAYOUT = [
    'BCA'       => 'Bank BCA',
    'BRI'       => 'Bank BRI',
    'MANDIRI'   => 'Bank Mandiri',
    'BNI'       => 'Bank BNI 46',
    'BSI'       => 'BSI (Bank Syariah Indonesia)',
    'PERMATA'   => 'Bank Permata',
    'CIMB'      => 'Bank CIMB Niaga',
    'DANAMON'   => 'Bank Danamon',
    'OCBC'      => 'Bank OCBC NISP',
    'HANA'      => 'Bank Hana',
    'GOPAY'     => 'GoPay',
    'OVO'       => 'OVO',
    'DANA'      => 'DANA',
    'SHOPEEPAY' => 'ShopeePay',
    'LINKAJA'   => 'LinkAja',
];

/**
 * Saldo merchant (GET /balance). Di-cache singkat supaya panel tidak menembak API
 * setiap kali halaman dibuka; paksa = true untuk tombol "Muat ulang saldo".
 *
 * @return array{ok:bool,saldo:int,pending:int,beku:int,settlement:string,berikut:string,error:string,umur:int}
 */
function suipay_saldo(bool $paksa = false): array
{
    $kosong = [
        'ok' => false, 'saldo' => 0, 'pending' => 0, 'beku' => 0,
        'settlement' => '', 'berikut' => '', 'error' => '', 'umur' => 0,
    ];
    if (!suipay_aktif()) {
        return $kosong + ['error' => 'SUI PAY belum aktif.'];
    }

    $cache = json_decode(settings_get('suipay_saldo_cache'), true);
    if (!$paksa && is_array($cache) && isset($cache['at']) && time() - (int) $cache['at'] < SUIPAY_SALDO_DETIK) {
        return array_merge($kosong, [
            'ok'         => true,
            'saldo'      => (int) ($cache['saldo'] ?? 0),
            'pending'    => (int) ($cache['pending'] ?? 0),
            'beku'       => (int) ($cache['beku'] ?? 0),
            'settlement' => (string) ($cache['settlement'] ?? ''),
            'berikut'    => (string) ($cache['berikut'] ?? ''),
            'umur'       => time() - (int) $cache['at'],
        ]);
    }

    $res = suipay_api('GET', '/balance', null, null, 15);
    if (!$res['ok']) {
        return $kosong + ['error' => $res['error']];
    }
    $d = $res['data'];
    $isi = [
        'at'         => time(),
        'saldo'      => (int) round((float) ($d['available_balance'] ?? 0)),
        'pending'    => (int) round((float) ($d['pending_balance'] ?? 0)),
        'beku'       => (int) round((float) ($d['frozen_balance'] ?? 0)),
        'settlement' => (string) ($d['payout_settlement'] ?? ''),
        'berikut'    => (string) ($d['next_settlement_at'] ?? ''),
    ];
    settings_set(['suipay_saldo_cache' => (string) json_encode($isi)]);
    return array_merge($kosong, [
        'ok'         => true,
        'saldo'      => $isi['saldo'],
        'pending'    => $isi['pending'],
        'beku'       => $isi['beku'],
        'settlement' => $isi['settlement'],
        'berikut'    => $isi['berikut'],
        'umur'       => 0,
    ]);
}

/* ---------------- tabel penarikan ---------------- */

function suipay_tarik_tabel_ada(): bool
{
    return settings_get('suipay_tarik_tabel') === '1';
}

/** Dibuat saat penarikan pertama — sama polanya dengan tabel pembayaran. */
function suipay_tarik_tabel(): void
{
    static $siap = false;
    if ($siap || suipay_tarik_tabel_ada()) {
        $siap = true;
        return;
    }
    db()->exec('CREATE TABLE IF NOT EXISTS ' . t('withdraw') . ' (
        `ref` VARCHAR(64) NOT NULL,
        `nominal` BIGINT NOT NULL DEFAULT 0,
        `fee` BIGINT NOT NULL DEFAULT 0,
        `total` BIGINT NOT NULL DEFAULT 0,
        `bank` VARCHAR(20) NOT NULL DEFAULT \'\',
        `rekening` VARCHAR(40) NOT NULL DEFAULT \'\',
        `nama` VARCHAR(80) NOT NULL DEFAULT \'\',
        `telepon` VARCHAR(20) NOT NULL DEFAULT \'\',
        `status` VARCHAR(12) NOT NULL DEFAULT \'proses\',
        `order_status` INT NOT NULL DEFAULT 0,
        `trx_id` VARCHAR(80) NOT NULL DEFAULT \'\',
        `catatan` VARCHAR(255) NOT NULL DEFAULT \'\',
        `oleh` VARCHAR(40) NOT NULL DEFAULT \'\',
        `dibuat` DATETIME NOT NULL,
        `diubah` DATETIME NOT NULL,
        PRIMARY KEY (`ref`),
        KEY `waktu` (`dibuat`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    settings_set(['suipay_tarik_tabel' => '1']);
    $siap = true;
}

function suipay_tarik_ada(): bool
{
    return suipay_tarik_tabel_ada();
}

function suipay_tarik_get(string $ref): ?array
{
    if (!suipay_tarik_tabel_ada()) {
        return null;
    }
    return db_one('SELECT * FROM ' . t('withdraw') . ' WHERE `ref` = ?', [$ref]);
}

/** @return list<array> penarikan terbaru dulu */
function suipay_tarik_all(int $limit = 50): array
{
    if (!suipay_tarik_tabel_ada()) {
        return [];
    }
    $limit = max(1, min(200, $limit));
    return db_all('SELECT * FROM ' . t('withdraw') . ' ORDER BY `dibuat` DESC LIMIT ' . $limit);
}

function suipay_tarik_ringkas(): array
{
    if (!suipay_tarik_tabel_ada()) {
        return ['proses' => 0, 'sukses' => 0, 'nominal_sukses' => 0];
    }
    return [
        'proses'         => (int) db_val('SELECT COUNT(*) FROM ' . t('withdraw') . " WHERE `status` = 'proses'"),
        'sukses'         => (int) db_val('SELECT COUNT(*) FROM ' . t('withdraw') . " WHERE `status` = 'sukses'"),
        'nominal_sukses' => (int) db_val('SELECT COALESCE(SUM(`nominal`), 0) FROM ' . t('withdraw') . " WHERE `status` = 'sukses'"),
    ];
}

/** Nomor rekening / ID e-wallet: hanya digit, 5–40 karakter. */
function suipay_rekening_sah(string $rekening): bool
{
    $d = preg_replace('/\D+/', '', $rekening) ?? '';
    return strlen($d) >= 5 && strlen($d) <= 25;
}

/**
 * Ajukan penarikan ke SUI PAY (POST /payout).
 *
 * @return array{ok:bool,error:string,ref:string}
 */
function suipay_tarik_buat(string $bank, string $rekening, string $nama, int $nominal, string $telepon = ''): array
{
    $gagal = static fn(string $e): array => ['ok' => false, 'error' => $e, 'ref' => ''];

    if (!suipay_aktif()) {
        return $gagal('SUI PAY belum aktif.');
    }
    $bank = strtoupper(trim($bank));
    if (!isset(SUIPAY_BANK_PAYOUT[$bank])) {
        return $gagal('Pilih bank atau e-wallet tujuan yang didukung.');
    }
    if (!suipay_rekening_sah($rekening)) {
        return $gagal('Nomor rekening / ID e-wallet tidak valid (5–25 digit).');
    }
    $nama = trim(preg_replace('/\s+/', ' ', $nama) ?? '');
    if (slen($nama) < 3 || slen($nama) > 80) {
        return $gagal('Nama pemilik rekening harus 3–80 karakter.');
    }
    if ($nominal < SUIPAY_PAYOUT_MIN) {
        return $gagal('Nominal penarikan minimal ' . rp(SUIPAY_PAYOUT_MIN) . '.');
    }
    if ($nominal > 500000000) {
        return $gagal('Nominal penarikan terlalu besar. Pecah menjadi beberapa penarikan.');
    }
    $telepon = wa_normal($telepon);
    if ($telepon !== '' && !preg_match('/^08\d{7,13}$/', $telepon)) {
        return $gagal('Nomor HP penerima tidak valid. Contoh: 081234567890.');
    }

    $saldo = suipay_saldo(true);
    if (!$saldo['ok']) {
        return $gagal('Saldo tidak dapat dibaca: ' . $saldo['error']);
    }
    if ($saldo['saldo'] < $nominal) {
        return $gagal('Saldo tersedia ' . rp($saldo['saldo']) . ' — tidak cukup untuk menarik ' . rp($nominal) . '.');
    }

    suipay_tarik_tabel();
    $ref = 'WD-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $body = [
        'order_id'     => $ref,
        'amount'       => $nominal,
        'bank_code'    => $bank,
        'account_no'   => preg_replace('/\D+/', '', $rekening) ?? '',
        'account_name' => suipay_potong($nama, 80),
        'callback_url' => suipay_callback_url(),
        'description'  => 'Penarikan saldo ' . SITE_NAME,
    ];
    if ($telepon !== '') {
        $body['phone'] = $telepon;
    }

    $res = suipay_api('POST', '/payout', $body);
    if (!$res['ok']) {
        return $gagal($res['error']);
    }
    $d    = $res['data'];
    $now  = date('Y-m-d H:i:s');
    $trx  = suipay_potong((string) ($d['transaction_id'] ?? ''), 80);
    $fee  = (int) round((float) ($d['fee'] ?? 0));
    $tot  = (int) round((float) ($d['total_debit'] ?? 0));
    db_run(
        'INSERT INTO ' . t('withdraw') . ' (`ref`, `nominal`, `fee`, `total`, `bank`, `rekening`, `nama`, `telepon`, `status`, `trx_id`, `catatan`, `oleh`, `dibuat`, `diubah`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            $ref, $nominal, $fee, $tot, $bank,
            suipay_potong((string) ($body['account_no']), 40),
            suipay_potong($nama, 80), $telepon,
            'proses', $trx, suipay_potong((string) ($d['status_message'] ?? ''), 255),
            suipay_potong(admin_nama(), 40), $now, $now,
        ]
    );
    settings_set(['suipay_saldo_cache' => '']);
    log_add('pembayaran', 'Penarikan SUI PAY ' . $ref . ' sebesar ' . rp($nominal) . ' ke ' . $bank . ' ' . $body['account_no'] . ' diajukan.');
    return ['ok' => true, 'error' => '', 'ref' => $ref];
}

/** Terapkan status payout (webhook / query-order) ke baris penarikan. Idempoten. */
function suipay_tarik_terapkan(string $ref, int $orderStatus, array $d = []): array
{
    if (!suipay_tarik_tabel_ada()) {
        return ['ok' => false, 'pesan' => 'Penarikan ' . $ref . ' tidak dikenal.'];
    }
    $row = suipay_tarik_get($ref);
    if (!$row) {
        return ['ok' => false, 'pesan' => 'Penarikan ' . $ref . ' tidak dikenal.'];
    }
    $kel = suipay_kelompok($orderStatus);
    // "pending" tidak menurunkan status yang sudah final (mis. gagal tetap gagal).
    $st  = $kel === 'sukses' ? 'sukses' : ($kel === 'gagal' ? 'gagal' : ($row['status'] === 'proses' ? 'proses' : (string) $row['status']));
    $fee = isset($d['fee']) ? (int) round((float) $d['fee']) : (int) $row['fee'];
    $tot = isset($d['total_debit']) ? (int) round((float) $d['total_debit']) : (int) $row['total'];
    $trx = trim((string) ($d['transaction_id'] ?? ''));
    db_run(
        'UPDATE ' . t('withdraw') . ' SET `status` = ?, `order_status` = ?, `fee` = ?, `total` = ?, `trx_id` = IF(? = \'\', `trx_id`, ?), `diubah` = ? WHERE `ref` = ?',
        [$st, $orderStatus, max(0, $fee), max(0, $tot), suipay_potong($trx, 80), suipay_potong($trx, 80), date('Y-m-d H:i:s'), $ref]
    );
    if ($st !== $row['status']) {
        log_add('pembayaran', 'Penarikan SUI PAY ' . $ref . ' berstatus ' . $st . ' (status gateway ' . $orderStatus . ').');
        settings_set(['suipay_saldo_cache' => '']);
    }
    return ['ok' => true, 'pesan' => 'Status penarikan diperbarui: ' . $st . '.'];
}

/** Cek status penarikan ke SUI PAY (cadangan bila webhook terlewat). */
function suipay_tarik_cek(string $ref): array
{
    $row = suipay_tarik_get($ref);
    if (!$row) {
        return ['ok' => false, 'pesan' => 'Penarikan tidak ditemukan.'];
    }
    if ($row['status'] === 'sukses') {
        return ['ok' => true, 'pesan' => 'Penarikan ini sudah sukses.'];
    }
    $res = suipay_api('POST', '/query-order', ['order_id' => $ref, 'type' => 'payout'], null, 20);
    if (!$res['ok']) {
        return ['ok' => false, 'pesan' => $res['error']];
    }
    $d = $res['data'];
    if ((string) ($d['order_id'] ?? $ref) !== $ref) {
        return ['ok' => false, 'pesan' => 'Balasan SUI PAY tidak cocok dengan penarikan ini.'];
    }
    // /query-order payout bisa memakai transaction_status (proses/sukses/gagal) alih-alih order_status.
    $os = (int) ($d['order_status'] ?? $d['orderStatus'] ?? 0);
    $ts = strtolower(trim((string) ($d['transaction_status'] ?? '')));
    if ($os === 0 && $ts !== '') {
        $os = $ts === 'success' ? 2 : ($ts === 'failed' ? -1 : 0);
    }
    return suipay_tarik_terapkan($ref, $os, $d);
}
