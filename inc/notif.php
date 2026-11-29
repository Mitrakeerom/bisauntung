<?php
/**
 * BisaUntung.com — notifikasi WhatsApp transaksi.
 *
 * Pesan tidak dikirim di tengah permintaan pembeli (bisa lambat atau gagal dan
 * membuat checkout ikut gagal). Pesan masuk antrean tabel `notif`, lalu dikirim
 * oleh cron.php dan oleh proses ringan yang dipicu permintaan halaman paling
 * sering sekali per menit. Setiap pesan dicoba maksimal 3 kali.
 */

declare(strict_types=1);

const NOTIF_MAKS_COBA = 3;   // percobaan kirim per pesan
const NOTIF_SIMPAN_HARI = 14; // umur baris antrean sebelum dibersihkan

function notif_aktif(): bool
{
    return settings_get('notif_aktif') === '1' && fonnte_siap();
}

function notif_admin_aktif(): bool
{
    return notif_aktif() && settings_get('notif_admin') === '1' && wa_normal(settings_get('notif_admin_wa')) !== '';
}

function notif_admin_wa(): string
{
    return wa_normal(settings_get('notif_admin_wa'));
}

/** Alamat situs untuk tautan di dalam pesan. */
function notif_url(string $path = ''): string
{
    $base = rtrim(settings_get('site_url'), '/');
    if ($base === '') {
        $host  = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $base  = $host !== '' ? (($https ? 'https' : 'http') . '://' . $host) : 'https://' . SITE_NAME;
    }
    return $base . ($path !== '' ? '/' . ltrim($path, '/') : '');
}

/** Masukkan satu pesan ke antrean (diabaikan bila notifikasi tidak aktif). */
function notif_antri(string $wa, string $pesan, string $perkara): void
{
    if (!notif_aktif()) {
        return;
    }
    $wa    = wa_normal($wa);
    $pesan = trim($pesan);
    if ($wa === '' || $pesan === '') {
        return;
    }
    db_run(
        'INSERT INTO ' . t('notif') . ' (`id`, `wa`, `perkara`, `pesan`, `status`, `percobaan`, `dibuat`) VALUES (?, ?, ?, ?, ?, 0, ?)',
        ['n' . bin2hex(random_bytes(8)), $wa, substr($perkara, 0, 32), $pesan, 'antri', date('Y-m-d H:i:s')]
    );
}

/** Antrekan pesan untuk pengelola. */
function notif_antri_admin(string $pesan, string $perkara): void
{
    if (!notif_admin_aktif()) {
        return;
    }
    notif_antri(notif_admin_wa(), $pesan, $perkara);
}

/**
 * Kirim pesan yang menunggu di antrean.
 * Baris "diklaim" lebih dulu (status antri → kirim) agar dua proses tidak mengirim pesan yang sama.
 *
 * @return array{terkirim:int,gagal:int,tertunda:int}
 */
function notif_proses(int $maks = 10): array
{
    $hasil = ['terkirim' => 0, 'gagal' => 0, 'tertunda' => 0];
    if (!notif_aktif()) {
        return $hasil;
    }
    $maks = max(1, min(50, $maks));
    // Kembalikan baris yang tertinggal pada status "kirim" (proses sebelumnya
    // mati di tengah jalan) agar tidak menggantung selamanya.
    db_run(
        'UPDATE ' . t('notif') . " SET `status` = 'antri' WHERE `status` = 'kirim' AND `dibuat` < ?",
        [date('Y-m-d H:i:s', time() - 600)]
    );
    $rows = db_all('SELECT * FROM ' . t('notif') . " WHERE `status` = 'antri' ORDER BY `dibuat` ASC LIMIT " . $maks);

    foreach ($rows as $r) {
        $id   = (string) $r['id'];
        $klaim = db_run(
            'UPDATE ' . t('notif') . " SET `status` = 'kirim' WHERE `id` = ? AND `status` = 'antri'",
            [$id]
        )->rowCount() > 0;
        if (!$klaim) {
            continue;
        }

        $kirim = fonnte_kirim((string) $r['wa'], (string) $r['pesan']);
        if (!empty($kirim['ok'])) {
            db_run(
                'UPDATE ' . t('notif') . ' SET `status` = ?, `dikirim` = ?, `galat` = ? WHERE `id` = ?',
                ['terkirim', date('Y-m-d H:i:s'), '', $id]
            );
            $hasil['terkirim']++;
            continue;
        }

        $coba = (int) $r['percobaan'] + 1;
        $habis = $coba >= NOTIF_MAKS_COBA;
        db_run(
            'UPDATE ' . t('notif') . ' SET `status` = ?, `percobaan` = ?, `galat` = ? WHERE `id` = ?',
            [$habis ? 'gagal' : 'antri', $coba, substr((string) $kirim['error'], 0, 255), $id]
        );
        if ($habis) {
            $hasil['gagal']++;
            error_log('[bisauntung] notifikasi gagal permanen untuk ' . $r['wa'] . ': ' . $kirim['error']);
        } else {
            $hasil['tertunda']++;
        }
    }

    if ($rows) {
        // Bersihkan baris lama sekali-sekali (murah, berindeks).
        db_run(
            'DELETE FROM ' . t('notif') . ' WHERE `dibuat` < ? AND `status` <> ?',
            [date('Y-m-d H:i:s', time() - NOTIF_SIMPAN_HARI * 86400), 'antri']
        );
    }
    return $hasil;
}

/** Proses ringan dari permintaan halaman: paling sering sekali per menit. */
function notif_cron_ringan(): void
{
    if (!notif_aktif()) {
        return;
    }
    $terakhir = (int) settings_get('notif_terakhir', '0');
    if ($terakhir > 0 && time() - $terakhir < CRON_JEDA_DETIK) {
        return;
    }
    settings_set(['notif_terakhir' => (string) time()]);
    try {
        notif_proses(2);
    } catch (Throwable $e) {
        error_log('[bisauntung] proses notifikasi gagal: ' . $e->getMessage());
    }
}

/* =========================== TEMPLATE PESAN =========================== */

/** "BCA 123 a.n. Nama" untuk bank yang dipilih pesanan. */
function notif_rekening(string $bank): string
{
    foreach (rekening_all() as $b) {
        if (strcasecmp((string) $b['bank'], $bank) === 0) {
            return $b['bank'] . ' ' . $b['nomor'] . ' a.n. ' . $b['nama'];
        }
    }
    return $bank;
}

function notif_nomor_kupon(array $kupon): string
{
    $out = array_map(static fn($n): string => str_pad((string) (int) $n, 3, '0', STR_PAD_LEFT), $kupon);
    return implode(', ', $out);
}

/** Pesan saat pesanan baru dibuat. */
function notif_pesanan_buat(array $o): void
{
    if (!empty($o['demo'])) {
        return; // pesanan contoh tidak dikirim ke WhatsApp siapa pun
    }
    $batas = date('Y-m-d H:i', (int) strtotime((string) $o['created_at']) + BATAS_BAYAR_JAM * 3600);
    $pesan = tpl_isi('pesanan_buat', [
        'kode'     => (string) $o['kode'],
        'produk'   => (string) $o['produk_nama'],
        'jumlah'   => (int) $o['jumlah_kupon'],
        'kupon'    => notif_nomor_kupon((array) $o['kupon']),
        'total'    => rp((int) $o['total']),
        'batas'    => $batas,
        'rekening' => notif_rekening((string) $o['bank']),
        'tautan'   => notif_url('bayar.php?kode=' . rawurlencode((string) $o['kode'])),
    ]);
    notif_antri((string) $o['wa'], $pesan, 'pesanan-buat');
}

/** Pesan saat status pesanan berubah. */
function notif_status(array $o, string $status): void
{
    if (!empty($o['demo'])) {
        return;
    }
    $kode     = (string) $o['kode'];
    $tautan   = notif_url('lacak.php?kode=' . rawurlencode($kode));
    $resi     = trim((string) ($o['resi'] ?? ''));
    $catatan  = trim((string) ($o['catatan_admin'] ?? ''));

    switch ($status) {
        case 'dibayar':
            $pesan = tpl_isi('dibayar', [
                'kode'    => $kode,
                'produk'  => (string) $o['produk_nama'],
                'jumlah'  => (int) $o['jumlah_kupon'],
                'tautan'  => $tautan,
            ]);
            break;
        case 'dikirim':
            $pesan = tpl_isi('dikirim', [
                'kode'        => $kode,
                'resi'        => $resi,
                'baris_resi'  => $resi !== '' ? "\nResi: " . $resi : '',
                'tautan'      => $tautan,
            ]);
            break;
        case 'selesai':
            $pesan = tpl_isi('selesai', ['kode' => $kode, 'tautan' => $tautan]);
            break;
        case 'refund':
            $pesan = tpl_isi('refund', [
                'kode'          => $kode,
                'catatan'       => $catatan,
                'baris_catatan' => $catatan !== '' ? "\nKeterangan: " . cut($catatan, 160) : '',
                'tautan'        => $tautan,
                'wa_admin'      => site_wa_link(),
            ]);
            break;
        case 'ditolak':
            $pesan = tpl_isi('ditolak', [
                'kode'           => $kode,
                'catatan'        => $catatan,
                'baris_catatan'  => $catatan !== '' ? "\nKeterangan: " . cut($catatan, 160) : '',
                'wa_admin'       => site_wa_link(),
            ]);
            break;
        default:
            return;
    }
    notif_antri((string) $o['wa'], $pesan, 'pesanan-' . $status);
}

/** Pesan saat pesanan dibatalkan otomatis karena lewat batas bayar. */
function notif_dibatalkan(array $o): void
{
    if (!empty($o['demo'])) {
        return;
    }
    $pesan = tpl_isi('dibatalkan', [
        'kode' => (string) $o['kode'],
        'jam'  => BATAS_BAYAR_JAM,
    ]);
    notif_antri((string) $o['wa'], $pesan, 'pesanan-batal');
}

/** Pemberitahuan ke pengelola saat bukti transfer diunggah. */
function notif_bukti(array $o): void
{
    if (!empty($o['demo'])) {
        return;
    }
    notif_antri_admin(
        tpl_isi('admin_bukti', [
            'kode'   => (string) $o['kode'],
            'nama'   => (string) $o['nama'],
            'wa'     => (string) $o['wa'],
            'tautan' => notif_url('admin.php?tab=pesanan'),
        ]),
        'admin-bukti'
    );
}

/** Pesan untuk pemenang undian. */
function notif_pemenang(array $u): void
{
    if (!empty($u['demo'])) {
        return;
    }
    $pesan = tpl_isi('pemenang', [
        'kupon'  => str_pad((string) (int) $u['kupon'], 3, '0', STR_PAD_LEFT),
        'produk' => (string) $u['produk_nama'],
        'hadiah' => (string) $u['hadiah'],
        'kode'   => (string) $u['order_kode'],
        'tautan' => notif_url('pemenang.php'),
    ]);
    notif_antri((string) $u['pemenang_wa'], $pesan, 'menang');
}