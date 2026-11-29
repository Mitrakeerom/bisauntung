<?php
/**
 * BisaUntung.com — template pesan WhatsApp.
 *
 * Pengelola dapat mengubah isi pesan dari panel (menu WhatsApp → Template
 * pesan). Setiap template memakai penanda seperti {kode} yang diganti nilai
 * sebenarnya saat pesan disusun. Bila kolom template dikosongkan, teks bawaan
 * di bawah yang dipakai sehingga sistem tidak pernah kehilangan pesan.
 */

declare(strict_types=1);

const TPL_BAWAAN = [
    'otp' => "{situs}\nKode OTP Anda: {kode_otp}\nBerlaku {menit} menit untuk {perkara}.\nJangan bagikan kode ini kepada siapa pun.",

    'pesanan_buat' => "{situs}\nPesanan {kode} dibuat.\n{produk} — {jumlah} kupon (No. {kupon})\nTotal: {total}\nBayar sebelum {batas} ke {rekening}.\nInstruksi & unggah bukti: {tautan}",

    'dibayar' => "{situs}\nPembayaran pesanan {kode} sudah diverifikasi. {jumlah} kupon Anda sah dan ikut undian {produk}.\nDetail: {tautan}",

    'dikirim' => "{situs}\nPesanan {kode} sedang dikirim.{baris_resi}\nLacak: {tautan}",

    'selesai' => "{situs}\nPesanan {kode} selesai. Terima kasih telah berbelanja di {situs}.",

    'ditolak' => "{situs}\nPesanan {kode} ditolak.{baris_catatan}\nHubungi pengelola bila perlu bantuan: {wa_admin}",

    'refund' => "{situs}\nDana pesanan {kode} sudah dikembalikan.{baris_catatan}\nKupon pesanan ini tidak ikut undian. Hubungi pengelola bila dana belum diterima: {wa_admin}\nDetail: {tautan}",

    'dibatalkan' => "{situs}\nPesanan {kode} dibatalkan otomatis karena belum ada pembayaran dalam {jam} jam.\nKupon yang sempat dikunci sudah dilepas. Silakan pesan ulang bila masih berminat.",

    'pemenang' => "{situs}\nSelamat! Kupon No. {kupon} pada undian {produk} memenangkan {hadiah}.\nPengelola akan menghubungi Anda untuk pengiriman hadiah. Kode pesanan: {kode}\nLihat: {tautan}",

    'admin_bukti' => "{situs}\nBukti transfer diunggah untuk pesanan {kode} ({nama}, {wa}).\nPeriksa: {tautan}",
];

/** Keterangan tiap template untuk panel: label, penjelasan, dan penandanya. */
const TPL_INFO = [
    'otp' => [
        'label'  => 'Kode OTP',
        'ket'    => 'Dikirim saat pembeli meminta kode verifikasi di checkout atau lacak pesanan.',
        'pakai'  => ['kode_otp', 'menit', 'perkara'],
    ],
    'pesanan_buat' => [
        'label'  => 'Pesanan dibuat',
        'ket'    => 'Dikirim begitu pesanan tersimpan, berisi instruksi pembayaran.',
        'pakai'  => ['kode', 'produk', 'jumlah', 'kupon', 'total', 'batas', 'rekening', 'tautan'],
    ],
    'dibayar' => [
        'label'  => 'Pembayaran diverifikasi',
        'ket'    => 'Dikirim setelah pengelola memverifikasi bukti transfer.',
        'pakai'  => ['kode', 'produk', 'jumlah', 'tautan'],
    ],
    'dikirim' => [
        'label'  => 'Pesanan dikirim',
        'ket'    => 'Dikirim saat status pesanan menjadi "dikirim". {baris_resi} berisi nomor resi, atau kosong bila belum diisi.',
        'pakai'  => ['kode', 'resi', 'baris_resi', 'tautan'],
    ],
    'selesai' => [
        'label'  => 'Pesanan selesai',
        'ket'    => 'Dikirim saat pesanan ditandai selesai.',
        'pakai'  => ['kode', 'tautan'],
    ],
    'ditolak' => [
        'label'  => 'Pembayaran ditolak',
        'ket'    => 'Dikirim saat bukti transfer ditolak. {baris_catatan} berisi keterangan pengelola, atau kosong.',
        'pakai'  => ['kode', 'catatan', 'baris_catatan', 'wa_admin'],
    ],
    'refund' => [
        'label'  => 'Dana dikembalikan',
        'ket'    => 'Dikirim saat status pesanan diubah ke "Dana dikembalikan". {baris_catatan} berisi keterangan pengelola, atau kosong.',
        'pakai'  => ['kode', 'catatan', 'baris_catatan', 'wa_admin', 'tautan'],
    ],
    'dibatalkan' => [
        'label'  => 'Dibatalkan otomatis',
        'ket'    => 'Dikirim saat pesanan lewat batas bayar dan dibatalkan sistem.',
        'pakai'  => ['kode', 'jam'],
    ],
    'pemenang' => [
        'label'  => 'Pemenang undian',
        'ket'    => 'Dikirim ke pemenang setelah undian diundi.',
        'pakai'  => ['kupon', 'produk', 'hadiah', 'kode', 'tautan'],
    ],
    'admin_bukti' => [
        'label'  => 'Pemberitahuan pengelola',
        'ket'    => 'Dikirim ke nomor pengelola saat pembeli mengunggah bukti transfer.',
        'pakai'  => ['kode', 'nama', 'wa', 'tautan'],
    ],
];

/** Teks bawaan satu template. */
function tpl_bawaan(string $kunci): string
{
    return (string) (TPL_BAWAAN[$kunci] ?? '');
}

/** Teks yang dipakai sekarang: simpanan pengelola, atau teks bawaan. */
function tpl_teks(string $kunci): string
{
    $isi = trim(settings_get('tpl_' . $kunci));
    return $isi !== '' ? $isi : tpl_bawaan($kunci);
}

/**
 * Susun pesan dari template, mengganti penanda {nama} dengan nilainya.
 *
 * @param array<string,string|int> $data nilai penanda
 */
function tpl_isi(string $kunci, array $data): string
{
    $data['situs'] = SITE_NAME;
    $cari  = [];
    $ganti = [];
    foreach ($data as $k => $v) {
        $cari[]  = '{' . $k . '}';
        $ganti[] = (string) $v;
    }
    return trim(str_replace($cari, $ganti, tpl_teks($kunci)));
}

/** Semua template dalam bentuk [kunci => teks], untuk formulir panel. */
function tpl_semua(): array
{
    $out = [];
    foreach (array_keys(TPL_BAWAAN) as $k) {
        $out[$k] = tpl_teks($k);
    }
    return $out;
}