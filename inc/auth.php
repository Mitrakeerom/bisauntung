<?php
/**
 * Autentikasi pengelola BisaUntung.com.
 * Kunci percobaan login berbasis WAKTU (5 menit) — tidak pernah terkunci permanen.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/store.php';

const ADMIN_MAX_GAGAL   = 6;
const ADMIN_KUNCI_DETIK = 300;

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
    if (admin_check($user, $pass)) {
        start_session();
        session_regenerate_id(true);
        $_SESSION['admin_ok']   = true;
        $_SESSION['login_fail'] = 0;
        unset($_SESSION['login_lock_until']);
        log_add('masuk', 'Pengelola masuk ke panel');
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
    settings_set([
        'admin_user' => $user,
        'admin_hash' => password_hash($passBaru, PASSWORD_DEFAULT),
    ]);
    log_add('keamanan', 'Akun pengelola diperbarui (username & password)');
    return ['ok' => true];
}
