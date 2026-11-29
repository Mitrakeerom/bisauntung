<?php
/**
 * Autentikasi pengelola BisaUntung.com.
 * Kunci percobaan login berbasis WAKTU (5 menit) — tidak pernah terkunci permanen.
 *
 * Dua level akun:
 *   - owner    : akun pemilik (tabel settings `admin_user`/`admin_hash`) — akses penuh.
 *   - operator : akun tambahan di tabel `users` — hanya menjalankan operasional
 *                (produk, pesanan, member, undian, WhatsApp), tanpa akses
 *                pengaturan, SUI PAY, maupun penghapusan data.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/store.php';

const ADMIN_MAX_GAGAL   = 6;
const ADMIN_KUNCI_DETIK = 300;

const LEVEL_OWNER    = 'owner';
const LEVEL_OPERATOR = 'operator';

/** Hash bcrypt dummy agar lama pemeriksaan tetap sama saat username tak dikenal. */
const ADMIN_HASH_DUMMY = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

/** Aksi POST yang boleh dijalankan akun operator. Selebihnya khusus pemilik. */
const AKSI_OPERATOR = [
    'logout',
    'produk_save',
    'pesan_status',
    'member_simpan',
    'member_tambah',
    'member_kontak',
    'member_kontak_hapus',
    'undi',
    'buka_ulang',
    'proses_undian',
    'suipay_cek',
    'wa_cek',
    'wa_tes',
    'notif_proses',
    'wa_ulang',
    'wa_qr',
    'wa_qr_tutup',
    'sponsor_save',
    'sponsor_hapus',
    'sponsor_aktif',
    'sponsor_geser',
];

/** Tab panel yang boleh dibuka akun operator. */
const TAB_OPERATOR = ['ringkasan', 'produk', 'slider', 'pesanan', 'member', 'undian', 'wa'];

function admin_username(): string
{
    return settings_get('admin_user', ADMIN_USER);
}

function admin_hash(): string
{
    return settings_get('admin_hash', ADMIN_HASH);
}

function admin_check(string $user, string $pass): bool
{
    return hash_equals(admin_username(), $user) && password_verify($pass, admin_hash());
}

function admin_logged_in(): bool
{
    start_session();
    return !empty($_SESSION['admin_ok']);
}

/** Level akun yang sedang masuk: `owner` (juga sesi lama) atau `operator`. */
function admin_level(): string
{
    start_session();
    $lv = (string) ($_SESSION['admin_level'] ?? '');
    return $lv === LEVEL_OPERATOR ? LEVEL_OPERATOR : LEVEL_OWNER;
}

/** Nama tampilan akun yang sedang masuk (dipakai di log & kolom "oleh"). */
function admin_nama(): string
{
    start_session();
    $nama = trim((string) ($_SESSION['admin_name'] ?? ''));
    return $nama !== '' ? $nama : admin_username();
}

function admin_boleh_aksi(string $aksi): bool
{
    return admin_level() === LEVEL_OWNER || in_array($aksi, AKSI_OPERATOR, true);
}

function admin_boleh_tab(string $tab): bool
{
    return admin_level() === LEVEL_OWNER || in_array($tab, TAB_OPERATOR, true);
}

/**
 * Sesi operator hanya sah bila akunnya masih ada dan masih aktif.
 * Sesi pemilik selalu sah (tabel users tidak berlaku untuknya).
 */
function admin_operator_sah(): bool
{
    if (admin_level() !== LEVEL_OPERATOR) {
        return true;
    }
    start_session();
    $id = (string) ($_SESSION['admin_uid'] ?? '');
    if ($id === '') {
        return false;
    }
    $baris = admin_user_get($id);
    return is_array($baris) && (string) $baris['aktif'] === '1';
}

function admin_logout(): void
{
    start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool) $p['secure'], (bool) $p['httponly']);
    }
    session_destroy();
    start_session();
}

/** @return array{gagal:int,sisa:int,terkunci:bool,detik:int} */
function admin_login_state(): array
{
    start_session();
    $now   = time();
    $gagal = (int) ($_SESSION['login_fail'] ?? 0);
    $until = (int) ($_SESSION['login_lock_until'] ?? 0);
    if ($until > 0 && $now >= $until) {
        $gagal = 0;
        $until = 0;
        $_SESSION['login_fail'] = 0;
        unset($_SESSION['login_lock_until']);
    } elseif ($until === 0 && $gagal >= ADMIN_MAX_GAGAL) {
        $until = $now + ADMIN_KUNCI_DETIK;
        $_SESSION['login_lock_until'] = $until;
    }
    return [
        'gagal'    => $gagal,
        'sisa'     => max(0, ADMIN_MAX_GAGAL - $gagal),
        'terkunci' => $until > $now,
        'detik'    => $until > $now ? $until - $now : 0,
    ];
}

/** @return array{ok:bool,error?:string} */
function admin_login(string $user, string $pass): array
{
    $st = admin_login_state();
    if ($st['terkunci']) {
        return ['ok' => false, 'error' => 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . $st['detik'] . ' detik.'];
    }
    usleep(250000);

    $level = '';
    $uid   = '';
    $nama  = '';

    // 1) Pemilik (akun di settings).
    if (admin_check($user, $pass)) {
        $level = LEVEL_OWNER;
        $uid   = 'owner';
        $nama  = admin_username();
    } else {
        // 2) Operator (tabel users) yang masih aktif.
        $baris = admin_user_cari($user);
        $hash  = is_array($baris) ? (string) $baris['hash'] : ADMIN_HASH_DUMMY;
        if (password_verify($pass, $hash) && is_array($baris) && (string) $baris['aktif'] === '1') {
            $level = LEVEL_OPERATOR;
            $uid   = (string) $baris['id'];
            $nama  = trim((string) $baris['nama']) !== '' ? (string) $baris['nama'] : (string) $baris['user'];
        }
    }

    if ($level !== '') {
        start_session();
        session_regenerate_id(true);
        $_SESSION['admin_ok']    = true;
        $_SESSION['admin_level'] = $level;
        $_SESSION['admin_uid']   = $uid;
        $_SESSION['admin_name']  = $nama;
        $_SESSION['login_fail']  = 0;
        unset($_SESSION['login_lock_until']);
        if ($level === LEVEL_OPERATOR) {
            db_run('UPDATE ' . t('users') . ' SET `login_terakhir` = ? WHERE `id` = ?', [date('Y-m-d H:i:s'), $uid]);
            log_add('masuk', 'Operator ' . $nama . ' masuk ke panel');
        } else {
            log_add('masuk', 'Pengelola masuk ke panel');
        }
        return ['ok' => true];
    }

    start_session();
    $gagal = $st['gagal'] + 1;
    $_SESSION['login_fail'] = $gagal;
    if ($gagal >= ADMIN_MAX_GAGAL) {
        $_SESSION['login_lock_until'] = time() + ADMIN_KUNCI_DETIK;
        return ['ok' => false, 'error' => 'Terlalu banyak percobaan gagal. Panel terkunci 5 menit.'];
    }
    return ['ok' => false, 'error' => 'Username atau password salah. Sisa percobaan: ' . (ADMIN_MAX_GAGAL - $gagal) . '.'];
}

/** @return array{ok:bool,error?:string} */
function admin_ganti_akun(string $user, string $passBaru, string $passLama): array
{
    $user = trim($user);
    if ($user === '' || slen($user) < 3) {
        return ['ok' => false, 'error' => 'Username minimal 3 karakter.'];
    }
    if (slen($passBaru) < 8) {
        return ['ok' => false, 'error' => 'Password baru minimal 8 karakter.'];
    }
    if (!admin_check(admin_username(), $passLama)) {
        return ['ok' => false, 'error' => 'Password saat ini salah.'];
    }
    if (admin_user_cari($user) !== null) {
        return ['ok' => false, 'error' => 'Username itu sudah dipakai akun operator. Pilih username lain.'];
    }
    settings_set([
        'admin_user' => $user,
        'admin_hash' => password_hash($passBaru, PASSWORD_DEFAULT),
    ]);
    log_add('keamanan', 'Akun pemilik diperbarui (username & password)');
    return ['ok' => true];
}

/* ---------------- akun operator ---------------- */

/** @return array<string,mixed>|null */
function admin_user_cari(string $user): ?array
{
    $user = trim($user);
    if ($user === '') {
        return null;
    }
    try {
        return db_one('SELECT * FROM ' . t('users') . ' WHERE `user` = ? LIMIT 1', [$user]);
    } catch (Throwable $e) {
        // Tabel belum dibuat (skema lama) — perlakukan sebagai tidak ada.
        return null;
    }
}

/** @return array<string,mixed>|null */
function admin_user_get(string $id): ?array
{
    try {
        return db_one('SELECT * FROM ' . t('users') . ' WHERE `id` = ? LIMIT 1', [$id]);
    } catch (Throwable $e) {
        return null;
    }
}

/** @return array<int,array<string,mixed>> */
function admin_users(): array
{
    try {
        return db_all('SELECT `id`,`user`,`nama`,`level`,`aktif`,`login_terakhir`,`dibuat` FROM ' . t('users') . ' ORDER BY `dibuat` ASC, `user` ASC');
    } catch (Throwable $e) {
        return [];
    }
}

/** @return array{ok:bool,error?:string} */
function admin_user_tambah(string $user, string $nama, string $pass): array
{
    $user = trim($user);
    $nama = trim($nama);
    if (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $user)) {
        return ['ok' => false, 'error' => 'Username 3–40 karakter: huruf, angka, titik, garis bawah, atau tanda hubung.'];
    }
    if (slen($pass) < 8) {
        return ['ok' => false, 'error' => 'Password minimal 8 karakter.'];
    }
    if (strcasecmp($user, admin_username()) === 0) {
        return ['ok' => false, 'error' => 'Username itu milik akun pemilik.'];
    }
    if (admin_user_cari($user) !== null) {
        return ['ok' => false, 'error' => 'Username sudah dipakai.'];
    }
    if ($nama === '') {
        $nama = $user;
    }
    $id = 'u' . substr(bin2hex(random_bytes(6)), 0, 12);
    db_run(
        'INSERT INTO ' . t('users') . ' (`id`,`user`,`nama`,`hash`,`level`,`aktif`,`login_terakhir`,`dibuat`) VALUES (?,?,?,?,?,1,NULL,?)',
        [$id, $user, cut($nama, 80), password_hash($pass, PASSWORD_DEFAULT), LEVEL_OPERATOR, date('Y-m-d H:i:s')]
    );
    log_add('keamanan', 'Akun operator ' . $user . ' ditambahkan');
    return ['ok' => true];
}

/** @return array{ok:bool,error?:string} */
function admin_user_sandi(string $id, string $pass): array
{
    $baris = admin_user_get($id);
    if (!is_array($baris)) {
        return ['ok' => false, 'error' => 'Akun operator tidak ditemukan.'];
    }
    if (slen($pass) < 8) {
        return ['ok' => false, 'error' => 'Password minimal 8 karakter.'];
    }
    db_run('UPDATE ' . t('users') . ' SET `hash` = ? WHERE `id` = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
    log_add('keamanan', 'Password operator ' . $baris['user'] . ' diatur ulang');
    return ['ok' => true];
}

/** @return array{ok:bool,error?:string} */
function admin_user_aktif(string $id, bool $aktif): array
{
    $baris = admin_user_get($id);
    if (!is_array($baris)) {
        return ['ok' => false, 'error' => 'Akun operator tidak ditemukan.'];
    }
    db_run('UPDATE ' . t('users') . ' SET `aktif` = ? WHERE `id` = ?', [$aktif ? 1 : 0, $id]);
    log_add('keamanan', 'Akun operator ' . $baris['user'] . ($aktif ? ' diaktifkan' : ' dinonaktifkan'));
    return ['ok' => true];
}

/** @return array{ok:bool,error?:string} */
function admin_user_hapus(string $id): array
{
    $baris = admin_user_get($id);
    if (!is_array($baris)) {
        return ['ok' => false, 'error' => 'Akun operator tidak ditemukan.'];
    }
    db_run('DELETE FROM ' . t('users') . ' WHERE `id` = ?', [$id]);
    log_add('keamanan', 'Akun operator ' . $baris['user'] . ' dihapus');
    return ['ok' => true];
}
