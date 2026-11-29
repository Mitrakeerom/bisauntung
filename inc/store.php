<?php
/**
 * Penyimpanan data BisaUntung.com — MySQL/MariaDB (lihat inc/db.php).
 *
 * Fungsi publik (produk_all, pesanan_buat, undian_undi, …) sama seperti versi berkas JSON,
 * sehingga halaman tidak perlu tahu di mana data disimpan. Bacaan per permintaan di-cache;
 * setiap perubahan langsung ditulis ke tabel dan cache dimuat ulang.
 *
 * Model: satu produk dibagi menjadi N kupon. 1 kupon = 1 nomor undian.
 * Kupon dianggap terisi begitu ada pesanan (kecuali pesanan ditolak).
 * Saat seluruh kupon habis, produk otomatis berstatus "siap-undi" dan berhenti dijual.
 * Pemesanan & undian berjalan dalam transaksi dengan kunci baris produk agar nomor kupon
 * tidak pernah dobel walau ada pesanan bersamaan.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';

/* =========================== PENGATURAN =========================== */

function settings_all(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = [];
        // Seed, komitmen, daftar peserta undian, dan jadwal dibaca terpisah (bisa banyak dan besar).
        foreach (db_all('SELECT `k`, `v` FROM ' . t('settings') . ' WHERE `k` NOT LIKE \'seed:%\' AND `k` NOT LIKE \'komitmen:%\' AND `k` NOT LIKE \'beacon:%\' AND `k` NOT LIKE \'peserta:%\' AND `k` NOT LIKE \'jadwal:%\' AND `k` NOT LIKE \'salah:%\'') as $r) {
            $cache[(string) $r['k']] = (string) $r['v'];
        }
    }
    return $cache;
}

function settings_get(string $key, string $default = ''): string
{
    $v = settings_all()[$key] ?? null;
    return is_string($v) && $v !== '' ? $v : $default;
}

function settings_set(array $kv): void
{
    $st = db()->prepare('INSERT INTO ' . t('settings') . ' (`k`, `v`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `v` = VALUES(`v`)');
    db_tx(static function () use ($kv, $st): void {
        foreach ($kv as $k => $v) {
            $st->execute([(string) $k, trim((string) $v)]);
        }
    });
    settings_all(true);
}

function site_operator(): string
{
    return settings_get('operator', SITE_OPERATOR);
}

function site_email(): string
{
    return settings_get('kontak_email', CONTACT_EMAIL_DEF);
}

function site_wa(): string
{
    return settings_get('kontak_wa', CONTACT_WA_DEF);
}

function site_wa_display(): string
{
    return settings_get('kontak_wa_display', CONTACT_WA_DISPLAY_DEF);
}

function site_wa_link(): string
{
    return wa_link_dari(site_wa());
}

function site_jam(): string
{
    return settings_get('jam_layanan', 'Senin–Sabtu, 09.00–17.00 WIT');
}

/* ---------------- penyelenggara & perizinan ---------------- */

/** Badan hukum penyelenggara/pemilik undian (mis. "CV. Zawannaja Berkah Sukses"). */
function site_badan(): string
{
    return settings_get('badan_hukum', SITE_BADAN_DEF);
}

/** NIB / nomor induk berusaha (kosong = belum diisi pengelola). */
function site_nib(): string
{
    return settings_get('nib', SITE_NIB_DEF);
}

/** Nomor akta pendirian / SK Kemenkumham (opsional). */
function site_akta(): string
{
    return settings_get('akta', SITE_AKTA_DEF);
}

/** Alamat kantor penyelenggara. */
function site_kantor(): string
{
    return settings_get('kantor', SITE_KANTOR_DEF);
}

/** Kalimat status perizinan. */
function site_izin_note(): string
{
    return settings_get('izin_note', SITE_IZIN_NOTE_DEF);
}

/** Label ringkas untuk footer: "CV. …" */
function site_penyelenggara(): string
{
    $badan = site_badan();
    return $badan !== '' ? $badan : site_operator();
}

/** Rekening tujuan transfer: array{ bank, nomor, nama }. */
function rekening_all(): array
{
    $rows = [];
    foreach (lines_raw(settings_get('rekening', '')) as $line) {
        $p = array_map('trim', explode('|', $line));
        if (count($p) < 2 || $p[0] === '' || $p[1] === '') {
            continue;
        }
        $rows[] = ['bank' => $p[0], 'nomor' => $p[1], 'nama' => $p[2] ?? ''];
    }
    return $rows ?: REKENING_DEF;
}

function rekening_text(): string
{
    $out = [];
    foreach (rekening_all() as $r) {
        $out[] = $r['bank'] . ' | ' . $r['nomor'] . ' | ' . $r['nama'];
    }
    return implode("\n", $out);
}

function pembayaran_catatan(): string
{
    return settings_get('pembayaran_catatan', PEMBAYARAN_CATATAN_DEF);
}

/* =========================== LOG AKTIVITAS =========================== */

const LOG_MAKS = 200;

function log_all(): array
{
    $rows = [];
    foreach (db_all('SELECT `at`, `aksi`, `detail` FROM ' . t('aktivitas') . ' ORDER BY `id` DESC LIMIT ' . LOG_MAKS) as $r) {
        $rows[] = ['at' => (string) $r['at'], 'aksi' => (string) $r['aksi'], 'detail' => (string) $r['detail']];
    }
    return $rows;
}

function log_add(string $aksi, string $detail): void
{
    // Catat nama operator yang melakukan aksi — hanya untuk permintaan dari panel.
    if (basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'admin.php'
        && !empty($_SESSION['admin_ok']) && ($_SESSION['admin_level'] ?? '') === 'operator'
        && !in_array($aksi, ['masuk', 'keluar'], true)) {
        $nama = trim((string) ($_SESSION['admin_name'] ?? ''));
        if ($nama !== '') {
            $detail .= ' · oleh ' . $nama;
        }
    }
    db_run('INSERT INTO ' . t('aktivitas') . ' (`at`, `aksi`, `detail`) VALUES (?, ?, ?)', [date('Y-m-d H:i:s'), substr($aksi, 0, 32), $detail]);
    // Simpan hanya LOG_MAKS entri terakhir.
    $batas = db_val('SELECT `id` FROM ' . t('aktivitas') . ' ORDER BY `id` DESC LIMIT 1 OFFSET ' . LOG_MAKS);
    if ($batas !== null) {
        db_run('DELETE FROM ' . t('aktivitas') . ' WHERE `id` <= ?', [(int) $batas]);
    }
}

function log_clear(): void
{
    db_run('DELETE FROM ' . t('aktivitas'));
}

/* =========================== PRODUK =========================== */

function kategori_nama(string $slug): string
{
    return KATEGORI[$slug][0] ?? 'Lain-lain';
}

function kategori_ikon(string $slug): string
{
    return KATEGORI[$slug][1] ?? 'gift';
}

/**
 * Lengkapi/normalisasi data produk.
 * Data lama (harga + kupon_per_unit + kuota) ikut dikonversi ke model kupon.
 */
function produk_normalize(array $r): array
{
    $jumlah = (int) ($r['jumlah_kupon'] ?? 0);
    if ($jumlah <= 0) {
        // Data versi lama: jumlah kupon = kupon per unit.
        $jumlah = max(1, (int) ($r['kupon_per_unit'] ?? JUMLAH_KUPON_DEF));
    }
    $jumlah = min(KUPON_MAKS, $jumlah);
    $nilai  = (int) ($r['nilai'] ?? 0);
    if ($nilai <= 0) {
        $nilai = (int) ($r['harga'] ?? 0);
    }
    $hk = (int) ($r['harga_kupon'] ?? 0);
    if ($hk <= 0) {
        $hk = $nilai > 0 ? max(1, (int) round($nilai / $jumlah)) : 0;
    }
    $status = (string) ($r['status'] ?? 'draf');
    if (!array_key_exists($status, STATUS_PRODUK)) {
        $status = $status === 'aktif' ? 'aktif' : 'draf';
    }
    return [
        'id'           => (string) ($r['id'] ?? ''),
        'slug'         => (string) ($r['slug'] ?? slugify((string) ($r['nama'] ?? 'produk'))),
        'nama'         => (string) ($r['nama'] ?? 'Produk'),
        'kategori'     => array_key_exists((string) ($r['kategori'] ?? ''), KATEGORI) ? (string) $r['kategori'] : 'lainnya',
        'hadiah'       => (string) ($r['hadiah'] ?? ''),
        'ringkasan'    => (string) ($r['ringkasan'] ?? ''),
        'deskripsi'    => (string) ($r['deskripsi'] ?? ''),
        'nilai'        => $nilai,
        'jumlah_kupon' => $jumlah,
        'harga_kupon'  => $hk,
        'putaran'      => max(1, (int) ($r['putaran'] ?? 1)),
        'foto'         => (string) ($r['foto'] ?? ''),
        'galeri'       => array_values(array_filter(array_map('strval', (array) ($r['galeri'] ?? [])), 'img_valid')),
        'spesifikasi'  => array_values(array_map('strval', (array) ($r['spesifikasi'] ?? []))),
        'status'       => $status,
        'unggulan'     => (bool) ($r['unggulan'] ?? false),
        'demo'         => (bool) ($r['demo'] ?? false),
        'tutup_manual' => (bool) ($r['tutup_manual'] ?? false),
        'created_at'   => (string) ($r['created_at'] ?? date('Y-m-d H:i:s')),
        'updated_at'   => (string) ($r['updated_at'] ?? date('Y-m-d H:i:s')),
        // ---- pengaturan undian (giveaway) ----
        'mulai'           => (string) ($r['mulai'] ?? ''),
        'selesai'         => (string) ($r['selesai'] ?? ''),
        'kupon_min'       => max(0, min($jumlah, (int) ($r['kupon_min'] ?? 0))),
        'maks_per_wa'     => max(0, (int) ($r['maks_per_wa'] ?? 0)),
        'jumlah_pemenang' => max(1, min($jumlah, PEMENANG_MAKS, (int) ($r['jumlah_pemenang'] ?? 1))),
        'pilih_nomor'     => (bool) ($r['pilih_nomor'] ?? false),
        'undi_otomatis'   => (bool) ($r['undi_otomatis'] ?? false),
        'relist'          => (bool) ($r['relist'] ?? true),
        'pertanyaan'      => pertanyaan_normalize($r['pertanyaan'] ?? null),
    ];
}

/** Pertanyaan sebelum membeli: ['soal' => string, 'opsi' => list<string>, 'jawaban' => int] ('' soal = tidak ada). */
function pertanyaan_normalize($q): array
{
    if (is_string($q)) {
        $q = json_decode($q, true);
    }
    $q    = is_array($q) ? $q : [];
    $soal = trim((string) ($q['soal'] ?? ''));
    $opsi = array_values(array_filter(array_map(static fn($o): string => trim((string) $o), (array) ($q['opsi'] ?? [])), static fn(string $o): bool => $o !== ''));
    $jwb  = (int) ($q['jawaban'] ?? -1);
    if ($soal === '' || count($opsi) < 2 || $jwb < 0 || $jwb >= count($opsi)) {
        return ['soal' => '', 'opsi' => [], 'jawaban' => -1];
    }
    return ['soal' => $soal, 'opsi' => $opsi, 'jawaban' => $jwb];
}

function produk_all(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $rows = [];
        foreach (db_all('SELECT * FROM ' . t('produk') . ' ORDER BY `urutan` ASC, `created_at` DESC') as $r) {
            $rows[] = produk_normalize(produk_dari_db($r));
        }
        $cache = $rows;
    }
    return $cache;
}

/** Baris tabel produk → bentuk array aplikasi. */
function produk_dari_db(array $r): array
{
    $r['galeri']      = db_json_list($r['galeri'] ?? '');
    $r['spesifikasi'] = db_json_list($r['spesifikasi'] ?? '');
    $r['unggulan']    = (bool) (int) ($r['unggulan'] ?? 0);
    $r['demo']        = (bool) (int) ($r['demo'] ?? 0);
    $r['tutup_manual'] = (bool) (int) ($r['tutup_manual'] ?? 0);
    $r['mulai']       = (string) ($r['mulai'] ?? '');
    $r['selesai']     = (string) ($r['selesai'] ?? '');
    foreach (['pilih_nomor', 'undi_otomatis', 'relist'] as $k) {
        if (array_key_exists($k, $r)) {
            $r[$k] = (bool) (int) $r[$k];
        }
    }
    return $r;
}

/** Simpan (insert/update) satu baris produk yang sudah dinormalisasi. */
function produk_tulis(array $row, ?int $urutan = null): void
{
    $kol = [
        'slug' => $row['slug'], 'nama' => $row['nama'], 'kategori' => $row['kategori'], 'hadiah' => $row['hadiah'],
        'ringkasan' => $row['ringkasan'], 'deskripsi' => $row['deskripsi'], 'nilai' => (int) $row['nilai'],
        'jumlah_kupon' => (int) $row['jumlah_kupon'], 'harga_kupon' => (int) $row['harga_kupon'], 'putaran' => (int) $row['putaran'],
        'foto' => $row['foto'], 'galeri' => db_json((array) $row['galeri']), 'spesifikasi' => db_json((array) $row['spesifikasi']),
        'status' => $row['status'], 'unggulan' => $row['unggulan'] ? 1 : 0, 'demo' => $row['demo'] ? 1 : 0,
        'tutup_manual' => !empty($row['tutup_manual']) ? 1 : 0,
        'created_at' => $row['created_at'], 'updated_at' => $row['updated_at'],
        'mulai' => db_tgl((string) ($row['mulai'] ?? '')), 'selesai' => db_tgl((string) ($row['selesai'] ?? '')),
        'kupon_min' => (int) ($row['kupon_min'] ?? 0), 'maks_per_wa' => (int) ($row['maks_per_wa'] ?? 0),
        'jumlah_pemenang' => max(1, (int) ($row['jumlah_pemenang'] ?? 1)),
        'pilih_nomor' => !empty($row['pilih_nomor']) ? 1 : 0, 'undi_otomatis' => !empty($row['undi_otomatis']) ? 1 : 0,
        'relist' => !array_key_exists('relist', $row) || !empty($row['relist']) ? 1 : 0,
        'pertanyaan' => ($q = pertanyaan_normalize($row['pertanyaan'] ?? null))['soal'] !== '' ? (string) json_encode($q, JSON_UNESCAPED_UNICODE) : null,
    ];
    $ada = db_val('SELECT 1 FROM ' . t('produk') . ' WHERE `id` = ?', [$row['id']]) !== null;
    if ($ada) {
        $set = implode(', ', array_map(static fn(string $k): string => '`' . $k . '` = ?', array_keys($kol)));
        db_run('UPDATE ' . t('produk') . ' SET ' . $set . ' WHERE `id` = ?', [...array_values($kol), $row['id']]);
        return;
    }
    if ($urutan === null) {
        // Produk baru tampil paling atas (sama seperti versi berkas).
        $urutan = (int) db_val('SELECT COALESCE(MIN(`urutan`), 0) FROM ' . t('produk')) - 1;
    }
    $kol = ['id' => $row['id'], 'urutan' => $urutan] + $kol;
    db_run(
        'INSERT INTO ' . t('produk') . ' (`' . implode('`, `', array_keys($kol)) . '`) VALUES (' . implode(', ', array_fill(0, count($kol), '?')) . ')',
        array_values($kol)
    );
}

function produk_get(string $key): ?array
{
    $key = trim($key);
    if ($key === '') {
        return null;
    }
    foreach (produk_all() as $p) {
        if ($p['id'] === $key || $p['slug'] === $key) {
            return $p;
        }
    }
    return null;
}

/**
 * Produk ini data contoh? Dipakai untuk memisahkan data contoh dari data nyata:
 * pesanan contoh hanya ikut pada produk contoh, tidak pernah mencemari produk nyata.
 */
function produk_demo_flag(string $produkId): bool
{
    static $peta = [];
    if (!array_key_exists($produkId, $peta)) {
        $p = produk_get($produkId);
        $peta[$produkId] = $p !== null && !empty($p['demo']);
    }
    return $peta[$produkId];
}

/** Produk yang boleh tampil & masih bisa dipesan (dipakai katalog publik). */
function produk_aktif(): array
{
    return array_values(array_filter(produk_all(), static fn(array $p): bool => produk_tersedia($p)));
}

/** Semua produk yang tampil di publik (termasuk yang kuponnya habis / siap diundi). */
function produk_publik(): array
{
    return array_values(array_filter(produk_all(), static fn(array $p): bool => in_array($p['status'], ['aktif', 'siap-undi'], true)));
}

/** Undian sudah dimulai (tanpa tanggal mulai = langsung dimulai)? */
function produk_sudah_mulai(array $p): bool
{
    return (string) $p['mulai'] === '' || (string) $p['mulai'] <= date('Y-m-d H:i:s');
}

/** Waktu undian sudah habis (punya tanggal selesai dan sudah lewat)? */
function produk_waktu_habis(array $p): bool
{
    return (string) $p['selesai'] !== '' && (string) $p['selesai'] <= date('Y-m-d H:i:s');
}

function produk_slug_unik(string $slug, string $exceptId = ''): string
{
    $base  = slugify($slug);
    $slug  = $base;
    $n     = 2;
    $taken = [];
    foreach (produk_all() as $p) {
        if ($p['id'] !== $exceptId) {
            $taken[] = $p['slug'];
        }
    }
    while (in_array($slug, $taken, true)) {
        $slug = $base . '-' . $n++;
    }
    return $slug;
}

/* ---------------------- status kupon satu produk ---------------------- */

/** Kupon terisi pada putaran berjalan (semua pesanan kecuali yang ditolak). */
function kupon_terisi(string $produkId, int $putaran): int
{
    if (function_exists('pesanan_all')) {
        $n          = 0;
        $produkDemo = produk_demo_flag($produkId);
        foreach (pesanan_all() as $o) {
            if ($o['produk_id'] !== $produkId || $o['putaran'] !== $putaran) {
                continue;
            }
            if (in_array($o['status'], STATUS_BEBAS_KUPON, true)) {
                continue; // nomor sudah dilepas (ditolak / dana dikembalikan)
            }
            if (!empty($o['demo']) && !$produkDemo) {
                continue; // data contoh tidak boleh mengisi kupon produk nyata
            }
            $n += count($o['kupon']);
        }
        return $n;
    }
    return 0;
}

/** Kupon pada putaran berjalan. */
function kupon_terjual(array $p): int
{
    return kupon_terisi($p['id'], (int) $p['putaran']);
}

/** Sisa kupon yang masih bisa dipesan. */
function kupon_sisa(array $p): int
{
    return max(0, (int) $p['jumlah_kupon'] - kupon_terjual($p));
}

/** Apakah produk masih menerima pesanan kupon. */
function produk_tersedia(array $p): bool
{
    return $p['status'] === 'aktif' && produk_sudah_mulai($p) && !produk_waktu_habis($p) && kupon_sisa($p) > 0;
}

/** Label keadaan kupon untuk tampilan: [kode, teks singkat, teks panjang]. */
function produk_keadaan(array $p): array
{
    $habis = kupon_sisa($p) <= 0;
    if ($p['status'] === 'draf') {
        return ['draf', 'Draf', 'Belum ditampilkan ke publik'];
    }
    if ($p['status'] === 'selesai') {
        return ['selesai', 'Ditutup', 'Putaran sudah selesai'];
    }
    if ($p['status'] === 'gagal') {
        return ['gagal', 'Undian gagal', 'Kupon sah tidak mencapai batas minimum ' . num((int) $p['kupon_min']) . ' kupon'];
    }
    if ($p['status'] === 'aktif' && !produk_sudah_mulai($p)) {
        return ['segera', 'Segera dibuka', 'Dibuka ' . tanggal_id((string) $p['mulai'], true)];
    }
    if ($p['status'] === 'siap-undi' && !$habis && produk_waktu_habis($p)) {
        return ['siap', 'Waktu habis', 'Waktu undian berakhir — menunggu diundi'];
    }
    if ($p['status'] === 'siap-undi' && !$habis) {
        // Ditutup karena undian dibatalkan (tutup_manual): kupon masih ada,
        // tetapi penjualan sengaja tidak dibuka lagi sampai diundi ulang.
        return ['siap', 'Ditutup', 'Penjualan ditutup — menunggu undian diulang'];
    }
    if ($p['status'] === 'siap-undi' || $habis) {
        return ['siap', 'Kupon habis', 'Kupon habis — produk ditutup dan siap diundi'];
    }
    return ['buka', 'Kupon tersedia', 'Sisa ' . num(kupon_sisa($p)) . ' kupon dari ' . num((int) $p['jumlah_kupon'])];
}

/**
 * Sinkronkan status produk dengan keadaan kupon:
 * habis → "siap-undi" (otomatis tutup), ada kupon → "aktif".
 * Hanya menyentuh status aktif/siap-undi agar draf/selesai buatan pengelola tidak diubah.
 */
function produk_sinkron_status(?string $hanyaId = null): void
{
    $ubah = 0;
    foreach (produk_all(true) as $p) {
        if ($hanyaId !== null && $p['id'] !== $hanyaId) {
            continue;
        }
        if (!in_array($p['status'], ['aktif', 'siap-undi'], true)) {
            continue;
        }
        // Ditutup bila kupon habis, atau bila tanggal selesai undian sudah lewat.
        $habis = kupon_terisi($p['id'], (int) $p['putaran']) >= (int) $p['jumlah_kupon'];
        $baru  = $habis || produk_waktu_habis($p) ? 'siap-undi' : 'aktif';
        // Putaran yang sengaja ditutup (mis. hasil undian dibatalkan) tidak boleh
        // dibuka lagi otomatis hanya karena kuponnya masih tersisa.
        if ($baru === 'aktif' && !empty($p['tutup_manual'])) {
            continue;
        }
        if ($baru !== $p['status']) {
            $n = db_run(
                'UPDATE ' . t('produk') . ' SET `status` = ?, `updated_at` = ? WHERE `id` = ? AND `status` = ?',
                [$baru, date('Y-m-d H:i:s'), $p['id'], $p['status']]
            )->rowCount();
            if ($n === 0) {
                continue; // sudah diubah permintaan lain
            }
            $ubah++;
            log_add('produk', $baru === 'siap-undi'
                ? ($habis ? 'Kupon ' . $p['nama'] . ' habis — produk otomatis ditutup & siap diundi' : 'Waktu undian ' . $p['nama'] . ' berakhir — produk ditutup & siap diundi')
                : 'Kupon ' . $p['nama'] . ' kembali tersedia — produk dibuka lagi');
        }
    }
    if ($ubah > 0) {
        produk_all(true);
    }
}

/* ---------------------- simpan / hapus produk ---------------------- */

function produk_save(array $in, string $id = ''): array
{
    $nama = trim((string) ($in['nama'] ?? ''));
    if ($nama === '') {
        return ['ok' => false, 'error' => 'Nama produk wajib diisi.'];
    }
    $jumlah = (int) ($in['jumlah_kupon'] ?? 0);
    if ($jumlah < 1 || $jumlah > KUPON_MAKS) {
        return ['ok' => false, 'error' => 'Jumlah kupon harus antara 1 dan ' . num(KUPON_MAKS) . '.'];
    }
    $nilai = (int) preg_replace('/\D+/', '', (string) ($in['nilai'] ?? '0'));
    $hk    = (int) preg_replace('/\D+/', '', (string) ($in['harga_kupon'] ?? '0'));
    if ($hk <= 0) {
        if ($nilai <= 0) {
            return ['ok' => false, 'error' => 'Isi nilai produk atau harga per kupon.'];
        }
        // Dibulatkan ke atas agar total seluruh kupon tidak pernah kurang dari nilai produk.
        $hk = max(1, (int) ceil($nilai / $jumlah));
    }
    if ($nilai <= 0) {
        $nilai = $hk * $jumlah;
    }
    $kategori = (string) ($in['kategori'] ?? 'lainnya');
    if (!array_key_exists($kategori, KATEGORI)) {
        $kategori = 'lainnya';
    }
    // "siap-undi" dan "gagal" hanya diatur sistem; dari form hanya dibuka / ditutup / draf.
    $status = (string) ($in['status'] ?? 'aktif');
    if (!in_array($status, STATUS_PRODUK_FORM, true)) {
        $status = '';
    }

    $existing = $id !== '' ? produk_get($id) : null;
    if ($id !== '' && !$existing) {
        return ['ok' => false, 'error' => 'Produk tidak ditemukan.'];
    }
    // ---- pengaturan undian ----
    $mulai   = produk_tgl_masuk((string) ($in['mulai'] ?? ''));
    $selesai = produk_tgl_masuk((string) ($in['selesai'] ?? ''));
    if ($mulai === null || $selesai === null) {
        return ['ok' => false, 'error' => 'Format tanggal mulai/selesai undian tidak valid.'];
    }
    if ($mulai !== '' && $selesai !== '' && $selesai <= $mulai) {
        return ['ok' => false, 'error' => 'Tanggal selesai undian harus setelah tanggal mulai.'];
    }
    $kuponMin = max(0, (int) ($in['kupon_min'] ?? 0));
    if ($kuponMin > $jumlah) {
        return ['ok' => false, 'error' => 'Kupon minimum tidak boleh melebihi jumlah kupon.'];
    }
    $pemenang = max(1, (int) ($in['jumlah_pemenang'] ?? 1));
    if ($pemenang > min($jumlah, PEMENANG_MAKS)) {
        return ['ok' => false, 'error' => 'Jumlah pemenang maksimal ' . min($jumlah, PEMENANG_MAKS) . ' (tidak boleh melebihi jumlah kupon).'];
    }
    $maksWa = max(0, (int) ($in['maks_per_wa'] ?? 0));
    $soal   = trim((string) ($in['soal'] ?? ''));
    $tanya  = ['soal' => '', 'opsi' => [], 'jawaban' => -1];
    if ($soal !== '') {
        $opsi = lines((string) ($in['opsi'] ?? ''));
        $jwb  = (int) ($in['jawaban'] ?? 0) - 1;
        if (count($opsi) < 2) {
            return ['ok' => false, 'error' => 'Pertanyaan butuh minimal 2 pilihan jawaban (satu per baris).'];
        }
        if ($jwb < 0 || $jwb >= count($opsi)) {
            return ['ok' => false, 'error' => 'Nomor jawaban benar harus antara 1 dan ' . count($opsi) . '.'];
        }
        $tanya = pertanyaan_normalize(['soal' => $soal, 'opsi' => $opsi, 'jawaban' => $jwb]);
    }

    // Jumlah kupon tidak boleh lebih kecil dari kupon yang sudah terjual pada putaran ini.
    if ($existing) {
        $terjual = kupon_terjual($existing);
        if ($jumlah < $terjual) {
            return ['ok' => false, 'error' => 'Jumlah kupon tidak boleh kurang dari ' . num($terjual) . ' kupon yang sudah terjual pada putaran ini.'];
        }
    }

    $now = date('Y-m-d H:i:s');
    // Putaran yang sengaja ditutup (mis. setelah undian dibatalkan) tetap tertutup
    // kecuali pengelola memilih status "Dibuka" pada form produk.
    $tutupManual = $status === 'aktif' ? false : (bool) ($existing['tutup_manual'] ?? false);
    $row = [
        'id'           => $existing['id'] ?? ('p' . substr(bin2hex(random_bytes(5)), 0, 9)),
        'slug'         => produk_slug_unik((string) ($in['slug'] ?? '') !== '' ? (string) $in['slug'] : $nama, $existing['id'] ?? ''),
        'nama'         => $nama,
        'kategori'     => $kategori,
        'hadiah'       => trim((string) ($in['hadiah'] ?? '')),
        'ringkasan'    => trim((string) ($in['ringkasan'] ?? '')),
        'deskripsi'    => trim((string) ($in['deskripsi'] ?? '')),
        'nilai'        => $nilai,
        'jumlah_kupon' => $jumlah,
        'harga_kupon'  => $hk,
        'putaran'      => $existing['putaran'] ?? 1,
        'foto'         => img_valid((string) ($in['foto'] ?? '')) ? trim((string) $in['foto']) : '',
        'galeri'       => array_slice(array_values(array_filter(array_map('strval', (array) ($in['galeri'] ?? [])), 'img_valid')), 0, 10),
        'spesifikasi'  => array_slice(lines((string) ($in['spesifikasi'] ?? '')), 0, 12),
        'status'       => $status,
        'unggulan'     => !empty($in['unggulan']),
        'demo'         => (bool) ($existing['demo'] ?? false),
        'tutup_manual' => $tutupManual,
        'created_at'   => $existing['created_at'] ?? $now,
        'updated_at'   => $now,
        'mulai'           => $mulai,
        'selesai'         => $selesai,
        'kupon_min'       => $kuponMin,
        'maks_per_wa'     => $maksWa,
        'jumlah_pemenang' => $pemenang,
        'pilih_nomor'     => !empty($in['pilih_nomor']),
        'undi_otomatis'   => !empty($in['undi_otomatis']),
        'relist'          => !empty($in['relist']),
        'pertanyaan'      => $tanya,
    ];
    try {
        if (!$existing) {
            $row['status'] = $row['status'] !== '' ? $row['status'] : 'aktif';
            produk_tulis($row);
        } else {
            // Kunci baris produk: proses otomatis (undian, tutup jadwal) tidak boleh tertimpa form yang sudah usang.
            $galat = db_tx(static function () use (&$row, $in): string {
                $kini = db_one('SELECT `putaran`, `status`, `updated_at` FROM ' . t('produk') . ' WHERE `id` = ? FOR UPDATE', [$row['id']]);
                if ($kini === null) {
                    return 'Produk tidak ditemukan.';
                }
                $versi = trim((string) ($in['versi'] ?? ''));
                if ($versi !== '' && $versi !== (string) $kini['updated_at']) {
                    return 'Produk ini baru saja berubah (mis. diundi atau ditutup otomatis). Muat ulang form lalu simpan lagi.';
                }
                $row['putaran'] = (int) $kini['putaran'];
                $sistem = in_array((string) $kini['status'], ['siap-undi', 'gagal'], true);
                // Status sistem dipertahankan kecuali pengelola memilih Ditutup/Draf.
                if ($row['status'] === '' || ($sistem && $row['status'] === 'aktif')) {
                    $row['status'] = (string) $kini['status'];
                }
                produk_tulis($row);
                return '';
            });
            if ($galat !== '') {
                return ['ok' => false, 'error' => $galat];
            }
        }
    } catch (PDOException $e) {
        error_log('[bisauntung] simpan produk gagal: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Produk gagal disimpan ke database. Coba lagi.'];
    }
    produk_all(true);
    produk_sinkron_status($row['id']);

    // Komitmen undian putaran berjalan sudah dibuat sebelum kupon pertama terjual,
    // sehingga bisa tampil di halaman produk dan tidak bisa disesuaikan setelah peserta masuk.
    try {
        undian_seed((string) $row['id'], (int) ($row['putaran'] ?? 1));
    } catch (PDOException $e) {
        error_log('[bisauntung] seed undian produk gagal dibuat: ' . $e->getMessage());
    }

    return ['ok' => true, 'row' => $row];
}

/** Tanggal dari input form (datetime-local "Y-m-dTH:i" atau "Y-m-d H:i[:s]") → 'Y-m-d H:i:s', '' bila kosong, null bila salah. */
function produk_tgl_masuk(string $v): ?string
{
    $v = trim(str_replace('T', ' ', $v));
    if ($v === '') {
        return '';
    }
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $fmt) {
        $d = DateTime::createFromFormat('!' . $fmt, $v);
        if ($d !== false && $d->format($fmt) === $v) {
            return $d->format('Y-m-d H:i:s');
        }
    }
    return null;
}

function produk_delete(string $id): array
{
    $p = produk_get($id);
    if (!$p) {
        return ['ok' => false, 'error' => 'Produk tidak ditemukan.'];
    }
    $n = 0;
    foreach (pesanan_all() as $o) {
        if ($o['produk_id'] === $p['id']) {
            $n++;
        }
    }
    if ($n > 0) {
        return ['ok' => false, 'error' => 'Produk ini punya ' . $n . ' pesanan. Ubah status menjadi "Ditutup" saja agar riwayatnya tetap utuh.'];
    }
    db_run('DELETE FROM ' . t('produk') . ' WHERE `id` = ?', [$p['id']]);
    undian_seed_hapus($p['id']);
    produk_all(true);
    return ['ok' => true];
}

/* =========================== NOMOR KUPON =========================== */

/**
 * Nomor kupon yang masih bebas pada satu putaran produk: seluruh nomor
 * 1..jumlah_kupon yang belum dipakai pesanan aktif (status selain "ditolak").
 *
 * Alokasi diambil dari daftar ini (bukan penghitung naik) supaya:
 *  - nomor yang ditampilkan ke pembeli = nomor yang benar-benar mereka dapat;
 *  - kupon pesanan yang ditolak/dihapus kembali tersedia untuk pembeli lain;
 *  - tidak pernah ada dua pesanan aktif dengan nomor sama.
 *
 * @return list<int>
 */
function kupon_bebas(array $p): array
{
    $dipakai = [];
    foreach (pesanan_all() as $o) {
        if ($o['produk_id'] !== (string) $p['id'] || $o['putaran'] !== (int) $p['putaran']) {
            continue;
        }
        if (in_array($o['status'], STATUS_BEBAS_KUPON, true)) {
            continue;
        }
        if (!empty($o['demo']) && empty($p['demo'])) {
            continue;
        }
        foreach ($o['kupon'] as $n) {
            $dipakai[(int) $n] = true;
        }
    }
    if (function_exists('tahan_nomor_lain')) {
        foreach (tahan_nomor_lain((string) $p['id'], (int) $p['putaran'], tahan_token()) as $n) {
            $dipakai[$n] = true;
        }
    }
    $out = [];
    for ($i = 1; $i <= (int) $p['jumlah_kupon']; $i++) {
        if (!isset($dipakai[$i])) {
            $out[] = $i;
        }
    }
    return $out;
}

/** Ambil $jumlah nomor bebas pertama (maksimal sebanyak sisa kupon). @return list<int> */
function kupon_ambil(array $p, int $jumlah): array
{
    return array_slice(kupon_bebas($p), 0, max(0, $jumlah));
}


/* =========================== PESANAN =========================== */

function pesanan_normalize(array $o): array
{
    $kupon = array_values(array_map('intval', (array) ($o['kupon'] ?? [])));
    $jml   = (int) ($o['jumlah_kupon'] ?? 0);
    if ($jml <= 0) {
        // Data versi lama: jumlah kupon = jumlah qty × nomor per unit, atau panjang daftar kupon.
        $jml = count($kupon) > 0 ? count($kupon) : max(1, (int) ($o['qty'] ?? 1));
    }
    $total = (int) ($o['total'] ?? 0);
    $hk    = (int) ($o['harga_kupon'] ?? 0);
    if ($hk <= 0) {
        $hk = $jml > 0 ? max(0, (int) round($total / $jml)) : 0;
    }
    return [
        'id'            => (string) ($o['id'] ?? ''),
        'kode'          => (string) ($o['kode'] ?? ''),
        'produk_id'     => (string) ($o['produk_id'] ?? ''),
        'produk_nama'   => (string) ($o['produk_nama'] ?? 'Produk'),
        'produk_slug'   => (string) ($o['produk_slug'] ?? ''),
        'putaran'       => max(1, (int) ($o['putaran'] ?? 1)),
        'hadiah'        => (string) ($o['hadiah'] ?? ''),
        'nilai_produk'  => (int) ($o['nilai_produk'] ?? 0),
        'jumlah_kupon'  => max(1, $jml),
        'harga_kupon'   => $hk,
        'total'         => $total,
        'kupon'         => $kupon,
        'nama'          => (string) ($o['nama'] ?? ''),
        'wa'            => wa_normal((string) ($o['wa'] ?? '')),
        'alamat'        => (string) ($o['alamat'] ?? ''),
        'catatan'       => (string) ($o['catatan'] ?? ''),
        'bank'          => (string) ($o['bank'] ?? ''),
        'bukti'         => (string) ($o['bukti'] ?? ''),
        'status'        => array_key_exists((string) ($o['status'] ?? ''), STATUS_PESANAN) ? (string) $o['status'] : 'menunggu',
        'catatan_admin' => (string) ($o['catatan_admin'] ?? ''),
        'resi'          => (string) ($o['resi'] ?? ''),
        'created_at'    => (string) ($o['created_at'] ?? date('Y-m-d H:i:s')),
        'verified_at'   => (string) ($o['verified_at'] ?? ''),
        'refund_at'     => (string) ($o['refund_at'] ?? ''),
        'demo'          => (bool) ($o['demo'] ?? false),
    ];
}

function pesanan_all(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $rows = [];
        foreach (db_all('SELECT * FROM ' . t('pesanan') . ' ORDER BY `created_at` DESC, `kode` DESC') as $o) {
            $rows[] = pesanan_normalize(pesanan_dari_db($o));
        }
        $cache = $rows;
    }
    return $cache;
}

/** Baris tabel pesanan → bentuk array aplikasi. */
function pesanan_dari_db(array $o): array
{
    $o['kupon']       = db_json_list($o['kupon'] ?? '');
    $o['verified_at'] = (string) ($o['verified_at'] ?? '');
    $o['refund_at']   = (string) ($o['refund_at'] ?? '');
    $o['demo']        = (bool) (int) ($o['demo'] ?? 0);
    return $o;
}

/** Sisipkan satu pesanan baru (array lengkap seperti hasil pesanan_normalize). */
function pesanan_tulis_baru(array $row): void
{
    $kol = [
        'id' => $row['id'], 'kode' => $row['kode'], 'produk_id' => $row['produk_id'], 'produk_nama' => $row['produk_nama'],
        'produk_slug' => $row['produk_slug'], 'putaran' => (int) $row['putaran'], 'hadiah' => $row['hadiah'],
        'nilai_produk' => (int) $row['nilai_produk'], 'jumlah_kupon' => (int) $row['jumlah_kupon'], 'harga_kupon' => (int) $row['harga_kupon'],
        'total' => (int) $row['total'], 'kupon' => db_json(array_map('intval', (array) $row['kupon'])), 'nama' => $row['nama'],
        'wa' => $row['wa'], 'alamat' => $row['alamat'], 'catatan' => $row['catatan'], 'bank' => $row['bank'], 'bukti' => $row['bukti'],
        'status' => $row['status'], 'catatan_admin' => $row['catatan_admin'], 'resi' => $row['resi'],
        'created_at' => $row['created_at'], 'verified_at' => db_tgl((string) $row['verified_at']), 'demo' => !empty($row['demo']) ? 1 : 0,
        'refund_at' => db_tgl((string) ($row['refund_at'] ?? '')),
    ];
    db_run(
        'INSERT INTO ' . t('pesanan') . ' (`' . implode('`, `', array_keys($kol)) . '`) VALUES (' . implode(', ', array_fill(0, count($kol), '?')) . ')',
        array_values($kol)
    );
}

function pesanan_get(string $key): ?array
{
    $key = trim($key);
    if ($key === '') {
        return null;
    }
    $kode = strtoupper($key);
    foreach (pesanan_all() as $o) {
        if ($o['id'] === $key || strtoupper($o['kode']) === $kode) {
            return $o;
        }
    }
    return null;
}

/** Nomor pesanan bulanan: BU-<yymm>-0001 (penghitung terkunci agar tidak dobel). */
function pesanan_kode_baru(): string
{
    $ym     = date('ym');
    $prefix = KODE_PREFIX . '-' . $ym . '-';
    return db_tx(static function () use ($ym, $prefix): string {
        // Nomor urut diambil dari kode bulan ini apa pun awalannya, supaya
        // penomoran tetap berlanjut setelah awalan kode diganti (AUR → BU).
        $max = 0;
        foreach (db_all('SELECT `kode` FROM ' . t('pesanan') . ' WHERE `kode` LIKE ?', ['%-' . $ym . '-%']) as $r) {
            if (preg_match('/^[A-Z]+-' . $ym . '-(\d+)$/', (string) $r['kode'], $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        db_run('INSERT INTO ' . t('kode_counter') . ' (`prefix`, `n`) VALUES (?, 0) ON DUPLICATE KEY UPDATE `n` = `n`', [$prefix]);
        $cur  = (int) db_val('SELECT `n` FROM ' . t('kode_counter') . ' WHERE `prefix` = ? FOR UPDATE', [$prefix]);
        $next = max($cur, $max) + 1;
        while (db_val('SELECT 1 FROM ' . t('pesanan') . ' WHERE `kode` = ?', [$prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT)]) !== null) {
            $next++;
        }
        db_run('UPDATE ' . t('kode_counter') . ' SET `n` = ? WHERE `prefix` = ?', [$next, $prefix]);
        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    });
}

/** Kupon yang pembayarannya sah (ikut diundi). */
function kupon_sah(string $produkId, int $putaran): int
{
    $n          = 0;
    $produkDemo = produk_demo_flag($produkId);
    foreach (pesanan_all() as $o) {
        if ($o['produk_id'] !== $produkId || $o['putaran'] !== $putaran) {
            continue;
        }
        if (in_array($o['status'], STATUS_SAH, true)
            && (!empty($o['demo']) ? $produkDemo : true)) {
            $n += count($o['kupon']);
        }
    }
    return $n;
}

/**
 * Buat pesanan kupon. Nomor kupon langsung dialokasikan (dikunci) di sini.
 * @param array{produk:array,jumlah:int,nama:string,wa:string,alamat:string,catatan:string,bank:string} $in
 * @return array{ok:bool,kode?:string,row?:array,error?:string}
 */
function pesanan_buat(array $in): array
{
    if (function_exists('member_terblokir') && member_terblokir((string) $in['wa'])) {
        return ['ok' => false, 'error' => 'Nomor WhatsApp ini tidak dapat digunakan untuk memesan. Silakan hubungi pengelola.'];
    }
    $p0    = $in['produk'];
    $minta = (int) $in['jumlah'];
    // Pastikan komitmen undian putaran ini sudah ada sebelum kupon pertama terjual.
    // Bila seed hilang padahal komitmennya sudah terbit, undian tidak boleh diam-diam
    // memakai seed baru (itu akan mengubah hasil) — hentikan dan beri tahu pengelola.
    if (undian_seed((string) $p0['id'], (int) $p0['putaran']) === '') {
        return ['ok' => false, 'error' => 'Sistem undian putaran ini sedang bermasalah (data seed tidak utuh). Hubungi pengelola sebelum memesan.'];
    }

    try {
        $hasil = db_tx(static function () use ($p0, $minta, $in): array {
            // Kunci baris produk: pesanan lain untuk produk yang sama menunggu sampai transaksi ini selesai.
            $r = db_one('SELECT * FROM ' . t('produk') . ' WHERE `id` = ? FOR UPDATE', [(string) $p0['id']]);
            if (!$r) {
                return ['ok' => false, 'error' => 'Produk tidak ditemukan.'];
            }
            $p      = produk_normalize(produk_dari_db($r));
            $jumlah = max(1, min((int) $p['jumlah_kupon'], $minta));
            $wa     = wa_normal((string) $in['wa']);
            $token  = (string) ($in['token'] ?? '');
            $pilih  = array_values(array_unique(array_map('intval', (array) ($in['nomor'] ?? []))));

            if ($p['status'] === 'aktif' && !produk_sudah_mulai($p)) {
                return ['ok' => false, 'error' => 'Undian ini belum dibuka. Dibuka ' . tanggal_id((string) $p['mulai'], true) . '.'];
            }
            if (produk_waktu_habis($p)) {
                return ['ok' => false, 'error' => 'Waktu undian ini sudah berakhir. Kupon tidak bisa dibeli lagi.'];
            }
            if ($pilih) {
                if (!$p['pilih_nomor']) {
                    return ['ok' => false, 'error' => 'Produk ini tidak mengizinkan memilih nomor kupon sendiri.'];
                }
                $jumlah = count($pilih);
            }

            $dipakai = [];
            $terjual = 0;
            $filterDemo = $p['demo'] ? '' : ' AND `demo` = 0';
            $rows = db_all(
                'SELECT `kupon` FROM ' . t('pesanan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `status` NOT IN (?, ?)' . $filterDemo,
                [$p['id'], (int) $p['putaran'], ...STATUS_BEBAS_KUPON]
            );
            foreach ($rows as $o) {
                $nomorO = db_json_list($o['kupon']);
                $terjual += count($nomorO);
                foreach ($nomorO as $n) {
                    $dipakai[(int) $n] = true;
                }
            }
            $sisa = max(0, (int) $p['jumlah_kupon'] - $terjual);
            if ($p['status'] !== 'aktif' || $sisa <= 0) {
                return ['ok' => false, 'error' => 'Kupon produk ini sudah habis. Produk ditutup dan menunggu diundi.'];
            }
            if ($jumlah > $sisa) {
                return ['ok' => false, 'error' => 'Sisa kupon hanya ' . num($sisa) . '. Kurangi jumlah kupon yang dibeli.'];
            }
            // Batas kupon per pembeli (nomor WhatsApp) dalam satu putaran.
            if ((int) $p['maks_per_wa'] > 0) {
                $punya = 0;
                foreach (db_all(
                    'SELECT `kupon` FROM ' . t('pesanan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `status` NOT IN (?, ?)' . $filterDemo . ' AND `wa` = ?',
                    [$p['id'], (int) $p['putaran'], ...STATUS_BEBAS_KUPON, $wa]
                ) as $o) {
                    $punya += count(db_json_list($o['kupon']));
                }
                if ($punya + $jumlah > (int) $p['maks_per_wa']) {
                    $boleh = max(0, (int) $p['maks_per_wa'] - $punya);
                    return ['ok' => false, 'error' => 'Batas ' . num((int) $p['maks_per_wa']) . ' kupon per pembeli untuk undian ini. '
                        . ($boleh > 0 ? 'Anda masih bisa membeli ' . num($boleh) . ' kupon.' : 'Kuota nomor WhatsApp ini sudah penuh.')];
                }
            }
            // Nomor yang sedang ditahan pembeli lain (pilih nomor sendiri) tidak boleh diambil.
            $ditahanLain = function_exists('tahan_nomor_lain') ? array_flip(tahan_nomor_lain((string) $p['id'], (int) $p['putaran'], $token)) : [];
            if ($pilih) {
                sort($pilih);
                foreach ($pilih as $n) {
                    if ($n < 1 || $n > (int) $p['jumlah_kupon']) {
                        return ['ok' => false, 'error' => 'Nomor kupon ' . $n . ' tidak ada pada undian ini.'];
                    }
                    if (isset($dipakai[$n])) {
                        return ['ok' => false, 'error' => 'Nomor kupon ' . str_pad((string) $n, 3, '0', STR_PAD_LEFT) . ' sudah diambil pembeli lain. Pilih nomor lain.'];
                    }
                    if (isset($ditahanLain[$n])) {
                        return ['ok' => false, 'error' => 'Nomor kupon ' . str_pad((string) $n, 3, '0', STR_PAD_LEFT) . ' sedang ditahan pembeli lain. Pilih nomor lain.'];
                    }
                }
                $nomor = $pilih;
            } else {
                // Alokasi otomatis dari nomor yang bebas. Nomor yang ditahan pembeli lain dilewati,
                // kecuali nomor bebas tidak cukup (penahanan tidak boleh menghalangi pembelian).
                $nomor = [];
                for ($i = 1; $i <= (int) $p['jumlah_kupon'] && count($nomor) < $jumlah; $i++) {
                    if (!isset($dipakai[$i]) && !isset($ditahanLain[$i])) {
                        $nomor[] = $i;
                    }
                }
                for ($i = 1; $i <= (int) $p['jumlah_kupon'] && count($nomor) < $jumlah; $i++) {
                    if (!isset($dipakai[$i]) && isset($ditahanLain[$i])) {
                        $nomor[] = $i;
                    }
                }
                sort($nomor);
                if ($ditahanLain && array_intersect($nomor, array_keys($ditahanLain))) {
                    db_run(
                        'DELETE FROM ' . t('kupon_tahan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `nomor` IN (' . implode(', ', array_fill(0, count($nomor), '?')) . ')',
                        [$p['id'], (int) $p['putaran'], ...$nomor]
                    );
                }
            }
            if (count($nomor) !== $jumlah) {
                return ['ok' => false, 'error' => 'Kupon yang tersedia tidak mencukupi permintaan. Coba jumlah lebih kecil.'];
            }

            $kode = pesanan_kode_baru();
            $row  = [
                'id'            => 'o' . substr(bin2hex(random_bytes(6)), 0, 10),
                'kode'          => $kode,
                'produk_id'     => $p['id'],
                'produk_nama'   => $p['nama'],
                'produk_slug'   => $p['slug'],
                'putaran'       => (int) $p['putaran'],
                'hadiah'        => (string) ($p['hadiah'] !== '' ? $p['hadiah'] : $p['nama']),
                'nilai_produk'  => (int) $p['nilai'],
                'jumlah_kupon'  => $jumlah,
                'harga_kupon'   => (int) $p['harga_kupon'],
                'total'         => $jumlah * (int) $p['harga_kupon'],
                'kupon'         => $nomor,
                'nama'          => (string) $in['nama'],
                'wa'            => wa_normal((string) $in['wa']),
                'alamat'        => (string) $in['alamat'],
                'catatan'       => (string) $in['catatan'],
                'bank'          => (string) $in['bank'],
                'bukti'         => '',
                'status'        => 'menunggu',
                'catatan_admin' => '',
                'resi'          => '',
                'created_at'    => date('Y-m-d H:i:s'),
                'verified_at'   => '',
                'demo'          => false,
            ];
            pesanan_tulis_baru($row);
            if ($token !== '') {
                // Nomor yang tadi ditahan pembeli ini sekarang sudah menjadi miliknya.
                db_run('DELETE FROM ' . t('kupon_tahan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `token` = ?', [$p['id'], (int) $p['putaran'], $token]);
            }
            return ['ok' => true, 'kode' => $kode, 'row' => $row, 'produk' => $p];
        });
    } catch (PDOException $e) {
        error_log('[bisauntung] pesanan gagal: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Pesanan gagal disimpan. Silakan coba lagi.'];
    }
    if (empty($hasil['ok'])) {
        return $hasil;
    }

    $p   = $hasil['produk'];
    $row = $hasil['row'];
    pesanan_all(true);
    produk_sinkron_status($p['id']);
    log_add('pesanan', 'Pesanan ' . $hasil['kode'] . ' · ' . $p['nama'] . ' · ' . $row['jumlah_kupon'] . ' kupon (No. ' . implode(',', $row['kupon']) . ')');

    // Notifikasi WhatsApp masuk antrean; kegagalan antrean tidak boleh menggagalkan pesanan.
    if (function_exists('notif_pesanan_buat')) {
        try {
            notif_pesanan_buat($row);
        } catch (Throwable $e) {
            error_log('[bisauntung] notifikasi pesanan baru gagal diantrekan: ' . $e->getMessage());
        }
    }

    return ['ok' => true, 'kode' => $hasil['kode'], 'row' => $row];
}

function pesanan_set_status(string $id, string $status, string $catatan = '', string $resi = ''): array
{
    if (!array_key_exists($status, STATUS_PESANAN)) {
        return ['ok' => false, 'error' => 'Status tidak dikenal.'];
    }
    $produkId = db_val('SELECT `produk_id` FROM ' . t('pesanan') . ' WHERE `id` = ?', [$id]);
    if ($produkId === null) {
        return ['ok' => false, 'error' => 'Pesanan tidak ditemukan.'];
    }
    // Pemeriksaan & perubahan dalam satu transaksi dengan kunci baris produk (sama seperti pesanan_buat),
    // agar nomor kupon tidak bisa diambil pesanan lain di antara pemeriksaan dan penyimpanan.
    $hasil = db_tx(static function () use ($id, $status, $catatan, $resi, $produkId): array {
        $pAkt = db_one('SELECT `putaran`, `status` FROM ' . t('produk') . ' WHERE `id` = ? FOR UPDATE', [(string) $produkId]);
        $lama = db_one('SELECT * FROM ' . t('pesanan') . ' WHERE `id` = ? FOR UPDATE', [$id]);
        if ($lama === null) {
            return ['ok' => false, 'error' => 'Pesanan tidak ditemukan.'];
        }
        $lama        = pesanan_normalize(pesanan_dari_db($lama));
        $sudahDiundi = $pAkt !== null && (int) $lama['putaran'] < (int) $pAkt['putaran'];
        // Keikutsertaan undian (sah / tidak sah) pada putaran yang sudah diundi tidak boleh diubah,
        // supaya daftar peserta tidak bisa diatur ulang lalu diundi kembali.
        $sahLama = in_array($lama['status'], STATUS_SAH, true);
        $sahBaru = in_array($status, STATUS_SAH, true);
        // Putaran yang dinyatakan GAGAL bukan putaran yang hasilnya sudah ditetapkan;
        // status pesanannya justru harus bisa diubah untuk mencatat pengembalian dana.
        $putaranGagal = db_val(
            'SELECT 1 FROM ' . t('undian') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `hasil` = ? LIMIT 1',
            [(string) $lama['produk_id'], (int) $lama['putaran'], 'gagal']
        ) !== null;
        if (!$putaranGagal && $pAkt !== null && (string) $pAkt['status'] === 'gagal' && (int) $lama['putaran'] === (int) $pAkt['putaran']) {
            $putaranGagal = true;
        }
        if (!$putaranGagal && $sudahDiundi && $sahBaru && !$sahLama) {
            return ['ok' => false, 'error' => 'Putaran pesanan ini sudah diundi. Pesanan yang belum sah tidak bisa diaktifkan lagi.'];
        }
        // Menghapus peserta setelah undian (mis. dana dikembalikan) tidak mengubah hasil yang sudah
        // tercatat, dan undian ulang tetap terkunci oleh daftar peserta tersimpan. Namun status sah
        // hanya boleh turun ke Ditolak / Dana dikembalikan — bukan ke status lain.
        if (!$putaranGagal && $sudahDiundi && $sahLama && !$sahBaru && !in_array($status, STATUS_BEBAS_KUPON, true)) {
            return ['ok' => false, 'error' => 'Putaran pesanan ini sudah diundi. Status sah hanya bisa diubah ke "Ditolak" atau "Dana dikembalikan" untuk pencatatan.'];
        }
        // Mengaktifkan lagi pesanan yang ditolak / dananya sudah dikembalikan:
        // nomor kuponnya mungkin sudah dipakai pembeli lain.
        if (in_array($lama['status'], STATUS_BEBAS_KUPON, true) && !in_array($status, STATUS_BEBAS_KUPON, true)) {
            if (($sudahDiundi && !$putaranGagal) || $pAkt === null) {
                return ['ok' => false, 'error' => 'Pesanan dari putaran yang sudah lewat tidak bisa diaktifkan lagi.'];
            }
            $pakai = [];
            foreach (db_all(
                'SELECT `kupon` FROM ' . t('pesanan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `status` NOT IN (?, ?) AND `id` <> ?',
                [$lama['produk_id'], (int) $lama['putaran'], ...STATUS_BEBAS_KUPON, $id]
            ) as $r) {
                foreach (db_json_list($r['kupon']) as $n) {
                    $pakai[(int) $n] = true;
                }
            }
            $bentrok = array_values(array_filter($lama['kupon'], static fn(int $n): bool => isset($pakai[$n])));
            if ($bentrok) {
                return ['ok' => false, 'error' => 'Nomor kupon ' . implode(', ', $bentrok) . ' sudah dipakai pesanan lain setelah pesanan ini dilepas. Pesanan tidak bisa diaktifkan lagi; minta pembeli memesan ulang atau kembalikan dananya.'];
            }
        }
        if ($status === 'dibayar') {
            db_run(
                'UPDATE ' . t('pesanan') . ' SET `status` = ?, `catatan_admin` = ?, `resi` = ?, `verified_at` = ?, `refund_at` = NULL WHERE `id` = ?',
                [$status, $catatan, $resi, date('Y-m-d H:i:s'), $id]
            );
        } elseif ($status === 'refund') {
            // Cap waktu pengembalian dana dipertahankan bila sudah pernah dicatat.
            db_run(
                'UPDATE ' . t('pesanan') . ' SET `status` = ?, `catatan_admin` = ?, `resi` = ?, `refund_at` = COALESCE(`refund_at`, ?) WHERE `id` = ?',
                [$status, $catatan, $resi, date('Y-m-d H:i:s'), $id]
            );
        } elseif ($sahBaru) {
            // Koreksi dari refund ke status sah berarti pengembalian dana dibatalkan.
            db_run(
                'UPDATE ' . t('pesanan') . ' SET `status` = ?, `catatan_admin` = ?, `resi` = ?, `refund_at` = NULL WHERE `id` = ?',
                [$status, $catatan, $resi, $id]
            );
        } else {
            db_run('UPDATE ' . t('pesanan') . ' SET `status` = ?, `catatan_admin` = ?, `resi` = ? WHERE `id` = ?', [$status, $catatan, $resi, $id]);
        }
        return ['ok' => true];
    });
    if (empty($hasil['ok'])) {
        return $hasil;
    }
    $row = pesanan_normalize(pesanan_dari_db((array) db_one('SELECT * FROM ' . t('pesanan') . ' WHERE `id` = ?', [$id])));
    pesanan_all(true);
    produk_sinkron_status((string) $row['produk_id']);
    log_add('pesanan', 'Status ' . ($row['kode'] !== '' ? $row['kode'] : $id) . ' → ' . STATUS_PESANAN[$status][0]);
    if (function_exists('notif_status')) {
        try {
            notif_status($row, $status);
        } catch (Throwable $e) {
            error_log('[bisauntung] notifikasi status gagal diantrekan: ' . $e->getMessage());
        }
    }
    return ['ok' => true, 'row' => $row];
}

function pesanan_set_bukti(string $id, string $url): bool
{
    if (db_val('SELECT 1 FROM ' . t('pesanan') . ' WHERE `id` = ?', [$id]) === null) {
        return false;
    }
    db_run('UPDATE ' . t('pesanan') . ' SET `bukti` = ? WHERE `id` = ?', [$url, $id]);
    pesanan_all(true);
    $o = pesanan_get($id);
    log_add('pesanan', 'Bukti pembayaran diunggah untuk ' . ($o['kode'] ?? $id));
    if ($o && function_exists('notif_bukti')) {
        try {
            notif_bukti($o);
        } catch (Throwable $e) {
            error_log('[bisauntung] notifikasi bukti gagal diantrekan: ' . $e->getMessage());
        }
    }
    return true;
}

function pesanan_delete(string $id): bool
{
    $row  = pesanan_get($id);
    $done = db_run('DELETE FROM ' . t('pesanan') . ' WHERE `id` = ?', [$id])->rowCount() > 0;
    pesanan_all(true);
    if ($done && $row) {
        produk_sinkron_status((string) $row['produk_id']);
        log_add('pesanan', 'Pesanan ' . $row['kode'] . ' dihapus pengelola');
    }
    return $done;
}

/**
 * Batalkan otomatis pesanan "menunggu" yang lewat BATAS_BAYAR_JAM tanpa bukti transfer.
 * Kuponnya dilepas sehingga produk yang sempat tertutup bisa dibuka lagi.
 * Pesanan yang sudah mengunggah bukti dibiarkan untuk diperiksa pengelola.
 * Aman dipanggil di setiap permintaan (satu UPDATE berindeks).
 */
function pesanan_kedaluwarsa(): int
{
    $batas = date('Y-m-d H:i:s', time() - BATAS_BAYAR_JAM * 3600);
    $sql   = 'SELECT `id`, `kode`, `produk_id`, `wa`, `produk_nama` FROM ' . t('pesanan') . ' p WHERE `status` = ? AND `bukti` = ? AND `demo` = 0 AND `created_at` < ?';
    $param = ['menunggu', '', $batas];
    if (function_exists('suipay_tabel_ada') && suipay_tabel_ada()) {
        // Jangan batalkan pesanan yang sudah lunas di gateway (mis. nominal perlu dicek pengelola)
        // atau yang tagihan otomatisnya masih berlaku (pembeli mungkin sedang membayar).
        $sql    .= ' AND NOT EXISTS (SELECT 1 FROM ' . t('pembayaran') . ' b WHERE b.`pesanan_id` = p.`id` AND (b.`status` = ? OR (b.`status` = ? AND b.`created_at` > ? AND b.`created_at` < DATE_ADD(p.`created_at`, INTERVAL ' . (int) BATAS_BAYAR_JAM . ' HOUR))))';
        $param[] = 'sukses';
        $param[] = 'pending';
        $param[] = date('Y-m-d H:i:s', time() - SUIPAY_TAGIHAN_JAM * 3600);
    }
    $rows = db_all($sql, $param);
    if (!$rows) {
        return 0;
    }
    $n      = 0;
    $produk = [];
    foreach ($rows as $r) {
        $ok = db_run(
            'UPDATE ' . t('pesanan') . ' SET `status` = ?, `catatan_admin` = ? WHERE `id` = ? AND `status` = ? AND `bukti` = ?',
            ['ditolak', 'Dibatalkan otomatis: tidak dibayar dalam ' . BATAS_BAYAR_JAM . ' jam.', $r['id'], 'menunggu', '']
        )->rowCount() > 0;
        if ($ok) {
            $n++;
            $produk[(string) $r['produk_id']] = true;
            log_add('pesanan', 'Pesanan ' . $r['kode'] . ' dibatalkan otomatis (lewat ' . BATAS_BAYAR_JAM . ' jam tanpa pembayaran)');
            if (function_exists('notif_dibatalkan')) {
                try {
                    notif_dibatalkan($r);
                } catch (Throwable $e) {
                    error_log('[bisauntung] notifikasi pembatalan gagal diantrekan: ' . $e->getMessage());
                }
            }
        }
    }
    if ($n > 0) {
        pesanan_all(true);
        foreach (array_keys($produk) as $pid) {
            produk_sinkron_status($pid);
        }
    }
    return $n;
}

/** Jumlah pesanan "menunggu" (belum diverifikasi) pada satu putaran produk. */
function pesanan_menunggu_putaran(string $produkId, int $putaran): int
{
    $n          = 0;
    $produkDemo = produk_demo_flag($produkId);
    foreach (pesanan_all() as $o) {
        if ($o['produk_id'] !== $produkId || $o['putaran'] !== $putaran || $o['status'] !== 'menunggu') {
            continue;
        }
        if (!empty($o['demo']) && !$produkDemo) {
            continue; // pesanan contoh tidak boleh menahan undian produk nyata
        }
        $n++;
    }
    return $n;
}

/** @return array{ok:bool,row?:array,error?:string} */
function pesanan_lacak(string $kode, string $wa): array
{
    $o = pesanan_get($kode);
    if (!$o) {
        return ['ok' => false, 'error' => 'Kode pesanan tidak ditemukan.'];
    }
    if (wa_normal($wa) !== $o['wa']) {
        return ['ok' => false, 'error' => 'Kode pesanan dan nomor WhatsApp tidak cocok.'];
    }
    return ['ok' => true, 'row' => $o];
}

/* =========================== UNDIAN =========================== */

function undian_all(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $rows = [];
        foreach (db_all('SELECT * FROM ' . t('undian') . ' WHERE `hasil` = ? ORDER BY `tanggal` DESC, `peringkat` ASC', ['menang']) as $u) {
            if (is_array($u)) {
                $rows[] = [
                    'id'             => (string) ($u['id'] ?? ''),
                    'produk_id'      => (string) ($u['produk_id'] ?? ''),
                    'produk_slug'    => (string) ($u['produk_slug'] ?? ''),
                    'produk_nama'    => (string) ($u['produk_nama'] ?? ''),
                    'putaran'        => max(1, (int) ($u['putaran'] ?? 1)),
                    'hadiah'         => (string) ($u['hadiah'] ?? ''),
                    'kupon'          => (int) ($u['kupon'] ?? 0),
                    'jumlah_peserta' => (int) ($u['jumlah_peserta'] ?? 0),
                    'jumlah_kupon'   => (int) ($u['jumlah_kupon'] ?? 0),
                    'pemenang_nama'  => (string) ($u['pemenang_nama'] ?? ''),
                    'pemenang_wa'    => (string) ($u['pemenang_wa'] ?? ''),
                    'pemenang_kota'  => (string) ($u['pemenang_kota'] ?? ''),
                    'order_kode'     => (string) ($u['order_kode'] ?? ''),
                    'tanggal'        => (string) ($u['tanggal'] ?? ''),
                    'peringkat'      => max(1, (int) ($u['peringkat'] ?? 1)),
                    'demo'           => !empty($u['demo']),
                    'beacon_round'   => (int) ($u['beacon_round'] ?? 0),
                    'beacon_random'  => (string) ($u['beacon_random'] ?? ''),
                    'beacon_sig'     => (string) ($u['beacon_sig'] ?? ''),
                    'beacon_sumber'  => (int) ($u['beacon_sumber'] ?? 0),
                ];
            }
        }
        usort($rows, static fn(array $a, array $b): int => [$b['tanggal'], $a['peringkat']] <=> [$a['tanggal'], $b['peringkat']]);
        $cache = $rows;
    }
    return $cache;
}

function undian_produk(string $produkId, int $limit = 5): array
{
    $out = [];
    foreach (undian_all() as $u) {
        if ($u['produk_id'] === $produkId) {
            $out[] = $u;
            if (count($out) >= $limit) {
                break;
            }
        }
    }
    return $out;
}

/* ---------------------- undian terverifikasi (commit–reveal) ---------------------- */

/**
 * Seed rahasia satu putaran. Dibuat sekali (saat putaran mulai / pesanan pertama) dan tidak pernah berubah,
 * sehingga undian tidak bisa "diulang sampai cocok": membatalkan lalu mengundi ulang memberi hasil yang sama.
 * Disimpan di tabel settings bersama komitmen SHA-256-nya.
 *
 * Bila komitmen sudah pernah diumumkan tetapi seed-nya hilang, seed TIDAK dibuat ulang: hasil undian akan
 * berbeda dari yang dijanjikan. Fungsi mengembalikan '' dan pemanggil wajib menggagalkan undian.
 */
function undian_seed(string $produkId, int $putaran): string
{
    $kunciSeed = 'seed:' . $produkId . ':' . $putaran;
    $kunciKom  = 'komitmen:' . $produkId . ':' . $putaran;
    $seed = (string) db_val('SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?', [$kunciSeed]);
    if ($seed !== '') {
        // Seed lama (sebelum ada komitmen tersimpan): catat komitmennya sekarang agar bisa dibandingkan nanti.
        $kom = (string) db_val('SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?', [$kunciKom]);
        if ($kom === '') {
            db_run(
                'INSERT IGNORE INTO ' . t('settings') . ' (`k`, `v`) VALUES (?, ?)',
                [$kunciKom, hash('sha256', $seed)]
            );
        }
        return $seed;
    }
    // Komitmen ada tetapi seed hilang → jangan membuat seed baru (hasil akan menyimpang dari komitmen publik).
    if ((string) db_val('SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?', [$kunciKom]) !== '') {
        return '';
    }
    // Bila dua permintaan bersamaan membuat seed, yang pertama menang; nilai kosong selalu diganti.
    db_run(
        'INSERT INTO ' . t('settings') . ' (`k`, `v`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `v` = IF(`v` = \'\', VALUES(`v`), `v`)',
        [$kunciSeed, bin2hex(random_bytes(32))]
    );
    $seed = (string) db_val('SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?', [$kunciSeed]);
    if ($seed !== '') {
        db_run(
            'INSERT IGNORE INTO ' . t('settings') . ' (`k`, `v`) VALUES (?, ?)',
            [$kunciKom, hash('sha256', $seed)]
        );
    }
    return $seed;
}

/** Seed yang sudah ada (tanpa membuat baru — dipakai halaman publik agar GET tidak menulis). */
function undian_seed_ada(string $produkId, int $putaran): string
{
    return (string) db_val('SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?', ['seed:' . $produkId . ':' . $putaran]);
}

/** Daftar kupon sah yang dipakai saat putaran diundi ('' bila belum diundi). */
function undian_peserta_tersimpan(string $produkId, int $putaran): string
{
    return (string) db_val('SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?', ['peserta:' . $produkId . ':' . $putaran]);
}

/** Hapus seed, komitmen, kunci beacon & daftar peserta milik produk (saat produk/data contoh dihapus). */
function undian_seed_hapus(string $produkId): void
{
    db_run(
        'DELETE FROM ' . t('settings') . ' WHERE `k` LIKE ? OR `k` LIKE ? OR `k` LIKE ? OR `k` LIKE ? OR `k` LIKE ?',
        ['seed:' . $produkId . ':%', 'komitmen:' . $produkId . ':%', 'beacon:' . $produkId . ':%', 'peserta:' . $produkId . ':%', 'jadwal:' . $produkId . ':%']
    );
    db_run(
        'DELETE FROM ' . t('settings') . ' WHERE `k` LIKE ?',
        ['salah:' . $produkId . ':%']
    );
}

/**
 * Komitmen publik = SHA-256 dari seed. Ditampilkan sebelum undian; seed dibuka setelah undian.
 * Komitmen dibaca dari penyimpanan (bukan dihitung ulang tiap tampil) supaya tidak bisa berubah bila seed hilang.
 */
function undian_komitmen(string $produkId, int $putaran): string
{
    $kom = (string) db_val(
        'SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?',
        ['komitmen:' . $produkId . ':' . $putaran]
    );
    if ($kom !== '') {
        return $kom;
    }
    $seed = undian_seed_ada($produkId, $putaran);
    return $seed !== '' ? hash('sha256', $seed) : '';
}

/** Seed hanya boleh dibuka untuk putaran yang sudah diundi. */
function undian_seed_terbuka(string $produkId, int $putaran): string
{
    foreach (undian_all() as $u) {
        if ($u['produk_id'] === $produkId && $u['putaran'] === $putaran) {
            return undian_seed_ada($produkId, $putaran);
        }
    }
    return '';
}

/**
 * Pilih pemenang secara deterministik dari seed, nilai beacon publik (bila ada), dan daftar nomor kupon sah.
 * Rumus (bisa dihitung ulang siapa saja):
 *   daftar  = nomor kupon sah, diurutkan naik, digabung dengan koma
 *   h       = SHA-256( seed + "|" + beacon + "|" + daftar )   ; tanpa beacon: SHA-256( seed + "|" + daftar )
 *   indeks  = (7 digit heksa pertama h sebagai bilangan) mod jumlah_kupon_sah
 *   pemenang = daftar[indeks]
 * @param list<int> $nomor
 */
function undian_pilih_indeks(string $seed, array $nomor, string $beacon = ''): int
{
    sort($nomor, SORT_NUMERIC);
    $teks = implode(',', $nomor);
    $h = $beacon === ''
        ? hash('sha256', $seed . '|' . $teks)
        : hash('sha256', $seed . '|' . $beacon . '|' . $teks);
    return (int) (hexdec(substr($h, 0, 7)) % count($nomor));
}

/**
 * Kumpulkan kupon sah satu putaran (urut nomor) beserta jumlah pesanan sahnya.
 * @return array{peserta:list<array{nomor:int,order:array}>,orders:int}
 */
function undian_kumpulkan(array $p, int $putaran): array
{
    $demoSql = !empty($p['demo']) ? '' : ' AND `demo` = 0';
    $sah     = STATUS_SAH;
    $peserta = [];
    $orders  = 0;
    foreach (db_all(
        'SELECT * FROM ' . t('pesanan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `status` IN (' . implode(', ', array_fill(0, count($sah), '?')) . ')' . $demoSql . ' ORDER BY `created_at` DESC',
        [$p['id'], $putaran, ...$sah]
    ) as $o) {
        $o = pesanan_normalize(pesanan_dari_db($o));
        $orders++;
        foreach ($o['kupon'] as $n) {
            $peserta[] = ['nomor' => $n, 'order' => $o];
        }
    }
    usort($peserta, static fn(array $a, array $b): int => $a['nomor'] <=> $b['nomor']);
    return ['peserta' => $peserta, 'orders' => $orders];
}

/**
 * Jalankan undian putaran berjalan satu produk.
 * Syarat: kupon habis (status "siap-undi") — atau pengelola sengaja menutup putaran lebih awal ($tutupAwal) —
 * dan tidak ada lagi pesanan "menunggu" pada putaran itu, supaya pembeli yang sudah membayar tidak tertinggal.
 * Peserta = semua nomor kupon dari pesanan yang pembayarannya sah; pemenang dipilih dari seed komitmen.
 * Setelah diundi, produk membuka putaran baru dengan kupon mulai nomor 001.
 * $tungguBeacon = 0 dipakai undian otomatis pada denyut halaman: beacon tidak ditunggu sampai terbit,
 * undian diselesaikan pada denyut berikutnya (pengunjung tidak ikut menunggu ±30 detik).
 * @return array{ok:bool,error?:string,row?:array,menunggu_beacon?:bool}
 */
function undian_undi(string $produkId, bool $tutupAwal = false, int $tungguBeacon = -1): array
{
    $p0 = produk_get($produkId);
    if (!$p0) {
        return ['ok' => false, 'error' => 'Produk tidak ditemukan.'];
    }
    // Buat seed sebelum transaksi (biasanya sudah ada sejak putaran dibuka).
    $seed = undian_seed((string) $p0['id'], (int) $p0['putaran']);
    if ($seed === '') {
        return ['ok' => false, 'error' => 'Data seed undian putaran ini tidak utuh (komitmen pernah diumumkan tetapi seed hilang). Undian tidak dijalankan agar hasil tidak menyimpang dari komitmen publik. Hubungi pengelola.'];
    }
    $komitmen = undian_komitmen((string) $p0['id'], (int) $p0['putaran']);
    if ($komitmen !== '' && !hash_equals($komitmen, hash('sha256', $seed))) {
        return ['ok' => false, 'error' => 'Seed undian tidak cocok dengan komitmen yang sudah diumumkan. Undian dihentikan.'];
    }
    // Putaran yang belum ditutup tidak perlu beacon — dan tidak boleh mengunci beacon lebih awal.
    if ($p0['status'] !== 'siap-undi' && !($tutupAwal && $p0['status'] === 'aktif')) {
        return ['ok' => false, 'error' => 'Kupon putaran ini belum habis. Tunggu kupon habis, atau pilih "Tutup lebih awal & undi".'];
    }

    // 1) Bekukan daftar peserta LEBIH DULU. Sesudah ini, status pesanan yang mengubah daftar
    //    akan menggagalkan undian, sehingga nilai beacon yang (belakangan) terbit tidak bisa
    //    dipakai untuk mengatur siapa yang ikut sebelum hasil dihitung.
    $putaran0  = (int) $p0['putaran'];
    $demoSql0  = !empty($p0['demo']) ? '' : ' AND `demo` = 0';
    $menunggu0 = (int) db_val(
        'SELECT COUNT(*) FROM ' . t('pesanan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `status` = ?' . $demoSql0,
        [$p0['id'], $putaran0, 'menunggu']
    );
    if ($menunggu0 > 0) {
        return ['ok' => false, 'error' => 'Masih ada ' . $menunggu0 . ' pesanan menunggu verifikasi pada putaran ini. Verifikasi atau tolak dulu agar tidak ada pembeli yang tertinggal.'];
    }
    $kumpul0 = undian_kumpulkan($p0, $putaran0);
    if (!$kumpul0['peserta']) {
        return ['ok' => false, 'error' => 'Belum ada kupon dengan pembayaran sah pada putaran ini. Verifikasi pembayaran peserta lebih dulu.'];
    }
    $daftar0  = implode(',', array_map(static fn(array $x): int => (int) $x['nomor'], $kumpul0['peserta']));
    $kunciPes0 = 'peserta:' . $p0['id'] . ':' . $putaran0;
    $lamaPes0  = (string) db_val('SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?', [$kunciPes0]);
    if ($lamaPes0 !== '' && $lamaPes0 !== $daftar0) {
        return ['ok' => false, 'error' => 'Daftar kupon sah berbeda dari saat putaran ini pertama kali diundi. Kembalikan status pesanan seperti semula sebelum mengundi ulang.'];
    }
    if ($lamaPes0 === '') {
        db_run(
            'INSERT INTO ' . t('settings') . ' (`k`, `v`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `v` = VALUES(`v`)',
            [$kunciPes0, $daftar0]
        );
    }

    // 2) Beacon acak publik: putaran beacon dikunci setelah daftar beku dan nilainya belum terbit,
    //    sehingga hasil tidak bisa diarahkan. Bila dimatikan → null (rumus lama).
    $siapBeacon = beacon_siapkan((string) $p0['id'], $putaran0, $tungguBeacon);
    if (empty($siapBeacon['ok'])) {
        return [
            'ok'     => false,
            'error'  => (string) ($siapBeacon['error'] ?? 'Beacon acak publik belum siap.'),
            'menunggu_beacon' => !empty($siapBeacon['belum']),
        ];
    }
    $beacon = $siapBeacon['beacon'] ?? null;
    $beaconNilai = $beacon === null ? '' : (string) $beacon['random'];

    try {
        $hasil = db_tx(static function () use ($p0, $tutupAwal, $seed, $beacon, $beaconNilai): array {
            // Kunci produk agar undian yang sama tidak bisa dijalankan dua kali bersamaan.
            $r = db_one('SELECT * FROM ' . t('produk') . ' WHERE `id` = ? FOR UPDATE', [$p0['id']]);
            if (!$r) {
                return ['ok' => false, 'error' => 'Produk tidak ditemukan.'];
            }
            $p       = produk_normalize(produk_dari_db($r));
            $putaran = (int) $p['putaran'];
            if ($putaran !== (int) $p0['putaran']) {
                return ['ok' => false, 'error' => 'Putaran produk berubah saat undian akan dijalankan. Muat ulang halaman.'];
            }

            if ($p['status'] !== 'siap-undi' && !($tutupAwal && $p['status'] === 'aktif')) {
                return ['ok' => false, 'error' => 'Kupon putaran ini belum habis. Tunggu kupon habis, atau pilih "Tutup lebih awal & undi".'];
            }
            $demoSql = !empty($p['demo']) ? '' : ' AND `demo` = 0';
            $menunggu = (int) db_val(
                'SELECT COUNT(*) FROM ' . t('pesanan') . ' WHERE `produk_id` = ? AND `putaran` = ? AND `status` = ?' . $demoSql,
                [$p['id'], $putaran, 'menunggu']
            );
            if ($menunggu > 0) {
                return ['ok' => false, 'error' => 'Masih ada ' . $menunggu . ' pesanan menunggu verifikasi pada putaran ini. Verifikasi atau tolak dulu agar tidak ada pembeli yang tertinggal.'];
            }

            $kumpul  = undian_kumpulkan($p, $putaran);
            $peserta = $kumpul['peserta'];
            $orders  = $kumpul['orders'];
            if (!$peserta) {
                return ['ok' => false, 'error' => 'Belum ada kupon dengan pembayaran sah pada putaran ini. Verifikasi pembayaran peserta lebih dulu.'];
            }
            // Minimum kupon sah yang dijanjikan di halaman produk. "Tutup lebih awal & undi" tetap boleh
            // melewati minimum (keputusan pengelola), tetapi undian biasa tidak.
            $minimum = max(1, (int) $p['kupon_min']);
            if (empty($p['demo']) && count($peserta) < $minimum && !$tutupAwal) {
                return ['ok' => false, 'error' => 'Kupon sah baru ' . count($peserta) . ' dari minimum ' . $minimum . ' untuk putaran ini. Tunggu kupon bertambah, tandai putaran gagal, atau gunakan "Tutup lebih awal & undi" bila memang disengaja.'];
            }

            // Urutkan menurut nomor kupon agar hasil bisa dihitung ulang dari daftar publik.
            usort($peserta, static fn(array $a, array $b): int => $a['nomor'] <=> $b['nomor']);
            $nomorSah = array_map(static fn(array $x): int => (int) $x['nomor'], $peserta);
            $daftar   = implode(',', $nomorSah);
            // Undian ulang (setelah dibatalkan) wajib memakai daftar peserta yang sama persis.
            $kunciPes = 'peserta:' . $p['id'] . ':' . $putaran;
            $lamaPes  = (string) db_val('SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?', [$kunciPes]);
            if ($lamaPes !== '' && $lamaPes !== $daftar) {
                return ['ok' => false, 'error' => 'Daftar kupon sah berbeda dari saat putaran ini pertama kali diundi. Kembalikan status pesanan seperti semula sebelum mengundi ulang.'];
            }
            db_run(
                'INSERT INTO ' . t('settings') . ' (`k`, `v`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `v` = VALUES(`v`)',
                [$kunciPes, $daftar]
            );
            // Pemenang ke-1 memakai rumus asli; pemenang ke-k (k ≥ 2) memakai seed + "|" + k
            // dari daftar kupon sah yang tersisa (tanpa kupon pemenang sebelumnya).
            $tanggal = date('Y-m-d H:i:s');
            $sisa    = $peserta;
            $menang  = [];
            $n       = min((int) $p['jumlah_pemenang'], count($peserta));
            for ($k = 1; $k <= $n; $k++) {
                $nomorSisa = array_map(static fn(array $x): int => (int) $x['nomor'], $sisa);
                $idx       = undian_pilih_indeks($k === 1 ? $seed : $seed . '|' . $k, $nomorSisa, $beaconNilai);
                $pilih     = $sisa[$idx];
                array_splice($sisa, $idx, 1);
                $order = $pilih['order'];
                $row   = [
                    'id'             => 'u' . substr(bin2hex(random_bytes(6)), 0, 10),
                    'produk_id'      => $p['id'],
                    'produk_slug'    => $p['slug'],
                    'produk_nama'    => $p['nama'],
                    'putaran'        => $putaran,
                    'hadiah'         => $p['hadiah'] !== '' ? $p['hadiah'] : $p['nama'],
                    'kupon'          => (int) $pilih['nomor'],
                    'jumlah_peserta' => $orders,
                    'jumlah_kupon'   => count($peserta),
                    'pemenang_nama'  => $order['nama'],
                    'pemenang_wa'    => $order['wa'],
                    'pemenang_kota'  => $order['alamat'],
                    'order_kode'     => $order['kode'],
                    'tanggal'        => $tanggal,
                    'peringkat'      => $k,
                    'hasil'          => 'menang',
                    'demo'           => !empty($p['demo']),
                    'beacon_round'   => $beacon === null ? 0 : (int) $beacon['round'],
                    'beacon_random'  => $beaconNilai,
                    'beacon_sig'     => $beacon === null ? '' : (string) $beacon['signature'],
                    'beacon_sumber'  => $beacon === null ? 0 : (int) $beacon['sumber'],
                ];
                undian_tulis_baru($row);
                $menang[] = $row;
            }

            // Putaran baru dengan kupon mulai 001 lagi. Tanpa "buka ulang otomatis", produk ditutup (selesai).
            [$mulaiBaru, $selesaiBaru] = undian_jadwal_berikut($p);
            db_run(
                'INSERT INTO ' . t('settings') . ' (`k`, `v`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `v` = VALUES(`v`)',
                ['jadwal:' . $p['id'] . ':' . $putaran, (string) json_encode(['mulai' => $p['mulai'], 'selesai' => $p['selesai']])]
            );
            db_run(
                'UPDATE ' . t('produk') . ' SET `putaran` = `putaran` + 1, `updated_at` = ?, `mulai` = ?, `selesai` = ?, `tutup_manual` = 0, `status` = ? WHERE `id` = ?',
                [$tanggal, db_tgl($mulaiBaru), db_tgl($selesaiBaru), $p['relist'] ? 'aktif' : 'selesai', $p['id']]
            );
            return ['ok' => true, 'row' => $menang[0], 'semua' => $menang, 'produk' => $p];
        });
    } catch (PDOException $e) {
        error_log('[bisauntung] undian gagal: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Undian gagal disimpan ke database. Coba lagi.'];
    }
    if (empty($hasil['ok'])) {
        return $hasil;
    }
    $p   = $hasil['produk'];
    $row = $hasil['row'];
    produk_all(true);
    undian_all(true);
    // Putaran lama selesai: penghitung salah jawabnya tidak dipakai lagi.
    salah_jawab_bersih((string) $p['id'], (int) $p['putaran']);
    // Siapkan komitmen putaran berikutnya sejak sekarang (sebelum kupon pertamanya terjual).
    try {
        undian_seed((string) $p['id'], (int) $row['putaran'] + 1);
    } catch (PDOException $e) {
        error_log('[bisauntung] seed putaran baru gagal dibuat: ' . $e->getMessage());
    }

    $daftarMenang = implode(', ', array_map(static fn(array $w): string => 'No. ' . $w['kupon'] . ' (' . mask_nama($w['pemenang_nama']) . ')', $hasil['semua']));
    log_add('undian', 'Undian ' . $p['nama'] . ' putaran ' . $row['putaran'] . ($tutupAwal ? ' (ditutup lebih awal)' : '') . ' → ' . $daftarMenang);

    if (function_exists('notif_pemenang')) {
        foreach ((array) $hasil['semua'] as $menang) {
            try {
                notif_pemenang($menang);
            } catch (Throwable $e) {
                error_log('[bisauntung] notifikasi pemenang gagal diantrekan: ' . $e->getMessage());
            }
        }
    }

    return ['ok' => true, 'row' => $row, 'semua' => $hasil['semua']];
}

/** Sisipkan satu hasil undian. */
function undian_tulis_baru(array $row): void
{
    $kol = [
        'id' => (string) $row['id'], 'produk_id' => (string) $row['produk_id'], 'produk_slug' => (string) $row['produk_slug'],
        'produk_nama' => (string) $row['produk_nama'], 'putaran' => (int) $row['putaran'], 'hadiah' => (string) $row['hadiah'],
        'kupon' => (int) $row['kupon'], 'jumlah_peserta' => (int) $row['jumlah_peserta'], 'jumlah_kupon' => (int) $row['jumlah_kupon'],
        'pemenang_nama' => (string) $row['pemenang_nama'], 'pemenang_wa' => (string) $row['pemenang_wa'],
        'pemenang_kota' => (string) $row['pemenang_kota'], 'order_kode' => (string) $row['order_kode'], 'tanggal' => (string) $row['tanggal'],
        'peringkat' => (int) ($row['peringkat'] ?? 1), 'hasil' => (string) ($row['hasil'] ?? 'menang'),
        'demo' => !empty($row['demo']) ? 1 : 0,
        'beacon_round' => (int) ($row['beacon_round'] ?? 0),
        'beacon_random' => (string) ($row['beacon_random'] ?? ''),
        'beacon_sig' => (string) ($row['beacon_sig'] ?? ''),
        'beacon_sumber' => (int) ($row['beacon_sumber'] ?? 0),
    ];
    db_run(
        'INSERT INTO ' . t('undian') . ' (`' . implode('`, `', array_keys($kol)) . '`) VALUES (' . implode(', ', array_fill(0, count($kol), '?')) . ')',
        array_values($kol)
    );
}

/** Batalkan hasil undian putaran terakhir (kembalikan nomor putaran). */
function undian_batal(string $undianId): array
{
    $target = null;
    foreach (undian_all() as $u) {
        if ($u['id'] === $undianId) {
            $target = $u;
            break;
        }
    }
    if (!$target) {
        return ['ok' => false, 'error' => 'Hasil undian tidak ditemukan.'];
    }
    $p = produk_get($target['produk_id']);
    if (!$p) {
        return ['ok' => false, 'error' => 'Hanya hasil undian dari putaran terakhir yang bisa dibatalkan.'];
    }
    $ok = db_tx(static function () use ($p, $target, $undianId): bool {
        $kini    = db_one('SELECT `putaran`, `status` FROM ' . t('produk') . ' WHERE `id` = ? FOR UPDATE', [$p['id']]);
        $putaran = (int) ($kini['putaran'] ?? 0);
        if ($putaran !== (int) $target['putaran'] + 1 || !in_array((string) ($kini['status'] ?? ''), ['aktif', 'selesai'], true)) {
            return false;
        }
        // Putaran berikutnya sudah punya pesanan / hasil → pembatalan akan mencampur dua putaran.
        $adaPesanan = db_val('SELECT 1 FROM ' . t('pesanan') . ' WHERE `produk_id` = ? AND `putaran` = ? LIMIT 1', [$p['id'], $putaran]) !== null;
        $adaHasil   = db_val('SELECT 1 FROM ' . t('undian') . ' WHERE `produk_id` = ? AND `putaran` = ? LIMIT 1', [$p['id'], $putaran]) !== null;
        if ($adaPesanan || $adaHasil) {
            return false;
        }
        // Semua pemenang putaran itu dibatalkan bersama (satu undian = satu putaran).
        db_run('DELETE FROM ' . t('undian') . ' WHERE `produk_id` = ? AND `putaran` = ?', [$p['id'], (int) $target['putaran']]);
        // Kembalikan jadwal putaran yang dibatalkan (disimpan saat undian dijalankan).
        $lalu = json_decode((string) db_val('SELECT `v` FROM ' . t('settings') . ' WHERE `k` = ?', ['jadwal:' . $p['id'] . ':' . (int) $target['putaran']]), true);
        $lalu = is_array($lalu) ? $lalu : ['mulai' => $p['mulai'], 'selesai' => $p['selesai']];
        db_run(
            'UPDATE ' . t('produk') . ' SET `putaran` = GREATEST(1, `putaran` - 1), `tutup_manual` = 1, `status` = IF(`status` IN (?, ?), ?, `status`), `mulai` = ?, `selesai` = ? WHERE `id` = ?',
            ['aktif', 'selesai', 'siap-undi', db_tgl((string) ($lalu['mulai'] ?? '')), db_tgl((string) ($lalu['selesai'] ?? '')), $p['id']]
        );
        return true;
    });
    if (!$ok) {
        return ['ok' => false, 'error' => 'Hasil undian ini tidak bisa dibatalkan: hanya putaran terakhir, dan hanya selama putaran berikutnya belum punya pesanan.'];
    }
    produk_all(true);
    undian_all(true);
    produk_sinkron_status($p['id']);
    log_add('undian', 'Hasil undian putaran ' . $target['putaran'] . ' ' . $p['nama'] . ' dibatalkan');
    return ['ok' => true];
}

/* =========================== STATISTIK =========================== */

function statistik(): array
{
    $produk   = produk_all();
    $aktif    = 0;
    $siap     = 0;
    $kupon    = 0;
    $unggulan = null;
    foreach ($produk as $p) {
        if (produk_tersedia($p)) {
            $aktif++;
            if ($unggulan === null && $p['unggulan']) {
                $unggulan = $p;
            }
        }
        if ($p['status'] === 'siap-undi') {
            $siap++;
        }
        // Kupon produk contoh tidak dihitung sebagai penjualan nyata.
        if (empty($p['demo'])) {
            $kupon += kupon_terjual($p);
        }
    }
    if ($unggulan === null) {
        foreach ($produk as $p) {
            if (produk_tersedia($p)) {
                $unggulan = $p;
                break;
            }
        }
    }
    $orders       = pesanan_all();
    $menunggu     = 0;
    $menungguDemo = 0;
    $omzet        = 0;
    $refund       = 0;
    $nilaiRefund  = 0;
    foreach ($orders as $o) {
        if ($o['status'] === 'menunggu') {
            if (!empty($o['demo'])) {
                $menungguDemo++;
            } else {
                $menunggu++;
            }
        }
        if (in_array($o['status'], STATUS_SAH, true) && empty($o['demo'])) {
            $omzet += $o['total'];
        }
        if ($o['status'] === 'refund') {
            $refund++;
            $nilaiRefund += $o['total'];
        }
    }
    $pemenang     = 0;
    $pemenangDemo = 0;
    foreach (undian_all() as $u) {
        if (!empty($u['demo'])) {
            $pemenangDemo++;
        } else {
            $pemenang++;
        }
    }
    return [
        'produk'        => count($produk),
        'aktif'         => $aktif,
        'siap'          => $siap,
        'kupon'         => $kupon,
        'pesanan'       => count($orders),
        'menunggu'      => $menunggu,
        'menunggu_demo' => $menungguDemo,
        'omzet'         => $omzet,
        'refund'        => $refund,
        'nilai_refund'  => $nilaiRefund,
        'undian'        => $pemenang,
        'pemenang'      => $pemenang,
        'pemenang_demo' => $pemenangDemo,
        'unggulan'      => $unggulan,
    ];
}

function produk_urut(array $rows, string $sort): array
{
    if ($sort === 'harga') {
        usort($rows, static fn(array $a, array $b): int => $a['harga_kupon'] <=> $b['harga_kupon']);
    } elseif ($sort === 'nama') {
        usort($rows, static fn(array $a, array $b): int => strcasecmp($a['nama'], $b['nama']));
    } elseif ($sort === 'hampir') {
        usort($rows, static function (array $a, array $b): int {
            $pa = persen(kupon_terjual($a), (int) $a['jumlah_kupon']);
            $pb = persen(kupon_terjual($b), (int) $b['jumlah_kupon']);
            return $pb <=> $pa;
        });
    } else {
        usort($rows, static fn(array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));
    }
    return $rows;
}

/** Filter katalog publik (termasuk produk yang kuponnya sudah habis). */
function produk_filter(array $f): array
{
    $q    = strtolower(trim((string) ($f['q'] ?? '')));
    $kat  = trim((string) ($f['kategori'] ?? ''));
    $stat = (string) ($f['keadaan'] ?? '');
    $rows = [];
    foreach (produk_publik() as $p) {
        if ($kat !== '' && $p['kategori'] !== $kat) {
            continue;
        }
        $kode = produk_keadaan($p)[0];
        if ($stat !== '' && $kode !== $stat) {
            continue;
        }
        if ($q !== '') {
            $hay = strtolower(implode(' ', [$p['nama'], $p['ringkasan'], $p['hadiah'], kategori_nama($p['kategori'])]));
            if (!str_contains($hay, $q)) {
                continue;
            }
        }
        $rows[] = $p;
    }
    return produk_urut($rows, (string) ($f['sort'] ?? 'baru'));
}

function produk_demo_count(): int
{
    $n = 0;
    foreach (produk_all() as $p) {
        if ($p['demo']) {
            $n++;
        }
    }
    return $n;
}

/** Hapus produk contoh beserta pesanan, undian, dan penghitung kuponnya. */
function demo_purge(): int
{
    $ids = [];
    foreach (produk_all() as $p) {
        if ($p['demo']) {
            $ids[] = $p['id'];
        }
    }
    if (!$ids) {
        return 0;
    }
    $n = count($ids);
    $in = implode(', ', array_fill(0, count($ids), '?'));
    db_tx(static function () use ($ids, $in): void {
        db_run('DELETE FROM ' . t('pesanan') . ' WHERE `produk_id` IN (' . $in . ')', $ids);
        db_run('DELETE FROM ' . t('undian') . ' WHERE `produk_id` IN (' . $in . ')', $ids);
        db_run('DELETE FROM ' . t('produk') . ' WHERE `id` IN (' . $in . ')', $ids);
        foreach ($ids as $pid) {
            undian_seed_hapus((string) $pid);
        }
    });
    produk_all(true);
    pesanan_all(true);
    undian_all(true);
    return $n;
}
