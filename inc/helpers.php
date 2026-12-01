<?php
/** Helper umum: escaping, ikon, sesi, CSRF, flash, format angka & teks. */

declare(strict_types=1);

function e(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Panjang string aman (mbstring tidak tersedia di runtime ini). */
function slen(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

function cut(string $s, int $limit = 140): string
{
    $s = trim(preg_replace('/\s+/', ' ', $s) ?? '');
    if (slen($s) <= $limit) {
        return $s;
    }
    return rtrim(substr($s, 0, $limit)) . '…';
}

function slugify(string $s): string
{
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim($s, '-');
    return $s !== '' ? $s : 'produk';
}

/** Baris teks (dipadatkan spasinya). */
function lines(?string $text): array
{
    $text = str_replace(["\r\n", "\r"], "\n", (string) $text);
    $out  = [];
    foreach (explode("\n", $text) as $line) {
        $line = trim(preg_replace('/\s+/', ' ', $line) ?? '');
        if ($line !== '') {
            $out[] = $line;
        }
    }
    return $out;
}

/** Baris teks apa adanya (untuk paragraf panjang). */
function lines_raw(?string $text): array
{
    $text = str_replace(["\r\n", "\r"], "\n", (string) $text);
    $out  = [];
    foreach (explode("\n", $text) as $line) {
        $line = trim($line);
        if ($line !== '') {
            $out[] = $line;
        }
    }
    return $out;
}

/** Hanya izinkan URL http/https. */
function url_valid(?string $url): bool
{
    $url = trim((string) $url);
    if ($url === '') {
        return false;
    }
    $p = parse_url($url);
    if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) {
        return false;
    }
    return in_array(strtolower((string) $p['scheme']), ['http', 'https'], true);
}

/** Foto produk: URL http/https atau berkas lokal assets/img/... */
function img_valid(?string $f): bool
{
    $f = trim((string) $f);
    if ($f === '') {
        return false;
    }
    if (url_valid($f)) {
        return true;
    }
    return (bool) preg_match('#^assets/img/[A-Za-z0-9._/-]+$#', $f) && !str_contains($f, '..');
}

/**
 * URL gambar siap tampil. Untuk berkas lokal di folder aplikasi (assets/img/…),
 * tambahkan ?v=<mtime> agar browser/CDN tidak menyajikan foto lama setelah diganti.
 * URL eksternal / CDN hasil unggahan dikembalikan apa adanya.
 */
function img_src(string $path): string
{
    $path = trim($path);
    if ($path === '') {
        return '';
    }
    if (!str_starts_with($path, 'assets/')) {
        return $path;
    }
    $file = dirname(__DIR__) . '/' . ltrim($path, '/');
    $t = is_file($file) ? (int) @filemtime($file) : 0;
    return $path . ($t > 0 ? '?v=' . $t : '');
}

function rp($n): string
{
    return 'Rp ' . number_format((float) $n, 0, ',', '.');
}

function num($n): string
{
    return number_format((float) $n, 0, ',', '.');
}

const BULAN_ID = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

function tanggal_id(?string $iso, bool $jam = false): string
{
    if (!$iso) {
        return '—';
    }
    $ts = strtotime($iso);
    if ($ts === false) {
        return '—';
    }
    $out = date('j', $ts) . ' ' . BULAN_ID[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
    return $jam ? $out . ', ' . date('H:i', $ts) : $out;
}

function tanggal_singkat(?string $iso): string
{
    if (!$iso) {
        return '—';
    }
    $ts = strtotime($iso);
    if ($ts === false) {
        return '—';
    }
    return date('d/m/Y H:i', $ts);
}

/** Nomor HP Indonesia → 08xx. */
function wa_normal(?string $wa): string
{
    $d = preg_replace('/\D+/', '', (string) $wa) ?? '';
    if (str_starts_with($d, '62')) {
        $d = '0' . substr($d, 2);
    }
    return $d;
}

function wa_link_dari(?string $wa, string $teks = ''): string
{
    $d = preg_replace('/\D+/', '', (string) $wa) ?? '';
    if ($d === '') {
        return '#';
    }
    if (str_starts_with($d, '0')) {
        $d = '62' . substr($d, 1);
    }
    return 'https://wa.me/' . $d . ($teks !== '' ? '?text=' . rawurlencode($teks) : '');
}

/** Samarkan nama pembeli untuk tampilan publik: "Ahmad Subarjo" → "Ahmad S." */
function mask_nama(string $nama): string
{
    $nama = trim(preg_replace('/\s+/', ' ', $nama) ?? '');
    if ($nama === '') {
        return 'Pemenang';
    }
    $bagian = explode(' ', $nama);
    $depan  = $bagian[0];
    if (count($bagian) === 1) {
        return $depan;
    }
    $akhir = $bagian[count($bagian) - 1];
    $init  = function_exists('mb_substr') ? mb_substr($akhir, 0, 1) : substr($akhir, 0, 1);
    return $depan . ' ' . strtoupper($init) . '.';
}

/** Samarkan nomor WA: 0812••••1234 */
function mask_wa(string $wa): string
{
    $d = wa_normal($wa);
    if (slen($d) < 7) {
        return '••••';
    }
    return substr($d, 0, 4) . '••••' . substr($d, -3);
}

function persen(int $bagian, int $total): int
{
    if ($total <= 0) {
        return 0;
    }
    return (int) min(100, round($bagian / $total * 100));
}

/* ---------------- Ikon SVG ---------------- */

function icon(string $name, int $size = 20): string
{
    $paths = [
        'home'     => '<path d="M3.5 10.5 12 3.5l8.5 7"/><path d="M5.5 9.5V20h13V9.5"/><path d="M10 20v-5.5h4V20"/>',
        'heart'    => '<path d="M12 20s-7-4.4-7-9.2A4.1 4.1 0 0 1 12 8a4.1 4.1 0 0 1 7 2.8C19 15.6 12 20 12 20Z"/>',
        'gift'     => '<rect x="3.5" y="8.5" width="17" height="12.5" rx="1.8"/><path d="M3.5 13h17M12 8.5V21"/><path d="M12 8.5S10.8 3 8 3a2.5 2.5 0 0 0 0 5.5Z"/><path d="M12 8.5S13.2 3 16 3a2.5 2.5 0 0 1 0 5.5Z"/>',
        'ticket'   => '<path d="M3.5 8.5h17v2.2a2.3 2.3 0 0 0 0 4.6v2.2h-17v-2.2a2.3 2.3 0 0 0 0-4.6Z"/><path d="M14 8.5v9"/>',
        'phone'    => '<rect x="6.5" y="2.5" width="11" height="19" rx="2.2"/><path d="M10.5 5.5h3M11 18.5h2"/>',
        'laptop'   => '<rect x="4.5" y="5" width="15" height="10" rx="1.6"/><path d="M2.5 18.5h19l-1.4-3.5H3.9Z"/>',
        'camera'   => '<path d="M3.5 8.5h3l1.4-2h8.2l1.4 2h3v10h-17Z"/><circle cx="12" cy="13" r="3.4"/>',
        'gem'      => '<path d="M8 3.5h8l4 5-8 12-8-12Z"/><path d="M4 8.5h16M9.5 3.5 8 8.5l4 12 4-12-1.5-5"/>',
        'bike'     => '<circle cx="5.5" cy="16.5" r="3.4"/><circle cx="18.5" cy="16.5" r="3.4"/><path d="M9 16.5h4.5l-2-6H9.5M13.5 10.5 16 6h2.5"/><path d="M8 6.5h4"/>',
        'watch'    => '<circle cx="12" cy="12" r="5.4"/><path d="M9.5 6.6 9 2.5h6l-.5 4.1M9.5 17.4 9 21.5h6l-.5-4.1M12 9.6V12l1.8 1.2"/>',
        'cart'     => '<path d="M3 4.5h2.3l2.4 10.5h9.8l2.5-7.5H6.2"/><circle cx="9" cy="19" r="1.4"/><circle cx="17" cy="19" r="1.4"/>',
        'check'    => '<path d="m4.5 12.5 5 5L19.5 7"/>',
        'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="m8 12.2 2.8 2.8L16 9.5"/>',
        'close'    => '<path d="M5.5 5.5l13 13M18.5 5.5l-13 13"/>',
        'close-circle' => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
        'menu'     => '<path d="M3.5 7h17M3.5 12h17M3.5 17h17"/>',
        'arrow'    => '<path d="M4.5 12h15M13 5.5l6.5 6.5-6.5 6.5"/>',
        'back'     => '<path d="M19.5 12h-15M11 5.5 4.5 12l6.5 6.5"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'edit'     => '<path d="M4 20h4L20 8l-4-4L4 16v4Z"/><path d="m14.5 5.5 4 4"/>',
        'trash'    => '<path d="M4 7h16M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13"/><path d="M10.5 11v5M13.5 11v5"/>',
        'lock'     => '<rect x="4.5" y="10" width="15" height="11" rx="1.8"/><path d="M8 10V7.5a4 4 0 0 1 8 0V10"/>',
        'logout'   => '<path d="M9.5 20H5.5A1.5 1.5 0 0 1 4 18.5v-13A1.5 1.5 0 0 1 5.5 4h4"/><path d="M15 8l4 4-4 4M9.5 12H19"/>',
        'grid'     => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.4"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.4"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.4"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.4"/>',
        'search'   => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
        'trophy'   => '<path d="M8 4.5h8v4a4 4 0 0 1-8 0Z"/><path d="M8 5.5H5.2v1.7A3.3 3.3 0 0 0 8.5 10.5M16 5.5h2.8v1.7A3.3 3.3 0 0 1 15.5 10.5"/><path d="M12 12.5V16M8.5 20h7l-.8-3.4H9.3Z"/>',
        'clock'    => '<circle cx="12" cy="12" r="8.6"/><path d="M12 7.5V12l3.2 2"/>',
        'upload'   => '<path d="M12 20V8M7.5 12.5 12 8l4.5 4.5"/><path d="M4 4.5h16"/>',
        'file'     => '<path d="M14 3H7a1.6 1.6 0 0 0-1.6 1.6v14.8A1.6 1.6 0 0 0 7 21h10a1.6 1.6 0 0 0 1.6-1.6V7.6L14 3Z"/><path d="M14 3v4.6h4.6"/>',
        'chart'    => '<path d="M4 20V4M4 20h16"/><path d="M8 16.5v-5M12 16.5V7.5M16 16.5v-3M20 16.5V10"/>',
        'settings' => '<circle cx="12" cy="12" r="3.2"/><path d="M19.4 14.4a7.6 7.6 0 0 0 0-4.8l1.6-1.2-1.8-3.1-1.9.7a7.6 7.6 0 0 0-4.1-2.3L12.8 1.5h-3.6l-.4 2.2A7.6 7.6 0 0 0 4.7 6l-1.9-.7L1 8.4l1.6 1.2a7.6 7.6 0 0 0 0 4.8L1 15.6l1.8 3.1 1.9-.7a7.6 7.6 0 0 0 4.1 2.3l.4 2.2h3.6l.4-2.2a7.6 7.6 0 0 0 4.1-2.3l1.9.7 1.8-3.1Z"/>',
        'mail'     => '<rect x="3" y="5" width="18" height="14" rx="1.6"/><path d="m3.6 6.8 8.4 6 8.4-6"/>',
        'pin'      => '<path d="M12 21s7-6.3 7-10.8A7 7 0 1 0 5 10.2C5 14.7 12 21 12 21Z"/><circle cx="12" cy="10" r="2.4"/>',
        'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.8v.4"/>',
        'star'     => '<path d="m12 3.6 2.6 5.3 5.9.8-4.3 4.1 1 5.8-5.2-2.8-5.2 2.8 1-5.8L3.5 9.7l5.9-.8Z"/>',
        'sparkle'  => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M5.6 5.6l2.8 2.8M15.6 15.6l2.8 2.8M18.4 5.6l-2.8 2.8M8.4 15.6l-2.8 2.8"/>',
        'shield'   => '<path d="M12 3 5 5.6v5.8c0 4.3 2.9 7.7 7 9.6 4.1-1.9 7-5.3 7-9.6V5.6Z"/><path d="m9 12 2.2 2.2L15.4 10"/>',
        'user'     => '<circle cx="12" cy="8.5" r="3.6"/><path d="M4.8 20.5c0-3.6 3.2-6 7.2-6s7.2 2.4 7.2 6"/>',
        'box'      => '<path d="M3.5 7.5 12 3.5l8.5 4v9L12 20.5 3.5 16.5Z"/><path d="M3.5 7.5 12 11.6l8.5-4.1M12 11.6v8.9"/>',
        'refresh'  => '<path d="M20 12a8 8 0 1 1-2.6-5.9"/><path d="M20 4v4.5h-4.5"/>',
        'sun'      => '<circle cx="12" cy="12" r="4.2"/><path d="M12 2.5v2.2M12 19.3v2.2M4.3 4.3l1.6 1.6M18.1 18.1l1.6 1.6M2.5 12h2.2M19.3 12h2.2M4.3 19.7l1.6-1.6M18.1 5.9l1.6-1.6"/>',
        'moon'     => '<path d="M20 14.5A8.2 8.2 0 0 1 9.5 4 8.4 8.4 0 1 0 20 14.5Z"/>',
    ];
    $p = $paths[$name] ?? $paths['info'];
    return '<svg class="i" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function wa_icon(int $size = 18): string
{
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.04 2C6.6 2 2.2 6.4 2.2 11.84c0 1.74.46 3.44 1.32 4.94L2 22l5.36-1.4a9.85 9.85 0 0 0 4.68 1.19h.01c5.43 0 9.84-4.4 9.84-9.84C21.89 6.4 17.48 2 12.04 2Zm5.76 14.03c-.24.68-1.4 1.3-1.93 1.35-.53.05-1.03.24-3.47-.72-2.94-1.16-4.8-4.2-4.94-4.4-.15-.2-1.18-1.57-1.18-3 0-1.42.75-2.12 1.01-2.41.27-.29.58-.36.78-.36l.56.01c.18 0 .42-.07.66.5.24.58.83 2 .9 2.15.07.15.12.32.02.51-.1.2-.2.32-.34.5-.15.17-.31.38-.44.51-.15.15-.3.31-.13.6.17.3.75 1.24 1.62 2.01 1.11 1 2.05 1.31 2.34 1.46.29.15.46.12.63-.07.17-.2.73-.85.93-1.14.2-.29.39-.24.66-.15.27.1 1.7.8 1.99.95.29.15.48.22.55.34.07.12.07.7-.17 1.38Z"/></svg>';
}

/* ---------------- Sesi, CSRF, flash ---------------- */

/**
 * Rentang IP publik Cloudflare (IPv4 + IPv6). Dipakai untuk memastikan header
 * CF-Connecting-IP hanya dipercaya bila permintaan benar-benar datang lewat Cloudflare,
 * bukan dari koneksi langsung ke origin yang bisa memalsukan header.
 */
const CLOUDFLARE_CIDR = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
    '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
    '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
    '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

/** IP $ip termasuk salah satu CIDR di $daftar? */
function ip_dalam_cidr(string $ip, string $cidr): bool
{
    $bagian = explode('/', $cidr, 2);
    if (count($bagian) !== 2 || !ctype_digit($bagian[1])) {
        return false;
    }
    $bin = @inet_pton($ip);
    $net = @inet_pton($bagian[0]);
    if ($bin === false || $net === false || strlen($bin) !== strlen($net)) {
        return false;
    }
    $bit  = max(0, min(strlen($bin) * 8, (int) $bagian[1]));
    $byte = intdiv($bit, 8);
    if ($byte > 0 && substr($bin, 0, $byte) !== substr($net, 0, $byte)) {
        return false;
    }
    $sisa = $bit % 8;
    if ($sisa === 0) {
        return true;
    }
    $mask = (0xFF << (8 - $sisa)) & 0xFF;
    return (ord($bin[$byte]) & $mask) === (ord($net[$byte]) & $mask);
}

/** @param list<string> $daftar */
function ip_dalam_daftar(string $ip, array $daftar): bool
{
    foreach ($daftar as $cidr) {
        if (ip_dalam_cidr($ip, $cidr)) {
            return true;
        }
    }
    return false;
}

/**
 * Alamat IP pembeli yang bisa dipakai untuk pembatasan (hold, OTP, rate limit).
 *
 * Di balik Cloudflare, REMOTE_ADDR adalah IP edge Cloudflare (sering sama untuk
 * banyak pembeli), sehingga yang benar adalah CF-Connecting-IP. Header itu hanya
 * dipercaya bila REMOTE_ADDR memang termasuk rentang Cloudflare — permintaan yang
 * menembus origin secara langsung tidak bisa memalsukannya.
 */
function client_ip(): string
{
    $remote   = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $kandidat = [];
    if ($remote !== '' && ip_dalam_daftar($remote, CLOUDFLARE_CIDR)) {
        $kandidat[] = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        $xff        = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($xff !== '') {
            $kandidat[] = trim(explode(',', $xff)[0]);
        }
    }
    $kandidat[] = $remote;
    foreach ($kandidat as $ip) {
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return substr($ip, 0, 45);
        }
    }
    return '';
}

/** Cek apakah path masuk dalam open_basedir (true jika open_basedir tidak diset). */
function path_allowed_by_basedir(string $path): bool
{
    $basedir = (string) ini_get('open_basedir');
    if ($basedir === '') {
        return true;
    }
    $path = rtrim(str_replace('\\', '/', $path), '/') . '/';
    foreach (explode(PATH_SEPARATOR, $basedir) as $allowed) {
        $allowed = str_replace('\\', '/', trim($allowed));
        if ($allowed === '') {
            continue;
        }
        if (substr($allowed, -1) !== '/') {
            $allowed .= '/';
        }
        if (strpos($path, $allowed) === 0) {
            return true;
        }
    }
    return false;
}

/** Permintaan ini sampai ke PHP lewat HTTPS? (termasuk di balik Cloudflare) */
function request_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https') {
        return true;
    }
    return str_contains(strtolower((string) ($_SERVER['HTTP_CF_VISITOR'] ?? '')), 'https');
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $dirs = [dirname(__DIR__, 2) . '/aurum-sessions', sys_get_temp_dir() . '/aurum-sessions'];
    foreach ($dirs as $dir) {
        if (!path_allowed_by_basedir($dir)) {
            continue;
        }
        if (!@is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (@is_dir($dir) && @is_writable($dir)) {
            session_save_path($dir);
            break;
        }
    }
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => request_https(),
    ]);
    @session_start();
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return (string) $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_ok(): bool
{
    start_session();
    $sent = (string) ($_POST['csrf'] ?? '');
    return $sent !== '' && !empty($_SESSION['csrf']) && hash_equals((string) $_SESSION['csrf'], $sent);
}

function flash_set(string $type, string $msg): void
{
    start_session();
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function flash_get(): ?array
{
    start_session();
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return is_array($f) ? $f : null;
}

/** Redirect internal (selalu relatif — aman di subpath maupun domain sendiri). */
function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

/** Simpan isian lama agar form tidak kosong saat validasi gagal. */
function old_set(array $post): void
{
    start_session();
    unset($post['csrf'], $post['hp_hp'], $post['cf-turnstile-response']);
    $_SESSION['old'] = $post;
}

function old_get(string $key, string $default = ''): string
{
    start_session();
    $v = $_SESSION['old'][$key] ?? $default;
    return is_scalar($v) ? (string) $v : $default;
}

function old_clear(): void
{
    start_session();
    unset($_SESSION['old']);
}

/**
 * URL absolut untuk keperluan SEO (canonical, Open Graph, sitemap).
 * Path lokal diubah memakai situs_url(); URL http(s) dibiarkan apa adanya.
 */
function url_absolut(string $u): string
{
    $u = trim($u);
    if ($u === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $u)) {
        return $u;
    }
    return rtrim(situs_url(), '/') . '/' . ltrim($u, '/');
}
