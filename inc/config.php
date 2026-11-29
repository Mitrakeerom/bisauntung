<?php
/**
 * BisaUntung.com — konfigurasi situs.
 * Toko produk dengan sistem kupon berhadiah: kupon habis → diundi.
 * Penyelenggara & pemilik: CV. Zawannaja Berkah Sukses.
 */

declare(strict_types=1);

/**
 * Zona waktu resmi penyelenggara: WIT (Asia/Jayapura, UTC+9).
 * Semua jadwal undian, batas bayar, dan cap waktu disimpan memakai zona ini,
 * tidak bergantung pada date.timezone di php.ini server.
 */
const ZONA_WAKTU = 'Asia/Jayapura';
date_default_timezone_set(ZONA_WAKTU);

/**
 * Beacon acak publik eksternal untuk undian (drand / League of Entropy, jaringan "quicknet").
 *
 * Nomor pemenang dihitung dari seed rahasia + nilai acak publik yang terbit SETELAH daftar
 * peserta dikunci. Putaran beacon yang dipakai dikunci otomatis saat undian pertama dijalankan,
 * dan saat dikunci nilainya belum terbit — jadi penyelenggara tidak bisa memilih hasil.
 * Hasilnya bisa diperiksa siapa saja di https://api.drand.sh/public/<putaran>.
 */
const BEACON_AKTIF    = true;
const BEACON_JARINGAN = 'quicknet';
const BEACON_ENDPOINT = [
    'https://api.drand.sh',
    'https://api2.drand.sh',
    'https://api3.drand.sh',
];
const BEACON_TIMEOUT  = 8;  // detik per permintaan HTTP
const BEACON_PERIODE  = 30; // detik per putaran beacon drand (endpoint publik)
const BEACON_TUNGGU   = 35; // detik menunggu putaran beacon terbit (sedikit di atas satu periode)

const SITE_NAME = 'BisaUntung.com';
const SITE_SUB  = 'Kupon Berhadiah';
const SITE_TAG  = 'Satu produk dibagi menjadi beberapa kupon. Kupon habis, undian dibuka — satu pemenang membawa pulang produknya.';
const SITE_DESC = 'BisaUntung.com menjual produk pilihan dengan sistem kupon: nilai produk dibagi menjadi beberapa kupon, satu kupon satu nomor undian. Begitu kupon habis, produk otomatis ditutup dan satu pemenang diundi.';

/**
 * Penyelenggara resmi situs & pemilik undian.
 * Nilai ini bisa diubah dari panel → Pengaturan (badan hukum, NIB, akta, izin).
 */
const SITE_OPERATOR          = 'CV. Zawannaja Berkah Sukses';
const SITE_BADAN_DEF         = 'CV. Zawannaja Berkah Sukses';
const SITE_BADAN_SINGKAT_DEF = 'CV. Zawannaja Berkah Sukses';
const SITE_KANTOR_DEF        = '';
const SITE_NIB_DEF           = '';
const SITE_AKTA_DEF          = '';
const SITE_IZIN_NOTE_DEF     = 'Seluruh perizinan yang dipersyaratkan telah dipenuhi oleh penyelenggara, termasuk perizinan usaha dan penyelenggaraan undian berhadiah.';

const CONTACT_EMAIL_DEF      = 'halo@aurum.id';
const CONTACT_WA_DEF         = '6281200000000';
const CONTACT_WA_DISPLAY_DEF = '0812-0000-0000';

// Kredensial pengelola bawaan (bisa diganti di panel → Pengaturan).
// Hash: php -r "echo password_hash('PasswordBaru', PASSWORD_DEFAULT);"
const ADMIN_USER = 'admin';
const ADMIN_HASH = '$2y$10$tHvym1GQZW4u72xvwcmOnuSNeFnRv4MUEy2NwKv6aSLoFShcEABUa'; // password bawaan (lihat AGENTS.md)

/** Kategori produk (slug => [nama, ikon]). */
const KATEGORI = [
    'gadget'     => ['Gadget & Ponsel', 'phone'],
    'komputer'   => ['Komputer & Laptop', 'laptop'],
    'kamera'     => ['Kamera & Audio', 'camera'],
    'perhiasan'  => ['Perhiasan & Logam Mulia', 'gem'],
    'kendaraan'  => ['Kendaraan', 'bike'],
    'gaya'       => ['Jam & Gaya Hidup', 'watch'],
    'lainnya'    => ['Lain-lain', 'gift'],
];

/** Status pesanan (kode => [label, warna]). */
const STATUS_PESANAN = [
    'menunggu' => ['Menunggu pembayaran', 'wait'],
    'dibayar'  => ['Pembayaran sah', 'ok'],
    'dikirim'  => ['Dikirim', 'ship'],
    'selesai'  => ['Selesai', 'done'],
    'refund'   => ['Dana dikembalikan', 'refund'],
    'ditolak'  => ['Ditolak', 'bad'],
];

/** Status yang nomor undiannya ikut diundi. */
const STATUS_SAH = ['dibayar', 'dikirim', 'selesai'];

/**
 * Status yang nomor kuponnya TIDAK sedang dipakai (nomor bisa dialokasikan lagi).
 * "refund" = dana sudah dikembalikan, jadi kuponnya tidak boleh ikut undian.
 */
const STATUS_BEBAS_KUPON = ['ditolak', 'refund'];

/** Sistem kupon: nilai produk dibagi menjadi N kupon, 1 kupon = 1 nomor undian. */
const JUMLAH_KUPON_DEF = 10;   // jumlah kupon bawaan per produk
const KUPON_MAKS       = 5000;  // batas wajar jumlah kupon satu produk
const BELI_KUPON_MAKS  = 10;    // maksimal kupon yang bisa dibeli sekali pesan
const BATAS_BAYAR_JAM  = 24;

/**
 * OTP WhatsApp lewat gateway Fonnte (verifikasi nomor pembeli).
 * Pengaturan aktif/tidak dan token perangkat ada di panel → Pengaturan.
 */
const OTP_PANJANG       = 6;   // jumlah digit kode
const OTP_BERLAKU_MENIT = 5;   // masa berlaku satu kode
const OTP_JEDA_DETIK    = 60;  // jeda sebelum boleh kirim ulang ke nomor yang sama
const OTP_MAKS_PER_JAM  = 5;   // batas kirim per nomor per jam
const OTP_MAKS_IP_JAM   = 15;  // batas kirim per alamat IP per jam
const OTP_MAKS_COBA     = 5;   // batas percobaan menebak satu kode
const OTP_SESI_MENIT    = 30;  // lama nomor dianggap terverifikasi pada sesi

/** Awalan kode pesanan BisaUntung: BU-<bulan><tahun>-0001 */
const KODE_PREFIX = 'BU';

/** Status produk. "siap-undi" diisi otomatis saat seluruh kupon habis. */
const STATUS_PRODUK = [
    'aktif'     => 'Dibuka — kupon tersedia',
    'siap-undi' => 'Kupon habis — siap diundi',
    'selesai'   => 'Ditutup / selesai',
    'gagal'     => 'Gagal — kupon minimum tidak tercapai',
    'draf'      => 'Draf (belum tampil)',
];

/** Status yang boleh dipilih pengelola di form produk ("siap-undi" & "gagal" diatur sistem). */
const STATUS_PRODUK_FORM = ['aktif', 'selesai', 'draf'];
const TAHAN_PER_IP       = 20; // nomor yang boleh ditahan satu alamat IP per produk

/** Sistem undian (giveaway). */
const PEMENANG_MAKS    = 20;  // batas pemenang per putaran
const TAHAN_MENIT      = 15;  // lama nomor pilihan ditahan selama mengisi formulir
const SALAH_JAWAB_MAKS = 3;   // kesempatan menjawab pertanyaan per produk per sesi
const CRON_JEDA_DETIK  = 60;  // proses otomatis berjalan paling sering sekali per menit

/** Rekening bawaan — WAJIB diganti pemilik lewat panel. */
const REKENING_DEF = [
    ['bank' => 'BCA', 'nomor' => '0000000000', 'nama' => 'Nama Pemilik Toko'],
];

const PEMBAYARAN_CATATAN_DEF = 'Tulis kode pesanan pada berita transfer. Setelah mengunggah bukti, pembayaran diperiksa pengelola maksimal 1×24 jam pada hari kerja.';
