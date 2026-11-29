<?php
/**
 * BisaUntung.com — koneksi & skema database MySQL/MariaDB (PDO).
 *
 * Kredensial dibaca dari inc/db.local.php (tidak ikut ditimpa saat update kode):
 *   <?php return ['host' => 'localhost', 'name' => 'bisauntung', 'user' => 'bisauntung', 'pass' => '...', 'prefix' => 'bu_'];
 *
 * Semua tabel memakai awalan (prefix) agar bisa berbagi database dengan aplikasi lain.
 * Tanggal disimpan sebagai DATETIME dari jam PHP (bukan NOW() MySQL) supaya zona waktu konsisten.
 */

declare(strict_types=1);

const DB_CONFIG_FILE    = __DIR__ . '/db.local.php';
const DB_SCHEMA_VERSION = '7';

function db_config(): array
{
    static $c = null;
    if ($c === null) {
        $c = is_file(DB_CONFIG_FILE) ? (array) require DB_CONFIG_FILE : [];
        $c += ['host' => 'localhost', 'port' => 3306, 'socket' => '', 'name' => '', 'user' => '', 'pass' => '', 'prefix' => 'bu_'];
        $c['prefix'] = (string) $c['prefix'];
        if (!preg_match('/^[a-z0-9_]{0,20}$/', $c['prefix'])) {
            db_gagal('Prefix tabel di inc/db.local.php tidak valid (huruf kecil, angka, garis bawah).');
        }
    }
    return $c;
}

/** Nama tabel lengkap dengan prefix, sudah di-quote. */
function t(string $name): string
{
    return '`' . db_config()['prefix'] . $name . '`';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = db_config();
    if ((string) $c['name'] === '' || (string) $c['user'] === '') {
        db_gagal('Konfigurasi database belum diisi (inc/db.local.php).');
    }
    $dsn = (string) $c['socket'] !== ''
        ? 'mysql:unix_socket=' . $c['socket'] . ';dbname=' . $c['name'] . ';charset=utf8mb4'
        : 'mysql:host=' . $c['host'] . ';port=' . (int) $c['port'] . ';dbname=' . $c['name'] . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, (string) $c['user'], (string) $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
    } catch (PDOException $e) {
        error_log('[bisauntung] koneksi database gagal: ' . $e->getMessage());
        db_gagal('Database tidak dapat dihubungi.');
    }
    return $pdo;
}

/** Hentikan permintaan dengan halaman pemeliharaan (web) atau pesan galat (CLI). */
function db_gagal(string $pesan): never
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, '[database] ' . $pesan . "\n");
        exit(1);
    }
    error_log('[bisauntung] ' . $pesan);
    if (!headers_sent()) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        header('Retry-After: 120');
        header('Cache-Control: no-store');
    }
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Sedang pemeliharaan</title><meta name="robots" content="noindex"></head>'
        . '<body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#060B14;color:#E7ECF5;font:16px/1.6 system-ui,sans-serif;text-align:center;padding:24px">'
        . '<div><h1 style="color:#F4E3AE;font-size:22px">Situs sedang dalam pemeliharaan</h1>'
        . '<p>Mohon coba lagi beberapa menit lagi. Data pesanan Anda tetap aman.</p></div></body></html>';
    exit;
}

/* ---------------- helper kueri ---------------- */

function db_run(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function db_all(string $sql, array $params = []): array
{
    return db_run($sql, $params)->fetchAll();
}

function db_one(string $sql, array $params = []): ?array
{
    $row = db_run($sql, $params)->fetch();
    return is_array($row) ? $row : null;
}

/** @return mixed nilai kolom pertama baris pertama, atau null */
function db_val(string $sql, array $params = [])
{
    $v = db_run($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

/**
 * Jalankan $fn di dalam transaksi. Bila sudah berada di dalam transaksi,
 * $fn ikut transaksi luar (tidak membuka transaksi bersarang).
 * @template T
 * @param callable():T $fn
 * @return T
 */
function db_tx(callable $fn)
{
    $pdo = db();
    if ($pdo->inTransaction()) {
        return $fn();
    }
    $pdo->beginTransaction();
    try {
        $out = $fn();
        $pdo->commit();
        return $out;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** '' → NULL untuk kolom DATETIME/DATE. */
function db_tgl(string $v): ?string
{
    $v = trim($v);
    return $v === '' ? null : $v;
}

function db_json(array $v): string
{
    return (string) json_encode(array_values($v), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}

function db_json_list(?string $v): array
{
    $d = json_decode((string) $v, true);
    return is_array($d) ? array_values($d) : [];
}

/* ---------------- skema ---------------- */

/** @return array<string,string> nama tabel => CREATE TABLE */
function db_schema(): array
{
    $opt = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        'settings' => 'CREATE TABLE IF NOT EXISTS ' . t('settings') . ' (
            `k` VARCHAR(64) NOT NULL,
            `v` MEDIUMTEXT NOT NULL,
            PRIMARY KEY (`k`)
        )' . $opt,
        'aktivitas' => 'CREATE TABLE IF NOT EXISTS ' . t('aktivitas') . ' (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `at` DATETIME NOT NULL,
            `aksi` VARCHAR(32) NOT NULL DEFAULT \'\',
            `detail` TEXT NOT NULL,
            PRIMARY KEY (`id`),
            KEY `at` (`at`)
        )' . $opt,
        'produk' => 'CREATE TABLE IF NOT EXISTS ' . t('produk') . ' (
            `id` VARCHAR(24) NOT NULL,
            `urutan` INT NOT NULL DEFAULT 0,
            `slug` VARCHAR(191) NOT NULL,
            `nama` VARCHAR(255) NOT NULL,
            `kategori` VARCHAR(32) NOT NULL DEFAULT \'lainnya\',
            `hadiah` VARCHAR(255) NOT NULL DEFAULT \'\',
            `ringkasan` TEXT NOT NULL,
            `deskripsi` MEDIUMTEXT NOT NULL,
            `nilai` BIGINT NOT NULL DEFAULT 0,
            `jumlah_kupon` INT NOT NULL DEFAULT 1,
            `harga_kupon` BIGINT NOT NULL DEFAULT 0,
            `putaran` INT NOT NULL DEFAULT 1,
            `foto` VARCHAR(1000) NOT NULL DEFAULT \'\',
            `galeri` TEXT NOT NULL,
            `spesifikasi` TEXT NOT NULL,
            `status` VARCHAR(16) NOT NULL DEFAULT \'draf\',
            `unggulan` TINYINT(1) NOT NULL DEFAULT 0,
            `demo` TINYINT(1) NOT NULL DEFAULT 0,
            `tutup_manual` TINYINT(1) NOT NULL DEFAULT 0,
            `mulai` DATETIME NULL DEFAULT NULL,
            `selesai` DATETIME NULL DEFAULT NULL,
            `kupon_min` INT NOT NULL DEFAULT 0,
            `maks_per_wa` INT NOT NULL DEFAULT 0,
            `jumlah_pemenang` INT NOT NULL DEFAULT 1,
            `pilih_nomor` TINYINT(1) NOT NULL DEFAULT 0,
            `undi_otomatis` TINYINT(1) NOT NULL DEFAULT 0,
            `relist` TINYINT(1) NOT NULL DEFAULT 1,
            `pertanyaan` TEXT NULL,
            `created_at` DATETIME NOT NULL,
            `updated_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `slug` (`slug`),
            KEY `urutan` (`urutan`),
            KEY `status` (`status`)
        )' . $opt,
        'pesanan' => 'CREATE TABLE IF NOT EXISTS ' . t('pesanan') . ' (
            `id` VARCHAR(24) NOT NULL,
            `kode` VARCHAR(40) NOT NULL,
            `produk_id` VARCHAR(24) NOT NULL,
            `produk_nama` VARCHAR(255) NOT NULL DEFAULT \'\',
            `produk_slug` VARCHAR(191) NOT NULL DEFAULT \'\',
            `putaran` INT NOT NULL DEFAULT 1,
            `hadiah` VARCHAR(255) NOT NULL DEFAULT \'\',
            `nilai_produk` BIGINT NOT NULL DEFAULT 0,
            `jumlah_kupon` INT NOT NULL DEFAULT 1,
            `harga_kupon` BIGINT NOT NULL DEFAULT 0,
            `total` BIGINT NOT NULL DEFAULT 0,
            `kupon` TEXT NOT NULL,
            `nama` VARCHAR(160) NOT NULL DEFAULT \'\',
            `wa` VARCHAR(20) NOT NULL DEFAULT \'\',
            `alamat` TEXT NOT NULL,
            `catatan` TEXT NOT NULL,
            `bank` VARCHAR(120) NOT NULL DEFAULT \'\',
            `bukti` VARCHAR(1000) NOT NULL DEFAULT \'\',
            `status` VARCHAR(16) NOT NULL DEFAULT \'menunggu\',
            `catatan_admin` TEXT NOT NULL,
            `resi` VARCHAR(80) NOT NULL DEFAULT \'\',
            `created_at` DATETIME NOT NULL,
            `verified_at` DATETIME NULL DEFAULT NULL,
            `refund_at` DATETIME NULL DEFAULT NULL,
            `demo` TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            UNIQUE KEY `kode` (`kode`),
            KEY `produk_putaran` (`produk_id`, `putaran`),
            KEY `wa` (`wa`),
            KEY `status` (`status`),
            KEY `created_at` (`created_at`)
        )' . $opt,
        'kode_counter' => 'CREATE TABLE IF NOT EXISTS ' . t('kode_counter') . ' (
            `prefix` VARCHAR(32) NOT NULL,
            `n` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`prefix`)
        )' . $opt,
        'undian' => 'CREATE TABLE IF NOT EXISTS ' . t('undian') . ' (
            `id` VARCHAR(24) NOT NULL,
            `produk_id` VARCHAR(24) NOT NULL,
            `produk_slug` VARCHAR(191) NOT NULL DEFAULT \'\',
            `produk_nama` VARCHAR(255) NOT NULL DEFAULT \'\',
            `putaran` INT NOT NULL DEFAULT 1,
            `hadiah` VARCHAR(255) NOT NULL DEFAULT \'\',
            `kupon` INT NOT NULL DEFAULT 0,
            `jumlah_peserta` INT NOT NULL DEFAULT 0,
            `jumlah_kupon` INT NOT NULL DEFAULT 0,
            `pemenang_nama` VARCHAR(160) NOT NULL DEFAULT \'\',
            `pemenang_wa` VARCHAR(20) NOT NULL DEFAULT \'\',
            `pemenang_kota` TEXT NOT NULL,
            `order_kode` VARCHAR(40) NOT NULL DEFAULT \'\',
            `tanggal` DATETIME NOT NULL,
            `peringkat` INT NOT NULL DEFAULT 1,
            `hasil` VARCHAR(10) NOT NULL DEFAULT \'menang\',
            `demo` TINYINT(1) NOT NULL DEFAULT 0,
            `beacon_round` INT NOT NULL DEFAULT 0,
            `beacon_random` VARCHAR(64) NOT NULL DEFAULT \'\',
            `beacon_sig` VARCHAR(200) NOT NULL DEFAULT \'\',
            `beacon_sumber` TINYINT NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            KEY `produk` (`produk_id`, `putaran`),
            KEY `tanggal` (`tanggal`)
        )' . $opt,
        'kupon_tahan' => 'CREATE TABLE IF NOT EXISTS ' . t('kupon_tahan') . ' (
            `produk_id` VARCHAR(24) NOT NULL,
            `putaran` INT NOT NULL,
            `nomor` INT NOT NULL,
            `token` CHAR(64) NOT NULL,
            `ip` CHAR(40) NOT NULL DEFAULT \'\',
            `sampai` DATETIME NOT NULL,
            PRIMARY KEY (`produk_id`, `putaran`, `nomor`),
            KEY `token` (`token`),
            KEY `sampai` (`sampai`)
        )' . $opt,
        'member' => 'CREATE TABLE IF NOT EXISTS ' . t('member') . ' (
            `wa` VARCHAR(20) NOT NULL,
            `nama` VARCHAR(160) NOT NULL DEFAULT \'\',
            `email` VARCHAR(160) NOT NULL DEFAULT \'\',
            `kota` VARCHAR(80) NOT NULL DEFAULT \'\',
            `status` VARCHAR(16) NOT NULL DEFAULT \'normal\',
            `tags` TEXT NOT NULL,
            `catatan` TEXT NOT NULL,
            `followup` DATE NULL DEFAULT NULL,
            `created_at` DATETIME NULL DEFAULT NULL,
            `updated_at` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`wa`),
            KEY `status` (`status`),
            KEY `followup` (`followup`)
        )' . $opt,
        'member_kontak' => 'CREATE TABLE IF NOT EXISTS ' . t('member_kontak') . ' (
            `id` VARCHAR(24) NOT NULL,
            `wa` VARCHAR(20) NOT NULL,
            `tipe` VARCHAR(16) NOT NULL DEFAULT \'catatan\',
            `isi` TEXT NOT NULL,
            `at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `wa_at` (`wa`, `at`)
        )' . $opt,
        // Kode OTP WhatsApp. Yang disimpan hanya hash (HMAC), bukan kode aslinya.
        'otp' => 'CREATE TABLE IF NOT EXISTS ' . t('otp') . ' (
            `id` VARCHAR(32) NOT NULL,
            `wa` VARCHAR(20) NOT NULL,
            `perkara` VARCHAR(16) NOT NULL DEFAULT \'pesan\',
            `kode_hash` CHAR(64) NOT NULL,
            `ip` VARCHAR(45) NOT NULL DEFAULT \'\',
            `percobaan` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            `dibuat` DATETIME NOT NULL,
            `kedaluwarsa` DATETIME NOT NULL,
            `dipakai` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `wa_perkara` (`wa`, `perkara`, `dibuat`),
            KEY `kedaluwarsa` (`kedaluwarsa`),
            KEY `ip_dibuat` (`ip`, `dibuat`)
        )' . $opt,
        // Antrean notifikasi WhatsApp transaksi (dikirim cron / proses ringan).
        'notif' => 'CREATE TABLE IF NOT EXISTS ' . t('notif') . ' (
            `id` VARCHAR(24) NOT NULL,
            `wa` VARCHAR(20) NOT NULL,
            `perkara` VARCHAR(32) NOT NULL DEFAULT \'\',
            `pesan` TEXT NOT NULL,
            `status` VARCHAR(12) NOT NULL DEFAULT \'antri\',
            `percobaan` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            `dibuat` DATETIME NOT NULL,
            `dikirim` DATETIME NULL DEFAULT NULL,
            `galat` VARCHAR(255) NOT NULL DEFAULT \'\',
            PRIMARY KEY (`id`),
            KEY `status_dibuat` (`status`, `dibuat`),
            KEY `dibuat` (`dibuat`)
        )' . $opt,
        // Akun operator (level selain pemilik). Pemilik tetap di tabel settings.
        'users' => 'CREATE TABLE IF NOT EXISTS ' . t('users') . ' (
            `id` VARCHAR(16) NOT NULL,
            `user` VARCHAR(40) NOT NULL,
            `nama` VARCHAR(80) NOT NULL DEFAULT \'\',
            `hash` VARCHAR(255) NOT NULL,
            `level` VARCHAR(16) NOT NULL DEFAULT \'operator\',
            `aktif` TINYINT(1) NOT NULL DEFAULT 1,
            `login_terakhir` DATETIME NULL DEFAULT NULL,
            `dibuat` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `user` (`user`)
        )' . $opt,
        // Sponsor: slide beranda + halaman profil (sponsor.php?s=slug).
        'sponsor' => 'CREATE TABLE IF NOT EXISTS ' . t('sponsor') . ' (
            `id` VARCHAR(24) NOT NULL,
            `urutan` INT NOT NULL DEFAULT 0,
            `slug` VARCHAR(191) NOT NULL,
            `nama` VARCHAR(120) NOT NULL,
            `teks` VARCHAR(255) NOT NULL DEFAULT \'\',
            `deskripsi` MEDIUMTEXT NOT NULL,
            `gambar` VARCHAR(1000) NOT NULL DEFAULT \'\',
            `tautan` VARCHAR(500) NOT NULL DEFAULT \'\',
            `aktif` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` DATETIME NOT NULL,
            `updated_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `slug` (`slug`),
            KEY `urutan` (`urutan`),
            KEY `aktif` (`aktif`)
        )' . $opt,
    ];
}

/** Buat tabel yang belum ada (aman dijalankan berulang). */
function db_install(): void
{
    foreach (db_schema() as $sql) {
        db()->exec($sql);
    }
}

/**
 * Naikkan skema lama ke versi terbaru tanpa menghapus data:
 * buat tabel yang belum ada, tambahkan kolom yang belum ada.
 */
function db_upgrade(): void
{
    db_install();
    $kolomBaru = [
        'produk' => [
            'mulai'           => 'DATETIME NULL DEFAULT NULL',
            'selesai'         => 'DATETIME NULL DEFAULT NULL',
            'kupon_min'       => 'INT NOT NULL DEFAULT 0',
            'maks_per_wa'     => 'INT NOT NULL DEFAULT 0',
            'jumlah_pemenang' => 'INT NOT NULL DEFAULT 1',
            'pilih_nomor'     => 'TINYINT(1) NOT NULL DEFAULT 0',
            'undi_otomatis'   => 'TINYINT(1) NOT NULL DEFAULT 0',
            'relist'          => 'TINYINT(1) NOT NULL DEFAULT 1',
            'pertanyaan'      => 'TEXT NULL',
            'tutup_manual'    => 'TINYINT(1) NOT NULL DEFAULT 0',
        ],
        'pesanan' => [
            'refund_at' => 'DATETIME NULL DEFAULT NULL',
        ],
        'kupon_tahan' => [
            'ip' => "CHAR(40) NOT NULL DEFAULT ''",
        ],
        'undian' => [
            'peringkat' => 'INT NOT NULL DEFAULT 1',
            'hasil'     => "VARCHAR(10) NOT NULL DEFAULT 'menang'",
            'demo'      => 'TINYINT(1) NOT NULL DEFAULT 0',
            'beacon_round'  => 'INT NOT NULL DEFAULT 0',
            'beacon_random' => "VARCHAR(64) NOT NULL DEFAULT ''",
            'beacon_sig'    => "VARCHAR(200) NOT NULL DEFAULT ''",
            'beacon_sumber' => 'TINYINT NOT NULL DEFAULT 0',
        ],
    ];
    foreach ($kolomBaru as $tabel => $kolom) {
        $ada = array_map('strval', array_column(db_all(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [db_config()['prefix'] . $tabel]
        ), 'COLUMN_NAME'));
        foreach ($kolom as $nama => $def) {
            if (!in_array($nama, $ada, true)) {
                db()->exec('ALTER TABLE ' . t($tabel) . ' ADD COLUMN `' . $nama . '` ' . $def);
            }
        }
    }
    // Tandai hasil undian lama sebagai data contoh bila pesanan/ produknya contoh.
    // Data contoh TIDAK dihapus: situs masih dalam tahap pembangunan, hanya ditandai.
    db_run(
        'UPDATE ' . t('undian') . ' u JOIN ' . t('pesanan') . ' o ON o.`kode` = u.`order_kode`
         SET u.`demo` = 1 WHERE u.`demo` = 0 AND o.`demo` = 1'
    );
    db_run(
        'UPDATE ' . t('undian') . ' u JOIN ' . t('produk') . ' p ON p.`id` = u.`produk_id`
         SET u.`demo` = 1 WHERE u.`demo` = 0 AND p.`demo` = 1'
    );
    db_run(
        'INSERT INTO ' . t('settings') . ' (`k`, `v`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `v` = VALUES(`v`)',
        ['schema_version', DB_SCHEMA_VERSION]
    );
}

/** Versi skema yang terpasang ('' bila belum ada). */
function db_versi_skema(): string
{
    try {
        return (string) db_val('SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?', ['schema_version']);
    } catch (PDOException $e) {
        return '';
    }
}

/** Skema terpasang dan versinya cocok? */
function db_skema_siap(): bool
{
    try {
        return (string) db_val('SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?', ['schema_version']) === DB_SCHEMA_VERSION;
    } catch (PDOException $e) {
        return false;
    }
}
