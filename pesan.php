<?php
/**
 * BisaUntung.com — pemroses pembelian kupon (POST saja).
 * Nomor kupon dialokasikan di sini, jadi pembeli langsung memilikinya.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/boot.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirect('katalog.php');
}

$p       = produk_get((string) ($_POST['p'] ?? ''));
$kembali = $p ? 'produk.php?p=' . rawurlencode((string) $p['slug']) : 'katalog.php';

if (!csrf_ok()) {
    flash_set('bad', 'Sesi formulir kedaluwarsa. Silakan isi ulang pesanan.');
    redirect($kembali);
}
if (trim((string) ($_POST['hp_hp'] ?? '')) !== '') {
    flash_set('bad', 'Pesanan tidak dapat diproses.');
    redirect('katalog.php');
}
// Verifikasi keamanan Cloudflare Turnstile (bila diaktifkan pengelola).
$tsPesan = turnstile_periksa();
if (!$tsPesan['ok']) {
    old_set($_POST);
    flash_set('bad', (string) $tsPesan['error']);
    redirect($kembali);
}
if (!$p || $p['status'] !== 'aktif') {
    flash_set('bad', 'Produk tidak tersedia untuk dipesan.');
    redirect('katalog.php');
}
if (!produk_tersedia($p)) {
    flash_set('bad', produk_keadaan($p)[2] . '.');
    redirect($kembali);
}

$jumlah  = (int) ($_POST['jumlah'] ?? 1);
$nama    = trim(preg_replace('/\s+/', ' ', (string) ($_POST['nama'] ?? '')) ?? '');
$wa      = wa_normal((string) ($_POST['wa'] ?? ''));
$alamat  = trim((string) ($_POST['alamat'] ?? ''));
$bank    = trim((string) ($_POST['bank'] ?? ''));
$catatan = trim((string) ($_POST['catatan'] ?? ''));
$setuju  = !empty($_POST['setuju']);
$sisa    = kupon_sisa($p);
// Nomor pilihan sendiri (bila produk mengizinkan). Kosong = nomor diberikan otomatis.
$nomor   = $p['pilih_nomor'] ? array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['nomor'] ?? [])), static fn(int $n): bool => $n > 0))) : [];
if ($nomor) {
    $jumlah = count($nomor);
}
$tanya   = $p['pertanyaan'];

// Verifikasi nomor WhatsApp (OTP) bila diaktifkan pengelola. Kode yang diketik
// di formulir diperiksa di sini juga, sehingga alur tanpa JavaScript tetap jalan.
$otpGalat = '';
if (otp_aktif('pesan')) {
    if (!otp_wa_sah($wa)) {
        $otpGalat = 'Nomor WhatsApp tidak valid. Contoh: 081234567890.';
    } elseif (!otp_sesi_ok($wa, 'pesan')) {
        $kodeOtp = preg_replace('/\D+/', '', (string) ($_POST['otp_kode'] ?? '')) ?? '';
        if ($kodeOtp === '') {
            $otpGalat = 'Verifikasi nomor WhatsApp dulu: klik "Kirim kode", lalu masukkan kode OTP dari WhatsApp.';
        } else {
            $otpCek = otp_cek($wa, $kodeOtp, 'pesan');
            if (empty($otpCek['ok'])) {
                $otpGalat = 'Verifikasi WhatsApp gagal. ' . (string) $otpCek['error'];
            }
        }
    }
}

$galat = '';
if ($otpGalat !== '') {
    $galat = $otpGalat;
} elseif (!$setuju) {
    $galat = 'Centang persetujuan syarat & ketentuan kupon lebih dulu.';
} elseif (slen($nama) < 3) {
    $galat = 'Nama lengkap minimal 3 karakter.';
} elseif (slen($nama) > 60) {
    $galat = 'Nama lengkap terlalu panjang (maks 60 karakter).';
} elseif (slen($wa) < 9 || slen($wa) > 15) {
    $galat = 'Nomor WhatsApp tidak valid. Contoh: 081234567890.';
} elseif (slen($alamat) < 10) {
    $galat = 'Alamat pengiriman minimal 10 karakter (tulis sampai kota/kabupaten).';
} elseif (slen($alamat) > 240) {
    $galat = 'Alamat terlalu panjang (maks 240 karakter).';
} elseif ($jumlah < 1) {
    $galat = 'Jumlah kupon minimal 1.';
} elseif ($jumlah > $sisa) {
    $galat = 'Sisa kupon hanya ' . num($sisa) . '. Kurangi jumlah kupon yang dibeli.';
} elseif ($jumlah > BELI_KUPON_MAKS) {
    $galat = 'Maksimal ' . BELI_KUPON_MAKS . ' kupon per pesanan. Buat pesanan baru untuk kupon berikutnya.';
} elseif ($tanya['soal'] !== '' && !isset($_POST['jawaban'])) {
    $galat = 'Jawab pertanyaan undian lebih dulu.';
} else {
    $bankSah = array_map(static fn(array $b): string => $b['bank'], rekening_all());
    if (!in_array($bank, $bankSah, true)) {
        $bank = $bankSah[0] ?? 'BCA';
    }
    // Batasi pesanan beruntun dari satu sesi browser.
    start_session();
    $riwayat = is_array($_SESSION['pesanan_at'] ?? null) ? $_SESSION['pesanan_at'] : [];
    $riwayat = array_values(array_filter($riwayat, static fn($t): bool => is_int($t) && $t > time() - 1800));
    if (count($riwayat) >= 6) {
        $galat = 'Terlalu banyak pesanan dari perangkat ini dalam 30 menit. Hubungi pengelola lewat WhatsApp bila perlu bantuan.';
    }
    // Pertanyaan keterampilan: jawaban salah = tidak mendapat kupon; kesempatan dibatasi per sesi.
    if ($galat === '' && $tanya['soal'] !== '') {
        // Dihitung per sesi browser dan per nomor WhatsApp (tersimpan di database).
        $salahKe = max((int) ($_SESSION['salah_jawab'][$p['id']] ?? 0), salah_jawab_hitung($p, $wa));
        if ($salahKe >= SALAH_JAWAB_MAKS) {
            $galat = 'Kesempatan menjawab pertanyaan untuk undian ini sudah habis.';
        } elseif ((int) $_POST['jawaban'] !== (int) $tanya['jawaban']) {
            $_SESSION['salah_jawab'][$p['id']] = $salahKe + 1;
            salah_jawab_tambah($p, $wa);
            $sisaJwb = SALAH_JAWAB_MAKS - $salahKe - 1;
            $galat = 'Jawaban salah, kupon tidak diterbitkan. ' . ($sisaJwb > 0 ? 'Sisa kesempatan: ' . $sisaJwb . '.' : 'Kesempatan menjawab sudah habis.');
        }
    }
}

if ($galat !== '') {
    old_set($_POST);
    redirect($kembali . '&err=' . rawurlencode($galat));
}

$hasil = pesanan_buat([
    'produk'  => $p,
    'jumlah'  => $jumlah,
    'nama'    => $nama,
    'wa'      => $wa,
    'alamat'  => $alamat,
    'catatan' => $catatan,
    'bank'    => $bank,
    'nomor'   => $nomor,
    'token'   => tahan_token(),
]);

if (empty($hasil['ok'])) {
    old_set($_POST);
    redirect($kembali . '&err=' . rawurlencode((string) ($hasil['error'] ?? 'Pesanan gagal dibuat.')));
}

start_session();
$_SESSION['pesanan_at'][] = time();
$_SESSION['pesanan'][]    = $hasil['row']['id'];
old_clear();

flash_set('ok', 'Pesanan ' . $hasil['kode'] . ' dibuat. ' . count($hasil['row']['kupon']) . ' kupon Anda sudah dikunci — selesaikan pembayaran.');
redirect('bayar.php?kode=' . rawurlencode((string) $hasil['kode']) . '&baru=1');
