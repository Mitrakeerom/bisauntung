<?php
/**
 * BisaUntung.com — CRM member.
 *
 * Member = pembeli yang dikenali dari nomor WhatsApp (sama seperti pelacakan pesanan).
 * Angka belanja, pesanan, dan kemenangan dihitung langsung dari data pesanan & undian,
 * sedangkan data kelolaan pengelola (catatan, tag, status, follow-up, riwayat kontak)
 * disimpan di tabel member & member_kontak. Menghapus data CRM tidak menyentuh pesanan.
 */

declare(strict_types=1);

require_once __DIR__ . '/store.php';

/** Status kelolaan: kode => [label, kelas badge]. */
const MEMBER_STATUS = [
    'normal' => ['Normal', ''],
    'vip'    => ['VIP', 'b-gold'],
    'blokir' => ['Diblokir', 'b-ditolak'],
];

/** Segmen otomatis: kode => [label, keterangan, kelas badge]. */
const MEMBER_SEGMEN = [
    'prospek' => ['Prospek', 'Belum ada pembayaran sah', 'b-menunggu'],
    'baru'    => ['Baru', '1 pesanan sah', 'b-dikirim'],
    'aktif'   => ['Aktif', '2 pesanan sah', 'b-dibayar'],
    'loyal'   => ['Loyal', '3+ pesanan sah', 'b-gold'],
    'pasif'   => ['Pasif', 'Tidak belanja lebih dari 60 hari', ''],
];

const MEMBER_LOYAL_MIN  = 3;
const MEMBER_PASIF_HARI = 60;

/** Jenis riwayat kontak. */
const MEMBER_KONTAK = [
    'wa'      => 'WhatsApp',
    'telepon' => 'Telepon',
    'email'   => 'Email',
    'tatap'   => 'Tatap muka',
    'catatan' => 'Catatan internal',
];

const MEMBER_TAG_MAKS     = 10;
const MEMBER_KONTAK_MAKS  = 200;

/* =========================== data kelolaan =========================== */

function member_meta_normalize(array $m, string $wa): array
{
    $tags = [];
    foreach ((array) ($m['tags'] ?? []) as $t) {
        $t = member_tag_bersih((string) $t);
        if ($t !== '' && !in_array($t, $tags, true)) {
            $tags[] = $t;
        }
    }
    $kontak = [];
    foreach ((array) ($m['kontak'] ?? []) as $k) {
        if (!is_array($k)) {
            continue;
        }
        $kontak[] = [
            'id'   => (string) ($k['id'] ?? ''),
            'tipe' => array_key_exists((string) ($k['tipe'] ?? ''), MEMBER_KONTAK) ? (string) $k['tipe'] : 'catatan',
            'isi'  => (string) ($k['isi'] ?? ''),
            'at'   => (string) ($k['at'] ?? ''),
        ];
    }
    $status = (string) ($m['status'] ?? 'normal');
    return [
        'wa'         => $wa,
        'nama'       => (string) ($m['nama'] ?? ''),
        'email'      => (string) ($m['email'] ?? ''),
        'kota'       => (string) ($m['kota'] ?? ''),
        'status'     => array_key_exists($status, MEMBER_STATUS) ? $status : 'normal',
        'tags'       => $tags,
        'catatan'    => (string) ($m['catatan'] ?? ''),
        'followup'   => member_tanggal_valid((string) ($m['followup'] ?? '')) ? (string) $m['followup'] : '',
        'kontak'     => $kontak,
        'created_at' => (string) ($m['created_at'] ?? ''),
        'updated_at' => (string) ($m['updated_at'] ?? ''),
    ];
}

function member_meta_all(): array
{
    $kontak = [];
    foreach (db_all('SELECT `id`, `wa`, `tipe`, `isi`, `at` FROM ' . t('member_kontak') . ' ORDER BY `at` DESC, `id` DESC') as $k) {
        $kontak[(string) $k['wa']][] = $k;
    }
    $out = [];
    foreach (db_all('SELECT * FROM ' . t('member')) as $m) {
        $wa = wa_normal((string) $m['wa']);
        if ($wa === '') {
            continue;
        }
        $m['tags']     = db_json_list($m['tags'] ?? '');
        $m['followup'] = (string) ($m['followup'] ?? '');
        $m['kontak']   = $kontak[(string) $m['wa']] ?? [];
        $out[$wa] = member_meta_normalize($m, $wa);
    }
    return $out;
}

function member_tag_bersih(string $t): string
{
    $t = strtolower(trim(preg_replace('/\s+/', ' ', $t) ?? ''));
    $t = preg_replace('/[^a-z0-9 \-]/', '', $t) ?? '';
    return trim(substr($t, 0, 24));
}

function member_tanggal_valid(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    [$y, $m, $h] = array_map('intval', explode('-', $d));
    return checkdate($m, $h, $y);
}

/* =========================== daftar member =========================== */

function member_kosong(string $wa): array
{
    return [
        'wa'            => $wa,
        'nama'          => '',
        'nama_pesanan'  => '',
        'alamat'        => '',
        'pesanan'       => 0,
        'pesanan_sah'   => 0,
        'kupon_sah'     => 0,
        'belanja'       => 0,
        'menunggu'      => 0,
        'tagihan'       => 0,
        'pertama'       => '',
        'terakhir'      => '',
        'terakhir_sah'  => '',
        'menang'        => 0,
        'demo'          => true,
        'meta'          => member_meta_normalize([], $wa),
        'ada_meta'      => false,
    ];
}

/** Semua member (gabungan pesanan + undian + data kelolaan), urut aktivitas terakhir. */
function member_list(bool $reload = false): array
{
    static $cache = null;
    if ($cache !== null && !$reload) {
        return $cache;
    }

    $rows = [];
    foreach (pesanan_all($reload) as $o) {
        $wa = (string) $o['wa'];
        if ($wa === '') {
            continue;
        }
        if (!isset($rows[$wa])) {
            $rows[$wa] = member_kosong($wa);
        }
        $r = &$rows[$wa];
        $r['pesanan']++;
        if ($r['nama_pesanan'] === '' || $o['created_at'] > $r['terakhir']) {
            $r['nama_pesanan'] = (string) $o['nama'];
            $r['alamat']       = (string) $o['alamat'];
        }
        if ($r['pertama'] === '' || $o['created_at'] < $r['pertama']) {
            $r['pertama'] = $o['created_at'];
        }
        if ($o['created_at'] > $r['terakhir']) {
            $r['terakhir'] = $o['created_at'];
        }
        if (in_array($o['status'], STATUS_SAH, true)) {
            $r['pesanan_sah']++;
            $r['kupon_sah'] += count($o['kupon']);
            $r['belanja']   += (int) $o['total'];
            if ($o['created_at'] > $r['terakhir_sah']) {
                $r['terakhir_sah'] = $o['created_at'];
            }
        } elseif ($o['status'] === 'menunggu') {
            $r['menunggu']++;
            $r['tagihan'] += (int) $o['total'];
        }
        if (empty($o['demo'])) {
            $r['demo'] = false;
        }
        unset($r);
    }

    foreach (undian_all($reload) as $u) {
        $wa = wa_normal((string) $u['pemenang_wa']);
        if ($wa !== '' && isset($rows[$wa])) {
            $rows[$wa]['menang']++;
        }
    }

    foreach (member_meta_all() as $wa => $m) {
        $wa = (string) $wa;
        if (!isset($rows[$wa])) {
            $rows[$wa] = member_kosong($wa);
            $rows[$wa]['demo'] = false;
            $rows[$wa]['pertama'] = $m['created_at'];
        }
        $rows[$wa]['meta']     = $m;
        $rows[$wa]['ada_meta'] = true;
    }

    $hariIni = date('Y-m-d');
    foreach ($rows as $wa => $r) {
        $rows[$wa]['wa'] = (string) $r['wa'];
        $rows[$wa]['nama']   = $r['meta']['nama'] !== '' ? $r['meta']['nama'] : ($r['nama_pesanan'] !== '' ? $r['nama_pesanan'] : 'Tanpa nama');
        $rows[$wa]['segmen'] = member_segmen($r);
        $rows[$wa]['jatuh_tempo'] = $r['meta']['followup'] !== '' && $r['meta']['followup'] <= $hariIni;
        $rows[$wa]['aktivitas'] = max($r['terakhir'], $r['meta']['updated_at'], $r['pertama']);
    }

    $rows = array_values($rows);
    usort($rows, static fn(array $a, array $b): int => strcmp($b['aktivitas'], $a['aktivitas']));
    $cache = $rows;
    return $cache;
}

function member_segmen(array $r): string
{
    if ($r['pesanan_sah'] <= 0) {
        return 'prospek';
    }
    $ts = strtotime($r['terakhir_sah']);
    if ($ts !== false && $ts < time() - MEMBER_PASIF_HARI * 86400) {
        return 'pasif';
    }
    if ($r['pesanan_sah'] >= MEMBER_LOYAL_MIN) {
        return 'loyal';
    }
    return $r['pesanan_sah'] === 1 ? 'baru' : 'aktif';
}

function member_get(string $wa): ?array
{
    $wa = wa_normal($wa);
    if ($wa === '') {
        return null;
    }
    foreach (member_list() as $r) {
        if ($r['wa'] === $wa) {
            return $r;
        }
    }
    return null;
}

function member_pesanan(string $wa): array
{
    $wa = wa_normal($wa);
    return array_values(array_filter(pesanan_all(), static fn(array $o): bool => $o['wa'] === $wa));
}

function member_kemenangan(string $wa): array
{
    $wa = wa_normal($wa);
    return array_values(array_filter(undian_all(), static fn(array $u): bool => wa_normal((string) $u['pemenang_wa']) === $wa));
}

function member_terblokir(string $wa): bool
{
    $wa = wa_normal($wa);
    if ($wa === '') {
        return false;
    }
    return (string) db_val('SELECT `status` FROM ' . t('member') . ' WHERE `wa` = ?', [$wa]) === 'blokir';
}

/** @return list<array{0:string,1:int}> [tag, jumlah member] urut abjad */
function member_tags_all(): array
{
    $n = [];
    foreach (member_list() as $r) {
        foreach ($r['meta']['tags'] as $t) {
            $n['t:' . $t] = ($n['t:' . $t] ?? 0) + 1;   // awalan agar tag angka tidak jadi kunci int
        }
    }
    ksort($n, SORT_STRING);
    $out = [];
    foreach ($n as $k => $c) {
        $out[] = [substr((string) $k, 2), $c];
    }
    return $out;
}

/** Filter + urut untuk tampilan daftar. */
function member_filter(array $f): array
{
    $q      = strtolower(trim((string) ($f['q'] ?? '')));
    $segmen = (string) ($f['segmen'] ?? '');
    $status = (string) ($f['status'] ?? '');
    $tag    = (string) ($f['tag'] ?? '');
    $sort   = (string) ($f['sort'] ?? 'aktivitas');

    $rows = array_values(array_filter(member_list(), static function (array $r) use ($q, $segmen, $status, $tag): bool {
        if ($segmen === 'followup') {
            if (!$r['jatuh_tempo']) {
                return false;
            }
        } elseif ($segmen !== '' && $r['segmen'] !== $segmen) {
            return false;
        }
        if ($status !== '' && $r['meta']['status'] !== $status) {
            return false;
        }
        if ($tag !== '' && !in_array($tag, $r['meta']['tags'], true)) {
            return false;
        }
        if ($q !== '') {
            $hay = strtolower($r['nama'] . ' ' . $r['nama_pesanan'] . ' ' . $r['wa'] . ' ' . $r['meta']['email'] . ' ' . $r['meta']['kota'] . ' ' . implode(' ', $r['meta']['tags']));
            if (!str_contains($hay, $q)) {
                return false;
            }
        }
        return true;
    }));

    $cmp = match ($sort) {
        'belanja'  => static fn(array $a, array $b): int => [$b['belanja'], $b['aktivitas']] <=> [$a['belanja'], $a['aktivitas']],
        'pesanan'  => static fn(array $a, array $b): int => [$b['pesanan_sah'], $b['pesanan']] <=> [$a['pesanan_sah'], $a['pesanan']],
        'nama'     => static fn(array $a, array $b): int => strcasecmp($a['nama'], $b['nama']),
        'followup' => static function (array $a, array $b): int {
            $fa = $a['meta']['followup'] !== '' ? $a['meta']['followup'] : '9999';
            $fb = $b['meta']['followup'] !== '' ? $b['meta']['followup'] : '9999';
            return strcmp($fa, $fb);
        },
        default    => null,
    };
    if ($cmp) {
        usort($rows, $cmp);
    }
    return $rows;
}

function member_statistik(): array
{
    $s = ['total' => 0, 'prospek' => 0, 'aktif' => 0, 'loyal' => 0, 'pasif' => 0, 'followup' => 0, 'vip' => 0, 'blokir' => 0];
    foreach (member_list() as $r) {
        $s['total']++;
        if ($r['segmen'] === 'prospek') {
            $s['prospek']++;
        } elseif ($r['segmen'] === 'loyal') {
            $s['loyal']++;
        } elseif ($r['segmen'] === 'pasif') {
            $s['pasif']++;
        } else {
            $s['aktif']++;
        }
        if ($r['jatuh_tempo']) {
            $s['followup']++;
        }
        if ($r['meta']['status'] === 'vip') {
            $s['vip']++;
        } elseif ($r['meta']['status'] === 'blokir') {
            $s['blokir']++;
        }
    }
    return $s;
}

/* =========================== perubahan =========================== */

/**
 * Simpan profil kelolaan. $baru = true untuk member yang ditambah manual.
 * @return array{ok:bool,wa?:string,error?:string}
 */
function member_simpan(string $wa, array $in, bool $baru = false): array
{
    $wa = wa_normal($wa);
    if (slen($wa) < 9 || slen($wa) > 15) {
        return ['ok' => false, 'error' => 'Nomor WhatsApp tidak valid (9–15 digit).'];
    }
    $nama  = trim(preg_replace('/\s+/', ' ', (string) ($in['nama'] ?? '')) ?? '');
    $email = trim((string) ($in['email'] ?? ''));
    $kota  = trim((string) ($in['kota'] ?? ''));
    $stat  = (string) ($in['status'] ?? 'normal');
    $fu    = trim((string) ($in['followup'] ?? ''));
    // Bila form mengirim nilai awal dan tidak diubah, jangan timpa jadwal yang mungkin baru diatur dari riwayat kontak.
    $fuTetap = array_key_exists('followup_awal', $in) && $fu === trim((string) $in['followup_awal']);
    $cat   = trim((string) ($in['catatan'] ?? ''));

    if ($baru) {
        if ($nama === '') {
            return ['ok' => false, 'error' => 'Nama member wajib diisi.'];
        }
        if (member_get($wa) !== null) {
            return ['ok' => false, 'error' => 'Nomor ' . $wa . ' sudah terdaftar sebagai member.', 'wa' => $wa];
        }
    }
    if (slen($nama) > 80 || slen($kota) > 60 || slen($cat) > 2000) {
        return ['ok' => false, 'error' => 'Isian terlalu panjang (nama maks. 80, kota maks. 60, catatan maks. 2.000 karakter).'];
    }
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return ['ok' => false, 'error' => 'Format email tidak valid.'];
    }
    if (!array_key_exists($stat, MEMBER_STATUS)) {
        $stat = 'normal';
    }
    if ($fu !== '' && !member_tanggal_valid($fu)) {
        return ['ok' => false, 'error' => 'Tanggal follow-up tidak valid.'];
    }
    $tags = [];
    foreach (preg_split('/[,\n]+/', (string) ($in['tags'] ?? '')) ?: [] as $t) {
        $t = member_tag_bersih($t);
        if ($t !== '' && !in_array($t, $tags, true)) {
            $tags[] = $t;
        }
    }
    if (count($tags) > MEMBER_TAG_MAKS) {
        return ['ok' => false, 'error' => 'Maksimal ' . MEMBER_TAG_MAKS . ' tag per member.'];
    }

    $now = date('Y-m-d H:i:s');
    db_tx(static function () use ($wa, $nama, $email, $kota, $stat, $tags, $cat, $fu, $fuTetap, $now): void {
        $ada = db_one('SELECT `followup` FROM ' . t('member') . ' WHERE `wa` = ? FOR UPDATE', [$wa]);
        $fuSimpan = $fuTetap && $ada !== null ? ($ada['followup'] ?? null) : db_tgl($fu);
        if ($ada === null) {
            db_run(
                'INSERT INTO ' . t('member') . ' (`wa`, `nama`, `email`, `kota`, `status`, `tags`, `catatan`, `followup`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$wa, $nama, $email, $kota, $stat, db_json($tags), $cat, $fuSimpan, $now, $now]
            );
        } else {
            db_run(
                'UPDATE ' . t('member') . ' SET `nama` = ?, `email` = ?, `kota` = ?, `status` = ?, `tags` = ?, `catatan` = ?, `followup` = ?, `updated_at` = ? WHERE `wa` = ?',
                [$nama, $email, $kota, $stat, db_json($tags), $cat, $fuSimpan, $now, $wa]
            );
        }
    });
    member_list(true);
    log_add('member', ($baru ? 'Tambah member ' : 'Ubah profil member ') . mask_wa($wa) . ($stat === 'blokir' ? ' (diblokir)' : ''));
    return ['ok' => true, 'wa' => $wa];
}

/**
 * Catat kontak/interaksi dan atur jadwal follow-up berikutnya ('' = tidak ada).
 * @return array{ok:bool,error?:string}
 */
function member_catat_kontak(string $wa, string $tipe, string $isi, string $followup): array
{
    $wa  = wa_normal($wa);
    $isi = trim($isi);
    if ($wa === '' || member_get($wa) === null) {
        return ['ok' => false, 'error' => 'Member tidak ditemukan.'];
    }
    if ($isi === '') {
        return ['ok' => false, 'error' => 'Isi catatan kontak wajib diisi.'];
    }
    if (slen($isi) > 1000) {
        return ['ok' => false, 'error' => 'Catatan kontak maksimal 1.000 karakter.'];
    }
    if (!array_key_exists($tipe, MEMBER_KONTAK)) {
        $tipe = 'catatan';
    }
    $followup = trim($followup);
    if ($followup !== '' && !member_tanggal_valid($followup)) {
        return ['ok' => false, 'error' => 'Tanggal follow-up tidak valid.'];
    }
    $now = date('Y-m-d H:i:s');
    db_tx(static function () use ($wa, $tipe, $isi, $followup, $now): void {
        db_run(
            'INSERT INTO ' . t('member') . ' (`wa`, `tags`, `catatan`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE `wa` = `wa`',
            [$wa, '[]', '', $now, $now]
        );
        db_run(
            'INSERT INTO ' . t('member_kontak') . ' (`id`, `wa`, `tipe`, `isi`, `at`) VALUES (?, ?, ?, ?, ?)',
            ['k' . bin2hex(random_bytes(5)), $wa, $tipe, $isi, $now]
        );
        db_run('UPDATE ' . t('member') . ' SET `followup` = ?, `updated_at` = ? WHERE `wa` = ?', [db_tgl($followup), $now, $wa]);
        // Simpan hanya MEMBER_KONTAK_MAKS catatan terakhir per member.
        $batas = db_one(
            'SELECT `at`, `id` FROM ' . t('member_kontak') . ' WHERE `wa` = ? ORDER BY `at` DESC, `id` DESC LIMIT 1 OFFSET ' . MEMBER_KONTAK_MAKS,
            [$wa]
        );
        if ($batas !== null) {
            db_run(
                'DELETE FROM ' . t('member_kontak') . ' WHERE `wa` = ? AND (`at` < ? OR (`at` = ? AND `id` <= ?))',
                [$wa, $batas['at'], $batas['at'], $batas['id']]
            );
        }
    });
    member_list(true);
    log_add('member', 'Catat kontak (' . MEMBER_KONTAK[$tipe] . ') dengan ' . mask_wa($wa));
    return ['ok' => true];
}

function member_hapus_kontak(string $wa, string $id): bool
{
    $wa   = wa_normal($wa);
    if ($wa === '' || $id === '') {
        return false;
    }
    $done = db_run('DELETE FROM ' . t('member_kontak') . ' WHERE `wa` = ? AND `id` = ?', [$wa, $id])->rowCount() > 0;
    member_list(true);
    return $done;
}

/** Hapus data kelolaan CRM saja (pesanan & undian tetap utuh). */
function member_hapus_data(string $wa): bool
{
    $wa   = wa_normal($wa);
    $done = db_tx(static function () use ($wa): bool {
        db_run('DELETE FROM ' . t('member_kontak') . ' WHERE `wa` = ?', [$wa]);
        return db_run('DELETE FROM ' . t('member') . ' WHERE `wa` = ?', [$wa])->rowCount() > 0;
    });
    member_list(true);
    if ($done) {
        log_add('member', 'Data CRM member ' . mask_wa($wa) . ' dihapus');
    }
    return $done;
}

/* =========================== ekspor =========================== */

function member_csv(array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="member-bisauntung-' . date('Ymd-His') . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    if ($out === false) {
        return;
    }
    fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
    fputcsv($out, ['Nama', 'WhatsApp', 'Email', 'Kota', 'Segmen', 'Status', 'Tag', 'Pesanan', 'Pesanan sah', 'Kupon sah', 'Total belanja', 'Menang', 'Pesanan pertama', 'Pesanan terakhir', 'Follow-up', 'Catatan'], ';', '"', '');
    foreach ($rows as $r) {
        fputcsv($out, [
            member_csv_aman($r['nama']),
            $r['wa'],
            member_csv_aman($r['meta']['email']),
            member_csv_aman($r['meta']['kota']),
            MEMBER_SEGMEN[$r['segmen']][0],
            MEMBER_STATUS[$r['meta']['status']][0],
            member_csv_aman(implode(', ', $r['meta']['tags'])),
            $r['pesanan'],
            $r['pesanan_sah'],
            $r['kupon_sah'],
            $r['belanja'],
            $r['menang'],
            $r['pertama'],
            $r['terakhir'],
            $r['meta']['followup'],
            member_csv_aman($r['meta']['catatan']),
        ], ';', '"', '');
    }
    fclose($out);
}

/** Cegah formula injection saat CSV dibuka di Excel. */
function member_csv_aman(string $v): string
{
    return $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $v : $v;
}
