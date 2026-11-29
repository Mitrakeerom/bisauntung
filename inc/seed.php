<?php
/**
 * Data contoh BisaUntung.com (bisa dihapus pemilik dari panel → Pengaturan).
 * Hanya dibuat oleh tools/migrasi.php pada instalasi baru (database kosong & tidak ada data lama).
 *
 * Model kupon: tiap produk punya jumlah kupon + harga per kupon.
 * Nilai produk = jumlah_kupon × harga_kupon.
 */

declare(strict_types=1);

require_once __DIR__ . '/store.php';

function seed_if_empty(): void
{
    if (settings_get('seeded') !== '') {
        return;
    }
    $kosong = (int) db_val('SELECT COUNT(*) FROM ' . t('produk')) === 0
        && (int) db_val('SELECT COUNT(*) FROM ' . t('pesanan')) === 0;
    seed_settings();
    if ($kosong) {
        seed_produk();
        seed_contoh_pesanan();
        seed_contoh_undian();
        produk_sinkron_status();
    }
    settings_set(['seeded' => date('Y-m-d H:i:s')]);
}

function seed_settings(): void
{
    $bawaan = [
        'operator'           => SITE_OPERATOR,
        'kontak_email'       => CONTACT_EMAIL_DEF,
        'kontak_wa'          => CONTACT_WA_DEF,
        'kontak_wa_display'  => CONTACT_WA_DISPLAY_DEF,
        'jam_layanan'        => 'Senin–Sabtu, 09.00–17.00 WIT',
        'rekening'           => "BCA | 0000000000 | Nama Pemilik Toko\nMandiri | 0000000000 | Nama Pemilik Toko",
        'pembayaran_catatan' => PEMBAYARAN_CATATAN_DEF,
        'admin_user'         => ADMIN_USER,
        'admin_hash'         => ADMIN_HASH,
        'badan_hukum'        => SITE_BADAN_DEF,
        'nib'                => '',
        'akta'               => '',
        'kantor'             => '',
        'izin_note'          => SITE_IZIN_NOTE_DEF,
    ];
    // Hanya isi kunci yang belum ada; pengaturan yang sudah diubah pengelola tidak ditimpa.
    $baru = array_diff_key($bawaan, settings_all());
    if ($baru) {
        settings_set($baru);
    }
}

function seed_produk(): void
{
    $now  = date('Y-m-d H:i:s');
    $rows = [
        [
            'id'           => 'p1',
            'slug'         => 'jam-tangan-kulit-klasik',
            'nama'         => 'Jam Tangan Kulit Klasik',
            'kategori'     => 'gaya',
            'hadiah'       => '',
            'ringkasan'    => 'Jam tangan mesin otomatis, tali kulit sapi asli, kaca safir. Nilai Rp 1.400.000 dibagi menjadi 10 kupon.',
            'deskripsi'    => "Jam tangan klasik dengan mesin otomatis 21 jewel, kaca safir anti gores, dan tali kulit sapi asli yang menua dengan indah.\n\nDimensi 40 mm, tahan air 50 meter, dilengkapi kotak kayu dan kartu garansi resmi 1 tahun.\n\nProduk ini dijual dengan sistem kupon: nilainya dibagi menjadi 10 kupon. Setiap kupon memegang satu nomor undian, dan saat kesepuluh kupon habis, satu pemenang diundi untuk membawa pulang jam ini.",
            'nilai'        => 1400000,
            'jumlah_kupon' => 10,
            'harga_kupon'  => 140000,
            'putaran'      => 1,
            'foto'         => 'assets/img/jam.jpg',
            'galeri'       => ['assets/img/jam.jpg'],
            'spesifikasi'  => [
                'Mesin otomatis 21 jewel, cadangan daya 42 jam',
                'Kaca safir anti gores · tahan air 50 m',
                'Tali kulit sapi asli, mudah diganti',
                'Garansi resmi 12 bulan',
            ],
            'status'       => 'aktif',
            'unggulan'     => true,
            'demo'         => true,
            'created_at'   => $now,
            'updated_at'   => $now,
        ],
        [
            'id'           => 'p2',
            'slug'         => 'smartphone-bisauntung-x1-pro',
            'nama'         => 'Smartphone BisaUntung X1 Pro',
            'kategori'     => 'gadget',
            'hadiah'       => '',
            'ringkasan'    => 'Layar AMOLED 6,7 inci, kamera 50 MP, baterai 5.000 mAh. Nilai Rp 8.900.000 dibagi menjadi 20 kupon.',
            'deskripsi'    => "Ponsel flagship dengan layar AMOLED 120 Hz, chipset 4 nm, dan kamera utama 50 MP berkemampuan optical image stabilization.\n\nPenyimpanan 256 GB, pengisian cepat 67 W, dan pembaruan sistem 3 tahun.\n\nProduk ini dijual dengan sistem kupon: nilainya dibagi menjadi 20 kupon. Saat seluruh kupon habis, produk otomatis ditutup dan pemenang diundi.",
            'nilai'        => 8900000,
            'jumlah_kupon' => 20,
            'harga_kupon'  => 445000,
            'putaran'      => 1,
            'foto'         => 'assets/img/ponsel.jpg',
            'galeri'       => ['assets/img/ponsel.jpg'],
            'spesifikasi'  => [
                'Layar AMOLED 6,7 inci 120 Hz',
                'Kamera 50 MP + ultrawide 12 MP',
                'Penyimpanan 256 GB · RAM 12 GB',
                'Baterai 5.000 mAh, isi cepat 67 W',
            ],
            'status'       => 'aktif',
            'unggulan'     => false,
            'demo'         => true,
            'created_at'   => $now,
            'updated_at'   => $now,
        ],
        [
            'id'           => 'p3',
            'slug'         => 'headphone-studio-nirkabel',
            'nama'         => 'Headphone Studio Nirkabel',
            'kategori'     => 'kamera',
            'hadiah'       => '',
            'ringkasan'    => 'Headphone over-ear driver 40 mm dengan peredam bising aktif. Nilai Rp 2.750.000 dibagi menjadi 10 kupon.',
            'deskripsi'    => "Headphone studio over-ear dengan driver 40 mm, peredam bising aktif, dan bantalan protein leather yang nyaman dipakai berjam-jam.\n\nTahan hingga 40 jam pemakaian, mendukung kodek aptX HD, dilengkapi hard case.\n\nDijual dengan sistem kupon: nilai produk dibagi menjadi 10 kupon, satu kupon satu nomor undian.",
            'nilai'        => 2750000,
            'jumlah_kupon' => 10,
            'harga_kupon'  => 275000,
            'putaran'      => 1,
            'foto'         => 'assets/img/headphone.jpg',
            'galeri'       => ['assets/img/headphone.jpg'],
            'spesifikasi'  => [
                'Driver 40 mm, respons 10 Hz–40 kHz',
                'Peredam bising aktif 3 tingkat',
                'Baterai hingga 40 jam',
                'Hard case + kabel USB-C',
            ],
            'status'       => 'aktif',
            'unggulan'     => false,
            'demo'         => true,
            'created_at'   => $now,
            'updated_at'   => $now,
        ],
        [
            'id'           => 'p4',
            'slug'         => 'tas-kulit-sapi-garut',
            'nama'         => 'Tas Kulit Sapi Garut',
            'kategori'     => 'gaya',
            'hadiah'       => '',
            'ringkasan'    => 'Tas kerja kulit sapi asli jahitan tangan, ruang laptop 14 inci. Nilai Rp 1.250.000 dibagi menjadi 10 kupon.',
            'deskripsi'    => "Tas kerja kulit sapi asli dengan jahitan tangan, lapisan kain kanvas, dan lima kantong dalam.\n\nMuat laptop 14 inci, dokumen A4, dan botol minum. Kulit akan menggelap indah seiring pemakaian.\n\nDijual dengan sistem kupon: nilai produk dibagi menjadi 10 kupon.",
            'nilai'        => 1250000,
            'jumlah_kupon' => 10,
            'harga_kupon'  => 125000,
            'putaran'      => 1,
            'foto'         => 'assets/img/tas.jpg',
            'galeri'       => ['assets/img/tas.jpg'],
            'spesifikasi'  => [
                'Kulit sapi asli full grain',
                'Jahitan tangan, tepi dibakar rapi',
                'Ruang laptop hingga 14 inci',
                'Dimensi 40 × 30 × 10 cm',
            ],
            'status'       => 'aktif',
            'unggulan'     => false,
            'demo'         => true,
            'created_at'   => $now,
            'updated_at'   => $now,
        ],
        [
            'id'           => 'p5',
            'slug'         => 'kamera-mirrorless-24mp',
            'nama'         => 'Kamera Mirrorless 24 MP',
            'kategori'     => 'kamera',
            'hadiah'       => '',
            'ringkasan'    => 'Body mirrorless 24 MP dengan lensa kit 18–55 mm. Nilai Rp 12.500.000 dibagi menjadi 25 kupon.',
            'deskripsi'    => "Kamera mirrorless sensor APS-C 24 MP dengan autofokus fase deteksi 425 titik dan perekaman video 4K 30 fps.\n\nSudah termasuk lensa kit 18–55 mm, dua baterai, dan tas kamera.\n\nDijual dengan sistem kupon: nilai produk dibagi menjadi 25 kupon.",
            'nilai'        => 12500000,
            'jumlah_kupon' => 25,
            'harga_kupon'  => 500000,
            'putaran'      => 1,
            'foto'         => 'assets/img/kamera.jpg',
            'galeri'       => ['assets/img/kamera.jpg'],
            'spesifikasi'  => [
                'Sensor APS-C 24 MP',
                'Video 4K 30 fps',
                'Lensa kit 18–55 mm stabilizer',
                'Termasuk tas & baterai cadangan',
            ],
            'status'       => 'aktif',
            'unggulan'     => false,
            'demo'         => true,
            'created_at'   => $now,
            'updated_at'   => $now,
        ],
        [
            'id'           => 'p6',
            'slug'         => 'sepeda-lipat-premium',
            'nama'         => 'Sepeda Lipat Premium 20 inci',
            'kategori'     => 'kendaraan',
            'hadiah'       => '',
            'ringkasan'    => 'Sepeda lipat rangka aluminium 20 inci, 9 kecepatan. Nilai Rp 4.900.000 dibagi menjadi 14 kupon.',
            'deskripsi'    => "Sepeda lipat dengan rangka aluminium 6061, 9 kecepatan, rem cakram hidrolik, dan lipatan tengah yang ringkas.\n\nBobot 11,8 kg, cocok untuk perjalanan dalam kota dan dibawa di bagasi kendaraan.\n\nDijual dengan sistem kupon: nilai produk dibagi menjadi 14 kupon. Putaran pertama sudah diundi, kini putaran kedua dibuka.",
            'nilai'        => 4900000,
            'jumlah_kupon' => 14,
            'harga_kupon'  => 350000,
            'putaran'      => 2,
            'foto'         => 'assets/img/sepeda.jpg',
            'galeri'       => ['assets/img/sepeda.jpg'],
            'spesifikasi'  => [
                'Rangka aluminium 6061, 20 inci',
                '9 kecepatan, rem cakram hidrolik',
                'Bobot 11,8 kg',
                'Lengkung lipat di tengah',
            ],
            'status'       => 'aktif',
            'unggulan'     => false,
            'demo'         => true,
            'created_at'   => $now,
            'updated_at'   => $now,
        ],
        [
            'id'           => 'p7',
            'slug'         => 'kopi-arabika-gayo-1kg',
            'nama'         => 'Kopi Arabika Gayo 1 kg',
            'kategori'     => 'lainnya',
            'hadiah'       => '',
            'ringkasan'    => 'Paket 4 bungkus arabika Gayo sangrai medium. Nilai Rp 640.000 dibagi menjadi 8 kupon — kupon paling ringan.',
            'deskripsi'    => "Arabika Gayo dataran tinggi, disangrai medium, dengan catatan rasa cokelat dan jeruk.\n\nPaket berisi 4 bungkus @250 gram dengan katup satu arah agar kesegaran terjaga.\n\nDijual dengan sistem kupon: nilai produk dibagi menjadi 8 kupon, cocok untuk mencoba dengan modal kecil.",
            'nilai'        => 640000,
            'jumlah_kupon' => 8,
            'harga_kupon'  => 80000,
            'putaran'      => 1,
            'foto'         => 'assets/img/kopi.jpg',
            'galeri'       => ['assets/img/kopi.jpg'],
            'spesifikasi'  => [
                '100% arabika Gayo, Aceh',
                'Sangrai medium, 4 × 250 gram',
                'Catatan rasa cokelat & jeruk',
                'Kemasan berkatup satu arah',
            ],
            'status'       => 'aktif',
            'unggulan'     => false,
            'demo'         => true,
            'created_at'   => $now,
            'updated_at'   => $now,
        ],
    ];
    foreach (array_values($rows) as $i => $r) {
        produk_tulis(produk_normalize($r), $i);
    }
    produk_all(true);
}

/** Pesanan contoh: sebagian kupon terisi, satu produk sudah habis (siap diundi). */
function seed_contoh_pesanan(): void
{
    $defs = [
        // [produk, jumlah kupon, nama, wa, alamat, status, jam lalu]
        ['p1', 3, 'Rahmat Hidayat',   '081234567101', 'Jl. Merdeka 12, Jayapura',              'dibayar',  30],
        ['p1', 2, 'Siti Nurhaliza',   '081234567102', 'Perumahan Arcadia Blok C4, Sentani',    'menunggu', 6],
        ['p2', 8, 'Andreas Wenda',    '081234567103', 'Jl. Raya Abepura 45, Jayapura',         'dibayar',  72],
        ['p2', 7, 'Yuliana Mote',     '081234567105', 'Jl. Bhayangkara 8, Sentani',            'dibayar',  60],
        ['p2', 5, 'Hendrik Sawo',     '081234567106', 'Jl. Trans Irian Km 3, Arso',            'dibayar',  48],
        ['p3', 3, 'Maria Kogoya',     '081234567104', 'Jl. Yos Sudarso 8, Wamena',             'dikirim',  26],
        ['p7', 3, 'Yohana Wamu',      '081234567107', 'Jl. Kemiri 21, Elelim',                 'dibayar',  20],
        ['p7', 2, 'Petrus Tabuni',    '081234567108', 'Jl. Diponegoro 5, Waris',               'menunggu', 3],
    ];

    $urut = 0;
    foreach ($defs as [$pid, $jml, $nama, $wa, $alamat, $status, $jam]) {
        $p = produk_get($pid);
        if (!$p) {
            continue;
        }
        $urut++;
        $sisa = (int) $p['jumlah_kupon'] - kupon_terjual($p);
        $jml  = max(1, min($jml, $sisa));
        $nomor = kupon_ambil($p, $jml);
        $created = date('Y-m-d H:i:s', time() - $jam * 3600);
        $row = [
            'id'            => 'o_demo' . $urut,
            'kode'          => KODE_PREFIX . '-' . date('ym', strtotime($created)) . '-' . str_pad((string) $urut, 4, '0', STR_PAD_LEFT),
            'produk_id'     => $p['id'],
            'produk_nama'   => $p['nama'],
            'produk_slug'   => $p['slug'],
            'putaran'       => (int) $p['putaran'],
            'hadiah'        => (string) ($p['hadiah'] !== '' ? $p['hadiah'] : $p['nama']),
            'nilai_produk'  => (int) $p['nilai'],
            'jumlah_kupon'  => $jml,
            'harga_kupon'   => (int) $p['harga_kupon'],
            'total'         => $jml * (int) $p['harga_kupon'],
            'kupon'         => $nomor,
            'nama'          => $nama,
            'wa'            => $wa,
            'alamat'        => $alamat,
            'catatan'       => '',
            'bank'          => 'BCA',
            'bukti'         => '',
            'status'        => $status,
            'catatan_admin' => '',
            'resi'          => $status === 'dikirim' ? 'JNE-0099887766' : '',
            'created_at'    => $created,
            'verified_at'   => $status === 'menunggu' ? '' : date('Y-m-d H:i:s', strtotime($created) + 1800),
            'demo'          => true,
        ];
        pesanan_tulis_baru(pesanan_normalize($row));
        // Wajib: nomor kupon contoh dialokasikan dari data terbaru, kalau tidak
        // setiap baris akan mulai dari nomor 1 dan saling bertabrakan.
        pesanan_all(true);
    }
}

/** Satu hasil undian contoh (putaran 1 sepeda) supaya halaman pemenang tidak kosong. */
function seed_contoh_undian(): void
{
    $p = produk_get('p6');
    if (!$p) {
        return;
    }
    undian_tulis_baru([
        'id'             => 'u_demo01',
        'produk_id'      => $p['id'],
        'produk_slug'    => $p['slug'],
        'produk_nama'    => $p['nama'],
        'putaran'        => 1,
        'hadiah'         => $p['nama'],
        'kupon'          => 9,
        'jumlah_peserta' => 5,
        'jumlah_kupon'   => 14,
        'pemenang_nama'  => 'Yohanes Petrus',
        'pemenang_wa'    => '081234567199',
        'pemenang_kota'  => 'Sentani, Jayapura',
        'order_kode'     => KODE_PREFIX . '-DEMO-0009',
        'tanggal'        => date('Y-m-d H:i:s', time() - 6 * 86400),
        'demo'           => true,
    ]);
    undian_all(true);
}
