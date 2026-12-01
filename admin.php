<?php
/**
 * BisaUntung.com — panel pengelola.
 * Satu pintu: login, ringkasan, produk, pesanan, undian, pengaturan.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

$logged = admin_logged_in();
$tab    = (string) ($_GET['tab'] ?? 'ringkasan');
$aksi   = (string) ($_POST['aksi'] ?? '');
$lihat  = (string) ($_GET['aksi'] ?? '');

if (!in_array($tab, ['ringkasan', 'produk', 'slider', 'pesanan', 'member', 'undian', 'wa', 'suipay', 'pengaturan'], true)) {
    $tab = 'ringkasan';
}
// Sub-halaman menu SUI PAY: ringkasan / penarikan (withdraw) / pengaturan.
$sub = (string) ($_GET['sub'] ?? 'ringkasan');
if (!in_array($sub, ['ringkasan', 'tarik', 'pengaturan'], true)) {
    $sub = 'ringkasan';
}

/* ---------------- penjagaan level akun ---------------- */
// Operator yang akunnya dinonaktifkan/dihapus langsung diputus sesinya.
if ($logged && !admin_operator_sah()) {
    admin_logout();
    flash_set('bad', 'Akun operator sudah tidak aktif. Silakan masuk kembali.');
    redirect('admin.php');
}
// Operator hanya boleh membuka halaman operasional, bukan Pengaturan/SUI PAY.
if ($logged && !admin_boleh_tab($tab)) {
    flash_set('bad', 'Halaman itu khusus pemilik. Akun operator hanya menjalankan operasional situs.');
    redirect('admin.php');
}

/* ---------------- penjagaan: POST kosong karena post_max_size terlampaui ---------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash_set('bad', 'Berkas yang dikirim terlalu besar sehingga formulir tidak terbaca. Kecilkan foto lalu simpan ulang — data lama tidak diubah.');
    redirect('admin.php?tab=' . $tab);
}

/* =========================== pemroses aksi =========================== */

if (!$logged) {
    if ($aksi === 'login') {
        if (!csrf_ok()) {
            flash_set('bad', 'Sesi login kedaluwarsa. Coba lagi.');
        } else {
            $res = admin_login((string) ($_POST['user'] ?? ''), (string) ($_POST['pass'] ?? ''));
            if (!empty($res['ok'])) {
                redirect('admin.php');
            }
            flash_set('bad', (string) ($res['error'] ?? 'Login gagal.'));
        }
        redirect('admin.php');
    }
} else {
    // Level operator: pengaturan, kredensial, dan penghapusan data tetap milik pemilik.
    if ($aksi !== '' && !admin_boleh_aksi($aksi)) {
        flash_set('bad', 'Aksi itu khusus pemilik. Akun operator tidak dapat mengubah pengaturan atau menghapus data.');
        redirect('admin.php' . (admin_boleh_tab($tab) ? '?tab=' . rawurlencode($tab) : ''));
    }
    switch ($aksi) {
        case 'logout':
            if (csrf_ok()) {
                log_add('keluar', 'Pengelola keluar dari panel');
                admin_logout();
            }
            redirect('admin.php');

        case 'produk_save':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa. Coba lagi.');
                redirect('admin.php?tab=produk');
            }
            $id = trim((string) ($_POST['id'] ?? ''));
            $ex = $id !== '' ? produk_get($id) : null;
            $kembali = $id !== '' ? 'admin.php?tab=produk&aksi=ubah&id=' . rawurlencode($id) : 'admin.php?tab=produk&aksi=tambah';

            $foto = $ex['foto'] ?? '';
            if (!empty($_POST['hapus_foto'])) {
                $foto = '';
            }
            if (trim((string) ($_POST['foto'] ?? '')) !== '') {
                $foto = trim((string) $_POST['foto']);
            }
            $file = $_FILES['foto_upload'] ?? null;
            if (media_file_selected(is_array($file) ? $file : null)) {
                $up = media_upload((array) $file);
                if (empty($up['ok'])) {
                    flash_set('bad', (string) ($up['error'] ?? 'Foto gagal diunggah.'));
                    old_set($_POST);
                    redirect($kembali . '&err=1');
                }
                $foto = (string) $up['url'];
            }

            $galeriLines = lines((string) ($_POST['galeri'] ?? ''));
            $hapusIdx    = array_map('intval', (array) ($_POST['hapus_galeri'] ?? []));
            $galeri      = [];
            foreach ($galeriLines as $i => $line) {
                if (in_array($i, $hapusIdx, true)) {
                    continue;
                }
                if (img_valid($line)) {
                    $galeri[] = trim($line);
                }
            }
            foreach (media_files($_FILES, 'galeri_upload') as $f) {
                if (!media_file_selected($f)) {
                    continue;
                }
                $up = media_upload($f);
                if (empty($up['ok'])) {
                    flash_set('bad', 'Foto galeri: ' . (string) ($up['error'] ?? 'gagal diunggah.'));
                    old_set($_POST);
                    redirect($kembali . '&err=1');
                }
                $galeri[] = (string) $up['url'];
            }

            $res = produk_save([
                'nama'           => (string) ($_POST['nama'] ?? ''),
                'kategori'       => (string) ($_POST['kategori'] ?? 'lainnya'),
                'hadiah'         => (string) ($_POST['hadiah'] ?? ''),
                'nilai'          => (string) ($_POST['nilai'] ?? '0'),
                'jumlah_kupon'   => (string) ($_POST['jumlah_kupon'] ?? JUMLAH_KUPON_DEF),
                'harga_kupon'    => (string) ($_POST['harga_kupon'] ?? '0'),
                'ringkasan'      => (string) ($_POST['ringkasan'] ?? ''),
                'deskripsi'      => (string) ($_POST['deskripsi'] ?? ''),
                'spesifikasi'    => (string) ($_POST['spesifikasi'] ?? ''),
                'status'         => (string) ($_POST['status'] ?? 'draf'),
                'unggulan'       => !empty($_POST['unggulan']),
                'versi'          => (string) ($_POST['versi'] ?? ''),
                'mulai'          => (string) ($_POST['mulai'] ?? ''),
                'selesai'        => (string) ($_POST['selesai'] ?? ''),
                'kupon_min'      => (string) ($_POST['kupon_min'] ?? '0'),
                'maks_per_wa'    => (string) ($_POST['maks_per_wa'] ?? '0'),
                'jumlah_pemenang' => (string) ($_POST['jumlah_pemenang'] ?? '1'),
                'pilih_nomor'    => !empty($_POST['pilih_nomor']),
                'undi_otomatis'  => !empty($_POST['undi_otomatis']),
                'relist'         => !empty($_POST['relist']),
                'soal'           => (string) ($_POST['soal'] ?? ''),
                'opsi'           => (string) ($_POST['opsi'] ?? ''),
                'jawaban'        => (string) ($_POST['jawaban'] ?? '1'),
                'foto'           => $foto,
                'galeri'         => $galeri,
            ], $id);

            if (empty($res['ok'])) {
                flash_set('bad', (string) ($res['error'] ?? 'Gagal menyimpan produk.'));
                old_set($_POST);
                redirect($kembali . '&err=1');
            }
            old_clear();
            log_add('produk', ($id !== '' ? 'Ubah' : 'Tambah') . ' produk: ' . $res['row']['nama']);
            flash_set('ok', 'Produk "' . $res['row']['nama'] . '" tersimpan.');
            redirect('admin.php?tab=produk');

        case 'produk_hapus':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=produk');
            }
            $res = produk_delete((string) ($_POST['id'] ?? ''));
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok']) ? (string) $res['error'] : 'Produk dihapus.');
            redirect('admin.php?tab=produk');

        case 'sponsor_save':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa. Coba lagi.');
                redirect('admin.php?tab=slider');
            }
            $id      = trim((string) ($_POST['id'] ?? ''));
            $ex      = $id !== '' ? sponsor_get($id) : null;
            $kembali = $id !== '' ? 'admin.php?tab=slider&aksi=ubah&id=' . rawurlencode($id) : 'admin.php?tab=slider&aksi=tambah';

            $gambar = $ex['gambar'] ?? '';
            if (!empty($_POST['hapus_gambar'])) {
                $gambar = '';
            }
            if (trim((string) ($_POST['gambar'] ?? '')) !== '') {
                $gambar = trim((string) $_POST['gambar']);
            }
            $file = $_FILES['gambar_upload'] ?? null;
            if (media_file_selected(is_array($file) ? $file : null)) {
                $up = media_upload((array) $file);
                if (empty($up['ok'])) {
                    flash_set('bad', 'Logo/foto sponsor: ' . (string) ($up['error'] ?? 'gagal diunggah.'));
                    old_set($_POST);
                    redirect($kembali . '&err=1');
                }
                $gambar = (string) $up['url'];
            }

            $res = sponsor_save([
                'nama'      => (string) ($_POST['nama'] ?? ''),
                'slug'      => (string) ($_POST['slug'] ?? ''),
                'teks'      => (string) ($_POST['teks'] ?? ''),
                'deskripsi' => (string) ($_POST['deskripsi'] ?? ''),
                'gambar'    => $gambar,
                'tautan'    => (string) ($_POST['tautan'] ?? ''),
                'urutan'    => (string) ($_POST['urutan'] ?? '0'),
                'aktif'     => !empty($_POST['aktif']),
            ], $id);
            if (empty($res['ok'])) {
                flash_set('bad', (string) ($res['error'] ?? 'Gagal menyimpan sponsor.'));
                old_set($_POST);
                redirect($kembali . '&err=1');
            }
            old_clear();
            log_add('slider', ($id !== '' ? 'Ubah' : 'Tambah') . ' sponsor: ' . $res['row']['nama']);
            flash_set('ok', 'Sponsor "' . $res['row']['nama'] . '" tersimpan.');
            redirect('admin.php?tab=slider');

        case 'sponsor_hapus':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=slider');
            }
            $res = sponsor_hapus((string) ($_POST['id'] ?? ''));
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok']) ? (string) $res['error'] : 'Sponsor dihapus.');
            redirect('admin.php?tab=slider');

        case 'sponsor_aktif':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=slider');
            }
            $aktif = !empty($_POST['aktif']);
            $res   = sponsor_set_aktif((string) ($_POST['id'] ?? ''), $aktif);
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok']) ? (string) $res['error'] : ($aktif ? 'Sponsor ditampilkan di slider.' : 'Sponsor disembunyikan dari slider.'));
            redirect('admin.php?tab=slider');

        case 'sponsor_geser':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=slider');
            }
            $arah = (int) ($_POST['arah'] ?? 0) < 0 ? -1 : 1;
            $res  = sponsor_geser((string) ($_POST['id'] ?? ''), $arah);
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok']) ? (string) $res['error'] : 'Urutan sponsor diperbarui.');
            redirect('admin.php?tab=slider');

        case 'slider_set':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=slider');
            }
            $interval = (int) ($_POST['slider_interval'] ?? 6);
            if ($interval < 3 || $interval > 15) {
                flash_set('bad', 'Jeda antar slide harus antara 3 dan 15 detik.');
                redirect('admin.php?tab=slider');
            }
            settings_set([
                'slider_aktif'    => !empty($_POST['slider_aktif']) ? '1' : '0',
                'slider_interval' => (string) $interval,
                'slider_judul'    => trim((string) ($_POST['slider_judul'] ?? '')),
                'slider_sub'      => trim((string) ($_POST['slider_sub'] ?? '')),
            ]);
            log_add('slider', 'Pengaturan slider sponsor diperbarui');
            flash_set('ok', 'Pengaturan slider disimpan.');
            redirect('admin.php?tab=slider');

        case 'pesan_status':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pesanan');
            }
            $oid      = (string) ($_POST['id'] ?? '');
            $stBaru   = (string) ($_POST['status'] ?? 'menunggu');
            $catBaru  = trim((string) ($_POST['catatan_admin'] ?? ''));
            // Penolakan oleh pengelola tidak boleh tampak seperti pembatalan otomatis
            // (pembayaran gateway yang terlambat hanya menghidupkan lagi pesanan yang dibatalkan otomatis).
            if ($stBaru === 'ditolak' && str_starts_with($catBaru, 'Dibatalkan otomatis')) {
                $catBaru = 'Ditolak pengelola · ' . $catBaru;
            }
            $res = pesanan_set_status($oid, $stBaru, $catBaru, trim((string) ($_POST['resi'] ?? '')));
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok']) ? (string) $res['error'] : 'Status pesanan diperbarui.');
            redirect('admin.php?tab=pesanan&aksi=lihat&id=' . rawurlencode($oid));

        case 'pesan_hapus':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pesanan');
            }
            pesanan_delete((string) ($_POST['id'] ?? ''));
            flash_set('ok', 'Pesanan dihapus. Nomor kuponnya dilepas dan bisa dialokasikan lagi.');
            redirect('admin.php?tab=pesanan');

        case 'member_simpan':
        case 'member_tambah':
            $baru   = $aksi === 'member_tambah';
            $waIn   = (string) ($_POST['wa'] ?? '');
            $balik  = $baru ? 'admin.php?tab=member&aksi=tambah' : 'admin.php?tab=member&aksi=lihat&wa=' . rawurlencode(wa_normal($waIn));
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa. Coba lagi.');
                redirect($balik);
            }
            $res = member_simpan($waIn, [
                'nama'     => (string) ($_POST['nama'] ?? ''),
                'email'    => (string) ($_POST['email'] ?? ''),
                'kota'     => (string) ($_POST['kota'] ?? ''),
                'status'   => (string) ($_POST['status'] ?? 'normal'),
                'tags'     => (string) ($_POST['tags'] ?? ''),
                'catatan'  => (string) ($_POST['catatan'] ?? ''),
                'followup' => (string) ($_POST['followup'] ?? ''),
            ] + (isset($_POST['followup_awal']) ? ['followup_awal' => (string) $_POST['followup_awal']] : []), $baru);
            if (empty($res['ok'])) {
                flash_set('bad', (string) ($res['error'] ?? 'Gagal menyimpan member.'));
                if ($baru) {
                    old_set($_POST);
                    redirect($balik . '&err=1');
                }
                redirect($balik);
            }
            old_clear();
            flash_set('ok', $baru ? 'Member baru ditambahkan.' : 'Profil member disimpan.');
            redirect('admin.php?tab=member&aksi=lihat&wa=' . rawurlencode((string) $res['wa']));

        case 'member_kontak':
            $waIn = wa_normal((string) ($_POST['wa'] ?? ''));
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa. Coba lagi.');
                redirect('admin.php?tab=member&aksi=lihat&wa=' . rawurlencode($waIn));
            }
            $res = member_catat_kontak(
                $waIn,
                (string) ($_POST['tipe'] ?? 'catatan'),
                (string) ($_POST['isi'] ?? ''),
                (string) ($_POST['followup'] ?? '')
            );
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok']) ? (string) $res['error'] : 'Riwayat kontak dicatat.');
            redirect('admin.php?tab=member&aksi=lihat&wa=' . rawurlencode($waIn) . '#kontak');

        case 'member_kontak_hapus':
            $waIn = wa_normal((string) ($_POST['wa'] ?? ''));
            if (csrf_ok()) {
                $okH = member_hapus_kontak($waIn, (string) ($_POST['id'] ?? ''));
                flash_set($okH ? 'ok' : 'bad', $okH ? 'Catatan kontak dihapus.' : 'Catatan kontak tidak ditemukan.');
            } else {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
            }
            redirect('admin.php?tab=member&aksi=lihat&wa=' . rawurlencode($waIn) . '#kontak');

        case 'member_hapus':
            $waIn = wa_normal((string) ($_POST['wa'] ?? ''));
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=member&aksi=lihat&wa=' . rawurlencode($waIn));
            }
            member_hapus_data($waIn);
            flash_set('ok', 'Data CRM member dihapus. Riwayat pesanannya tetap tersimpan.');
            redirect(member_get($waIn) ? 'admin.php?tab=member&aksi=lihat&wa=' . rawurlencode($waIn) : 'admin.php?tab=member');

        case 'beacon_set':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=undian');
            }
            $nyala = !empty($_POST['beacon_aktif']);
            settings_set(['beacon_aktif' => $nyala ? '1' : '0']);
            log_add('undian', 'Beacon acak eksternal ' . ($nyala ? 'diaktifkan' : 'dimatikan'));
            flash_set('ok', $nyala
                ? 'Beacon acak publik diaktifkan. Undian berikutnya mengunci satu putaran beacon drand sebelum nilainya terbit.'
                : 'Beacon acak publik dimatikan. Undian berikutnya memakai rumus lama (seed + daftar kupon) dan halaman hasil akan menyebutkannya.');
            redirect('admin.php?tab=undian');

        case 'beacon_tes':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=undian');
            }
            $res = beacon_uji();
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok'])
                ? (string) ($res['error'] ?? 'Beacon tidak dapat dihubungi.')
                : 'Beacon terjangkau: putaran terbaru ' . num((int) $res['round']) . ' dari ' . (int) $res['sumber'] . ' endpoint'
                    . (!empty($res['contoh']['random']) ? ', contoh nilai sepakat ' . (int) $res['contoh']['setuju'] . ' sumber.' : '.'));
            redirect('admin.php?tab=undian');

        case 'undi':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=undian');
            }
            $res = undian_undi((string) ($_POST['produk_id'] ?? ''), !empty($_POST['tutup_awal']));
            if (empty($res['ok'])) {
                flash_set('bad', (string) ($res['error'] ?? 'Undian gagal dijalankan.'));
            } else {
                flash_set('ok', 'Undian selesai: kupon No. ' . $res['row']['kupon'] . ' (' . mask_nama((string) $res['row']['pemenang_nama']) . ') menang. Putaran baru dibuka dengan kupon 001.');
            }
            redirect('admin.php?tab=undian');

        case 'buka_ulang':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=undian');
            }
            $res = produk_buka_ulang((string) ($_POST['produk_id'] ?? ''));
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok']) ? (string) $res['error'] : 'Putaran baru dibuka: ' . $res['row']['nama'] . ' putaran ' . (int) $res['row']['putaran'] . '.');
            redirect('admin.php?tab=undian');

        case 'proses_undian':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=undian');
            }
            $catat = giveaway_proses();
            flash_set('ok', $catat ? 'Proses otomatis: ' . implode(' · ', $catat) : 'Proses otomatis dijalankan — tidak ada undian yang perlu diproses.');
            redirect('admin.php?tab=undian');

        case 'undi_batal':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=undian');
            }
            $res = undian_batal((string) ($_POST['id'] ?? ''));
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok']) ? (string) $res['error'] : 'Hasil undian dibatalkan.');
            redirect('admin.php?tab=undian');

        case 'set_umum':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pengaturan');
            }
            $rek = '';
            foreach (lines_raw((string) ($_POST['rekening'] ?? '')) as $line) {
                $bagian = array_map('trim', explode('|', $line));
                if (count($bagian) < 2 || $bagian[0] === '' || $bagian[1] === '') {
                    continue;
                }
                $rek .= ($rek !== '' ? "\n" : '') . $bagian[0] . ' | ' . $bagian[1] . ' | ' . ($bagian[2] ?? '');
            }
            settings_set([
                'operator'           => site_badan(),
                'kontak_email'       => (string) ($_POST['kontak_email'] ?? ''),
                'kontak_wa'          => wa_normal((string) ($_POST['kontak_wa'] ?? '')),
                'kontak_wa_display'  => (string) ($_POST['kontak_wa_display'] ?? ''),
                'jam_layanan'        => (string) ($_POST['jam_layanan'] ?? ''),
                'pembayaran_catatan' => (string) ($_POST['pembayaran_catatan'] ?? ''),
                'rekening'           => $rek,
            ]);
            log_add('pengaturan', 'Identitas toko, kontak, dan rekening diperbarui');
            flash_set('ok', 'Pengaturan toko disimpan.');
            redirect('admin.php?tab=pengaturan');

        case 'set_legal':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pengaturan');
            }
            $badan = trim((string) ($_POST['badan_hukum'] ?? ''));
            if ($badan === '') {
                flash_set('bad', 'Nama badan hukum penyelenggara wajib diisi.');
                redirect('admin.php?tab=pengaturan');
            }
            settings_set([
                'badan_hukum' => $badan,
                'operator'    => $badan,
                'nib'         => trim((string) ($_POST['nib'] ?? '')),
                'akta'        => trim((string) ($_POST['akta'] ?? '')),
                'kantor'      => trim((string) ($_POST['kantor'] ?? '')),
                'izin_note'   => trim((string) ($_POST['izin_note'] ?? '')),
            ]);
            log_add('pengaturan', 'Data penyelenggara & perizinan diperbarui: ' . $badan);
            flash_set('ok', 'Data penyelenggara & perizinan disimpan.');
            redirect('admin.php?tab=pengaturan');

        case 'set_turnstile':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pengaturan');
            }
            $tsSiteBaru   = trim((string) ($_POST['turnstile_site'] ?? ''));
            $tsSecretBaru = trim((string) ($_POST['turnstile_secret'] ?? ''));
            if ($tsSiteBaru !== '' && !preg_match('/^[A-Za-z0-9_-]{10,64}$/', $tsSiteBaru)) {
                flash_set('bad', 'Site key Turnstile tidak valid. Salin ulang dari dashboard Cloudflare.');
                redirect('admin.php?tab=pengaturan#turnstile');
            }
            if ($tsSecretBaru !== '' && !preg_match('/^[A-Za-z0-9_-]{10,64}$/', $tsSecretBaru)) {
                flash_set('bad', 'Secret key Turnstile tidak valid. Salin ulang dari dashboard Cloudflare.');
                redirect('admin.php?tab=pengaturan#turnstile');
            }
            $tsSite   = $tsSiteBaru !== '' ? $tsSiteBaru : trim(settings_get('turnstile_site'));
            $tsSecret = $tsSecretBaru !== '' ? $tsSecretBaru : trim(settings_get('turnstile_secret'));
            $tsIngin  = !empty($_POST['turnstile_aktif']);
            $tsAktif  = $tsIngin && $tsSite !== '' && $tsSecret !== '';
            settings_set([
                'turnstile_site'   => $tsSite,
                'turnstile_secret' => $tsSecret,
                'turnstile_aktif'  => $tsAktif ? '1' : '0',
            ]);
            log_add('pengaturan', 'Pengaturan Turnstile diperbarui (' . ($tsAktif ? 'aktif' : 'nonaktif') . ')');
            if ($tsIngin && !$tsAktif) {
                flash_set('bad', 'Disimpan, tetapi Turnstile belum aktif: isi site key dan secret key lebih dulu.');
            } else {
                flash_set('ok', 'Pengaturan Turnstile disimpan.');
            }
            redirect('admin.php?tab=pengaturan');

        case 'turnstile_tes':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pengaturan');
            }
            $tes = turnstile_tes();
            flash_set(!empty($tes['ok']) ? 'ok' : 'bad', (string) $tes['pesan']);
            redirect('admin.php?tab=pengaturan#turnstile');

        case 'set_suipay':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=suipay&sub=pengaturan');
            }
            $kv = [
                'suipay_aktif' => !empty($_POST['suipay_aktif']) ? '1' : '0',
                'suipay_metode' => implode(',', array_values(array_intersect(array_keys(SUIPAY_METODE), array_map('strval', (array) ($_POST['suipay_metode'] ?? []))))),
                'site_url' => rtrim(trim((string) ($_POST['site_url'] ?? '')), '/'),
            ];
            if ($kv['site_url'] !== '' && !preg_match('#^https://[^\s/]+(/[^\s]*)?$#i', $kv['site_url'])) {
                flash_set('bad', 'Alamat situs harus diawali https:// (contoh: https://bisauntung.com).');
                redirect('admin.php?tab=suipay&sub=pengaturan');
            }
            // Kosong = tidak diubah (rahasia tidak pernah ditampilkan kembali).
            $keyBaru = trim((string) ($_POST['suipay_api_key'] ?? ''));
            $secBaru = trim((string) ($_POST['suipay_webhook_secret'] ?? ''));
            if ($keyBaru !== '') {
                $kv['suipay_api_key'] = $keyBaru;
            }
            if ($secBaru !== '') {
                $kv['suipay_webhook_secret'] = $secBaru;
            }
            if ($kv['suipay_aktif'] === '1' && $kv['site_url'] === '') {
                flash_set('bad', 'Isi alamat situs (https://…) sebelum mengaktifkan SUI PAY — dipakai untuk URL webhook.');
                redirect('admin.php?tab=suipay&sub=pengaturan');
            }
            if ($kv['suipay_metode'] === '') {
                flash_set('bad', 'Pilih minimal satu metode pembayaran.');
                redirect('admin.php?tab=suipay&sub=pengaturan');
            }
            settings_set($kv);
            log_add('pengaturan', 'Pengaturan SUI PAY diperbarui (' . ($kv['suipay_aktif'] === '1' ? 'aktif' : 'nonaktif') . ')');
            if ($kv['suipay_aktif'] === '1' && !suipay_aktif()) {
                flash_set('bad', 'Disimpan, tetapi pembayaran otomatis belum aktif: isi API key dan Webhook Signing Secret.');
            } else {
                flash_set('ok', 'Pengaturan SUI PAY disimpan.');
            }
            redirect('admin.php?tab=suipay&sub=pengaturan');

        case 'suipay_tes':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=suipay&sub=pengaturan');
            }
            $res = suipay_api('GET', '/balance');
            if (empty($res['ok'])) {
                flash_set('bad', 'Tes koneksi gagal — ' . $res['error']);
            } else {
                $d = $res['data'];
                settings_set(['suipay_saldo_cache' => '']);
                flash_set('ok', 'Terhubung ke SUI PAY. Saldo tersedia ' . rp((int) round((float) ($d['available_balance'] ?? 0)))
                    . ', menunggu settlement ' . rp((int) round((float) ($d['pending_balance'] ?? 0)))
                    . ', dibekukan ' . rp((int) round((float) ($d['frozen_balance'] ?? 0))) . '.');
            }
            redirect('admin.php?tab=suipay&sub=tarik');

        case 'set_wa':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=wa');
            }
            $kv = [
                'otp_aktif'      => !empty($_POST['otp_aktif']) ? '1' : '0',
                'otp_pesan'      => !empty($_POST['otp_pesan']) ? '1' : '0',
                'otp_lacak'      => !empty($_POST['otp_lacak']) ? '1' : '0',
                'notif_aktif'    => !empty($_POST['notif_aktif']) ? '1' : '0',
                'notif_admin'    => !empty($_POST['notif_admin']) ? '1' : '0',
                'notif_admin_wa' => wa_normal((string) ($_POST['notif_admin_wa'] ?? '')),
            ];
            $tokenBaru = trim((string) ($_POST['wa_token'] ?? ''));
            if ($tokenBaru !== '') {
                $kv['fonnte_token'] = $tokenBaru;
            }
            $punyaToken = $tokenBaru !== '' || fonnte_token() !== '';
            if (($kv['otp_aktif'] === '1' || $kv['notif_aktif'] === '1') && !$punyaToken) {
                flash_set('bad', 'Isi token perangkat Tristan lebih dulu sebelum mengaktifkan OTP atau notifikasi.');
                redirect('admin.php?tab=wa');
            }
            if ($kv['notif_admin'] === '1' && $kv['notif_admin_wa'] === '') {
                flash_set('bad', 'Isi nomor WhatsApp pengelola yang menerima notifikasi.');
                redirect('admin.php?tab=wa');
            }
            settings_set($kv);
            log_add('pengaturan', 'Pengaturan WhatsApp diperbarui (OTP ' . ($kv['otp_aktif'] === '1' ? 'aktif' : 'nonaktif')
                . ', notifikasi ' . ($kv['notif_aktif'] === '1' ? 'aktif' : 'nonaktif') . ')');
            flash_set('ok', 'Pengaturan WhatsApp disimpan.');
            redirect('admin.php?tab=wa');

        case 'wa_tes':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=wa');
            }
            $nomorTes = wa_normal((string) ($_POST['tes_wa'] ?? ''));
            if ($nomorTes === '') {
                flash_set('bad', 'Isi nomor WhatsApp tujuan tes.');
                redirect('admin.php?tab=wa');
            }
            $dev   = fonnte_perangkat();
            $kirim = fonnte_kirim($nomorTes, SITE_NAME . "\nPesan uji gateway WhatsApp.\nBila pesan ini diterima, pengaturan Tristan berhasil.");
            if (!empty($kirim['ok'])) {
                flash_set('ok', 'Pesan uji terkirim ke ' . mask_wa($nomorTes) . '. Perangkat: '
                    . (!empty($dev['terhubung']) ? 'terhubung' : 'status tidak terbaca')
                    . ($dev['kuota'] !== null ? ' · sisa kuota ' . num((int) $dev['kuota']) : '') . '.');
            } else {
                flash_set('bad', 'Gagal mengirim: ' . $kirim['error']
                    . (!empty($dev['error']) ? ' · perangkat: ' . $dev['error'] : ''));
            }
            redirect('admin.php?tab=wa');

        case 'notif_proses':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=wa');
            }
            $antre = notif_proses(10);
            flash_set('ok', 'Antrean diproses: ' . (int) $antre['terkirim'] . ' terkirim, '
                . (int) $antre['tertunda'] . ' tertunda, ' . (int) $antre['gagal'] . ' gagal.');
            redirect('admin.php?tab=wa');

        case 'wa_cek':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=wa');
            }
            $dev = fonnte_perangkat();
            // Simpan cuplikan terakhir agar kartu status bisa menampilkannya tanpa
            // memanggil API setiap kali halaman dibuka.
            settings_set(['wa_perangkat' => (string) json_encode([
                'at'          => time(),
                'ok'          => !empty($dev['ok']),
                'terhubung'   => !empty($dev['terhubung']),
                'perangkat'   => (string) $dev['perangkat'],
                'paket'       => (string) $dev['paket'],
                'kuota'       => $dev['kuota'],
                'kedaluwarsa' => (string) $dev['kedaluwarsa'],
                'error'       => (string) $dev['error'],
            ], JSON_UNESCAPED_UNICODE)]);
            if (!empty($dev['ok'])) {
                flash_set(!empty($dev['terhubung']) ? 'ok' : 'bad',
                    'Perangkat ' . ($dev['perangkat'] !== '' ? $dev['perangkat'] : '-')
                    . ' · status ' . (!empty($dev['terhubung']) ? 'terhubung' : 'terputus (perlu pindai QR)')
                    . (!empty($dev['paket']) ? ' · paket ' . $dev['paket'] : '')
                    . ($dev['kuota'] !== null ? ' · sisa kuota ' . num((int) $dev['kuota']) : '')
                    . (!empty($dev['kedaluwarsa']) ? ' · berlaku sampai ' . $dev['kedaluwarsa'] : ''));
            } else {
                flash_set('bad', 'Status perangkat tidak terbaca: ' . $dev['error']);
            }
            redirect('admin.php?tab=wa');

        case 'wa_qr':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=wa#tautkan');
            }
            unset($_SESSION['wa_qr']);
            $jenis = (string) ($_POST['jenis'] ?? 'qr');
            $res   = fonnte_qr($jenis, (string) ($_POST['qr_wa'] ?? ''));
            if (empty($res['ok'])) {
                $pesan = (string) $res['error'];
                if (stripos($pesan, 'already connect') !== false) {
                    flash_set('ok', 'Perangkat sudah tertaut ke WhatsApp — tidak perlu QR baru.');
                } else {
                    flash_set('bad', 'QR/kode penautan gagal diminta: ' . $pesan);
                }
                redirect('admin.php?tab=wa#tautkan');
            }
            // Disimpan di sesi saja — tidak pernah ditulis ke database atau log.
            $_SESSION['wa_qr'] = [
                'jenis' => (string) $res['jenis'],
                'qr'    => (string) $res['qr'],
                'kode'  => (string) $res['kode'],
                'at'    => time(),
            ];
            log_add('pengaturan', 'Permintaan penautan perangkat WhatsApp (' . $res['jenis'] . ') dibuat dari panel.');
            flash_set('ok', $res['qr'] !== ''
                ? 'QR penautan siap — pindai dari WhatsApp di ponsel.'
                : 'Kode penautan dibuat. Masukkan kode tersebut di WhatsApp ponsel.');
            redirect('admin.php?tab=wa#tautkan');

        case 'wa_qr_tutup':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=wa#tautkan');
            }
            unset($_SESSION['wa_qr']);
            redirect('admin.php?tab=wa#tautkan');

        case 'set_tpl':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=wa');
            }
            $masuk = (array) ($_POST['tpl'] ?? []);
            $kv    = [];
            foreach (array_keys(TPL_BAWAAN) as $kunci) {
                $teks = trim((string) ($masuk[$kunci] ?? ''));
                $kv['tpl_' . $kunci] = slen($teks) > 4000 ? substr($teks, 0, 4000) : $teks;
            }
            settings_set($kv);
            log_add('pengaturan', 'Template pesan WhatsApp diperbarui');
            flash_set('ok', 'Template pesan disimpan. Kolom yang dikosongkan memakai teks bawaan.');
            redirect('admin.php?tab=wa#tpl');

        case 'reset_tpl':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=wa');
            }
            $kv = [];
            foreach (array_keys(TPL_BAWAAN) as $kunci) {
                $kv['tpl_' . $kunci] = '';
            }
            settings_set($kv);
            log_add('pengaturan', 'Template pesan WhatsApp dikembalikan ke teks bawaan');
            flash_set('ok', 'Semua template dikembalikan ke teks bawaan.');
            redirect('admin.php?tab=wa#tpl');

        case 'wa_ulang':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=wa');
            }
            $nid = (string) ($_POST['id'] ?? '');
            if (!preg_match('/^n[0-9a-f]{16}$/', $nid)) {
                flash_set('bad', 'Pesan tidak ditemukan.');
                redirect('admin.php?tab=wa');
            }
            $ubah = db_run(
                'UPDATE ' . t('notif') . " SET `status` = 'antri', `percobaan` = 0, `galat` = '' WHERE `id` = ? AND `status` IN ('gagal', 'kirim')",
                [$nid]
            )->rowCount();
            flash_set($ubah > 0 ? 'ok' : 'bad', $ubah > 0 ? 'Pesan dimasukkan kembali ke antrean. Tekan "Kirim antrean sekarang" untuk memproses.' : 'Pesan tidak bisa diulang (mungkin sudah terkirim).');
            redirect('admin.php?tab=wa');

        case 'tarik_buat':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=suipay&sub=tarik');
            }
            $nominal = (int) preg_replace('/\D+/', '', (string) ($_POST['nominal'] ?? ''));
            $res = suipay_tarik_buat(
                (string) ($_POST['bank'] ?? ''),
                (string) ($_POST['rekening'] ?? ''),
                (string) ($_POST['nama'] ?? ''),
                $nominal,
                (string) ($_POST['telepon'] ?? '')
            );
            flash_set(!empty($res['ok']) ? 'ok' : 'bad', !empty($res['ok'])
                ? 'Penarikan ' . rp($nominal) . ' diajukan ke SUI PAY (ref ' . $res['ref'] . '). Status awal "diproses" — hasil akhir dikabari SUI PAY.'
                : (string) ($res['error'] ?? 'Penarikan gagal.'));
            redirect('admin.php?tab=suipay&sub=tarik');

        case 'tarik_cek':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=suipay&sub=tarik');
            }
            $ref = (string) ($_POST['ref'] ?? '');
            if (!preg_match('/^WD-[0-9]{6}-[0-9A-F]{6}$/', $ref)) {
                flash_set('bad', 'Penarikan tidak ditemukan.');
                redirect('admin.php?tab=suipay&sub=tarik');
            }
            $res = suipay_tarik_cek($ref);
            flash_set(!empty($res['ok']) ? 'ok' : 'bad', (string) ($res['pesan'] ?? 'Status diperbarui.'));
            redirect('admin.php?tab=suipay&sub=tarik');

        case 'saldo_muat':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=suipay&sub=tarik');
            }
            $saldo = suipay_saldo(true);
            flash_set(!empty($saldo['ok']) ? 'ok' : 'bad', !empty($saldo['ok'])
                ? 'Saldo dimuat ulang: tersedia ' . rp($saldo['saldo']) . ', menunggu settlement ' . rp($saldo['pending']) . ', dibekukan ' . rp($saldo['beku']) . '.'
                : 'Saldo tidak dapat dibaca: ' . $saldo['error']);
            redirect('admin.php?tab=suipay&sub=tarik');

        case 'suipay_cek':
            $oid = (string) ($_POST['id'] ?? '');
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pesanan&aksi=lihat&id=' . rawurlencode($oid));
            }
            $oCek = pesanan_get($oid);
            $res  = $oCek ? suipay_cek($oCek) : ['ok' => false, 'pesan' => 'Pesanan tidak ditemukan.'];
            flash_set(($res['level'] ?? '') === 'ok' || (($res['level'] ?? '') === 'info' && !empty($res['ok'])) ? 'ok' : 'bad', $res['pesan'] !== '' ? $res['pesan'] : 'Status diperbarui.');
            redirect('admin.php?tab=pesanan&aksi=lihat&id=' . rawurlencode($oid));

        case 'set_akun':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pengaturan');
            }
            $res = admin_ganti_akun(
                (string) ($_POST['user'] ?? ''),
                (string) ($_POST['pass_baru'] ?? ''),
                (string) ($_POST['pass_lama'] ?? '')
            );
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok']) ? (string) $res['error'] : 'Akun pemilik diperbarui.');
            redirect('admin.php?tab=pengaturan');

        case 'demo_purge':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pengaturan');
            }
            $n = demo_purge();
            log_add('data', 'Hapus ' . $n . ' produk contoh beserta pesanan & undiannya');
            flash_set('ok', $n . ' produk contoh dihapus. Data asli tidak tersentuh.');
            redirect('admin.php?tab=pengaturan');

        case 'log_clear':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pengaturan');
            }
            log_clear();
            flash_set('ok', 'Riwayat aktivitas dibersihkan.');
            redirect('admin.php?tab=pengaturan');

        case 'op_tambah':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pengaturan#operator');
            }
            $res = admin_user_tambah(
                (string) ($_POST['op_user'] ?? ''),
                (string) ($_POST['op_nama'] ?? ''),
                (string) ($_POST['op_pass'] ?? '')
            );
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok'])
                ? (string) $res['error']
                : 'Akun operator ditambahkan. Sampaikan username dan password lewat jalur yang aman.');
            redirect('admin.php?tab=pengaturan#operator');

        case 'op_sandi':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pengaturan#operator');
            }
            $res = admin_user_sandi((string) ($_POST['id'] ?? ''), (string) ($_POST['op_pass'] ?? ''));
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok']) ? (string) $res['error'] : 'Password operator diperbarui.');
            redirect('admin.php?tab=pengaturan#operator');

        case 'op_aktif':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pengaturan#operator');
            }
            $res = admin_user_aktif((string) ($_POST['id'] ?? ''), (string) ($_POST['aktif'] ?? '') === '1');
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok']) ? (string) $res['error'] : 'Status akun operator diperbarui.');
            redirect('admin.php?tab=pengaturan#operator');

        case 'op_hapus':
            if (!csrf_ok()) {
                flash_set('bad', 'Sesi formulir kedaluwarsa.');
                redirect('admin.php?tab=pengaturan#operator');
            }
            $res = admin_user_hapus((string) ($_POST['id'] ?? ''));
            flash_set(empty($res['ok']) ? 'bad' : 'ok', empty($res['ok']) ? (string) $res['error'] : 'Akun operator dihapus.');
            redirect('admin.php?tab=pengaturan#operator');
    }
}

/* =========================== data untuk tampilan =========================== */

produk_sinkron_status();

/** Tombol undi + alasan bila belum boleh diundi (kupon belum habis / masih ada pesanan menunggu). */
function tombol_undi(array $p, int $sah, string $label = 'Undi'): string
{
    $putaran  = (int) $p['putaran'];
    $menunggu = pesanan_menunggu_putaran((string) $p['id'], $putaran);
    $siap     = $p['status'] === 'siap-undi';
    $minimum  = max(1, (int) $p['kupon_min']);
    $kurang   = empty($p['demo']) && $sah < $minimum;
    $html     = '';
    if ($menunggu > 0) {
        return '<span class="small dim">' . num($menunggu) . ' pesanan menunggu verifikasi.<br>Verifikasi/tolak dulu sebelum mengundi.</span>';
    }
    if ($sah <= 0) {
        return '<span class="small dim">Belum ada kupon sah.</span>';
    }
    // "Tutup lebih awal" dipakai bila putaran belum habis, atau bila kupon sah di bawah
    // minimum yang dijanjikan (keputusan pengelola yang disengaja).
    $paksa = !$siap || $kurang;
    $nama  = e(addslashes((string) $p['nama']));
    if ($kurang) {
        $html .= '<span class="small dim">Kupon sah ' . num($sah) . ' &lt; minimum ' . num($minimum)
            . ' — undian hanya bisa dipaksa lewat "Tutup lebih awal &amp; undi".</span>';
    }
    $html .= '<form method="post" action="admin.php?tab=undian" onsubmit="return confirm(\''
        . ($kurang
            ? 'Kupon sah ' . $sah . ' di bawah minimum ' . $minimum . '. Undi TETAP dijalankan dengan menutup putaran ' . $putaran . ' ' . $nama . ' lebih awal?'
            : ($siap
                ? 'Undi pemenang putaran ' . $putaran . ' untuk ' . $nama . ' sekarang?'
                : 'Kupon putaran ini BELUM habis. Tutup putaran ' . $putaran . ' ' . $nama . ' lebih awal dan undi dari ' . num($sah) . ' kupon sah? Kupon yang belum terjual tidak ikut.'))
        . '\')">';
    $html .= csrf_field();
    $html .= '<input type="hidden" name="aksi" value="undi">';
    $html .= '<input type="hidden" name="produk_id" value="' . e((string) $p['id']) . '">';
    if (!$paksa) {
        $html .= '<button class="btn btn-gold btn-sm" type="submit">' . icon('sparkle', 14) . ' ' . e($label) . '</button>';
    } else {
        $html .= '<input type="hidden" name="tutup_awal" value="1">';
        $html .= '<button class="btn btn-ghost btn-sm" type="submit">' . icon('sparkle', 14) . ' Tutup lebih awal &amp; undi</button>';
    }
    $html .= '</form>';
    return $html;
}

$st         = statistik();
// Jumlah pesan WhatsApp yang belum terkirim, untuk penanda di menu.
$st['antreWa'] = (int) db_val(
    'SELECT COUNT(*) FROM ' . t('notif') . " WHERE `status` IN ('antri', 'kirim')"
);
// Penarikan SUI PAY yang masih diproses, untuk penanda di menu.
$st['tarik'] = suipay_tarik_tabel_ada()
    ? (int) db_val('SELECT COUNT(*) FROM ' . t('withdraw') . " WHERE `status` = 'proses'")
    : 0;
$semuaPesan = pesanan_all();
$semuaUndi  = undian_all();
$produkAll  = produk_all();
$flash      = flash_get();
$css_v      = (int) @filemtime(__DIR__ . '/assets/style.css');
$adm_v      = (int) @filemtime(__DIR__ . '/assets/admin.css');
$js_v       = (int) @filemtime(__DIR__ . '/assets/app.js');
$up_v       = (int) @filemtime(__DIR__ . '/assets/upload.js');

/* ---------------- login ---------------- */
if (!$logged):
    $lock = admin_login_state();
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk panel — <?= e(SITE_NAME) ?></title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#060B14">
<link rel="icon" href="assets/img/logo.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=<?= $css_v ?>">
<link rel="stylesheet" href="assets/admin.css?v=<?= $adm_v ?>">
</head>
<body class="p-admin">
<main class="auth-wrap">
  <div class="auth-card">
    <div class="auth-brand">
      <img class="brand-logo" src="<?= e(img_src('assets/img/logo.svg')) ?>" alt="" width="42" height="42">
      <span><strong>BisaUntung<span class="dotcom">.com</span></strong><small>Panel pengelola</small></span>
    </div>
    <h1>Masuk pengelola</h1>
    <p>Kelola produk, verifikasi pembayaran, dan jalankan undian.</p>

    <?php if ($flash): ?>
      <div class="flash is-<?= e((string) $flash['type']) ?>" style="margin-bottom:18px">
        <?= icon($flash['type'] === 'ok' ? 'check-circle' : 'info', 16) ?><span><?= e((string) $flash['msg']) ?></span>
      </div>
    <?php endif; ?>

    <?php if ($lock['terkunci']): ?>
      <div class="note is-warn" style="margin-bottom:18px"><?= icon('lock', 16) ?><div>Terlalu banyak percobaan gagal. Panel terkunci sementara — coba lagi dalam <strong data-lock="<?= (int) $lock['detik'] ?>"><?= (int) ceil($lock['detik'] / 60) ?> menit</strong>.</div></div>
    <?php endif; ?>

    <form method="post" action="admin.php">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="login">
      <div class="field">
        <label for="user">Username</label>
        <input class="input" id="user" name="user" type="text" required autocomplete="username" autofocus>
      </div>
      <div class="field">
        <label for="pass">Password</label>
        <div class="input-group">
          <input class="input" id="pass" name="pass" type="password" required autocomplete="current-password">
          <button class="btn btn-ghost btn-sm" type="button" data-toggle-pass="#pass">Lihat</button>
        </div>
      </div>
      <button class="btn btn-gold btn-block" type="submit"<?= $lock['terkunci'] ? ' disabled' : '' ?>><?= icon('lock', 15) ?> Masuk panel</button>
    </form>
    <p class="auth-foot"><a href="index.php">← Kembali ke situs publik</a></p>
  </div>
</main>
<script src="assets/app.js?v=<?= $js_v ?>" defer></script>
</body>
</html>
    <?php
    exit;
endif;

/* ---------------- member: filter, ekspor CSV, detail ---------------- */
$fMember = [
    'q'      => trim((string) ($_GET['q'] ?? '')),
    'segmen' => (string) ($_GET['segmen'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'tag'    => (string) ($_GET['tag'] ?? ''),
    'sort'   => (string) ($_GET['sort'] ?? 'aktivitas'),
];
if ($tab === 'member' && $lihat === 'ekspor') {
    log_add('member', 'Ekspor data member (CSV)');
    member_csv(member_filter($fMember));
    exit;
}
$memberDetail = null;
$memberForm   = $tab === 'member' && $lihat === 'tambah';
if ($tab === 'member' && $lihat === 'lihat') {
    $memberDetail = member_get((string) ($_GET['wa'] ?? ''));
    if (!$memberDetail) {
        flash_set('bad', 'Member tidak ditemukan.');
        redirect('admin.php?tab=member');
    }
}
$mStat = member_statistik();

/* ---------------- halaman: produk form ---------------- */
$formProduk = null;
if ($tab === 'produk' && in_array($lihat, ['tambah', 'ubah'], true)) {
    $formProduk = [
        'id' => '', 'nama' => '', 'kategori' => 'gadget', 'hadiah' => '', 'nilai' => '', 'harga_kupon' => '',
        'jumlah_kupon' => JUMLAH_KUPON_DEF, 'ringkasan' => '', 'deskripsi' => '',
        'spesifikasi' => [], 'status' => 'aktif', 'unggulan' => false, 'foto' => '', 'galeri' => [], 'putaran' => 1,
        'mulai' => '', 'selesai' => '', 'kupon_min' => 0, 'maks_per_wa' => 0, 'jumlah_pemenang' => 1,
        'pilih_nomor' => false, 'undi_otomatis' => false, 'relist' => true, 'pertanyaan' => ['soal' => '', 'opsi' => [], 'jawaban' => -1],
    ];
    if ($lihat === 'ubah') {
        $ada = produk_get((string) ($_GET['id'] ?? ''));
        if (!$ada) {
            flash_set('bad', 'Produk tidak ditemukan.');
            redirect('admin.php?tab=produk');
        }
        $formProduk = $ada;
    }
    // Isian lama setelah validasi gagal (kecuali form kosong).
    $errForm = isset($_GET['err']);
    if ($errForm) {
        foreach (['nama', 'hadiah', 'nilai', 'harga_kupon', 'ringkasan', 'deskripsi', 'status', 'kategori'] as $k) {
            $formProduk[$k] = old_get($k, (string) $formProduk[$k]);
        }
        $formProduk['jumlah_kupon'] = old_get('jumlah_kupon', (string) $formProduk['jumlah_kupon']);
        $formProduk['spesifikasi']    = lines(old_get('spesifikasi', implode("\n", (array) $formProduk['spesifikasi'])));
        $formProduk['foto']           = old_get('foto', (string) $formProduk['foto']);
        $formProduk['galeri']         = array_values(array_filter(lines(old_get('galeri', implode("\n", (array) $formProduk['galeri']))), 'img_valid'));
        $formProduk['unggulan']       = !empty($_SESSION['old']['unggulan']);
    }
}

/* ---------------- sponsor (slider beranda & profil publik) ---------------- */
$sponsorForm = null;
if ($tab === 'slider' && in_array($lihat, ['tambah', 'ubah'], true)) {
    $sponsorForm = [
        'id' => '', 'slug' => '', 'nama' => '', 'teks' => '', 'deskripsi' => '', 'gambar' => '',
        'tautan' => '', 'urutan' => count(sponsor_all()) + 1, 'aktif' => true,
        'created_at' => '', 'updated_at' => '',
    ];
    if ($lihat === 'ubah') {
        $ada = sponsor_get((string) ($_GET['id'] ?? ''));
        if (!$ada) {
            flash_set('bad', 'Sponsor tidak ditemukan.');
            redirect('admin.php?tab=slider');
        }
        $sponsorForm = $ada;
    }
    // Isian lama setelah validasi gagal.
    if (isset($_GET['err'])) {
        foreach (['nama', 'slug', 'teks', 'deskripsi', 'tautan'] as $k) {
            $sponsorForm[$k] = old_get($k, (string) $sponsorForm[$k]);
        }
        $sponsorForm['urutan'] = (int) old_get('urutan', (string) $sponsorForm['urutan']);
        $sponsorForm['gambar'] = old_get('gambar', (string) $sponsorForm['gambar']);
        $sponsorForm['aktif']  = !empty($_SESSION['old']['aktif']);
    }
}

/* ---------------- pesanan detail ---------------- */
$pesananDetail = null;
if ($tab === 'pesanan' && $lihat === 'lihat') {
    $pesananDetail = pesanan_get((string) ($_GET['id'] ?? ''));
    if (!$pesananDetail) {
        flash_set('bad', 'Pesanan tidak ditemukan.');
        redirect('admin.php?tab=pesanan');
    }
}

$menu = [
    ['k' => 'ringkasan',  'label' => 'Ringkasan',      'icon' => 'chart',    'href' => 'admin.php'],
    ['k' => 'produk',     'label' => 'Produk',         'icon' => 'box',      'href' => 'admin.php?tab=produk'],
    ['k' => 'slider',     'label' => 'Slider sponsor', 'icon' => 'star',     'href' => 'admin.php?tab=slider'],
    ['k' => 'pesanan',    'label' => 'Pesanan',        'icon' => 'cart',     'href' => 'admin.php?tab=pesanan', 'badge' => $st['menunggu']],
    ['k' => 'member',     'label' => 'Member (CRM)',   'icon' => 'user',     'href' => 'admin.php?tab=member', 'badge' => $mStat['followup']],
    ['k' => 'undian',     'label' => 'Undian & pemenang', 'icon' => 'trophy', 'href' => 'admin.php?tab=undian'],
    ['k' => 'wa',         'label' => 'WhatsApp',       'icon' => 'phone',    'href' => 'admin.php?tab=wa', 'badge' => $st['antreWa'] ?? 0],
    ['k' => 'suipay',     'label' => 'SUI PAY',        'icon' => 'gem',      'href' => 'admin.php?tab=suipay', 'badge' => $st['tarik'] ?? 0],
    ['k' => 'pengaturan', 'label' => 'Pengaturan',     'icon' => 'settings', 'href' => 'admin.php?tab=pengaturan'],
];

// Akun operator hanya melihat menu yang boleh dibukanya.
if (admin_level() !== LEVEL_OWNER) {
    $menu = array_values(array_filter($menu, static fn(array $m): bool => admin_boleh_tab((string) $m['k'])));
}

$judulTab = [
    'ringkasan'  => 'Ringkasan',
    'produk'     => $formProduk ? ($formProduk['id'] !== '' ? 'Ubah produk' : 'Tambah produk') : 'Produk',
    'slider'     => $sponsorForm ? ($sponsorForm['id'] !== '' ? 'Ubah sponsor' : 'Tambah sponsor') : 'Slider sponsor',
    'pesanan'    => $pesananDetail ? 'Pesanan ' . $pesananDetail['kode'] : 'Pesanan',
    'member'     => $memberDetail ? 'Member: ' . $memberDetail['nama'] : ($memberForm ? 'Tambah member' : 'Member (CRM)'),
    'undian'     => 'Undian & pemenang',
    'wa'         => 'WhatsApp',
    'suipay'     => 'Payment gateway SUI PAY',
    'pengaturan' => 'Pengaturan',
][$tab];

$waAsli = rekening_all();
$rekContoh = true;
foreach ($waAsli as $b) {
    if (trim((string) $b['nomor'], "0 \t") !== '') {
        $rekContoh = false;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judulTab) ?> — Panel <?= e(SITE_NAME) ?></title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#060B14">
<link rel="icon" href="assets/img/logo.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=<?= $css_v ?>">
<link rel="stylesheet" href="assets/admin.css?v=<?= $adm_v ?>">
</head>
<body class="p-admin">
<div class="adm">
  <aside class="adm-side" id="admSide">
    <div class="adm-brand">
      <img class="brand-logo" src="<?= e(img_src('assets/img/logo.svg')) ?>" alt="" width="38" height="38">
      <span><strong>BisaUntung<span class="dotcom">.com</span></strong><small>Panel pengelola</small></span>
    </div>

    <nav class="adm-nav" aria-label="Menu panel">
      <span class="adm-nav-label">Kelola</span>
      <?php foreach ($menu as $m): ?>
        <a class="<?= $tab === $m['k'] ? 'is-on' : '' ?>" href="<?= e($m['href']) ?>">
          <?= icon($m['icon'], 17) ?><?= e($m['label']) ?>
          <?php if (!empty($m['badge'])): ?><span class="count"><?= (int) $m['badge'] ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
      <span class="adm-nav-label">Situs</span>
      <a href="index.php" target="_blank" rel="noopener"><?= icon('arrow', 17) ?>Lihat halaman publik</a>
    </nav>

    <div class="adm-side-foot">
      <div class="adm-user">
        <?= icon('user', 17) ?>
        <div><strong><?= e(admin_nama()) ?></strong><small><?= admin_level() === LEVEL_OWNER ? 'Pemilik' : 'Operator' ?></small></div>
      </div>
      <form method="post" action="admin.php">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="logout">
        <button class="btn btn-ghost btn-sm btn-block" type="submit"><?= icon('logout', 15) ?> Keluar</button>
      </form>
    </div>
  </aside>

  <div class="adm-main">
    <header class="adm-top">
      <button class="adm-toggle" id="admToggle" type="button" aria-controls="admSide" aria-label="Buka menu"><?= icon('menu', 20) ?></button>
      <div>
        <p class="crumb">Panel / <?= e($judulTab) ?></p>
        <h1><?= e($judulTab) ?></h1>
      </div>
      <div class="adm-top-actions">
        <?php if ($tab === 'produk' && !$formProduk): ?>
          <a class="btn btn-gold btn-sm" href="admin.php?tab=produk&aksi=tambah"><?= icon('plus', 14) ?> Produk baru</a>
        <?php endif; ?>
        <?php if ($tab === 'slider' && !$sponsorForm): ?>
          <a class="btn btn-gold btn-sm" href="admin.php?tab=slider&aksi=tambah"><?= icon('plus', 14) ?> Sponsor baru</a>
        <?php elseif ($tab === 'slider' && $sponsorForm): ?>
          <a class="btn btn-ghost btn-sm" href="admin.php?tab=slider"><?= icon('back', 14) ?> Daftar sponsor</a>
        <?php endif; ?>
        <?php if ($tab === 'pesanan' && $pesananDetail): ?>
          <a class="btn btn-ghost btn-sm" href="admin.php?tab=pesanan"><?= icon('back', 14) ?> Daftar pesanan</a>
        <?php endif; ?>
        <?php if ($tab === 'member' && ($memberDetail || $memberForm)): ?>
          <a class="btn btn-ghost btn-sm" href="admin.php?tab=member"><?= icon('back', 14) ?> Daftar member</a>
        <?php elseif ($tab === 'member'): ?>
          <a class="btn btn-gold btn-sm" href="admin.php?tab=member&aksi=tambah"><?= icon('plus', 14) ?> Member baru</a>
        <?php endif; ?>
        <a class="btn btn-line btn-sm" href="admin.php?tab=undian"><?= icon('trophy', 14) ?> Undian</a>
      </div>
    </header>

    <main class="adm-body">
      <?php if ($flash): ?>
        <div class="flash is-<?= e((string) $flash['type']) ?>" style="margin-bottom:20px">
          <?= icon($flash['type'] === 'ok' ? 'check-circle' : 'info', 17) ?><span><?= e((string) $flash['msg']) ?></span>
        </div>
      <?php endif; ?>

      <?php if ($rekContoh && $tab !== 'ringkasan'): ?>
        <div class="note is-warn" style="margin-bottom:20px"><?= icon('info', 17) ?><div><strong>Rekening masih contoh.</strong> Ganti nomor rekening di <a href="admin.php?tab=pengaturan">Pengaturan</a> sebelum situs dipakai menerima pembayaran.</div></div>
      <?php endif; ?>

<?php /* ================= RINGKASAN ================= */ ?>
<?php if ($tab === 'ringkasan'): ?>
  <div class="kpi-grid">
    <div class="kpi k-warn">
      <span>Menunggu verifikasi</span>
      <strong><?= num($st['menunggu']) ?></strong>
      <small>pesanan perlu diperiksa<?= ($st['menunggu_demo'] ?? 0) > 0 ? ' · ' . num($st['menunggu_demo']) . ' contoh' : '' ?></small>
    </div>
    <div class="kpi k-gold">
      <span>Kupon terjual</span>
      <strong><?= num($st['kupon']) ?></strong>
      <small>di putaran berjalan</small>
    </div>
    <div class="kpi<?= $st['siap'] > 0 ? ' k-warn' : '' ?>">
      <span>Siap diundi</span>
      <strong><?= num($st['siap']) ?></strong>
      <small>kupon habis, perlu diundi</small>
    </div>
    <div class="kpi">
      <span>Omzet terverifikasi</span>
      <strong style="font-size:21px"><?= rp($st['omzet']) ?></strong>
      <small>dari pesanan sah<?= $st['refund'] > 0 ? ' · ' . num($st['refund']) . ' refund (' . rp($st['nilai_refund']) . ')' : '' ?></small>
    </div>
    <div class="kpi">
      <span>Pemenang diundi</span>
      <strong><?= num($st['pemenang']) ?></strong>
      <small>dari <?= num($st['produk']) ?> produk<?= ($st['pemenang_demo'] ?? 0) > 0 ? ' · ' . num($st['pemenang_demo']) . ' contoh' : '' ?></small>
    </div>
  </div>

  <?php if ($rekContoh): ?>
    <div class="note is-warn" style="margin-bottom:20px"><?= icon('info', 17) ?><div><strong>Rekening bank masih placeholder.</strong> Isi nomor rekening asli di <a href="admin.php?tab=pengaturan">Pengaturan</a> agar pembeli bisa transfer.</div></div>
  <?php endif; ?>

  <?php $dueM = array_slice(member_filter(['segmen' => 'followup', 'sort' => 'followup']), 0, 5); ?>
  <?php if ($dueM): ?>
    <div class="adm-card">
      <div class="row-between">
        <div>
          <h2 style="margin:0">Member perlu di-follow-up</h2>
          <p class="sub" style="margin:4px 0 12px">Jadwal follow-up hari ini atau yang terlewat.</p>
        </div>
        <a class="btn btn-ghost btn-sm" href="admin.php?tab=member&segmen=followup">Lihat semua (<?= (int) $mStat['followup'] ?>)</a>
      </div>
      <ul class="side-list">
        <?php foreach ($dueM as $m): ?>
          <li><?= icon('clock', 14) ?><span><a class="strong" href="admin.php?tab=member&aksi=lihat&wa=<?= e(rawurlencode($m['wa'])) ?>"><?= e($m['nama']) ?></a> · <span class="crm-due"><?= e(tanggal_id($m['meta']['followup'])) ?></span><?= $m['meta']['kontak'] ? ' · <span class="dim small">' . e(cut($m['meta']['kontak'][0]['isi'], 70)) . '</span>' : '' ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <div class="adm-card">
    <h2>Putaran siap diundi</h2>
    <p class="sub">Produk yang kuponnya sudah habis (otomatis ditutup &amp; menunggu undian) atau hampir habis.</p>
    <?php
    $siap = [];
    foreach ($produkAll as $p) {
        if (!in_array($p['status'], ['aktif', 'siap-undi'], true)) {
            continue;
        }
        $terjual = kupon_terjual($p);
        if ($terjual > 0) {
            $siap[] = ['p' => $p, 'terisi' => $terjual, 'sah' => kupon_sah($p['id'], (int) $p['putaran'])];
        }
    }
    // Yang sudah habis (siap diundi) tampil paling atas.
    usort($siap, static function (array $a, array $b): int {
        $sa = $a['p']['status'] === 'siap-undi' ? 1 : 0;
        $sb = $b['p']['status'] === 'siap-undi' ? 1 : 0;
        return [$sb, persen($b['terisi'], (int) $b['p']['jumlah_kupon'])] <=> [$sa, persen($a['terisi'], (int) $a['p']['jumlah_kupon'])];
    });
    $siap = array_slice($siap, 0, 5);
    ?>
    <?php if ($siap): ?>
      <div class="draw-list">
        <?php foreach ($siap as $row): ?>
          <?php $p = $row['p']; $pc = persen($row['terisi'], (int) $p['jumlah_kupon']); ?>
          <div class="draw-row">
            <div>
              <h3><?= e((string) $p['nama']) ?> · putaran <?= (int) $p['putaran'] ?></h3>
              <p class="meta"><?= num($row['terisi']) ?>/<?= num((int) $p['jumlah_kupon']) ?> kupon terjual (<?= $pc ?>%) · <?= num($row['sah']) ?> kupon sah · hadiah <?= e((string) ($p['hadiah'] !== '' ? $p['hadiah'] : $p['nama'])) ?> · <?= badge_keadaan($p) ?></p>
              <div class="draw-prog"><?= progress_kupon($p) ?></div>
            </div>
            <div class="acts">
              <?= tombol_undi($p, (int) $row['sah']) ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="muted small">Belum ada kupon terjual. Bagikan tautan produk agar pembeli mulai mengambil kupon.</p>
    <?php endif; ?>
  </div>

  <div class="adm-card">
    <h2>Pesanan terbaru</h2>
    <p class="sub">10 pesanan terakhir dari semua produk.</p>
    <?php if ($semuaPesan): ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Kode</th><th>Pembeli</th><th>Produk</th><th class="num">Total</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach (array_slice($semuaPesan, 0, 10) as $o): ?>
              <tr>
                <td class="nowrap"><strong><?= e((string) $o['kode']) ?></strong><br><span class="small dim"><?= e(tanggal_singkat($o['created_at'])) ?></span></td>
                <td><?= e((string) $o['nama']) ?><br><span class="small dim"><?= e((string) $o['wa']) ?></span></td>
                <td><?= e(cut((string) $o['produk_nama'], 28)) ?><br><span class="small dim"><?= count($o['kupon']) ?> kupon</span></td>
                <td class="num"><?= rp((int) $o['total']) ?></td>
                <td><?= badge_status((string) $o['status']) ?></td>
                <td class="nowrap"><a class="btn btn-ghost btn-sm" href="admin.php?tab=pesanan&aksi=lihat&id=<?= e(rawurlencode((string) $o['id'])) ?>">Periksa</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p class="muted small">Belum ada pesanan masuk.</p>
    <?php endif; ?>
  </div>

  <div class="adm-card">
    <h2>Aktivitas terakhir</h2>
    <p class="sub">200 entri terakhir disimpan.</p>
    <?php $logs = array_slice(log_all(), 0, 8); ?>
    <?php if ($logs): ?>
      <ul class="side-list">
        <?php foreach ($logs as $l): ?>
          <li><?= icon('check', 14) ?><span><span class="dim small"><?= e(tanggal_singkat((string) ($l['at'] ?? ''))) ?></span> · <?= e((string) ($l['detail'] ?? '')) ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="muted small">Belum ada aktivitas.</p>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php /* ================= PRODUK ================= */ ?>
<?php if ($tab === 'produk' && !$formProduk): ?>
  <div class="adm-card">
    <div class="row-between" style="margin-bottom:16px">
      <div>
        <h2>Daftar produk</h2>
        <p class="sub" style="margin:0"><?= num(count($produkAll)) ?> produk · <?= num($st['aktif']) ?> aktif</p>
      </div>
      <a class="btn btn-gold btn-sm" href="admin.php?tab=produk&aksi=tambah"><?= icon('plus', 14) ?> Produk baru</a>
    </div>
    <?php if ($produkAll): ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Produk</th><th>Kategori</th><th class="num">Harga kupon</th><th>Kupon</th><th>Putaran</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($produkAll as $p): ?>
              <?php $terisi = kupon_terjual($p); ?>
              <tr>
                <td>
                  <div class="tbl-produk">
                    <span class="tbl-thumb">
                      <?php if (img_valid((string) $p['foto'])): ?><img src="<?= e(img_src((string) $p['foto'])) ?>" alt=""><?php else: ?><?= icon(kategori_ikon((string) $p['kategori']), 18) ?><?php endif; ?>
                    </span>
                    <span>
                      <strong><?= e((string) $p['nama']) ?></strong>
                      <small>Nilai <?= rp((int) $p['nilai']) ?> · <?= num((int) $p['jumlah_kupon']) ?> kupon</small>
                    </span>
                  </div>
                </td>
                <td class="small muted"><?= e(kategori_nama((string) $p['kategori'])) ?></td>
                <td class="num"><?= rp((int) $p['harga_kupon']) ?><small class="dim"><br>per kupon</small></td>
                <td class="num"><?= num($terisi) ?>/<?= num((int) $p['jumlah_kupon']) ?><small class="dim"><br>sisa <?= num(kupon_sisa($p)) ?></small></td>
                <td class="num">#<?= (int) $p['putaran'] ?></td>
                <td>
                  <?= badge_keadaan($p) ?>
                  <?php if ($p['demo']): ?><br><span class="badge" style="margin-top:4px">Contoh</span><?php endif; ?>
                </td>
                <td class="nowrap">
                  <div class="tbl-actions">
                    <a class="btn btn-ghost btn-sm" href="admin.php?tab=produk&aksi=ubah&id=<?= e(rawurlencode((string) $p['id'])) ?>"><?= icon('edit', 13) ?> Ubah</a>
                    <a class="btn btn-ghost btn-sm" href="produk.php?p=<?= e(rawurlencode((string) $p['slug'])) ?>" target="_blank" rel="noopener">Lihat</a>
                    <form method="post" action="admin.php?tab=produk" onsubmit="return confirm('Hapus produk ini? Produk yang punya pesanan tidak bisa dihapus.')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="produk_hapus">
                      <input type="hidden" name="id" value="<?= e((string) $p['id']) ?>">
                      <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash', 13) ?></button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <?= kosong('Belum ada produk', 'Tambahkan produk pertama: nama, nilai produk, jumlah kupon, dan harga per kupon.', 'Tambah produk', 'admin.php?tab=produk&aksi=tambah') ?>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($tab === 'produk' && $formProduk): ?>
  <?php $isBaru = $formProduk['id'] === ''; ?>
  <form class="adm-card adm-form" method="post" action="admin.php?tab=produk" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="aksi" value="produk_save">
    <input type="hidden" name="versi" value="<?= e((string) ($formProduk['updated_at'] ?? '')) ?>">
    <input type="hidden" name="id" value="<?= e((string) $formProduk['id']) ?>">

    <?php if (isset($_GET['err'])): ?>
      <div class="note is-bad" style="margin-bottom:18px"><?= icon('info', 16) ?><div>Periksa kembali isian di bawah — ada yang belum lengkap.</div></div>
    <?php endif; ?>

    <div class="adm-grid-2">
      <div>
        <div class="form-grid">
          <div class="field col-2">
            <label for="nama">Nama produk</label>
            <input class="input" id="nama" name="nama" type="text" required maxlength="90" value="<?= e((string) $formProduk['nama']) ?>" placeholder="Mis. Jam Tangan Kulit Klasik">
          </div>
          <div class="field">
            <label for="kategori">Kategori</label>
            <select class="select" id="kategori" name="kategori">
              <?php foreach (KATEGORI as $slug => [$namaK, $ikonK]): ?>
                <option value="<?= e($slug) ?>"<?= $formProduk['kategori'] === $slug ? ' selected' : '' ?>><?= e($namaK) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="status">Status</label>
            <select class="select" id="status" name="status">
              <?php if (!in_array((string) $formProduk['status'], STATUS_PRODUK_FORM, true)): ?>
                <option value="" selected><?= e(STATUS_PRODUK[(string) $formProduk['status']] ?? (string) $formProduk['status']) ?> (otomatis)</option>
              <?php endif; ?>
              <?php foreach (STATUS_PRODUK_FORM as $kodeS): ?>
                <option value="<?= e($kodeS) ?>"<?= $formProduk['status'] === $kodeS ? ' selected' : '' ?>><?= e(STATUS_PRODUK[$kodeS]) ?></option>
              <?php endforeach; ?>
            </select>
            <span class="hint">"Siap diundi" dan "Gagal" diatur otomatis. Produk gagal dibuka lagi lewat Undian → Buka ulang.</span>
          </div>
          <div class="field">
            <label for="nilai">Nilai produk (Rp)</label>
            <input class="input" id="nilai" name="nilai" type="number" min="0" step="1" value="<?= e((string) $formProduk['nilai']) ?>" data-nilai>
            <span class="hint">Harga barang sebenarnya. Contoh: jam Rp 1.400.000.</span>
          </div>
          <div class="field">
            <label for="jumlah_kupon">Jumlah kupon</label>
            <input class="input" id="jumlah_kupon" name="jumlah_kupon" type="number" min="1" max="<?= KUPON_MAKS ?>" required value="<?= e((string) $formProduk['jumlah_kupon']) ?>" data-jumlah>
            <span class="hint">Produk dibagi menjadi berapa kupon. Contoh: 10 kupon.</span>
          </div>
          <div class="field col-2">
            <label for="harga_kupon">Harga per kupon (Rp)</label>
            <input class="input" id="harga_kupon" name="harga_kupon" type="number" min="0" step="1" value="<?= e((string) $formProduk['harga_kupon']) ?>" data-hk>
            <span class="hint">Kosongkan untuk dihitung otomatis: nilai ÷ jumlah kupon. <button class="btn btn-ghost btn-sm" type="button" data-hk-reset style="padding:2px 9px;font-size:11.5px">Hitung otomatis</button><br><span data-hk-info class="strong"></span></span>
          </div>
          <div class="field col-2">
            <label for="hadiah">Nama hadiah (opsional)</label>
            <input class="input" id="hadiah" name="hadiah" type="text" maxlength="120" value="<?= e((string) $formProduk['hadiah']) ?>" placeholder="Kosongkan bila pemenang menerima produk ini sendiri">
            <span class="hint">Bila kosong, hadiah otomatis memakai nama produk.</span>
          </div>
          <div class="field col-2">
            <label for="ringkasan">Ringkasan singkat</label>
            <textarea class="textarea" id="ringkasan" name="ringkasan" rows="2" maxlength="240" placeholder="Tampil di kartu katalog (maks 2 baris)"><?= e((string) $formProduk['ringkasan']) ?></textarea>
          </div>
          <div class="field col-2">
            <label for="deskripsi">Deskripsi lengkap</label>
            <textarea class="textarea" id="deskripsi" name="deskripsi" rows="6" placeholder="Satu paragraf per baris."><?= e((string) $formProduk['deskripsi']) ?></textarea>
          </div>
          <div class="field col-2">
            <label for="spesifikasi">Spesifikasi</label>
            <textarea class="textarea" id="spesifikasi" name="spesifikasi" rows="4" placeholder="Satu poin per baris"><?= e(implode("\n", (array) $formProduk['spesifikasi'])) ?></textarea>
          </div>
        </div>

        <?php
        $fp     = $formProduk;
        $dtl    = static fn(string $v): string => $v !== '' ? str_replace(' ', 'T', substr($v, 0, 16)) : '';
        $tanyaF = $fp['pertanyaan'] ?? ['soal' => '', 'opsi' => [], 'jawaban' => -1];
        if (!empty($errForm)) {
            foreach (['mulai', 'selesai', 'kupon_min', 'maks_per_wa', 'jumlah_pemenang'] as $k) {
                $fp[$k] = old_get($k, (string) $fp[$k]);
            }
            foreach (['pilih_nomor', 'undi_otomatis', 'relist'] as $k) {
                $fp[$k] = !empty($_SESSION['old'][$k]);
            }
            $tanyaF = ['soal' => old_get('soal', $tanyaF['soal']), 'opsi' => lines(old_get('opsi', implode("\n", $tanyaF['opsi']))), 'jawaban' => (int) old_get('jawaban', (string) ($tanyaF['jawaban'] + 1)) - 1];
        }
        ?>
        <div class="divider"></div>
        <h2>Pengaturan undian</h2>
        <p class="sub">Jadwal, batas, jumlah pemenang, dan cara undian. Kosongkan jadwal agar undian berjalan sampai kupon habis. Semua tanggal &amp; jam memakai zona waktu <strong>WIT</strong> (Asia/Jayapura, UTC+9).</p>
        <div class="form-grid">
          <div class="field">
            <label for="mulai">Mulai dijual</label>
            <input class="input" id="mulai" name="mulai" type="datetime-local" value="<?= e($dtl((string) $fp['mulai'])) ?>">
            <span class="hint">Jam WIT. Kosong = langsung dibuka.</span>
          </div>
          <div class="field">
            <label for="selesai">Berakhir / diundi</label>
            <input class="input" id="selesai" name="selesai" type="datetime-local" value="<?= e($dtl((string) $fp['selesai'])) ?>">
            <span class="hint">Jam WIT. Saat lewat, penjualan ditutup walau kupon belum habis.</span>
          </div>
          <div class="field">
            <label for="kupon_min">Kupon sah minimum</label>
            <input class="input" id="kupon_min" name="kupon_min" type="number" min="0" value="<?= (int) $fp['kupon_min'] ?>">
            <span class="hint">Kurang dari ini saat waktu habis → undian gagal. 0 = cukup 1 kupon.</span>
          </div>
          <div class="field">
            <label for="maks_per_wa">Maks kupon per pembeli</label>
            <input class="input" id="maks_per_wa" name="maks_per_wa" type="number" min="0" value="<?= (int) $fp['maks_per_wa'] ?>">
            <span class="hint">Per nomor WhatsApp per putaran. 0 = tanpa batas.</span>
          </div>
          <div class="field">
            <label for="jumlah_pemenang">Jumlah pemenang</label>
            <input class="input" id="jumlah_pemenang" name="jumlah_pemenang" type="number" min="1" max="<?= PEMENANG_MAKS ?>" value="<?= (int) $fp['jumlah_pemenang'] ?>">
            <span class="hint">Tiap pemenang mendapat hadiah yang sama.</span>
          </div>
          <div class="field col-2">
            <label class="check"><input type="checkbox" name="pilih_nomor" value="1"<?= !empty($fp['pilih_nomor']) ? ' checked' : '' ?>><span>Pembeli boleh memilih nomor kupon sendiri (nomor ditahan <?= TAHAN_MENIT ?> menit saat dipilih)</span></label>
            <label class="check"><input type="checkbox" name="undi_otomatis" value="1"<?= !empty($fp['undi_otomatis']) ? ' checked' : '' ?>><span>Undi otomatis saat kupon habis / waktu berakhir (setelah semua pesanan diverifikasi)</span></label>
            <label class="check"><input type="checkbox" name="relist" value="1"<?= !empty($fp['relist']) ? ' checked' : '' ?>><span>Buka putaran baru otomatis setelah diundi atau gagal (jadwal digeser dengan durasi yang sama)</span></label>
          </div>
          <div class="field col-2">
            <label for="soal">Pertanyaan sebelum membeli (opsional)</label>
            <input class="input" id="soal" name="soal" type="text" maxlength="240" value="<?= e((string) $tanyaF['soal']) ?>" placeholder="Mis. Berapa hasil 7 + 5?">
          </div>
          <div class="field">
            <label for="opsi">Pilihan jawaban</label>
            <textarea class="textarea" id="opsi" name="opsi" rows="4" placeholder="Satu pilihan per baris"><?= e(implode("\n", (array) $tanyaF['opsi'])) ?></textarea>
          </div>
          <div class="field">
            <label for="jawaban">Nomor jawaban benar</label>
            <input class="input" id="jawaban" name="jawaban" type="number" min="1" value="<?= max(1, (int) $tanyaF['jawaban'] + 1) ?>">
            <span class="hint">Urutan baris pilihan yang benar (1 = baris pertama). Jawaban salah = kupon tidak terbit.</span>
          </div>
        </div>
      </div>

      <div>
        <div class="adm-card" style="margin-bottom:0">
          <h2>Foto utama</h2>
          <p class="sub">JPG/PNG/WEBP, maks 15 MB. Foto besar dikecilkan otomatis di perangkat.</p>
          <div class="thumb-grid">
            <?php if (img_valid((string) $formProduk['foto'])): ?>
              <div class="thumb-item">
                <img src="<?= e(img_src((string) $formProduk['foto'])) ?>" alt="Foto utama">
                <label><input type="checkbox" name="hapus_foto" value="1"> Hapus</label>
              </div>
            <?php else: ?>
              <p class="adm-note">Belum ada foto — kartu memakai ikon kategori.</p>
            <?php endif; ?>
          </div>
          <div class="field" style="margin-top:14px">
            <label for="foto_upload">Unggah foto</label>
            <input class="input" id="foto_upload" name="foto_upload" type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-compress="1" data-prev="#fotoPrev">
            <div id="fotoPrev" class="upload-prev"></div>
          </div>
          <div class="field">
            <label for="foto">atau URL foto</label>
            <input class="input" id="foto" name="foto" type="text" value="<?= e((string) $formProduk['foto']) ?>" placeholder="https://…">
          </div>
        </div>

        <div class="adm-card" style="margin-top:20px">
          <h2>Galeri</h2>
          <p class="sub">Satu URL per baris. Centang "Hapus" untuk membuang foto.</p>
          <?php if ($formProduk['galeri']): ?>
            <div class="thumb-grid">
              <?php foreach ((array) $formProduk['galeri'] as $i => $g): ?>
                <div class="thumb-item">
                  <img src="<?= e(img_src((string) $g)) ?>" alt="Galeri <?= $i + 1 ?>">
                  <label><input type="checkbox" name="hapus_galeri[]" value="<?= $i ?>"> Hapus</label>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <div class="field" style="margin-top:14px">
            <label for="galeri">Daftar URL galeri</label>
            <textarea class="textarea" id="galeri" name="galeri" rows="3" placeholder="https://…"><?= e(implode("\n", (array) $formProduk['galeri'])) ?></textarea>
          </div>
          <div class="field">
            <label for="galeri_upload">Unggah foto galeri (bisa beberapa)</label>
            <input class="input" id="galeri_upload" name="galeri_upload[]" type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple data-compress="1">
          </div>
          <label class="check" style="margin-top:4px">
            <input type="checkbox" name="unggulan" value="1"<?= !empty($formProduk['unggulan']) ? ' checked' : '' ?>>
            <span>Tampilkan sebagai produk unggulan di beranda</span>
          </label>
        </div>

        <div class="adm-actions" style="margin-top:20px">
          <button class="btn btn-gold" type="submit"><?= icon('check', 15) ?> Simpan produk</button>
          <a class="btn btn-ghost" href="admin.php?tab=produk">Batal</a>
        </div>
        <?php if (!$isBaru): ?>
          <p class="adm-note" style="margin-top:12px">Putaran saat ini: #<?= (int) $formProduk['putaran'] ?> · kupon terjual <?= num(kupon_terisi((string) $formProduk['id'], (int) $formProduk['putaran'])) ?> / <?= num((int) $formProduk['jumlah_kupon']) ?></p>
        <?php endif; ?>
      </div>
    </div>
  </form>
<?php endif; ?>

<?php /* ================= SLIDER SPONSOR ================= */ ?>
<?php if ($tab === 'slider' && !$sponsorForm): ?>
  <?php
  $sponsorAll   = sponsor_all();
  $sponsorAktif = 0;
  foreach ($sponsorAll as $s) {
      if ($s['aktif']) {
          $sponsorAktif++;
      }
  }
  $sliderSet = slider_setelan();
  ?>
  <?php $sponOwner = admin_level() === LEVEL_OWNER; ?>
  <?php if ($sponOwner): ?>
  <div class="adm-card">
    <h2>Pengaturan slider</h2>
    <p class="sub">Slider sponsor tampil di bagian paling atas beranda — desktop dan HP. Setiap sponsor punya halaman profil sendiri.</p>
    <form method="post" action="admin.php?tab=slider" class="adm-form">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="slider_set">
      <div class="form-grid">
        <div class="field">
          <label class="check"><input type="checkbox" name="slider_aktif" value="1"<?= $sliderSet['aktif'] ? ' checked' : '' ?>><span>Tampilkan slider sponsor di beranda</span></label>
        </div>
        <div class="field">
          <label for="slider_interval">Jeda antar slide (detik)</label>
          <input class="input" id="slider_interval" name="slider_interval" type="number" min="3" max="15" value="<?= (int) $sliderSet['interval'] ?>">
          <span class="hint">3–15 detik. Berlaku bila sponsor lebih dari satu.</span>
        </div>
        <div class="field col-2">
          <label for="slider_judul">Judul bagian</label>
          <input class="input" id="slider_judul" name="slider_judul" type="text" maxlength="120" value="<?= e($sliderSet['judul']) ?>">
        </div>
        <div class="field col-2">
          <label for="slider_sub">Keterangan singkat</label>
          <input class="input" id="slider_sub" name="slider_sub" type="text" maxlength="200" value="<?= e($sliderSet['sub']) ?>">
          <span class="hint">Tampil di samping judul pada desktop. Kosongkan untuk menyembunyikan.</span>
        </div>
      </div>
      <div class="adm-actions">
        <button class="btn btn-gold" type="submit"><?= icon('check', 15) ?> Simpan pengaturan</button>
      </div>
    </form>
  </div>
  <?php else: ?>
  <div class="adm-card">
    <h2>Pengaturan slider</h2>
    <p class="sub" style="margin:0">Jeda, judul, dan sakelar tampil slider diatur oleh pemilik. Anda tetap dapat menambah, mengubah, mengurutkan, menyembunyikan, dan menghapus sponsor di bawah ini.</p>
  </div>
  <?php endif; ?>

  <div class="adm-card">
    <div class="row-between" style="margin-bottom:16px">
      <div>
        <h2>Daftar sponsor</h2>
        <p class="sub" style="margin:0"><?= num(count($sponsorAll)) ?> sponsor · <?= num($sponsorAktif) ?> tampil di slider</p>
      </div>
      <a class="btn btn-gold btn-sm" href="admin.php?tab=slider&aksi=tambah"><?= icon('plus', 14) ?> Sponsor baru</a>
    </div>
    <?php if ($sponsorAll): ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Urutan</th><th>Sponsor</th><th>Tagline</th><th>Tautan</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($sponsorAll as $s): ?>
              <tr>
                <td class="nowrap">
                  <div class="sp-order">
                    <form method="post" action="admin.php?tab=slider">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="sponsor_geser">
                      <input type="hidden" name="id" value="<?= e((string) $s['id']) ?>">
                      <input type="hidden" name="arah" value="-1">
                      <button class="btn btn-ghost btn-sm" type="submit" aria-label="Naikkan" title="Naikkan">↑</button>
                    </form>
                    <form method="post" action="admin.php?tab=slider">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="sponsor_geser">
                      <input type="hidden" name="id" value="<?= e((string) $s['id']) ?>">
                      <input type="hidden" name="arah" value="1">
                      <button class="btn btn-ghost btn-sm" type="submit" aria-label="Turunkan" title="Turunkan">↓</button>
                    </form>
                  </div>
                </td>
                <td>
                  <div class="tbl-produk">
                    <span class="tbl-thumb">
                      <?php if (img_valid((string) $s['gambar'])): ?><img src="<?= e(img_src((string) $s['gambar'])) ?>" alt=""><?php else: ?><?= icon('star', 18) ?><?php endif; ?>
                    </span>
                    <span>
                      <strong><?= e((string) $s['nama']) ?></strong>
                      <small>sponsor.php?s=<?= e((string) $s['slug']) ?></small>
                    </span>
                  </div>
                </td>
                <td class="small muted"><?= (string) $s['teks'] !== '' ? e(cut((string) $s['teks'], 64)) : '—' ?></td>
                <td class="small"><?php if ((string) $s['tautan'] !== ''): ?><a href="<?= e((string) $s['tautan']) ?>" target="_blank" rel="noopener nofollow"><?= e(cut((string) $s['tautan'], 34)) ?></a><?php else: ?><span class="dim">—</span><?php endif; ?></td>
                <td><span class="badge <?= $s['aktif'] ? 'b-aktif' : 'b-nonaktif' ?>"><?= $s['aktif'] ? 'Tampil' : 'Disembunyikan' ?></span></td>
                <td class="nowrap">
                  <div class="tbl-actions">
                    <a class="btn btn-ghost btn-sm" href="admin.php?tab=slider&aksi=ubah&id=<?= e(rawurlencode((string) $s['id'])) ?>"><?= icon('edit', 13) ?> Ubah</a>
                    <a class="btn btn-ghost btn-sm" href="<?= e(sponsor_url($s)) ?>" target="_blank" rel="noopener">Profil</a>
                    <form method="post" action="admin.php?tab=slider">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="sponsor_aktif">
                      <input type="hidden" name="id" value="<?= e((string) $s['id']) ?>">
                      <input type="hidden" name="aktif" value="<?= $s['aktif'] ? '0' : '1' ?>">
                      <button class="btn btn-ghost btn-sm" type="submit"><?= $s['aktif'] ? 'Sembunyikan' : 'Tampilkan' ?></button>
                    </form>
                    <form method="post" action="admin.php?tab=slider" onsubmit="return confirm('Hapus sponsor ini dari slider dan daftar mitra?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="sponsor_hapus">
                      <input type="hidden" name="id" value="<?= e((string) $s['id']) ?>">
                      <button class="btn btn-danger btn-sm" type="submit" aria-label="Hapus sponsor"><?= icon('trash', 13) ?></button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <?= kosong('Belum ada sponsor', 'Tambahkan sponsor pertama — nama, tagline, dan logo. Sponsor tampil sebagai slider di bagian atas beranda.', 'Tambah sponsor', 'admin.php?tab=slider&aksi=tambah') ?>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($tab === 'slider' && $sponsorForm): ?>
  <?php $isBaruSp = $sponsorForm['id'] === ''; ?>
  <form class="adm-card adm-form" method="post" action="admin.php?tab=slider" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="aksi" value="sponsor_save">
    <input type="hidden" name="id" value="<?= e((string) $sponsorForm['id']) ?>">

    <?php if (isset($_GET['err'])): ?>
      <div class="note is-bad" style="margin-bottom:18px"><?= icon('info', 16) ?><div>Periksa kembali isian di bawah — ada yang belum lengkap.</div></div>
    <?php endif; ?>

    <div class="form-grid">
      <div class="field col-2">
        <label for="sp_nama">Nama sponsor</label>
        <input class="input" id="sp_nama" name="nama" type="text" required maxlength="120" value="<?= e((string) $sponsorForm['nama']) ?>" placeholder="Contoh: Toko Emas Mulia">
      </div>
      <div class="field col-2">
        <label for="sp_teks">Tagline singkat</label>
        <input class="input" id="sp_teks" name="teks" type="text" maxlength="240" value="<?= e((string) $sponsorForm['teks']) ?>" placeholder="Contoh: Mitra resmi perhiasan untuk program kupon BisaUntung.">
        <span class="hint">Tampil di slide beranda dan kartu daftar sponsor.</span>
      </div>
      <div class="field col-2">
        <label for="sp_deskripsi">Profil sponsor</label>
        <textarea class="textarea" id="sp_deskripsi" name="deskripsi" rows="6" placeholder="Satu paragraf per baris. Ceritakan sponsor ini di halaman profilnya."><?= e((string) $sponsorForm['deskripsi']) ?></textarea>
      </div>
      <div class="field">
        <label for="sp_slug">Alamat profil</label>
        <input class="input" id="sp_slug" name="slug" type="text" maxlength="80" value="<?= e((string) $sponsorForm['slug']) ?>" placeholder="otomatis dari nama">
        <span class="hint">Profil: sponsor.php?s=<em>alamat</em>. Kosongkan agar dibuat otomatis.</span>
      </div>
      <div class="field">
        <label for="sp_tautan">Tautan situs / akun (opsional)</label>
        <input class="input" id="sp_tautan" name="tautan" type="text" maxlength="500" value="<?= e((string) $sponsorForm['tautan']) ?>" placeholder="https://contoh.com">
        <span class="hint">Menjadi tombol "Kunjungi sponsor" di halaman profil.</span>
      </div>
      <div class="field">
        <label for="sp_urutan">Urutan tampil</label>
        <input class="input" id="sp_urutan" name="urutan" type="number" min="0" value="<?= (int) $sponsorForm['urutan'] ?>">
        <span class="hint">Angka kecil tampil lebih dulu. Bisa juga diatur lewat panah di daftar sponsor.</span>
      </div>
      <div class="field">
        <label class="check"><input type="checkbox" name="aktif" value="1"<?= !empty($sponsorForm['aktif']) ? ' checked' : '' ?>><span>Tampilkan di slider beranda &amp; daftar sponsor</span></label>
      </div>

      <div class="divider col-2"></div>

      <div class="field col-2">
        <label for="sp_gambar_upload">Logo / foto sponsor</label>
        <input class="input" id="sp_gambar_upload" name="gambar_upload" type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-compress="1" data-prev="#spGambarPrev">
        <div id="spGambarPrev" class="upload-prev"></div>
        <span class="hint">JPG/PNG/WEBP, maks 15 MB. Gambar persegi paling rapi untuk slide.</span>
      </div>
      <div class="field col-2">
        <label for="sp_gambar">atau URL gambar</label>
        <input class="input" id="sp_gambar" name="gambar" type="text" maxlength="1000" value="<?= e((string) $sponsorForm['gambar']) ?>" placeholder="https://…">
      </div>

      <?php if (img_valid((string) $sponsorForm['gambar'])): ?>
        <div class="field col-2">
          <label>Gambar saat ini</label>
          <div class="thumb-grid">
            <div class="thumb-item">
              <img src="<?= e(img_src((string) $sponsorForm['gambar'])) ?>" alt="Logo sponsor">
              <label><input type="checkbox" name="hapus_gambar" value="1"> Hapus</label>
            </div>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <div class="adm-actions">
      <button class="btn btn-gold" type="submit"><?= icon('check', 15) ?> Simpan sponsor</button>
      <a class="btn btn-ghost" href="admin.php?tab=slider">Batal</a>
      <?php if (!$isBaruSp): ?>
        <a class="btn btn-line" href="<?= e(sponsor_url($sponsorForm)) ?>" target="_blank" rel="noopener"><?= icon('arrow', 14) ?> Lihat profil</a>
      <?php endif; ?>
    </div>
  </form>
<?php endif; ?>

<?php /* ================= PESANAN ================= */ ?>
<?php if ($tab === 'pesanan' && !$pesananDetail): ?>
  <?php
  $fStatus = (string) ($_GET['status'] ?? '');
  $fQ      = trim((string) ($_GET['q'] ?? ''));
  $pgN     = max(1, (int) ($_GET['page'] ?? 1));
  $perN    = 15;
  $cocok   = [];
  foreach ($semuaPesan as $o) {
      if ($fStatus !== '' && $o['status'] !== $fStatus) {
          continue;
      }
      if ($fQ !== '') {
          $hay = strtolower($o['kode'] . ' ' . $o['nama'] . ' ' . $o['wa'] . ' ' . $o['produk_nama']);
          if (!str_contains($hay, strtolower($fQ))) {
              continue;
          }
      }
      $cocok[] = $o;
  }
  $totalN = count($cocok);
  $rowsN  = array_slice($cocok, ($pgN - 1) * $perN, $perN);
  $qsN    = static function (int $hal) use ($fStatus, $fQ): string {
      $q = ['tab' => 'pesanan'];
      if ($fStatus !== '') { $q['status'] = $fStatus; }
      if ($fQ !== '') { $q['q'] = $fQ; }
      $q['page'] = $hal;
      return 'admin.php?' . http_build_query($q);
  };
  ?>
  <div class="adm-card">
    <h2>Pesanan masuk</h2>
    <p class="sub">Verifikasi bukti transfer, lalu ubah status agar kupon peserta ikut diundi.</p>

    <form class="filter-bar" method="get" action="admin.php" style="background:rgba(255,255,255,.02)">
      <input type="hidden" name="tab" value="pesanan">
      <div class="input-group">
        <input class="input" type="search" name="q" value="<?= e($fQ) ?>" placeholder="Cari kode / nama / WA / produk">
        <button class="btn btn-gold btn-sm" type="submit"><?= icon('search', 15) ?> Cari</button>
      </div>
      <select class="select" name="status" data-autosubmit>
        <option value="">Semua status</option>
        <?php foreach (STATUS_PESANAN as $k => [$label, $w]): ?>
          <option value="<?= e($k) ?>"<?= $fStatus === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <span class="filter-count"><?= num($totalN) ?> pesanan</span>
    </form>

    <div class="pill-filter">
      <a class="<?= $fStatus === '' ? 'is-on' : '' ?>" href="admin.php?tab=pesanan">Semua</a>
      <?php foreach (STATUS_PESANAN as $k => [$label, $w]): ?>
        <a class="<?= $fStatus === $k ? 'is-on' : '' ?>" href="admin.php?tab=pesanan&status=<?= e($k) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>

    <?php if ($rowsN): ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Kode</th><th>Pembeli</th><th>Produk</th><th class="num">Total</th><th>Bukti</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($rowsN as $o): ?>
              <tr>
                <td class="nowrap"><strong><?= e((string) $o['kode']) ?></strong><br><span class="small dim"><?= e(tanggal_singkat($o['created_at'])) ?></span></td>
                <td><?= e((string) $o['nama']) ?><br><span class="small dim"><?= e((string) $o['wa']) ?></span></td>
                <td><?= e(cut((string) $o['produk_nama'], 26)) ?><br><span class="small dim"><?= count($o['kupon']) ?> kupon · #<?= (int) $o['putaran'] ?></span></td>
                <td class="num"><?= rp((int) $o['total']) ?></td>
                <td><?= $o['bukti'] !== '' ? '<span class="badge b-dibayar">Ada</span>' : '<span class="badge">Belum</span>' ?></td>
                <td><?= badge_status((string) $o['status']) ?></td>
                <td class="nowrap"><a class="btn btn-gold btn-sm" href="admin.php?tab=pesanan&aksi=lihat&id=<?= e(rawurlencode((string) $o['id'])) ?>">Periksa</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?= paginasi($pgN, $totalN, $perN, ['tab' => 'pesanan', 'status' => $fStatus, 'q' => $fQ], 'admin.php') ?>
    <?php else: ?>
      <p class="muted small">Tidak ada pesanan pada filter ini.</p>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($tab === 'pesanan' && $pesananDetail): ?>
  <?php
  $o = $pesananDetail;
  // Putaran pesanan ini sudah dinyatakan gagal? Status tetap boleh diubah (mis. ke "Dana dikembalikan").
  $gagalPutaran = false;
  foreach (undian_gagal_all() as $g) {
      if ((string) $g['produk_id'] === $o['produk_id'] && (int) $g['putaran'] === (int) $o['putaran']) {
          $gagalPutaran = true;
          break;
      }
  }
  ?>
  <div class="adm-grid-2">
    <div>
      <div class="adm-card">
        <div class="row-between" style="margin-bottom:16px">
          <div>
            <h2 style="margin:0"><?= e((string) $o['kode']) ?></h2>
            <p class="sub" style="margin:4px 0 0"><?= e(tanggal_id($o['created_at'], true)) ?> · putaran <?= (int) $o['putaran'] ?></p>
          </div>
          <?= badge_status((string) $o['status']) ?>
        </div>

        <div class="form-grid">
          <div><span class="adm-note">Pembeli</span><p class="strong" style="margin:2px 0 0"><?= e((string) $o['nama']) ?></p></div>
          <div><span class="adm-note">WhatsApp</span><p style="margin:2px 0 0"><a href="<?= e(wa_link_dari((string) $o['wa'])) ?>" target="_blank" rel="noopener"><?= e((string) $o['wa']) ?></a></p></div>
          <div class="col-2"><span class="adm-note">Alamat</span><p style="margin:2px 0 0"><?= e((string) $o['alamat']) ?></p></div>
          <?php if ((string) $o['catatan'] !== ''): ?><div class="col-2"><span class="adm-note">Catatan pembeli</span><p style="margin:2px 0 0"><?= e((string) $o['catatan']) ?></p></div><?php endif; ?>
        </div>

        <div class="divider"></div>

        <div class="form-grid">
          <div><span class="adm-note">Produk</span><p class="strong" style="margin:2px 0 0"><?= e((string) $o['produk_nama']) ?></p></div>
          <div><span class="adm-note">Kupon &amp; total</span><p style="margin:2px 0 0"><?= (int) $o['jumlah_kupon'] ?> kupon × <?= rp((int) $o['harga_kupon']) ?> = <strong class="strong"><?= rp((int) $o['total']) ?></strong></p></div>
          <div><span class="adm-note">Bank tujuan</span><p style="margin:2px 0 0"><?= e((string) $o['bank']) ?></p></div>
          <div><span class="adm-note">Hadiah putaran</span><p style="margin:2px 0 0"><?= e((string) ($o['hadiah'] !== '' ? $o['hadiah'] : '—')) ?></p></div>
        </div>

        <div class="divider"></div>
        <span class="adm-note">Nomor kupon (<?= count($o['kupon']) ?>)</span>
        <div style="margin-top:8px"><?= kupon_chips($o['kupon']) ?></div>
      </div>

      <div class="adm-card">
        <h2>Bukti pembayaran</h2>
        <p class="sub">Pastikan nominal, tujuan, dan waktu transfer sesuai.</p>
        <?php if ($o['bukti'] !== ''): ?>
          <?php $isPdf = str_ends_with(strtolower((string) $o['bukti']), '.pdf'); ?>
          <?php if ($isPdf): ?>
            <a class="btn btn-line btn-sm" href="<?= e((string) $o['bukti']) ?>" target="_blank" rel="noopener"><?= icon('file', 14) ?> Buka bukti PDF</a>
          <?php else: ?>
            <a href="<?= e((string) $o['bukti']) ?>" target="_blank" rel="noopener"><img src="<?= e((string) $o['bukti']) ?>" alt="Bukti pembayaran" style="max-height:420px;border-radius:10px;border:1px solid var(--line-2)"></a>
          <?php endif; ?>
        <?php else: ?>
          <div class="note is-warn"><?= icon('info', 16) ?><div>Pembeli belum mengunggah bukti transfer.</div></div>
        <?php endif; ?>
      </div>

      <?php
      try {
          $riwayatPay = suipay_riwayat((string) $o['id']);
      } catch (Throwable $e) {
          $riwayatPay = [];
          error_log('[bisauntung] riwayat SUI PAY gagal dibaca: ' . $e->getMessage());
      }
      ?>
      <?php if ($riwayatPay): ?>
        <div class="adm-card">
          <h2>Pembayaran otomatis (SUI PAY)</h2>
          <p class="sub">Tagihan yang dibuat pembeli. Status "sukses" otomatis mengesahkan pesanan.</p>
          <div class="tbl-wrap">
            <table class="tbl">
              <thead><tr><th>Ref</th><th>Metode</th><th class="num">Nominal</th><th>Status</th><th>Catatan</th></tr></thead>
              <tbody>
                <?php foreach ($riwayatPay as $tp): ?>
                  <tr>
                    <td class="nowrap"><span class="small"><?= e((string) $tp['ref']) ?></span><br><span class="small dim"><?= e(tanggal_singkat((string) $tp['created_at'])) ?></span></td>
                    <td><?= e(SUIPAY_METODE[(string) $tp['metode']][2] ?? (string) $tp['metode']) ?></td>
                    <td class="num"><?= rp((int) $tp['amount']) ?><?= (int) $tp['real_amount'] > 0 && (int) $tp['real_amount'] !== (int) $tp['amount'] ? '<br><span class="small dim">dibayar ' . rp((int) $tp['real_amount']) . '</span>' : '' ?></td>
                    <td><?= e((string) $tp['status']) ?></td>
                    <td class="small"><?= e((string) $tp['catatan']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php if (suipay_pending((string) $o['id'])): ?>
            <form method="post" action="admin.php?tab=pesanan" style="margin-top:10px">
              <?= csrf_field() ?>
              <input type="hidden" name="aksi" value="suipay_cek">
              <input type="hidden" name="id" value="<?= e((string) $o['id']) ?>">
              <button class="btn btn-ghost btn-sm" type="submit"><?= icon('refresh', 14) ?> Cek status ke SUI PAY</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div class="adm-card">
        <h2>Ubah status</h2>
        <p class="sub">Status "Pembayaran sah" membuat kupon ikut diundi. "Ditolak" dan "Dana dikembalikan" melepas kuponnya sehingga bisa diambil pembeli lain. "Dana dikembalikan" mencatat waktu pengembalian dana.</p>
        <?php if ($gagalPutaran): ?>
          <p class="sub" style="color:#FBD38D">Putaran pesanan ini sudah dinyatakan <strong>gagal</strong> (kupon sah di bawah minimum). Status tetap bisa diubah — misalnya ke "Dana dikembalikan" — agar pengembalian dana tercatat.</p>
        <?php endif; ?>
        <form method="post" action="admin.php?tab=pesanan" class="adm-form">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="pesan_status">
          <input type="hidden" name="id" value="<?= e((string) $o['id']) ?>">
          <div class="field">
            <label for="statusP">Status pesanan</label>
            <select class="select" id="statusP" name="status">
              <?php foreach (STATUS_PESANAN as $k => [$label, $w]): ?>
                <option value="<?= e($k) ?>"<?= $o['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="resi">Nomor resi (bila dikirim)</label>
            <input class="input" id="resi" name="resi" type="text" maxlength="60" value="<?= e((string) $o['resi']) ?>" placeholder="Mis. JNE-0099887766">
          </div>
          <div class="field">
            <label for="catatan_admin">Catatan untuk pembeli</label>
            <textarea class="textarea" id="catatan_admin" name="catatan_admin" rows="3" maxlength="300" placeholder="Alasan penolakan atau info pengiriman"><?= e((string) $o['catatan_admin']) ?></textarea>
          </div>
          <div class="adm-actions">
            <button class="btn btn-gold" type="submit"><?= icon('check', 15) ?> Simpan status</button>
          </div>
        </form>
      </div>
    </div>

    <aside>
      <div class="adm-card">
        <h2>Ringkasan</h2>
        <ul class="side-list">
          <li><?= icon('clock', 15) ?><span>Dibuat <?= e(tanggal_singkat($o['created_at'])) ?></span></li>
          <li><?= icon('check-circle', 15) ?><span>Diverifikasi <?= e($o['verified_at'] !== '' ? tanggal_singkat($o['verified_at']) : '—') ?></span></li>
          <?php if ((string) ($o['refund_at'] ?? '') !== ''): ?>
            <li><?= icon('refresh', 15) ?><span>Dana dikembalikan <?= e(tanggal_singkat((string) $o['refund_at'])) ?></span></li>
          <?php endif; ?>
          <li><?= icon('ticket', 15) ?><span><?= count($o['kupon']) ?> nomor kupon</span></li>
          <li><?= icon('box', 15) ?><span>Resi: <?= e($o['resi'] !== '' ? $o['resi'] : '—') ?></span></li>
        </ul>
        <div class="adm-actions" style="margin-top:16px">
          <a class="btn btn-line btn-sm btn-block" href="<?= e(wa_link_dari((string) $o['wa'], 'Halo ' . $o['nama'] . ', mengenai pesanan ' . $o['kode'] . ' di BisaUntung.com…')) ?>" target="_blank" rel="noopener"><?= wa_icon(14) ?> Hubungi pembeli</a>
          <?php if ((string) $o['wa'] !== ''): ?>
            <a class="btn btn-ghost btn-sm btn-block" href="admin.php?tab=member&aksi=lihat&wa=<?= e(rawurlencode((string) $o['wa'])) ?>"><?= icon('user', 14) ?> Profil member</a>
          <?php endif; ?>
        </div>
      </div>

      <div class="adm-card">
        <h2>Hapus pesanan</h2>
        <p class="sub">Nomor kuponnya dilepas (bisa diambil pembeli lain) dan riwayat pesanan hilang permanen. Untuk pengembalian dana, gunakan status "Dana dikembalikan" agar riwayatnya tetap tercatat.</p>
        <form method="post" action="admin.php?tab=pesanan" onsubmit="return confirm('Hapus pesanan ini? Tindakan tidak bisa dibatalkan.')">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="pesan_hapus">
          <input type="hidden" name="id" value="<?= e((string) $o['id']) ?>">
          <button class="btn btn-danger btn-sm btn-block" type="submit"><?= icon('trash', 14) ?> Hapus pesanan</button>
        </form>
      </div>
    </aside>
  </div>
<?php endif; ?>

<?php /* ================= MEMBER (CRM) ================= */ ?>
<?php if ($tab === 'member' && !$memberDetail && !$memberForm): ?>
  <?php
  $pgM    = max(1, (int) ($_GET['page'] ?? 1));
  $perM   = 20;
  $cocokM = member_filter($fMember);
  $totalM = count($cocokM);
  $pgM    = min($pgM, max(1, (int) ceil($totalM / $perM)));
  $rowsM  = array_slice($cocokM, ($pgM - 1) * $perM, $perM);
  $tagsM  = member_tags_all();
  $qsM    = array_filter($fMember, static fn($v, $k) => $v !== '' && !($k === 'sort' && $v === 'aktivitas'), ARRAY_FILTER_USE_BOTH);
  $hariIni = date('Y-m-d');
  ?>
  <div class="kpi-grid">
    <div class="kpi k-gold">
      <span>Total member</span>
      <strong><?= num($mStat['total']) ?></strong>
      <small><?= num($mStat['vip']) ?> VIP · <?= num($mStat['blokir']) ?> diblokir</small>
    </div>
    <div class="kpi">
      <span>Pembeli aktif</span>
      <strong><?= num($mStat['aktif']) ?></strong>
      <small>baru &amp; aktif</small>
    </div>
    <div class="kpi">
      <span>Loyal</span>
      <strong><?= num($mStat['loyal']) ?></strong>
      <small><?= MEMBER_LOYAL_MIN ?>+ pesanan sah</small>
    </div>
    <div class="kpi">
      <span>Prospek &amp; pasif</span>
      <strong><?= num($mStat['prospek'] + $mStat['pasif']) ?></strong>
      <small><?= num($mStat['prospek']) ?> prospek · <?= num($mStat['pasif']) ?> pasif</small>
    </div>
    <div class="kpi<?= $mStat['followup'] > 0 ? ' k-warn' : '' ?>">
      <span>Follow-up jatuh tempo</span>
      <strong><?= num($mStat['followup']) ?></strong>
      <small>hari ini atau terlewat</small>
    </div>
  </div>

  <div class="adm-card">
    <div class="row-between" style="margin-bottom:6px">
      <div>
        <h2 style="margin:0">Daftar member</h2>
        <p class="sub" style="margin:4px 0 0">Member dikenali dari nomor WhatsApp pesanan. Segmen dihitung otomatis dari pesanan yang pembayarannya sah.</p>
      </div>
      <a class="btn btn-line btn-sm" href="admin.php?<?= e(http_build_query(['tab' => 'member', 'aksi' => 'ekspor'] + $qsM)) ?>"><?= icon('file', 14) ?> Ekspor CSV</a>
    </div>

    <form class="filter-bar" method="get" action="admin.php" style="background:rgba(255,255,255,.02)">
      <input type="hidden" name="tab" value="member">
      <?php if ($fMember['segmen'] !== ''): ?><input type="hidden" name="segmen" value="<?= e($fMember['segmen']) ?>"><?php endif; ?>
      <div class="input-group">
        <input class="input" type="search" name="q" value="<?= e($fMember['q']) ?>" placeholder="Cari nama / WA / email / kota / tag">
        <button class="btn btn-gold btn-sm" type="submit"><?= icon('search', 15) ?> Cari</button>
      </div>
      <select class="select" name="status" data-autosubmit aria-label="Status member">
        <option value="">Semua status</option>
        <?php foreach (MEMBER_STATUS as $k => [$label]): ?>
          <option value="<?= e($k) ?>"<?= $fMember['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if ($tagsM): ?>
        <select class="select" name="tag" data-autosubmit aria-label="Tag">
          <option value="">Semua tag</option>
          <?php foreach ($tagsM as [$t, $n]): ?>
            <option value="<?= e($t) ?>"<?= $fMember['tag'] === $t ? ' selected' : '' ?>><?= e($t) ?> (<?= (int) $n ?>)</option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <select class="select" name="sort" data-autosubmit aria-label="Urutkan">
        <?php foreach (['aktivitas' => 'Aktivitas terbaru', 'belanja' => 'Belanja terbesar', 'pesanan' => 'Pesanan terbanyak', 'followup' => 'Follow-up terdekat', 'nama' => 'Nama A–Z'] as $k => $label): ?>
          <option value="<?= e($k) ?>"<?= $fMember['sort'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <span class="filter-count"><?= num($totalM) ?> member</span>
    </form>

    <div class="pill-filter">
      <?php $qsTanpaSeg = $qsM; unset($qsTanpaSeg['segmen'], $qsTanpaSeg['page']); ?>
      <a class="<?= $fMember['segmen'] === '' ? 'is-on' : '' ?>" href="admin.php?<?= e(http_build_query(['tab' => 'member'] + $qsTanpaSeg)) ?>">Semua</a>
      <?php foreach (MEMBER_SEGMEN as $k => [$label, $ket]): ?>
        <a class="<?= $fMember['segmen'] === $k ? 'is-on' : '' ?>" title="<?= e($ket) ?>" href="admin.php?<?= e(http_build_query(['tab' => 'member', 'segmen' => $k] + $qsTanpaSeg)) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
      <a class="<?= $fMember['segmen'] === 'followup' ? 'is-on' : '' ?>" href="admin.php?<?= e(http_build_query(['tab' => 'member', 'segmen' => 'followup'] + $qsTanpaSeg)) ?>">Perlu follow-up<?= $mStat['followup'] ? ' (' . (int) $mStat['followup'] . ')' : '' ?></a>
    </div>

    <?php if ($rowsM): ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Member</th><th>Segmen</th><th class="num">Pesanan sah</th><th class="num">Belanja</th><th>Terakhir pesan</th><th>Follow-up</th><th>Tag</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($rowsM as $m): ?>
              <?php $urlM = 'admin.php?tab=member&aksi=lihat&wa=' . rawurlencode($m['wa']); ?>
              <tr>
                <td>
                  <a class="strong" href="<?= e($urlM) ?>"><?= e($m['nama']) ?></a>
                  <?php if ($m['meta']['status'] !== 'normal'): ?> <span class="badge <?= e(MEMBER_STATUS[$m['meta']['status']][1]) ?>"><?= e(MEMBER_STATUS[$m['meta']['status']][0]) ?></span><?php endif; ?>
                  <?php if ($m['menang'] > 0): ?> <span class="badge b-gold" title="Pernah menang undian"><?= icon('trophy', 11) ?> <?= (int) $m['menang'] ?></span><?php endif; ?>
                  <?php if ($m['demo'] && $m['pesanan'] > 0): ?> <span class="badge" title="Hanya punya pesanan contoh">contoh</span><?php endif; ?>
                  <br><span class="small dim"><?= e($m['wa']) ?><?= $m['meta']['kota'] !== '' ? ' · ' . e($m['meta']['kota']) : '' ?></span>
                </td>
                <td><span class="badge <?= e(MEMBER_SEGMEN[$m['segmen']][2]) ?>"><?= e(MEMBER_SEGMEN[$m['segmen']][0]) ?></span></td>
                <td class="num"><?= num($m['pesanan_sah']) ?><span class="dim"> / <?= num($m['pesanan']) ?></span></td>
                <td class="num"><?= rp($m['belanja']) ?></td>
                <td class="nowrap small"><?= $m['terakhir'] !== '' ? e(tanggal_singkat($m['terakhir'])) : '<span class="dim">—</span>' ?></td>
                <td class="nowrap small">
                  <?php if ($m['meta']['followup'] !== ''): ?>
                    <span class="<?= $m['jatuh_tempo'] ? 'crm-due' : 'muted' ?>"><?= icon('clock', 12) ?> <?= e(tanggal_id($m['meta']['followup'])) ?></span>
                  <?php else: ?><span class="dim">—</span><?php endif; ?>
                </td>
                <td><?php foreach (array_slice($m['meta']['tags'], 0, 3) as $t): ?><span class="crm-tag"><?= e($t) ?></span><?php endforeach; ?><?= count($m['meta']['tags']) > 3 ? '<span class="small dim">+' . (count($m['meta']['tags']) - 3) . '</span>' : '' ?></td>
                <td class="nowrap"><a class="btn btn-gold btn-sm" href="<?= e($urlM) ?>">Buka</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?= paginasi($pgM, $totalM, $perM, ['tab' => 'member'] + $qsM, 'admin.php') ?>
    <?php else: ?>
      <p class="muted small"><?= $mStat['total'] ? 'Tidak ada member pada filter ini.' : 'Belum ada member. Member otomatis muncul begitu ada pesanan, atau tambahkan prospek secara manual.' ?></p>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($tab === 'member' && $memberForm): ?>
  <?php $errM = isset($_GET['err']); ?>
  <div class="adm-card" style="max-width:760px">
    <h2>Tambah member</h2>
    <p class="sub">Untuk mencatat prospek yang belum pernah memesan (mis. dari pameran atau grup WhatsApp). Pembeli yang sudah memesan otomatis tercatat.</p>
    <form method="post" action="admin.php?tab=member" class="adm-form">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="member_tambah">
      <div class="form-grid">
        <div class="field">
          <label for="mNama">Nama</label>
          <input class="input" id="mNama" name="nama" type="text" maxlength="80" required value="<?= e($errM ? old_get('nama') : '') ?>">
        </div>
        <div class="field">
          <label for="mWa">Nomor WhatsApp</label>
          <input class="input" id="mWa" name="wa" type="tel" inputmode="tel" maxlength="20" required placeholder="08xxxxxxxxxx" value="<?= e($errM ? old_get('wa') : '') ?>">
        </div>
        <div class="field">
          <label for="mEmail">Email (opsional)</label>
          <input class="input" id="mEmail" name="email" type="email" maxlength="120" value="<?= e($errM ? old_get('email') : '') ?>">
        </div>
        <div class="field">
          <label for="mKota">Kota (opsional)</label>
          <input class="input" id="mKota" name="kota" type="text" maxlength="60" value="<?= e($errM ? old_get('kota') : '') ?>">
        </div>
        <div class="field">
          <label for="mStatus">Status</label>
          <select class="select" id="mStatus" name="status">
            <?php foreach (MEMBER_STATUS as $k => [$label]): ?>
              <option value="<?= e($k) ?>"<?= ($errM ? old_get('status', 'normal') : 'normal') === $k ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="mFu">Jadwal follow-up</label>
          <input class="input" id="mFu" name="followup" type="date" value="<?= e($errM ? old_get('followup') : '') ?>">
        </div>
        <div class="field col-2">
          <label for="mTags">Tag</label>
          <input class="input" id="mTags" name="tags" type="text" maxlength="300" placeholder="mis. reseller, jayapura, minat-gadget" value="<?= e($errM ? old_get('tags') : '') ?>">
          <span class="hint">Pisahkan dengan koma. Maksimal <?= MEMBER_TAG_MAKS ?> tag.</span>
        </div>
        <div class="field col-2">
          <label for="mCat">Catatan</label>
          <textarea class="textarea" id="mCat" name="catatan" rows="4" maxlength="2000"><?= e($errM ? old_get('catatan') : '') ?></textarea>
        </div>
      </div>
      <div class="adm-actions">
        <button class="btn btn-gold" type="submit"><?= icon('check', 15) ?> Simpan member</button>
        <a class="btn btn-ghost" href="admin.php?tab=member">Batal</a>
      </div>
    </form>
  </div>
<?php endif; ?>

<?php if ($tab === 'member' && $memberDetail): ?>
  <?php
  $m       = $memberDetail;
  $mm      = $m['meta'];
  $pesM    = member_pesanan($m['wa']);
  $menangM = member_kemenangan($m['wa']);
  $sapaan  = 'Halo ' . $m['nama'] . ', ';
  $tplWa   = [
      'Sapa'            => $sapaan . 'terima kasih sudah bergabung di ' . SITE_NAME . '. Ada produk baru dengan kupon berhadiah yang mungkin Anda suka.',
      'Info produk baru' => $sapaan . 'kupon produk baru di ' . SITE_NAME . ' sudah dibuka. Kupon terbatas — ambil nomor favorit Anda sebelum habis.',
  ];
  if ($m['menunggu'] > 0) {
      $tplWa['Ingatkan pembayaran'] = $sapaan . 'pesanan Anda di ' . SITE_NAME . ' masih menunggu pembayaran (' . rp($m['tagihan']) . '). Nomor kupon akan dilepas bila tidak dibayar. Ada yang bisa kami bantu?';
  }
  if ($m['segmen'] === 'pasif') {
      $tplWa['Ajak kembali'] = $sapaan . 'sudah lama tidak mampir ke ' . SITE_NAME . '. Banyak hadiah baru menunggu — cek kupon yang masih tersedia ya.';
  }
  ?>
  <div class="adm-grid-2">
    <div>
      <div class="adm-card">
        <div class="row-between" style="margin-bottom:16px">
          <div>
            <h2 style="margin:0"><?= e($m['nama']) ?></h2>
            <p class="sub" style="margin:4px 0 0"><?= e($m['wa']) ?><?= $m['pertama'] !== '' ? ' · tercatat sejak ' . e(tanggal_id($m['pertama'])) : '' ?></p>
          </div>
          <div>
            <span class="badge <?= e(MEMBER_SEGMEN[$m['segmen']][2]) ?>" title="<?= e(MEMBER_SEGMEN[$m['segmen']][1]) ?>"><?= e(MEMBER_SEGMEN[$m['segmen']][0]) ?></span>
            <?php if ($mm['status'] !== 'normal'): ?><span class="badge <?= e(MEMBER_STATUS[$mm['status']][1]) ?>"><?= e(MEMBER_STATUS[$mm['status']][0]) ?></span><?php endif; ?>
          </div>
        </div>

        <?php if ($mm['status'] === 'blokir'): ?>
          <div class="note is-warn" style="margin-bottom:16px"><?= icon('lock', 16) ?><div>Member ini <strong>diblokir</strong>: nomor WhatsApp-nya tidak bisa membuat pesanan baru. Pesanan lama tidak berubah.</div></div>
        <?php endif; ?>
        <?php if ($m['jatuh_tempo']): ?>
          <div class="note is-warn" style="margin-bottom:16px"><?= icon('clock', 16) ?><div>Jadwal follow-up <strong><?= e(tanggal_id($mm['followup'])) ?></strong> sudah tiba. Catat kontaknya di bawah setelah menghubungi.</div></div>
        <?php endif; ?>

        <h3 class="crm-h3">Profil &amp; kelolaan</h3>
        <form method="post" action="admin.php?tab=member" class="adm-form">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="member_simpan">
          <input type="hidden" name="wa" value="<?= e($m['wa']) ?>">
          <div class="form-grid">
            <div class="field">
              <label for="mNama">Nama</label>
              <input class="input" id="mNama" name="nama" type="text" maxlength="80" value="<?= e($mm['nama']) ?>" placeholder="<?= e($m['nama_pesanan']) ?>">
              <?php if ($m['nama_pesanan'] !== ''): ?><span class="hint">Kosongkan untuk memakai nama dari pesanan terakhir.</span><?php endif; ?>
            </div>
            <div class="field">
              <label for="mStatus">Status</label>
              <select class="select" id="mStatus" name="status">
                <?php foreach (MEMBER_STATUS as $k => [$label]): ?>
                  <option value="<?= e($k) ?>"<?= $mm['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="mEmail">Email</label>
              <input class="input" id="mEmail" name="email" type="email" maxlength="120" value="<?= e($mm['email']) ?>">
            </div>
            <div class="field">
              <label for="mKota">Kota</label>
              <input class="input" id="mKota" name="kota" type="text" maxlength="60" value="<?= e($mm['kota']) ?>">
            </div>
            <div class="field">
              <label for="mFu">Jadwal follow-up</label>
              <input class="input" id="mFu" name="followup" type="date" value="<?= e($mm['followup']) ?>">
              <input type="hidden" name="followup_awal" value="<?= e($mm['followup']) ?>">
            </div>
            <div class="field">
              <label for="mTags">Tag</label>
              <input class="input" id="mTags" name="tags" type="text" maxlength="300" value="<?= e(implode(', ', $mm['tags'])) ?>" placeholder="pisahkan dengan koma">
            </div>
            <div class="field col-2">
              <label for="mCat">Catatan</label>
              <textarea class="textarea" id="mCat" name="catatan" rows="3" maxlength="2000" placeholder="Preferensi, kebiasaan bayar, hal penting lain"><?= e($mm['catatan']) ?></textarea>
            </div>
          </div>
          <div class="adm-actions">
            <button class="btn btn-gold" type="submit"><?= icon('check', 15) ?> Simpan profil</button>
          </div>
        </form>
      </div>

      <div class="adm-card" id="kontak">
        <h2>Riwayat kontak</h2>
        <p class="sub">Catat setiap kali menghubungi member agar tim tahu percakapan terakhir.</p>
        <form method="post" action="admin.php?tab=member" class="adm-form">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="member_kontak">
          <input type="hidden" name="wa" value="<?= e($m['wa']) ?>">
          <div class="form-grid">
            <div class="field">
              <label for="kTipe">Lewat</label>
              <select class="select" id="kTipe" name="tipe">
                <?php foreach (MEMBER_KONTAK as $k => $label): ?>
                  <option value="<?= e($k) ?>"><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="kFu">Follow-up berikutnya</label>
              <input class="input" id="kFu" name="followup" type="date" value="">
              <span class="hint">Kosongkan bila tidak perlu dihubungi lagi.</span>
            </div>
            <div class="field col-2">
              <label for="kIsi">Hasil / catatan</label>
              <textarea class="textarea" id="kIsi" name="isi" rows="2" maxlength="1000" required placeholder="mis. Sudah diingatkan bayar, janji transfer besok"></textarea>
            </div>
          </div>
          <div class="adm-actions">
            <button class="btn btn-line btn-sm" type="submit"><?= icon('plus', 14) ?> Catat kontak</button>
          </div>
        </form>

        <?php if ($mm['kontak']): ?>
          <ul class="crm-log">
            <?php foreach ($mm['kontak'] as $k): ?>
              <li>
                <div class="crm-log-head">
                  <span class="badge"><?= e(MEMBER_KONTAK[$k['tipe']]) ?></span>
                  <span class="small dim"><?= e(tanggal_singkat($k['at'])) ?></span>
                  <form method="post" action="admin.php?tab=member" onsubmit="return confirm('Hapus catatan kontak ini?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="member_kontak_hapus">
                    <input type="hidden" name="wa" value="<?= e($m['wa']) ?>">
                    <input type="hidden" name="id" value="<?= e($k['id']) ?>">
                    <button class="crm-x" type="submit" aria-label="Hapus catatan"><?= icon('close', 13) ?></button>
                  </form>
                </div>
                <p><?= nl2br(e($k['isi'])) ?></p>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p class="muted small" style="margin-top:12px">Belum ada riwayat kontak.</p>
        <?php endif; ?>
      </div>

      <div class="adm-card">
        <h2>Riwayat pesanan</h2>
        <p class="sub"><?= num($m['pesanan']) ?> pesanan · <?= num($m['pesanan_sah']) ?> sah · <?= num($m['kupon_sah']) ?> kupon sah</p>
        <?php if ($pesM): ?>
          <div class="tbl-wrap">
            <table class="tbl">
              <thead><tr><th>Kode</th><th>Produk</th><th class="num">Total</th><th>Status</th><th></th></tr></thead>
              <tbody>
                <?php foreach ($pesM as $o): ?>
                  <tr>
                    <td class="nowrap"><strong><?= e((string) $o['kode']) ?></strong><br><span class="small dim"><?= e(tanggal_singkat($o['created_at'])) ?></span></td>
                    <td><?= e(cut((string) $o['produk_nama'], 30)) ?><br><span class="small dim"><?= count($o['kupon']) ?> kupon · #<?= (int) $o['putaran'] ?><?= $o['demo'] ? ' · contoh' : '' ?></span></td>
                    <td class="num"><?= rp((int) $o['total']) ?></td>
                    <td><?= badge_status((string) $o['status']) ?></td>
                    <td class="nowrap"><a class="btn btn-ghost btn-sm" href="admin.php?tab=pesanan&aksi=lihat&id=<?= e(rawurlencode((string) $o['id'])) ?>">Periksa</a></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php else: ?>
          <p class="muted small">Belum pernah memesan.</p>
        <?php endif; ?>
      </div>
    </div>

    <aside>
      <div class="adm-card">
        <h2>Ringkasan</h2>
        <ul class="side-list">
          <li><?= icon('cart', 15) ?><span>Belanja sah <strong class="strong"><?= rp($m['belanja']) ?></strong></span></li>
          <li><?= icon('ticket', 15) ?><span><?= num($m['kupon_sah']) ?> kupon sah dari <?= num($m['pesanan_sah']) ?> pesanan</span></li>
          <?php if ($m['menunggu'] > 0): ?><li><?= icon('clock', 15) ?><span><?= num($m['menunggu']) ?> pesanan menunggu bayar (<?= rp($m['tagihan']) ?>)</span></li><?php endif; ?>
          <li><?= icon('trophy', 15) ?><span>Menang <?= num($m['menang']) ?> kali</span></li>
          <li><?= icon('check-circle', 15) ?><span>Pesanan terakhir <?= e($m['terakhir'] !== '' ? tanggal_singkat($m['terakhir']) : '—') ?></span></li>
          <?php if ($m['alamat'] !== ''): ?><li><?= icon('pin', 15) ?><span><?= e(cut($m['alamat'], 120)) ?></span></li><?php endif; ?>
          <?php if ($mm['email'] !== ''): ?><li><?= icon('mail', 15) ?><span><a href="mailto:<?= e($mm['email']) ?>"><?= e($mm['email']) ?></a></span></li><?php endif; ?>
        </ul>
        <?php if ($mm['tags']): ?>
          <div style="margin-top:14px"><?php foreach ($mm['tags'] as $t): ?><a class="crm-tag" href="admin.php?tab=member&tag=<?= e(rawurlencode($t)) ?>"><?= e($t) ?></a><?php endforeach; ?></div>
        <?php endif; ?>
      </div>

      <div class="adm-card">
        <h2>Hubungi via WhatsApp</h2>
        <p class="sub">Pesan terisi otomatis dan bisa diubah sebelum dikirim. Setelah itu, catat di riwayat kontak.</p>
        <div class="crm-wa">
          <?php foreach ($tplWa as $label => $teks): ?>
            <a class="btn btn-line btn-sm btn-block" href="<?= e(wa_link_dari($m['wa'], $teks)) ?>" target="_blank" rel="noopener"><?= wa_icon(14) ?> <?= e($label) ?></a>
          <?php endforeach; ?>
        </div>
      </div>

      <?php if ($menangM): ?>
        <div class="adm-card">
          <h2>Kemenangan</h2>
          <ul class="side-list">
            <?php foreach ($menangM as $u): ?>
              <li><?= icon('trophy', 15) ?><span><?= e((string) $u['produk_nama']) ?> · kupon <?= str_pad((string) $u['kupon'], 3, '0', STR_PAD_LEFT) ?><br><span class="small dim"><?= e(tanggal_singkat($u['tanggal'])) ?></span></span></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <?php if ($m['ada_meta']): ?>
        <div class="adm-card">
          <h2>Hapus data CRM</h2>
          <p class="sub">Menghapus profil, tag, catatan, dan riwayat kontak. Pesanan &amp; undian tidak ikut terhapus.</p>
          <form method="post" action="admin.php?tab=member" onsubmit="return confirm('Hapus data CRM member ini? Catatan dan riwayat kontak hilang permanen.')">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="member_hapus">
            <input type="hidden" name="wa" value="<?= e($m['wa']) ?>">
            <button class="btn btn-danger btn-sm btn-block" type="submit"><?= icon('trash', 14) ?> Hapus data CRM</button>
          </form>
        </div>
      <?php endif; ?>
    </aside>
  </div>
<?php endif; ?>

<?php /* ================= UNDIAN ================= */ ?>
<?php if ($tab === 'undian'): ?>
  <?php if (admin_level() === LEVEL_OWNER): ?>
    <?php $beaconNyala = beacon_on(); ?>
    <div class="adm-card">
      <h2>Beacon acak publik eksternal</h2>
      <p class="sub">Beacon acak publik (drand / League of Entropy) membuat hasil undian tidak bisa diarahkan pengelola. Sistem mengunci satu nomor putaran beacon berikutnya saat undian pertama dijalankan — pada saat dikunci nilainya <strong>belum terbit</strong>, jadi tidak ada pihak yang bisa memilihnya. Pemenang dihitung dari seed rahasia + nilai beacon + daftar kupon sah, dan nilainya bisa diperiksa siapa saja di <code>api.drand.sh</code>.</p>
      <p class="sub">Status: <strong style="color:<?= $beaconNyala ? '#7EE2B8' : '#FBD38D' ?>"><?= $beaconNyala ? 'Aktif' : 'Nonaktif' ?></strong><?= $beaconNyala ? '' : ' — undian memakai rumus lama (seed + daftar kupon) dan halaman hasil akan menyebutkan bahwa beacon tidak dipakai.' ?> Biaya: tanpa langganan, cukup koneksi keluar HTTPS ke <code>api.drand.sh</code>.</p>
      <form method="post" action="admin.php?tab=undian" class="adm-form">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="beacon_set">
        <div class="field col-2">
          <label><input type="checkbox" name="beacon_aktif" value="1"<?= $beaconNyala ? ' checked' : '' ?>> Gunakan beacon acak publik untuk undian</label>
          <span class="hint">Perubahan berlaku untuk undian berikutnya. Undian yang sudah tercatat tidak berubah.</span>
        </div>
        <button class="btn btn-line btn-sm" type="submit"><?= icon('shield', 14) ?> Simpan pengaturan beacon</button>
      </form>
      <form method="post" action="admin.php?tab=undian" style="margin-top:10px">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="beacon_tes">
        <button class="btn btn-line btn-sm" type="submit"><?= icon('refresh', 14) ?> Uji koneksi beacon</button>
      </form>
    </div>
  <?php endif; ?>
  <div class="adm-card">
    <h2>Jalankan undian</h2>
    <p class="sub">Undian dijalankan setelah kupon habis dan semua pesanan putaran itu sudah diverifikasi atau ditolak. Pemenang dihitung dari kode komitmen yang tampil di halaman produk sebelum undian, ditambah nilai beacon acak publik<?= beacon_on() ? ' (aktif)' : ' (saat ini dinonaktifkan)' ?>, sehingga hasilnya bisa diperiksa ulang pembeli. Undian ulang setelah dibatalkan hanya bisa memakai daftar kupon sah yang sama. Setelah undian, status sah hanya bisa diturunkan ke "Ditolak"/"Dana dikembalikan" (pencatatan) dan tidak bisa diaktifkan lagi; pada putaran yang dinyatakan <strong>gagal</strong> semua status tetap bisa diubah. Pesanan tanpa bukti transfer dibatalkan otomatis setelah <?= (int) BATAS_BAYAR_JAM ?> jam.</p>

    <?php if ($produkAll): ?>
      <div class="draw-list">
        <?php foreach ($produkAll as $p): ?>
          <?php
          $terisi = kupon_terjual($p);
          $sah    = kupon_sah($p['id'], (int) $p['putaran']);
          $bKunci = beacon_on() ? beacon_tersimpan((string) $p['id'], (int) $p['putaran']) : null;
          $peserta = 0;
          foreach ($semuaPesan as $o) {
              if ($o['produk_id'] === $p['id'] && $o['putaran'] === (int) $p['putaran'] && in_array($o['status'], STATUS_SAH, true)
                  && (!empty($o['demo']) ? !empty($p['demo']) : true)) {
                  $peserta++;
              }
          }
          ?>
          <div class="draw-row">
            <div>
              <h3><?= e((string) $p['nama']) ?> · putaran <?= (int) $p['putaran'] ?><?= !empty($p['demo']) ? ' <span class="badge b-demo">Contoh</span>' : '' ?></h3>
              <p class="meta"><?= num($terisi) ?>/<?= num((int) $p['jumlah_kupon']) ?> kupon terjual · <strong><?= num($sah) ?></strong> kupon sah dari <?= num($peserta) ?> peserta · hadiah <?= e((string) ($p['hadiah'] !== '' ? $p['hadiah'] : $p['nama'])) ?> · <?= badge_keadaan($p) ?><?php if ($bKunci !== null): ?> · beacon putaran <?= (int) $bKunci['round'] ?><?= empty($bKunci['random']) ? ' (menunggu terbit)' : '' ?><?php endif; ?></p>
              <div class="draw-prog"><?= progress_kupon($p) ?></div>
            </div>
            <div class="acts">
              <?php if ($p['status'] === 'siap-undi'): ?><span class="badge b-siap" style="margin-bottom:6px">Siap diundi</span><?php endif; ?>
              <?php if (in_array($p['status'], ['aktif', 'siap-undi'], true)): ?>
                <?= tombol_undi($p, $sah, 'Undi sekarang') ?>
              <?php else: ?>
                <span class="small dim">Produk <?= e(strtolower(STATUS_PRODUK[$p['status']] ?? $p['status'])) ?></span>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="muted small">Belum ada produk.</p>
    <?php endif; ?>
  </div>

  <?php
  $gagalList  = undian_gagal_all();
  $produkGagal = array_values(array_filter($produkAll, static fn(array $x): bool => $x['status'] === 'gagal'));
  $terjadwal  = array_values(array_filter($produkAll, static fn(array $x): bool => in_array($x['status'], ['aktif', 'siap-undi'], true) && ((string) $x['mulai'] !== '' || (string) $x['selesai'] !== '')));
  ?>
  <div class="adm-card">
    <div class="row-between">
      <div>
        <h2 style="margin:0">Jadwal &amp; proses otomatis</h2>
        <p class="sub" style="margin:4px 0 12px">Undian terjadwal ditutup saat waktunya habis, diundi otomatis (bila diaktifkan), atau dinyatakan gagal bila kupon sah kurang dari minimum. Terakhir diproses: <?= e(settings_get('cron_terakhir') !== '' ? tanggal_singkat(settings_get('cron_terakhir')) : 'belum pernah') ?>.</p>
      </div>
      <form method="post" action="admin.php?tab=undian">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="proses_undian">
        <button class="btn btn-line btn-sm" type="submit"><?= icon('refresh', 14) ?> Proses sekarang</button>
      </form>
    </div>
    <?php if ($terjadwal): ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Produk</th><th>Mulai</th><th>Berakhir</th><th class="num">Sah / min</th><th>Pemenang</th><th>Keadaan</th></tr></thead>
          <tbody>
            <?php foreach ($terjadwal as $x): ?>
              <tr>
                <td><strong><?= e((string) $x['nama']) ?></strong><br><span class="small dim">putaran <?= (int) $x['putaran'] ?><?= $x['undi_otomatis'] ? ' · undi otomatis' : '' ?><?= $x['relist'] ? ' · buka ulang' : '' ?></span></td>
                <td class="small nowrap"><?= e((string) $x['mulai'] !== '' ? tanggal_singkat((string) $x['mulai']) : '—') ?></td>
                <td class="small nowrap"><?= e((string) $x['selesai'] !== '' ? tanggal_singkat((string) $x['selesai']) : '—') ?></td>
                <td class="num"><?= num(kupon_sah($x['id'], (int) $x['putaran'])) ?> / <?= num(max(1, (int) $x['kupon_min'])) ?></td>
                <td><?= (int) $x['jumlah_pemenang'] ?></td>
                <td><?= badge_keadaan($x) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p class="muted small">Belum ada produk dengan jadwal undian. Atur tanggal mulai/berakhir di form produk.</p>
    <?php endif; ?>
  </div>

  <?php if ($produkGagal || $gagalList): ?>
    <div class="adm-card">
      <h2>Undian gagal</h2>
      <p class="sub">Putaran yang kupon sahnya di bawah minimum saat waktu habis. Kembalikan dana pembeli yang sudah membayar dengan mengubah status pesanannya ke "Dana dikembalikan" (status pada putaran gagal tetap bisa diubah), lalu buka ulang bila perlu.</p>
      <?php foreach ($produkGagal as $x): ?>
        <div class="draw-row">
          <div>
            <h3><?= e((string) $x['nama']) ?> · putaran <?= (int) $x['putaran'] ?></h3>
            <p class="meta"><?= num(kupon_sah($x['id'], (int) $x['putaran'])) ?> kupon sah dari minimum <?= num(max(1, (int) $x['kupon_min'])) ?> · <?= badge_keadaan($x) ?></p>
          </div>
          <div class="acts">
            <form method="post" action="admin.php?tab=undian" onsubmit="return confirm('Buka putaran baru untuk produk ini? Jadwal digeser mulai sekarang dengan durasi yang sama.')">
              <?= csrf_field() ?>
              <input type="hidden" name="aksi" value="buka_ulang">
              <input type="hidden" name="produk_id" value="<?= e((string) $x['id']) ?>">
              <button class="btn btn-gold btn-sm" type="submit"><?= icon('refresh', 14) ?> Buka ulang</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if ($gagalList): ?>
        <ul class="side-list" style="margin-top:12px">
          <?php foreach (array_slice($gagalList, 0, 10) as $g): ?>
            <li><?= icon('close-circle', 14) ?><span><?= e((string) $g['produk_nama']) ?> · putaran <?= (int) $g['putaran'] ?> gagal · <?= num((int) $g['jumlah_kupon']) ?> kupon sah dari <?= num((int) $g['jumlah_peserta']) ?> pesanan · <span class="dim"><?= e(tanggal_singkat((string) $g['tanggal'])) ?></span></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="adm-card">
    <h2>Hasil undian</h2>
    <?php $nUndiDemo = count(array_filter($semuaUndi, static fn(array $x): bool => !empty($x['demo']))); ?>
    <p class="sub"><?= num(count($semuaUndi)) ?> putaran sudah diundi<?= $nUndiDemo > 0 ? ' · ' . num($nUndiDemo) . ' contoh' : '' ?>.</p>
    <?php if ($semuaUndi): ?>
      <?php foreach ($semuaUndi as $u): ?>
        <?php
        $pU = produk_get($u['produk_id']);
        $bisaBatal = $pU && (int) $pU['putaran'] === (int) $u['putaran'] + 1;
        ?>
        <div class="winner-row">
          <div class="winner-kupon"><?= str_pad((string) $u['kupon'], 3, '0', STR_PAD_LEFT) ?><small>kupon</small></div>
          <div>
            <strong class="strong"><?= e((string) $u['pemenang_nama']) ?></strong>
            <span class="small dim"> · <?= e((string) $u['pemenang_wa']) ?></span>
            <?php if (undian_jumlah_pemenang($u) > 1): ?><span class="badge b-gold">Pemenang ke-<?= (int) $u['peringkat'] ?></span><?php endif; ?>
            <?php if (!empty($u['demo'])): ?><span class="badge b-demo">Contoh</span><?php endif; ?>
            <p class="small muted" style="margin:2px 0 0"><?= e((string) $u['produk_nama']) ?> · putaran <?= (int) $u['putaran'] ?> · <?= e((string) ($u['hadiah'] !== '' ? $u['hadiah'] : '—')) ?> · <?= e(tanggal_singkat($u['tanggal'])) ?> · <?= num((int) $u['jumlah_kupon']) ?> kupon sah</p>
            <p class="small dim" style="margin:2px 0 0">Kode pesanan <?= e((string) $u['order_kode']) ?> · <?= e(cut((string) $u['pemenang_kota'], 60)) ?></p>
            <?php if ((int) ($u['beacon_round'] ?? 0) > 0): ?>
              <p class="small dim" style="margin:2px 0 0">Beacon drand putaran <?= (int) $u['beacon_round'] ?> · <code><?= e((string) $u['beacon_random']) ?></code><?= (int) ($u['beacon_sumber'] ?? 0) > 1 ? ' · ' . (int) $u['beacon_sumber'] . ' sumber sepakat' : '' ?></p>
            <?php else: ?>
              <p class="small dim" style="margin:2px 0 0">Tanpa beacon eksternal (rumus lama).</p>
            <?php endif; ?>
          </div>
          <div class="acts">
            <?php if ($bisaBatal): ?>
              <form method="post" action="admin.php?tab=undian" onsubmit="return confirm('Batalkan hasil undian ini? Putaran kembali ke daftar siap diundi dengan daftar peserta yang sama; jalankan undi ulang setelah pembatalan.')">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="undi_batal">
                <input type="hidden" name="id" value="<?= e((string) $u['id']) ?>">
                <button class="btn btn-ghost btn-sm" type="submit"><?= icon('refresh', 13) ?> Batalkan</button>
              </form>
            <?php else: ?>
              <span class="small dim">Selesai</span>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <p class="muted small">Belum ada undian yang dijalankan.</p>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php /* ================= PENGATURAN ================= */ ?>
<?php /* ================= SUI PAY ================= */ ?>
<?php if ($tab === 'suipay'): ?>
  <?php
  $subNav = ['ringkasan' => 'Ringkasan', 'tarik' => 'Penarikan', 'pengaturan' => 'Pengaturan'];
  $saldo  = suipay_saldo();
  $tarikR = suipay_tarik_ringkas();
  $tarikAll = suipay_tarik_all(40);
  $stTarik = ['proses' => 'Diproses', 'sukses' => 'Sukses', 'gagal' => 'Gagal'];
  ?>
  <div class="pill-filter" style="margin-bottom:16px">
    <?php foreach ($subNav as $k => $label): ?>
      <a href="admin.php?tab=suipay&amp;sub=<?= e($k) ?>"<?= $sub === $k ? ' class="is-on"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>

  <?php if ($sub === 'ringkasan'): ?>
    <div class="kpi-grid">
      <div class="kpi<?= suipay_aktif() ? '' : ' k-warn' ?>">
        <span>Status gateway</span>
        <strong style="font-size:19px"><?= suipay_aktif() ? 'Aktif' : (settings_get('suipay_aktif') === '1' ? 'Belum lengkap' : 'Nonaktif') ?></strong>
        <small><?= count(suipay_metode_aktif()) ?> metode ditawarkan</small>
      </div>
      <div class="kpi">
        <span>Saldo tersedia</span>
        <strong><?= $saldo['ok'] ? rp($saldo['saldo']) : '—' ?></strong>
        <small><?= $saldo['ok'] ? 'siap ditarik' : e($saldo['error'] !== '' ? $saldo['error'] : 'belum dapat dibaca') ?></small>
      </div>
      <div class="kpi">
        <span>Penarikan diproses</span>
        <strong><?= num($tarikR['proses']) ?></strong>
        <small><?= num($tarikR['sukses']) ?> sukses · <?= rp($tarikR['nominal_sukses']) ?></small>
      </div>
    </div>

    <div class="adm-card">
      <h2>Payment gateway SUI PAY</h2>
      <p class="sub">Pembeli membayar lewat QRIS, Virtual Account, atau e-wallet. Pesanan otomatis berstatus “Pembayaran sah” begitu dana diterima — tanpa unggah bukti. Transfer manual tetap tersedia.</p>
      <p class="small" style="margin:0 0 12px">URL webhook aktif: <code style="word-break:break-all"><?= e(suipay_callback_url()) ?></code></p>
      <div class="adm-actions" style="gap:10px;flex-wrap:wrap">
        <form method="post" action="admin.php?tab=suipay&amp;sub=ringkasan">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="saldo_muat">
          <button class="btn btn-ghost btn-sm" type="submit"<?= suipay_aktif() ? '' : ' disabled' ?>><?= icon('refresh', 14) ?> Muat ulang saldo</button>
        </form>
        <a class="btn btn-line btn-sm" href="admin.php?tab=suipay&amp;sub=tarik"><?= icon('arrow', 14) ?> Halaman penarikan</a>
        <a class="btn btn-line btn-sm" href="admin.php?tab=suipay&amp;sub=pengaturan"><?= icon('settings', 14) ?> Pengaturan gateway</a>
      </div>
    </div>

  <?php elseif ($sub === 'tarik'): ?>
    <div class="kpi-grid">
      <div class="kpi<?= $saldo['ok'] ? ' k-gold' : ' k-warn' ?>">
        <span>Saldo tersedia</span>
        <strong><?= $saldo['ok'] ? rp($saldo['saldo']) : '—' ?></strong>
        <small><?= $saldo['ok'] ? 'bisa ditarik sekarang' : e($saldo['error'] !== '' ? $saldo['error'] : 'belum dapat dibaca') ?></small>
      </div>
      <div class="kpi">
        <span>Menunggu settlement</span>
        <strong><?= $saldo['ok'] ? rp($saldo['pending']) : '—' ?></strong>
        <small>belum bisa ditarik</small>
      </div>
      <div class="kpi">
        <span>Dibekukan</span>
        <strong><?= $saldo['ok'] ? rp($saldo['beku']) : '—' ?></strong>
        <small>penarikan sedang diproses</small>
      </div>
      <div class="kpi">
        <span>Mode settlement</span>
        <strong style="font-size:19px"><?= $saldo['settlement'] !== '' ? e(strtoupper($saldo['settlement'])) : '—' ?></strong>
        <small><?= $saldo['berikut'] !== '' ? 'berikutnya ' . e(tanggal_singkat($saldo['berikut'])) : 'mengikuti akun SUI PAY' ?></small>
      </div>
    </div>

    <div class="adm-card">
      <h2>Ajukan penarikan</h2>
      <p class="sub">Dana dikirim langsung dari saldo SUI PAY ke rekening bank atau e-wallet tujuan. Nominal plus biaya langsung dibekukan saat permintaan dibuat; status akhir dikirim SUI PAY lewat webhook.</p>
      <?php if (!suipay_aktif()): ?>
        <p class="note is-warn"><?= icon('info', 16) ?><span>SUI PAY belum aktif atau kredensial belum lengkap. Lengkapi di sub-menu <a href="admin.php?tab=suipay&amp;sub=pengaturan">Pengaturan</a>.</span></p>
      <?php endif; ?>
      <form method="post" action="admin.php?tab=suipay&amp;sub=tarik" class="adm-form" onsubmit="return confirm('Kirim permintaan penarikan ini ke SUI PAY? Dana langsung dipotong dari saldo.')">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="tarik_buat">
        <div class="form-grid">
          <div class="field">
            <label for="tarik_bank">Bank / e-wallet tujuan</label>
            <select class="select" id="tarik_bank" name="bank" required>
              <?php foreach (SUIPAY_BANK_PAYOUT as $kode => $label): ?>
                <option value="<?= e($kode) ?>"><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="tarik_nominal">Nominal (Rp)</label>
            <input class="input" id="tarik_nominal" name="nominal" type="text" inputmode="numeric" required placeholder="<?= e(number_format(SUIPAY_PAYOUT_MIN, 0, ',', '.')) ?>" value="">
            <span class="hint">Minimal <?= rp(SUIPAY_PAYOUT_MIN) ?>. Maksimal sesuai saldo tersedia.</span>
          </div>
          <div class="field">
            <label for="tarik_rekening">Nomor rekening / ID e-wallet</label>
            <input class="input" id="tarik_rekening" name="rekening" type="text" inputmode="numeric" required autocomplete="off" placeholder="1234567890">
          </div>
          <div class="field">
            <label for="tarik_nama">Nama pemilik rekening</label>
            <input class="input" id="tarik_nama" name="nama" type="text" required autocomplete="off" placeholder="Sesuai buku tabungan">
          </div>
          <div class="field">
            <label for="tarik_telepon">Nomor HP penerima (opsional)</label>
            <input class="input" id="tarik_telepon" name="telepon" type="text" inputmode="numeric" autocomplete="off" placeholder="08xxxxxxxxxx">
            <span class="hint">Disarankan untuk e-wallet (GoPay, OVO, DANA, ShopeePay, LinkAja).</span>
          </div>
        </div>
        <p class="adm-note">Biaya penarikan ditentukan SUI PAY dan dipotong dari saldo — nominal yang diterima bisa sedikit lebih kecil. Pastikan nama pemilik rekening benar; dana yang sudah terkirim tidak bisa dibatalkan dari panel ini.</p>
        <div class="adm-actions">
          <button class="btn btn-gold" type="submit"<?= (suipay_aktif() && $saldo['ok'] && $saldo['saldo'] >= SUIPAY_PAYOUT_MIN) ? '' : ' disabled' ?>><?= icon('upload', 15) ?> Kirim permintaan penarikan</button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <?php if ($sub === 'tarik'): ?>
    <div class="adm-card">
      <h2>Riwayat penarikan</h2>
      <p class="sub">Empat puluh permintaan terakhir. Status akhir datang dari SUI PAY; tombol “Cek status” dipakai bila kabar webhook terlewat.</p>
      <?php if ($tarikAll): ?>
        <div class="tbl-wrap">
          <table class="tbl">
            <thead><tr><th>Waktu</th><th>Ref</th><th>Tujuan</th><th class="num">Nominal</th><th class="num">Biaya</th><th>Status</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($tarikAll as $w): ?>
                <?php
                $stW    = (string) $w['status'];
                $kelasW = $stW === 'sukses' ? 'badge b-dibayar' : ($stW === 'gagal' ? 'badge b-ditolak' : 'badge b-menunggu');
                ?>
                <tr>
                  <td class="nowrap"><span class="small"><?= e(tanggal_singkat((string) $w['dibuat'])) ?></span></td>
                  <td class="nowrap"><span class="small"><?= e((string) $w['ref']) ?></span></td>
                  <td><span class="small"><?= e((SUIPAY_BANK_PAYOUT[$w['bank']] ?? (string) $w['bank']) . ' · ' . $w['rekening'] . ' · ' . $w['nama']) ?></span></td>
                  <td class="num"><?= rp((int) $w['nominal']) ?></td>
                  <td class="num"><?= (int) $w['fee'] > 0 ? rp((int) $w['fee']) : '—' ?></td>
                  <td class="nowrap"><span class="<?= e($kelasW) ?>"><?= e($stTarik[$stW] ?? $stW) ?></span></td>
                  <td class="nowrap">
                    <?php if ($stW !== 'sukses'): ?>
                      <form method="post" action="admin.php?tab=suipay&amp;sub=tarik">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="tarik_cek">
                        <input type="hidden" name="ref" value="<?= e((string) $w['ref']) ?>">
                        <button class="btn btn-line btn-sm" type="submit">Cek status</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <p class="muted small">Belum ada penarikan.</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($sub === 'pengaturan'): ?>
    <div class="adm-card" id="suipay">
      <h2>Pengaturan SUI PAY</h2>
      <p class="sub">Kredensial merchant, alamat situs untuk webhook, dan metode pembayaran yang ditawarkan ke pembeli.</p>
      <p class="small" style="margin:0 0 12px">Status:
        <?php if (suipay_aktif()): ?><span class="badge b-dibayar">Aktif</span>
        <?php elseif (settings_get('suipay_aktif') === '1'): ?><span class="badge b-menunggu">Belum lengkap</span>
        <?php else: ?><span class="badge">Nonaktif</span><?php endif; ?>
      </p>
      <form method="post" action="admin.php?tab=suipay&amp;sub=pengaturan" class="adm-form">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="set_suipay">
        <div class="form-grid">
          <div class="field col-2">
            <label><input type="checkbox" name="suipay_aktif" value="1"<?= settings_get('suipay_aktif') === '1' ? ' checked' : '' ?>> Aktifkan pembayaran otomatis SUI PAY</label>
          </div>
          <div class="field col-2">
            <label for="suipay_api_key">API key</label>
            <input class="input" id="suipay_api_key" name="suipay_api_key" type="password" autocomplete="off" placeholder="<?= suipay_api_key() !== '' ? 'Tersimpan — kosongkan bila tidak diganti' : 'sui-api-key_…' ?>">
            <span class="hint">Buat di suipay.space/dashboard/api-keys. Hanya disimpan di server, tidak ditampilkan lagi.</span>
          </div>
          <div class="field col-2">
            <label for="suipay_webhook_secret">Webhook Signing Secret</label>
            <input class="input" id="suipay_webhook_secret" name="suipay_webhook_secret" type="password" autocomplete="off" placeholder="<?= suipay_webhook_secret() !== '' ? 'Tersimpan — kosongkan bila tidak diganti' : 'sui-webhook-key_…' ?>">
            <span class="hint">Dipakai untuk memastikan notifikasi pembayaran dan penarikan benar-benar dari SUI PAY.</span>
          </div>
          <div class="field col-2">
            <label for="site_url">Alamat situs (https)</label>
            <input class="input" id="site_url" name="site_url" type="url" value="<?= e(settings_get('site_url')) ?>" placeholder="<?= e(situs_url()) ?>">
            <span class="hint">Dipakai untuk URL callback &amp; kembali. Kosongkan untuk memakai alamat yang sedang dibuka.</span>
          </div>
          <div class="field col-2">
            <label>URL webhook (dikirim otomatis di setiap tagihan &amp; penarikan)</label>
            <input class="input" type="text" readonly value="<?= e(suipay_callback_url()) ?>" onclick="this.select()">
          </div>
          <div class="field col-2">
            <label>Metode yang ditawarkan</label>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:6px 14px">
              <?php $mAktif = suipay_metode_aktif(); ?>
              <?php foreach (SUIPAY_METODE as $k => $m): ?>
                <label class="small"><input type="checkbox" name="suipay_metode[]" value="<?= e($k) ?>"<?= in_array($k, $mAktif, true) ? ' checked' : '' ?>> <?= e($m[2]) ?></label>
              <?php endforeach; ?>
            </div>
            <span class="hint">Pembayaran otomatis hanya muncul untuk tagihan minimal <?= rp(SUIPAY_MIN) ?>.</span>
          </div>
        </div>
        <div class="adm-actions">
          <button class="btn btn-gold" type="submit"><?= icon('check', 15) ?> Simpan SUI PAY</button>
        </div>
      </form>
      <form method="post" action="admin.php?tab=suipay&amp;sub=pengaturan" style="margin-top:10px">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="suipay_tes">
        <button class="btn btn-ghost btn-sm" type="submit"<?= suipay_api_key() !== '' ? '' : ' disabled' ?>><?= icon('refresh', 14) ?> Tes koneksi (cek saldo)</button>
      </form>
    </div>
  <?php endif; ?>
<?php endif; /* tab suipay */ ?>

<?php /* ================= WHATSAPP ================= */ ?>
<?php if ($tab === 'wa'): ?>
  <?php
  $otpStat  = otp_ringkas();
  $waAntri  = (int) db_val('SELECT COUNT(*) FROM ' . t('notif') . " WHERE `status` = 'antri'");
  $waGagal  = (int) db_val('SELECT COUNT(*) FROM ' . t('notif') . " WHERE `status` = 'gagal'");
  $waTerkirim = (int) db_val(
      'SELECT COUNT(*) FROM ' . t('notif') . " WHERE `status` = 'terkirim' AND `dikirim` >= ?",
      [date('Y-m-d H:i:s', time() - 86400)]
  );
  $lgLabel = ['antri' => 'Menunggu', 'kirim' => 'Sedang dikirim', 'terkirim' => 'Terkirim', 'gagal' => 'Gagal'];

  $lgStatus = (string) ($_GET['status'] ?? '');
  $lgQ      = trim((string) ($_GET['q'] ?? ''));
  $lgPg     = max(1, (int) ($_GET['page'] ?? 1));
  $lgPer    = 20;
  $lgSyarat = [];
  $lgNilai  = [];
  if (isset($lgLabel[$lgStatus])) {
      $lgSyarat[] = '`status` = ?';
      $lgNilai[]  = $lgStatus;
  }
  if ($lgQ !== '') {
      $lgSyarat[] = '(`wa` LIKE ? OR `pesan` LIKE ? OR `perkara` LIKE ?)';
      $cari       = '%' . $lgQ . '%';
      $lgNilai[]  = $cari;
      $lgNilai[]  = $cari;
      $lgNilai[]  = $cari;
  }
  $lgWhere  = $lgSyarat ? ' WHERE ' . implode(' AND ', $lgSyarat) : '';
  $totalLg  = (int) db_val('SELECT COUNT(*) FROM ' . t('notif') . $lgWhere, $lgNilai);
  $rowsLg   = db_all(
      'SELECT * FROM ' . t('notif') . $lgWhere . ' ORDER BY `dibuat` DESC LIMIT ' . $lgPer . ' OFFSET ' . (($lgPg - 1) * $lgPer),
      $lgNilai
  );
  $rowsOtp  = db_all('SELECT * FROM ' . t('otp') . ' ORDER BY `dibuat` DESC LIMIT 15');

  // QR/kode penautan yang baru diminta; hanya hidup di sesi panel, kedaluwarsa 5 menit.
  $qrSesi = $_SESSION['wa_qr'] ?? null;
  if (!is_array($qrSesi) || !isset($qrSesi['at']) || time() - (int) $qrSesi['at'] > 300) {
      unset($_SESSION['wa_qr']);
      $qrSesi = null;
  }

  // Cuplikan status perangkat terakhir (dari tombol "Cek status perangkat").
  $devCache = json_decode((string) settings_get('wa_perangkat'), true);
  if (!is_array($devCache) || empty($devCache['at'])) {
      $devCache = null;
  }
  ?>
  <div class="kpi-grid">
    <div class="kpi<?= fonnte_siap() ? '' : ' k-warn' ?>">
      <span>Token gateway</span>
      <strong style="font-size:19px"><?= fonnte_siap() ? 'Terisi' : 'Belum diisi' ?></strong>
      <small><?= notif_aktif() ? 'Notifikasi aktif' : 'Notifikasi nonaktif' ?></small>
    </div>
    <div class="kpi<?= $waAntri > 0 ? ' k-warn' : '' ?>">
      <span>Menunggu antrean</span>
      <strong><?= num($waAntri) ?></strong>
      <small>pesan</small>
    </div>
    <div class="kpi">
      <span>Terkirim 24 jam</span>
      <strong><?= num($waTerkirim) ?></strong>
      <small><?= num($waGagal) ?> gagal total</small>
    </div>
    <div class="kpi">
      <span>OTP 24 jam</span>
      <strong><?= num($otpStat['kirim']) ?></strong>
      <small><?= num($otpStat['sukses']) ?> terverifikasi</small>
    </div>
  </div>

  <?php if ($devCache !== null && empty($devCache['terhubung'])): ?>
    <div class="note is-warn wa-alert">
      <?= icon('phone', 16) ?>
      <div>
        <p><strong>Perangkat WhatsApp terputus.</strong> Pesan OTP dan notifikasi tidak akan terkirim sampai perangkat ditautkan kembali.</p>
        <p><a class="btn btn-gold btn-sm" href="admin.php?tab=wa#tautkan"><?= icon('lock', 14) ?> Tautkan perangkat</a></p>
      </div>
    </div>
  <?php endif; ?>

  <div class="adm-card">
    <h2>Status gateway</h2>
    <p class="sub">Perangkat WhatsApp yang dipakai mengirim OTP dan notifikasi transaksi.</p>

    <div class="wa-status">
      <?php if ($devCache === null): ?>
        <div class="wa-state">
          <span class="badge b-nonaktif">Belum diperiksa</span>
          <div>
            <strong>Status perangkat belum diketahui</strong>
            <span class="small dim">Tekan “Cek status perangkat” untuk membaca nomor, paket, dan sisa kuota.</span>
          </div>
        </div>
      <?php else: ?>
        <?php
        $waKet = [];
        if ((string) ($devCache['paket'] ?? '') !== '') {
            $waKet[] = 'paket ' . (string) $devCache['paket'];
        }
        if (isset($devCache['kuota']) && $devCache['kuota'] !== null) {
            $waKet[] = 'sisa kuota ' . num((int) $devCache['kuota']);
        }
        if ((string) ($devCache['kedaluwarsa'] ?? '') !== '') {
            $waKet[] = 'berlaku sampai ' . (string) $devCache['kedaluwarsa'];
        }
        ?>
        <div class="wa-state">
          <span class="badge <?= !empty($devCache['terhubung']) ? 'b-aktif' : 'b-ditolak' ?>"><?= !empty($devCache['terhubung']) ? 'Terhubung' : 'Terputus' ?></span>
          <div>
            <strong><?= e((string) ($devCache['perangkat'] ?? '') !== '' ? '+' . (string) $devCache['perangkat'] : 'Nomor belum terbaca') ?></strong>
            <span class="small dim"><?= e($waKet ? implode(' · ', $waKet) : 'Belum ada keterangan paket.') ?></span>
          </div>
        </div>
        <span class="small dim">Diperiksa <?= e(tanggal_singkat(date('Y-m-d H:i:s', (int) $devCache['at']))) ?></span>
      <?php endif; ?>
    </div>
    <?php if ($devCache !== null && (string) ($devCache['error'] ?? '') !== ''): ?>
      <p class="small" style="color:#FCA5A5;margin:0 0 12px">Pemeriksaan terakhir gagal: <?= e((string) $devCache['error']) ?></p>
    <?php endif; ?>

    <div class="wa-tools">
      <form method="post" action="admin.php?tab=wa">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="wa_cek">
        <button class="btn btn-line btn-sm" type="submit"<?= fonnte_siap() ? '' : ' disabled' ?>><?= icon('refresh', 14) ?> Cek status perangkat</button>
      </form>
      <form method="post" action="admin.php?tab=wa">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="notif_proses">
        <button class="btn btn-ghost btn-sm" type="submit"<?= notif_aktif() ? '' : ' disabled' ?>><?= icon('arrow', 14) ?> Kirim antrean<?= $waAntri > 0 ? ' (' . num($waAntri) . ')' : '' ?></button>
      </form>
      <form method="post" action="admin.php?tab=wa" class="wa-tes">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="wa_tes">
        <input class="input" name="tes_wa" type="text" value="<?= e(site_wa()) ?>" placeholder="08xxxxxxxxxx" inputmode="numeric" aria-label="Nomor uji">
        <button class="btn btn-ghost btn-sm" type="submit"<?= fonnte_siap() ? '' : ' disabled' ?>><?= icon('phone', 14) ?> Kirim pesan uji</button>
      </form>
    </div>
  </div>

  <div class="adm-card" id="tautkan">
    <h2>Tautkan nomor WhatsApp</h2>
    <p class="sub">Perangkat yang memakai token di atas harus tertaut ke WhatsApp di ponsel agar OTP dan notifikasi bisa dikirim. Penautan dilakukan dari panel ini — tanpa membuka dashboard Tristan.</p>
    <ol class="wa-steps">
      <li>Buka <strong>WhatsApp</strong> di ponsel → <strong>Perangkat tertaut</strong> → <strong>Tautkan perangkat</strong>.</li>
      <li>Pindai QR di bawah, atau pilih <em>Tautkan dengan nomor telepon</em> lalu masukkan kode penautan.</li>
      <li>Setelah tertaut, tekan <strong>Cek status perangkat</strong> di kartu Status gateway untuk memastikan.</li>
    </ol>

    <?php if ($qrSesi): ?>
      <div class="wa-qr">
        <?php if ((string) ($qrSesi['qr'] ?? '') !== ''): ?>
          <div class="wa-qr-img">
            <img src="data:image/png;base64,<?= e((string) $qrSesi['qr']) ?>" alt="QR penautan WhatsApp" width="200" height="200">
          </div>
        <?php endif; ?>
        <div class="wa-qr-side">
          <?php if ((string) ($qrSesi['kode'] ?? '') !== ''): ?>
            <span class="hint">Kode penautan</span>
            <p class="wa-code"><?= e((string) $qrSesi['kode']) ?></p>
            <p class="small">Masukkan di WhatsApp → Perangkat tertaut → <em>Tautkan dengan nomor telepon</em>.</p>
          <?php else: ?>
            <p class="small">Pindai QR di samping dari WhatsApp → Perangkat tertaut → Tautkan perangkat.</p>
          <?php endif; ?>
          <p class="small muted" style="margin-top:10px">QR hanya berlaku sebentar. Bila kedaluwarsa atau gagal dipindai, minta QR baru.</p>
          <form method="post" action="admin.php?tab=wa#tautkan" style="margin-top:10px">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="wa_qr_tutup">
            <button class="btn btn-ghost btn-sm" type="submit"><?= icon('close', 14) ?> Tutup tampilan QR</button>
          </form>
        </div>
      </div>
    <?php endif; ?>

    <div class="wa-tools">
      <form method="post" action="admin.php?tab=wa#tautkan">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="wa_qr">
        <input type="hidden" name="jenis" value="qr">
        <button class="btn btn-gold btn-sm" type="submit"<?= fonnte_siap() ? '' : ' disabled' ?>><?= icon('phone', 14) ?> Tampilkan QR penautan</button>
      </form>
      <form method="post" action="admin.php?tab=wa#tautkan" class="wa-tes">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="wa_qr">
        <input type="hidden" name="jenis" value="code">
        <input class="input" name="qr_wa" type="text" value="<?= e(site_wa()) ?>" placeholder="08xxxxxxxxxx" inputmode="numeric" aria-label="Nomor WhatsApp untuk kode penautan">
        <button class="btn btn-line btn-sm" type="submit"<?= fonnte_siap() ? '' : ' disabled' ?>><?= icon('lock', 14) ?> Minta kode penautan</button>
      </form>
    </div>
    <?php if (!fonnte_siap()): ?>
      <p class="small muted" style="margin:12px 0 0"><?= admin_level() === LEVEL_OWNER ? 'Isi token perangkat terlebih dahulu di kartu Pengaturan gateway.' : 'Token perangkat belum diisi — hubungi pemilik situs untuk mengaktifkannya.' ?></p>
    <?php endif; ?>
    <p class="adm-note" style="margin-top:12px">QR dan kode hanya ditampilkan kepada pengelola yang sedang masuk panel; keduanya tidak disimpan di database maupun log. Bila perangkat sudah tertaut, meminta QR akan dijawab “device already connect”.</p>
  </div>

  <?php if (admin_level() === LEVEL_OWNER): ?>
  <div class="adm-card">
    <h2>Pengaturan gateway</h2>
    <p class="sub">Token perangkat dan sakelar fitur. Pesan dikirim lewat perangkat WhatsApp yang terhubung ke akun Tristan.</p>
    <form method="post" action="admin.php?tab=wa" class="adm-form">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="set_wa">
      <div class="form-grid">
        <div class="field col-2">
          <label for="wa_token">Token perangkat Tristan</label>
          <input class="input" id="wa_token" name="wa_token" type="password" autocomplete="off" placeholder="<?= fonnte_token() !== '' ? 'Tersimpan — kosongkan bila tidak diganti' : 'Tempel token perangkat Tristan di sini' ?>">
          <span class="hint">Ambil dari panel perangkat WhatsApp Tristan → menu Device → token. Hanya disimpan di server dan tidak ditampilkan kembali.</span>
        </div>
        <div class="field col-2">
          <label><input type="checkbox" name="otp_aktif" value="1"<?= settings_get('otp_aktif') === '1' ? ' checked' : '' ?>> Aktifkan verifikasi OTP WhatsApp</label>
        </div>
        <div class="field">
          <label class="small"><input type="checkbox" name="otp_pesan" value="1"<?= settings_get('otp_pesan', '1') === '1' ? ' checked' : '' ?>> Minta OTP saat checkout</label>
        </div>
        <div class="field">
          <label class="small"><input type="checkbox" name="otp_lacak" value="1"<?= settings_get('otp_lacak', '1') === '1' ? ' checked' : '' ?>> Minta OTP saat lacak pesanan</label>
        </div>
        <div class="field col-2">
          <label><input type="checkbox" name="notif_aktif" value="1"<?= settings_get('notif_aktif') === '1' ? ' checked' : '' ?>> Kirim notifikasi transaksi ke pembeli</label>
          <span class="hint">Pesanan dibuat, pembayaran diverifikasi, dikirim (dengan resi), selesai, ditolak, dana dikembalikan, dibatalkan otomatis, dan pemenang undian.</span>
        </div>
        <div class="field">
          <label><input type="checkbox" name="notif_admin" value="1"<?= settings_get('notif_admin') === '1' ? ' checked' : '' ?>> Kabari pengelola saat bukti transfer diunggah</label>
        </div>
        <div class="field">
          <label for="notif_admin_wa">Nomor WhatsApp pengelola</label>
          <input class="input" id="notif_admin_wa" name="notif_admin_wa" type="text" value="<?= e(settings_get('notif_admin_wa')) ?>" placeholder="08xxxxxxxxxx" inputmode="numeric">
        </div>
      </div>
      <div class="adm-actions">
        <button class="btn btn-gold" type="submit"><?= icon('check', 15) ?> Simpan pengaturan WhatsApp</button>
      </div>
    </form>
  </div>

  <div class="adm-card" id="tpl">
    <h2>Template pesan</h2>
    <p class="sub">Ubah kalimat pesan WhatsApp. Penanda seperti <code>{kode}</code> diganti nilai sebenarnya saat pesan dikirim — jangan mengubah ejaannya. Kolom yang dikosongkan otomatis memakai teks bawaan.</p>
    <form method="post" action="admin.php?tab=wa" class="adm-form">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="set_tpl">
      <div class="tpl-list">
        <?php foreach (TPL_INFO as $kunci => $info): ?>
          <?php $tplKustom = trim(settings_get('tpl_' . $kunci)) !== ''; ?>
          <details class="tpl-item">
            <summary>
              <span class="tpl-name"><?= e($info['label']) ?></span>
              <span class="badge <?= $tplKustom ? 'b-aktif' : 'b-nonaktif' ?>"><?= $tplKustom ? 'Kustom' : 'Bawaan' ?></span>
            </summary>
            <div class="tpl-body">
              <span class="hint"><?= e($info['ket']) ?></span>
              <textarea class="textarea" id="tpl_<?= e($kunci) ?>" name="tpl[<?= e($kunci) ?>]" rows="5" spellcheck="false"><?= e(tpl_teks((string) $kunci)) ?></textarea>
              <span class="hint">Penanda tersedia: <?php foreach ($info['pakai'] as $p): ?><code>{<?= e($p) ?>}</code> <?php endforeach; ?>· <code>{situs}</code></span>
            </div>
          </details>
        <?php endforeach; ?>
      </div>
      <div class="adm-actions">
        <button class="btn btn-gold" type="submit"><?= icon('check', 15) ?> Simpan template</button>
      </div>
    </form>
    <form method="post" action="admin.php?tab=wa" onsubmit="return confirm('Kembalikan semua template ke teks bawaan?')" style="margin-top:10px">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="reset_tpl">
      <button class="btn btn-ghost btn-sm" type="submit"><?= icon('refresh', 14) ?> Kembalikan teks bawaan</button>
    </form>
  </div>
  <?php else: ?>
  <div class="adm-card">
    <h2>Pengaturan gateway</h2>
    <p class="sub">Token perangkat, sakelar OTP, dan template pesan hanya dapat diubah oleh pemilik situs. Akun operator tetap dapat memeriksa status perangkat, menautkan WhatsApp, dan mengirim ulang pesan yang gagal dari halaman ini.</p>
  </div>
  <?php endif; ?>

  <div class="adm-card">
    <h2>Log pengiriman notifikasi</h2>
    <p class="sub">Riwayat pesan transaksi yang masuk antrean, termasuk yang gagal beserta alasannya.</p>
    <form class="filter-bar" method="get" action="admin.php" style="background:rgba(255,255,255,.02)">
      <input type="hidden" name="tab" value="wa">
      <div class="input-group">
        <input class="input" type="search" name="q" value="<?= e($lgQ) ?>" placeholder="Cari nomor / isi pesan / jenis">
        <button class="btn btn-gold btn-sm" type="submit"><?= icon('search', 15) ?> Cari</button>
      </div>
      <select class="select" name="status" data-autosubmit>
        <option value="">Semua status</option>
        <?php foreach ($lgLabel as $k => $label): ?>
          <option value="<?= e($k) ?>"<?= $lgStatus === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <span class="filter-count"><?= num($totalLg) ?> pesan</span>
    </form>

    <?php if ($rowsLg): ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Waktu</th><th>Nomor</th><th>Jenis</th><th>Pesan</th><th>Status</th><th>Percobaan</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($rowsLg as $r): ?>
              <?php
              $stt    = (string) $r['status'];
              $kelas  = $stt === 'terkirim' ? 'badge b-dibayar' : ($stt === 'gagal' ? 'badge b-ditolak' : 'badge');
              $waktu  = (string) ($r['dikirim'] !== '' && $r['dikirim'] !== null ? $r['dikirim'] : $r['dibuat']);
              ?>
              <tr>
                <td class="nowrap"><span class="small"><?= e(tanggal_singkat($waktu)) ?></span></td>
                <td class="nowrap"><?= e((string) $r['wa']) ?></td>
                <td class="nowrap"><span class="small"><?= e((string) $r['perkara']) ?></span></td>
                <td><span class="small" title="<?= e((string) $r['pesan']) ?>"><?= e(cut(preg_replace('/\s+/', ' ', (string) $r['pesan']) ?? '', 70)) ?></span>
                  <?php if ((string) $r['galat'] !== ''): ?><br><span class="small" style="color:#ff9b8a"><?= e(cut((string) $r['galat'], 70)) ?></span><?php endif; ?>
                </td>
                <td class="nowrap"><span class="<?= e($kelas) ?>"><?= e($lgLabel[$stt] ?? $stt) ?></span></td>
                <td class="num"><?= (int) $r['percobaan'] ?></td>
                <td class="nowrap">
                  <?php if ($stt === 'gagal'): ?>
                    <form method="post" action="admin.php?tab=wa">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="wa_ulang">
                      <input type="hidden" name="id" value="<?= e((string) $r['id']) ?>">
                      <button class="btn btn-line btn-sm" type="submit">Kirim ulang</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?= paginasi($lgPg, $totalLg, $lgPer, ['tab' => 'wa', 'status' => $lgStatus, 'q' => $lgQ], 'admin.php') ?>
    <?php else: ?>
      <p class="muted small">Belum ada pesan pada filter ini.</p>
    <?php endif; ?>
  </div>

  <div class="adm-card">
    <h2>Log OTP</h2>
    <p class="sub">15 kode terakhir beserta statusnya. Kode disimpan sebagai hash, jadi isi kode tidak bisa dilihat lagi.</p>
    <?php if ($rowsOtp): ?>
      <div class="tbl-wrap">
        <table class="tbl">
          <thead><tr><th>Waktu</th><th>Nomor</th><th>Untuk</th><th>Percobaan</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($rowsOtp as $r): ?>
              <?php
              if ($r['dipakai'] !== null && $r['dipakai'] !== '') {
                  $stOtp = 'Terpakai';
              } elseif ((string) $r['kedaluwarsa'] < date('Y-m-d H:i:s')) {
                  $stOtp = 'Kedaluwarsa';
              } else {
                  $stOtp = 'Menunggu';
              }
              ?>
              <tr>
                <td class="nowrap"><span class="small"><?= e(tanggal_singkat((string) $r['dibuat'])) ?></span></td>
                <td class="nowrap"><?= e((string) $r['wa']) ?></td>
                <td><span class="small"><?= e($r['perkara'] === 'lacak' ? 'Lacak pesanan' : 'Checkout') ?></span></td>
                <td class="num"><?= (int) $r['percobaan'] ?></td>
                <td><span class="badge"><?= e($stOtp) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p class="muted small">Belum ada kode OTP yang diminta.</p>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($tab === 'pengaturan'): ?>
  <div class="adm-grid-2">
    <div>
      <div class="adm-card">
        <h2>Identitas toko &amp; kontak</h2>
        <p class="sub">Dipakai di footer, halaman bantuan, dan pesan WhatsApp. Nama badan hukum penyelenggara diatur pada kartu “Penyelenggara &amp; perizinan” di bawah.</p>
        <form method="post" action="admin.php?tab=pengaturan" class="adm-form">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="set_umum">
          <div class="form-grid">
            <div class="field">
              <label for="jam_layanan">Jam layanan</label>
              <input class="input" id="jam_layanan" name="jam_layanan" type="text" value="<?= e(site_jam()) ?>">
            </div>
            <div class="field">
              <label for="kontak_email">Email</label>
              <input class="input" id="kontak_email" name="kontak_email" type="email" value="<?= e(site_email()) ?>">
            </div>
            <div class="field">
              <label for="kontak_wa">WhatsApp (angka)</label>
              <input class="input" id="kontak_wa" name="kontak_wa" type="text" value="<?= e(site_wa()) ?>" placeholder="628xxxxxxxxxx">
            </div>
            <div class="field col-2">
              <label for="kontak_wa_display">WhatsApp (tampilan)</label>
              <input class="input" id="kontak_wa_display" name="kontak_wa_display" type="text" value="<?= e(site_wa_display()) ?>" placeholder="0812-3456-7890">
            </div>
          </div>

          <div class="field">
            <label for="rekening">Rekening tujuan transfer</label>
            <textarea class="textarea" id="rekening" name="rekening" rows="3" placeholder="BCA | 1234567890 | Nama Pemilik"><?= e(rekening_text()) ?></textarea>
            <span class="hint">Satu rekening per baris, format: <code>BANK | NOMOR | ATAS NAMA</code></span>
          </div>

          <div class="field">
            <label for="pembayaran_catatan">Catatan pembayaran</label>
            <textarea class="textarea" id="pembayaran_catatan" name="pembayaran_catatan" rows="3"><?= e(pembayaran_catatan()) ?></textarea>
          </div>

          <div class="adm-actions">
            <button class="btn btn-gold" type="submit"><?= icon('check', 15) ?> Simpan pengaturan</button>
          </div>
        </form>
      </div>

      <div class="adm-card">
        <h2>Penyelenggara &amp; perizinan</h2>
        <p class="sub">Dipajang di footer, halaman Tentang, dan syarat undian. Nomor izin hanya tampil bila diisi.</p>
        <form method="post" action="admin.php?tab=pengaturan" class="adm-form">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="set_legal">
          <div class="form-grid">
            <div class="field col-2">
              <label for="badan_hukum">Badan hukum penyelenggara &amp; pemilik</label>
              <input class="input" id="badan_hukum" name="badan_hukum" type="text" required maxlength="120" value="<?= e(site_badan()) ?>" placeholder="CV. Nama Perusahaan">
              <span class="hint">Tampil sebagai pemilik situs &amp; penyelenggara undian.</span>
            </div>
            <div class="field">
              <label for="nib">NIB / Nomor Induk Berusaha</label>
              <input class="input" id="nib" name="nib" type="text" maxlength="40" value="<?= e(site_nib()) ?>" placeholder="Opsional">
            </div>
            <div class="field">
              <label for="akta">Akta pendirian / SK Kemenkumham</label>
              <input class="input" id="akta" name="akta" type="text" maxlength="80" value="<?= e(site_akta()) ?>" placeholder="Opsional">
            </div>
            <div class="field col-2">
              <label for="kantor">Alamat kedudukan usaha</label>
              <input class="input" id="kantor" name="kantor" type="text" maxlength="160" value="<?= e(site_kantor()) ?>" placeholder="Jalan, kelurahan, kecamatan, kabupaten/kota, provinsi">
            </div>
            <div class="field col-2">
              <label for="izin_note">Pernyataan status perizinan</label>
              <textarea class="textarea" id="izin_note" name="izin_note" rows="3" maxlength="400"><?= e(site_izin_note()) ?></textarea>
              <span class="hint">Kalimat ini tampil pada bagian “Penyelenggara” di halaman Tentang.</span>
            </div>
          </div>
          <div class="adm-actions">
            <button class="btn btn-gold" type="submit"><?= icon('check', 15) ?> Simpan penyelenggara</button>
          </div>
        </form>
      </div>

      <div class="adm-card" id="turnstile">
        <h2>Verifikasi keamanan (Cloudflare Turnstile)</h2>
        <p class="sub">Melindungi formulir checkout, lacak pesanan, dan kirim kode OTP dari bot. Pengunjung umumnya lolos tanpa klik; hanya yang dicurigai diminta mencentang.</p>
        <p class="small" style="margin:0 0 12px">Buat widget di dashboard Cloudflare → <strong>Turnstile</strong> → Add widget (domain <code>bisauntung.com</code>, mode <em>Managed</em>), lalu salin site key dan secret key ke kolom di bawah.</p>
        <form method="post" action="admin.php?tab=pengaturan" class="adm-form">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="set_turnstile">
          <div class="field col-2">
            <label><input type="checkbox" name="turnstile_aktif" value="1"<?= settings_get('turnstile_aktif') === '1' ? ' checked' : '' ?>> Aktifkan Turnstile pada formulir publik</label>
            <span class="hint">Selama mati atau kunci belum lengkap, formulir berjalan seperti biasa tanpa verifikasi.</span>
          </div>
          <div class="form-grid">
            <div class="field">
              <label for="turnstile_site">Site key</label>
              <input class="input" id="turnstile_site" name="turnstile_site" type="text" value="<?= e(turnstile_site()) ?>" placeholder="0x4AAAAAAA…" autocomplete="off">
            </div>
            <div class="field">
              <label for="turnstile_secret">Secret key</label>
              <input class="input" id="turnstile_secret" name="turnstile_secret" type="password" autocomplete="off" placeholder="<?= turnstile_secret() !== '' ? 'Tersimpan — kosongkan bila tidak diganti' : '0x4AAAAAAA…' ?>">
              <span class="hint">Hanya disimpan di server dan tidak ditampilkan kembali.</span>
            </div>
          </div>
          <div class="adm-actions">
            <button class="btn btn-gold" type="submit"><?= icon('check', 15) ?> Simpan pengaturan Turnstile</button>
          </div>
        </form>
        <form method="post" action="admin.php?tab=pengaturan#turnstile" style="margin-top:10px">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="turnstile_tes">
          <button class="btn btn-ghost btn-sm" type="submit"<?= (turnstile_site() !== '' && turnstile_secret() !== '') ? '' : ' disabled' ?>><?= icon('shield', 14) ?> Tes kunci</button>
        </form>
        <p class="adm-note" style="margin-top:10px">Status saat ini: <strong><?= turnstile_aktif() ? 'aktif' : 'nonaktif' ?></strong>. Untuk mencoba alur sebelum kunci produksi dipasang, Cloudflare menyediakan kunci uji: site key <code>1x00000000000000000000AA</code> dan secret key <code>1x0000000000000000000000000000000AA</code> (selalu lolos).</p>
      </div>

      <div class="adm-card" id="cron">
        <h2>Proses undian otomatis (cron)</h2>
        <p class="sub">Undian terjadwal juga diproses saat ada pengunjung. Agar tepat waktu walau situs sepi, tambahkan tugas di aaPanel → Cron (tipe Shell Script, tiap 1 menit):</p>
        <pre class="small" style="white-space:pre-wrap;word-break:break-all;margin:0 0 8px"><code>/www/server/php/<?= PHP_MAJOR_VERSION . PHP_MINOR_VERSION ?>/bin/php <?= e(__DIR__) ?>/cron.php</code></pre>
        <p class="sub" style="margin:0">Atau lewat URL (rahasiakan token): <code style="word-break:break-all"><?= e(situs_url() !== '' ? rtrim(situs_url(), '/') : '') ?>/cron.php?token=<?= e(cron_token()) ?></code></p>
      </div>

      <div class="adm-card">
        <h2>Data contoh</h2>
        <p class="sub"><?= num(produk_demo_count()) ?> produk contoh aktif. Data contoh sengaja dipertahankan selama tahap pembangunan dan ditandai "Contoh" di situs publik. Menghapusnya juga menghapus pesanan &amp; undian contoh.</p>
        <form method="post" action="admin.php?tab=pengaturan" onsubmit="return confirm('Hapus semua produk contoh beserta pesanan/undian contohnya?')">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="demo_purge">
          <button class="btn btn-danger btn-sm" type="submit"<?= produk_demo_count() ? '' : ' disabled' ?>><?= icon('trash', 14) ?> Hapus data contoh</button>
        </form>
        <p class="adm-note" style="margin-top:10px">Data contoh hanya untuk melihat tampilan. Ganti dengan produk asli sebelum situs dipakai menerima pesanan.</p>
      </div>

      <div class="adm-card">
        <h2>Riwayat aktivitas</h2>
        <p class="sub"><?= num(count(log_all())) ?> entri tersimpan (maks 200).</p>
        <form method="post" action="admin.php?tab=pengaturan" onsubmit="return confirm('Bersihkan seluruh riwayat aktivitas?')">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="log_clear">
          <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 14) ?> Bersihkan riwayat</button>
        </form>
      </div>
    </div>

    <aside>
      <div class="adm-card">
        <h2>Akun pemilik</h2>
        <p class="sub">Username pemilik saat ini: <strong class="strong"><?= e(admin_username()) ?></strong></p>
        <form method="post" action="admin.php?tab=pengaturan" class="adm-form">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="set_akun">
          <div class="field">
            <label for="user">Username baru</label>
            <input class="input" id="user" name="user" type="text" required minlength="3" value="<?= e(admin_username()) ?>">
          </div>
          <div class="field">
            <label for="pass_baru">Password baru (min. 8 karakter)</label>
            <input class="input" id="pass_baru" name="pass_baru" type="password" required minlength="8" autocomplete="new-password">
          </div>
          <div class="field">
            <label for="pass_lama">Password saat ini</label>
            <input class="input" id="pass_lama" name="pass_lama" type="password" required autocomplete="current-password">
          </div>
          <button class="btn btn-gold btn-sm btn-block" type="submit"><?= icon('lock', 14) ?> Perbarui akun</button>
        </form>
      </div>

      <div class="adm-card">
        <h2>Catatan operasional</h2>
        <ul class="side-list">
          <li><?= icon('info', 15) ?><span>Nomor undian terbit otomatis saat pesanan dibuat, dan menjadi sah setelah status diubah ke <strong class="strong">Pembayaran sah</strong>.</span></li>
          <li><?= icon('info', 15) ?><span>Undian hanya memakai nomor dari putaran berjalan. Setelah diundi, contoh nomor berikutnya mulai dari 001 lagi.</span></li>
          <li><?= icon('info', 15) ?><span>Menghapus pesanan tidak memakai ulang nomornya, jadi nomor tetap unik.</span></li>
          <li><?= icon('shield', 15) ?><span>Bagikan tautan produk, bukan tautan panel. Panel hanya untuk pengelola.</span></li>
        </ul>
      </div>
    </aside>
  </div>

  <?php $opRows = admin_users(); ?>
  <div class="adm-card op-card" id="operator">
    <h2>Akun operator</h2>
    <p class="sub">Akun pembantu untuk menjalankan situs sehari-hari: produk, pesanan, member, undian, dan WhatsApp. Operator tidak dapat membuka Pengaturan atau SUI PAY, mengubah kredensial, maupun menghapus data.</p>

    <?php if ($opRows): ?>
      <div class="tbl-wrap">
        <table class="tbl op-tbl">
          <thead>
            <tr><th>Operator</th><th>Status</th><th>Terakhir masuk</th><th class="op-act-h">Tindakan</th></tr>
          </thead>
          <tbody>
            <?php foreach ($opRows as $op): ?>
              <?php $opId = (string) $op['id']; $opAktif = (string) $op['aktif'] === '1'; $opUser = (string) $op['user']; ?>
              <tr>
                <td class="op-who">
                  <strong><?= e((string) $op['nama']) ?></strong>
                  <span>@<?= e($opUser) ?></span>
                </td>
                <td><?= $opAktif ? '<span class="badge b-aktif">Aktif</span>' : '<span class="badge b-nonaktif">Nonaktif</span>' ?></td>
                <td class="nowrap small"><?= (string) ($op['login_terakhir'] ?? '') !== '' ? e(tanggal_singkat((string) $op['login_terakhir'])) : '<span class="dim">Belum pernah</span>' ?></td>
                <td>
                  <div class="tbl-actions op-actions">
                    <details class="op-sandi">
                      <summary class="btn btn-ghost btn-sm"><?= icon('lock', 13) ?> Atur sandi</summary>
                      <form method="post" action="admin.php?tab=pengaturan#operator" class="op-sandi-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="op_sandi">
                        <input type="hidden" name="id" value="<?= e($opId) ?>">
                        <input class="input" name="op_pass" type="password" required minlength="8" autocomplete="new-password" placeholder="Password baru (min. 8)" aria-label="Password baru untuk <?= e($opUser) ?>">
                        <button class="btn btn-gold btn-sm" type="submit">Simpan</button>
                      </form>
                    </details>
                    <form method="post" action="admin.php?tab=pengaturan#operator">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="op_aktif">
                      <input type="hidden" name="id" value="<?= e($opId) ?>">
                      <input type="hidden" name="aktif" value="<?= $opAktif ? '0' : '1' ?>">
                      <button class="btn btn-ghost btn-sm" type="submit"><?= $opAktif ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                    </form>
                    <form method="post" action="admin.php?tab=pengaturan#operator" onsubmit="return confirm('Hapus akun operator <?= e($opUser) ?>?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="op_hapus">
                      <input type="hidden" name="id" value="<?= e($opId) ?>">
                      <button class="btn btn-danger btn-sm" type="submit" title="Hapus akun" aria-label="Hapus akun <?= e($opUser) ?>"><?= icon('trash', 13) ?></button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p class="small muted" style="margin:0">Belum ada akun operator. Tambahkan lewat formulir di bawah.</p>
    <?php endif; ?>

    <form method="post" action="admin.php?tab=pengaturan#operator" class="adm-form op-form">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="op_tambah">
      <h3 class="op-form-title"><?= icon('plus', 14) ?> Tambah operator baru</h3>
      <div class="op-form-grid">
        <div class="field">
          <label for="op_user">Username</label>
          <input class="input" id="op_user" name="op_user" type="text" required minlength="3" maxlength="40" autocomplete="off" pattern="[A-Za-z0-9._\-]{3,40}" placeholder="mis. budi">
          <span class="hint">3–40 karakter: huruf, angka, titik, garis bawah, tanda hubung.</span>
        </div>
        <div class="field">
          <label for="op_nama">Nama tampilan</label>
          <input class="input" id="op_nama" name="op_nama" type="text" maxlength="80" autocomplete="off" placeholder="Opsional">
          <span class="hint">Kosongkan untuk memakai username.</span>
        </div>
        <div class="field">
          <label for="op_pass">Password awal</label>
          <input class="input" id="op_pass" name="op_pass" type="password" required minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter">
          <span class="hint">Sampaikan ke operator lewat jalur aman.</span>
        </div>
        <div class="field op-submit">
          <button class="btn btn-gold" type="submit"><?= icon('plus', 14) ?> Tambah operator</button>
        </div>
      </div>
    </form>
  </div>
<?php endif; ?>

    </main>
  </div>
</div>

<script src="assets/upload.js?v=<?= $up_v ?>" defer></script>
<script src="assets/app.js?v=<?= $js_v ?>" defer></script>
<script>
(function () {
  /* Hitung harga per kupon otomatis: nilai ÷ jumlah kupon. */
  var nilai = document.querySelector('[data-nilai]');
  var jumlah = document.querySelector('[data-jumlah]');
  var hk = document.querySelector('[data-hk]');
  var info = document.querySelector('[data-hk-info]');
  var reset = document.querySelector('[data-hk-reset]');
  if (nilai && jumlah && hk) {
    var fmt = function (n) { return Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
    var hitung = function () {
      var n = parseInt(nilai.value, 10) || 0;
      var j = parseInt(jumlah.value, 10) || 0;
      // Hanya isi otomatis bila kolom kosong atau belum diubah manual.
      if (j && (hk.value === '' || hk.dataset.auto === '1')) {
        hk.value = n && j ? Math.ceil(n / j) : '';
        hk.dataset.auto = '1';
      }
      if (info) {
        var pakai = parseInt(hk.value, 10) || 0;
        info.textContent = (pakai && j)
          ? 'Rp ' + fmt(pakai) + ' × ' + j + ' kupon = ' + fmt(pakai * j) + ' terkumpul bila kupon habis'
          : '';
      }
    };
    // Nilai tersimpan yang sama dengan hasil hitungan dianggap otomatis.
    var n0 = parseInt(nilai.value, 10) || 0;
    var j0 = parseInt(jumlah.value, 10) || 0;
    hk.dataset.auto = (n0 && j0 && Math.ceil(n0 / j0) === (parseInt(hk.value, 10) || 0)) ? '1' : '0';
    [nilai, jumlah].forEach(function (el) { el.addEventListener('input', hitung); });
    hk.addEventListener('input', function () { hk.dataset.auto = '0'; hitung(); });
    if (reset) {
      reset.addEventListener('click', function () {
        hk.dataset.auto = '1';
        hk.value = '';
        hitung();
      });
    }
    hitung();
  }

    var t = document.getElementById('admToggle');
  var s = document.getElementById('admSide');
  if (!t || !s) return;
  t.addEventListener('click', function () { s.classList.toggle('is-open'); });
  document.addEventListener('click', function (ev) {
    if (s.classList.contains('is-open') && !ev.target.closest('#admSide') && !ev.target.closest('#admToggle')) {
      s.classList.remove('is-open');
    }
  });
})();
</script>
</body>
</html>
