<?php
/**
 * BisaUntung.com — kode OTP WhatsApp untuk verifikasi nomor pembeli.
 *
 * Kode disimpan sebagai HMAC (bukan teks asli), berlaku singkat, hanya boleh
 * dipakai sekali, dan dibatasi per nomor, per IP, serta per percobaan.
 * Nomor yang berhasil diverifikasi diingat pada sesi selama OTP_SESI_MENIT.
 */

declare(strict_types=1);

const OTP_PERKARA = [
    'pesan' => 'verifikasi nomor WhatsApp (pesanan)',
    'lacak' => 'verifikasi nomor WhatsApp (lacak pesanan)',
];

/** OTP dipakai untuk perkara ini? (gateway harus siap). */
function otp_aktif(string $perkara): bool
{
    if (!isset(OTP_PERKARA[$perkara]) || !fonnte_siap()) {
        return false;
    }
    if (settings_get('otp_aktif') !== '1') {
        return false;
    }
    $kunci = $perkara === 'lacak' ? 'otp_lacak' : 'otp_pesan';
    return settings_get($kunci, '1') === '1';
}

/** Rahasia HMAC; dibuat sekali dan disimpan di pengaturan. */
function otp_rahasia(): string
{
    $s = settings_get('otp_secret');
    if ($s === '' || strlen($s) < 32) {
        $s = bin2hex(random_bytes(32));
        settings_set(['otp_secret' => $s]);
    }
    return $s;
}

function otp_hash(string $id, string $wa, string $kode): string
{
    return hash_hmac('sha256', $id . '|' . $wa . '|' . $kode, otp_rahasia());
}

/**
 * Alamat IP pembeli. Di balik Cloudflare REMOTE_ADDR adalah IP edge (bahkan
 * satu IP router), jadi header CF-Connecting-IP yang dipakai — origin hanya
 * bisa dihubungi Cloudflare (Authenticated Origin Pulls), sehingga header ini
 * tidak bisa dipalsukan dari luar.
 */
function otp_ip(): string
{
    $kandidat = [
        (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''),
        (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''),
        (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
    ];
    foreach ($kandidat as $i => $ip) {
        if ($i === 1) {
            $ip = trim(explode(',', $ip)[0]);
        }
        $ip = trim($ip);
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return substr($ip, 0, 45);
        }
    }
    return '';
}

/** Nomor Indonesia yang masuk akal untuk dikirimi OTP. */
function otp_wa_sah(string $wa): bool
{
    return (bool) preg_match('/^08\d{8,12}$/', $wa);
}

/** Kode acak OTP_PANJANG digit (random_int, bukan rand). */
function otp_kode_acak(): string
{
    $bawah = (int) ('1' . str_repeat('0', OTP_PANJANG - 1));
    $atas  = (int) str_repeat('9', OTP_PANJANG);
    return (string) random_int($bawah, $atas);
}

/**
 * Kirim kode OTP baru.
 *
 * @return array{ok:bool,error:string,pesan:string,kedaluwarsa:int}
 */
function otp_kirim(string $wa, string $perkara, ?string $ip = null): array
{
    $gagal = static fn(string $e): array => ['ok' => false, 'error' => $e, 'pesan' => '', 'kedaluwarsa' => 0];

    $wa      = wa_normal($wa);
    $perkara = isset(OTP_PERKARA[$perkara]) ? $perkara : 'pesan';
    $ip      = $ip ?? otp_ip();

    if (!otp_aktif($perkara)) {
        return $gagal('Verifikasi OTP belum diaktifkan.');
    }
    if (!otp_wa_sah($wa)) {
        return $gagal('Nomor WhatsApp tidak valid. Contoh: 081234567890.');
    }

    $now = time();
    // Jeda kirim ulang per nomor.
    $terakhir = db_val(
        'SELECT MAX(`dibuat`) FROM ' . t('otp') . ' WHERE `wa` = ? AND `perkara` = ?',
        [$wa, $perkara]
    );
    if (is_string($terakhir) && $terakhir !== '') {
        $detik = $now - (int) strtotime($terakhir);
        if ($detik >= 0 && $detik < OTP_JEDA_DETIK) {
            return $gagal('Tunggu ' . (OTP_JEDA_DETIK - $detik) . ' detik sebelum meminta kode lagi.');
        }
    }

    $jamLalu = date('Y-m-d H:i:s', $now - 3600);
    $perNomor = (int) db_val(
        'SELECT COUNT(*) FROM ' . t('otp') . ' WHERE `wa` = ? AND `perkara` = ? AND `dibuat` >= ?',
        [$wa, $perkara, $jamLalu]
    );
    if ($perNomor >= OTP_MAKS_PER_JAM) {
        return $gagal('Terlalu banyak permintaan kode untuk nomor ini. Coba lagi dalam satu jam atau hubungi pengelola.');
    }
    if ($ip !== '') {
        $perIp = (int) db_val(
            'SELECT COUNT(*) FROM ' . t('otp') . ' WHERE `ip` = ? AND `dibuat` >= ?',
            [$ip, $jamLalu]
        );
        if ($perIp >= OTP_MAKS_IP_JAM) {
            return $gagal('Terlalu banyak permintaan kode dari jaringan ini. Coba lagi nanti.');
        }
    }

    $id    = 'x' . bin2hex(random_bytes(9));
    $kode  = otp_kode_acak();
    $dibuat = date('Y-m-d H:i:s', $now);
    $sampai = date('Y-m-d H:i:s', $now + OTP_BERLAKU_MENIT * 60);

    // Kode lama yang belum terpakai tidak boleh berlaku lagi.
    db_run('DELETE FROM ' . t('otp') . ' WHERE `wa` = ? AND `perkara` = ? AND `dipakai` IS NULL', [$wa, $perkara]);
    db_run('DELETE FROM ' . t('otp') . ' WHERE `kedaluwarsa` < ? LIMIT 500', [date('Y-m-d H:i:s', $now - 86400)]);

    db_run(
        'INSERT INTO ' . t('otp') . ' (`id`, `wa`, `perkara`, `kode_hash`, `ip`, `percobaan`, `dibuat`, `kedaluwarsa`) VALUES (?, ?, ?, ?, ?, 0, ?, ?)',
        [$id, $wa, $perkara, otp_hash($id, $wa, $kode), $ip, $dibuat, $sampai]
    );

    $pesan = SITE_NAME . "\nKode OTP Anda: {$kode}\n"
        . 'Berlaku ' . OTP_BERLAKU_MENIT . ' menit untuk ' . OTP_PERKARA[$perkara] . ".\n"
        . 'Jangan bagikan kode ini kepada siapa pun.';

    $kirim = fonnte_kirim($wa, $pesan);
    if (empty($kirim['ok'])) {
        db_run('DELETE FROM ' . t('otp') . ' WHERE `id` = ?', [$id]);
        return $gagal('Kode OTP gagal dikirim ke WhatsApp. Coba lagi beberapa saat lagi.');
    }

    log_add('otp', 'Kode OTP dikirim ke ' . mask_wa($wa) . ' untuk ' . $perkara);
    return [
        'ok'         => true,
        'error'      => '',
        'pesan'      => 'Kode dikirim ke WhatsApp ' . mask_wa($wa) . '. Berlaku ' . OTP_BERLAKU_MENIT . ' menit.',
        'kedaluwarsa' => OTP_BERLAKU_MENIT,
    ];
}

/**
 * Periksa kode OTP.
 *
 * @return array{ok:bool,error:string,pesan:string,sisa:int}
 */
function otp_cek(string $wa, string $kode, string $perkara): array
{
    $gagal = static fn(string $e, int $sisa = 0): array => ['ok' => false, 'error' => $e, 'pesan' => '', 'sisa' => $sisa];

    $wa      = wa_normal($wa);
    $kode    = preg_replace('/\D+/', '', $kode) ?? '';
    $perkara = isset(OTP_PERKARA[$perkara]) ? $perkara : 'pesan';

    if (!otp_aktif($perkara)) {
        return $gagal('Verifikasi OTP belum diaktifkan.');
    }
    if (!otp_wa_sah($wa)) {
        return $gagal('Nomor WhatsApp tidak valid.');
    }
    if (strlen($kode) !== OTP_PANJANG) {
        return $gagal('Kode OTP harus ' . OTP_PANJANG . ' digit.');
    }
    if (otp_sesi_ok($wa, $perkara)) {
        // Sudah terverifikasi di sesi ini; tidak perlu memeriksa ulang.
        return ['ok' => true, 'error' => '', 'pesan' => 'Nomor sudah terverifikasi.', 'sisa' => 0];
    }

    $hasil = db_tx(static function () use ($wa, $kode, $perkara): array {
        $row = db_one(
            'SELECT * FROM ' . t('otp') . ' WHERE `wa` = ? AND `perkara` = ? AND `dipakai` IS NULL AND `kedaluwarsa` > ? ORDER BY `dibuat` DESC LIMIT 1 FOR UPDATE',
            [$wa, $perkara, date('Y-m-d H:i:s')]
        );
        if (!$row) {
            return ['ok' => false, 'error' => 'Kode sudah kedaluwarsa atau belum pernah diminta. Kirim kode baru.', 'sisa' => 0];
        }
        if ((int) $row['percobaan'] >= OTP_MAKS_COBA) {
            db_run('UPDATE ' . t('otp') . ' SET `dipakai` = ? WHERE `id` = ?', [date('Y-m-d H:i:s'), (string) $row['id']]);
            return ['ok' => false, 'error' => 'Terlalu banyak percobaan untuk kode ini. Minta kode baru.', 'sisa' => 0];
        }

        $cocok = hash_equals((string) $row['kode_hash'], otp_hash((string) $row['id'], $wa, $kode));
        $coba  = (int) $row['percobaan'] + 1;
        db_run('UPDATE ' . t('otp') . ' SET `percobaan` = ?, `dipakai` = ? WHERE `id` = ?', [
            $coba,
            $cocok ? date('Y-m-d H:i:s') : null,
            (string) $row['id'],
        ]);

        if (!$cocok) {
            $sisa = OTP_MAKS_COBA - $coba;
            return [
                'ok'    => false,
                'error' => $sisa > 0 ? 'Kode OTP salah. Sisa percobaan: ' . $sisa . '.' : 'Kode OTP salah. Minta kode baru.',
                'sisa'  => max(0, $sisa),
            ];
        }
        return ['ok' => true, 'error' => '', 'sisa' => OTP_MAKS_COBA - $coba];
    });

    if (!empty($hasil['ok'])) {
        otp_sesi_set($wa, $perkara);
        return ['ok' => true, 'error' => '', 'pesan' => 'Nomor WhatsApp terverifikasi.', 'sisa' => (int) ($hasil['sisa'] ?? 0)];
    }
    return ['ok' => false, 'error' => (string) ($hasil['error'] ?? 'Kode OTP tidak cocok.'), 'pesan' => '', 'sisa' => (int) ($hasil['sisa'] ?? 0)];
}

/* ---------------- status verifikasi pada sesi ---------------- */

function otp_sesi_set(string $wa, string $perkara): void
{
    start_session();
    $_SESSION['otp'][$perkara] = ['wa' => wa_normal($wa), 'at' => time()];
}

/** Nomor yang sudah terverifikasi untuk perkara ini ('' bila belum/kedaluwarsa). */
function otp_sesi_wa(string $perkara): string
{
    start_session();
    $s = $_SESSION['otp'][$perkara] ?? null;
    if (!is_array($s) || empty($s['wa']) || empty($s['at'])) {
        return '';
    }
    if (time() - (int) $s['at'] > OTP_SESI_MENIT * 60) {
        unset($_SESSION['otp'][$perkara]);
        return '';
    }
    return (string) $s['wa'];
}

/** Nomor tertentu sudah terverifikasi pada sesi ini? */
function otp_sesi_ok(string $wa, string $perkara): bool
{
    $sesi = otp_sesi_wa($perkara);
    return $sesi !== '' && hash_equals($sesi, wa_normal($wa));
}

function otp_sesi_hapus(string $perkara): void
{
    start_session();
    unset($_SESSION['otp'][$perkara]);
}

/** Ringkasan jumlah kode untuk panel pengelola. */
function otp_ringkas(): array
{
    $hari = date('Y-m-d H:i:s', time() - 86400);
    return [
        'kirim'  => (int) db_val('SELECT COUNT(*) FROM ' . t('otp') . ' WHERE `dibuat` >= ?', [$hari]),
        'sukses' => (int) db_val('SELECT COUNT(*) FROM ' . t('otp') . ' WHERE `dipakai` IS NOT NULL AND `dibuat` >= ?', [$hari]),
    ];
}