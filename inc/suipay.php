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
    curl_close($ch);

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
