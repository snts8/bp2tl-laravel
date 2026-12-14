<?php

/*
|--------------------------------------------------------------------------
| Pengaturan khusus aplikasi BP2TL
|--------------------------------------------------------------------------
|
| Batas permintaan per menit (rate limiting). Aplikasi lama TIDAK punya
| pembatasan sama sekali (README lama: "belum ada"). Nilai di bawah cukup
| longgar untuk pemakaian normal; naikkan lewat .env jika banyak pengunjung
| berbagi satu alamat IP (mis. jaringan kampus/kantor).
|
*/

return [

    'throttle' => [
        'login'   => (int) env('BP2TL_THROTTLE_LOGIN', 5),     // per (username + IP)
        'ajukan'  => (int) env('BP2TL_THROTTLE_AJUKAN', 10),   // per IP
        'chatbot' => (int) env('BP2TL_THROTTLE_CHATBOT', 40),  // per IP
        'lacak'   => (int) env('BP2TL_THROTTLE_LACAK', 30),    // per IP
    ],
    'csv_delimiter'        => env('BP2TL_CSV_DELIMITER', ';'),

    /*
    | Kategori (klaster) chatbot. Urutannya = urutan tombol di chatbot & pilihan di
    | dashboard admin. Samakan dengan pilihan kategori di form pengajuan (kecuali
    | "Pengaduan Layanan" yang tidak masuk basis pengetahuan chatbot).
    */
    'kategori_chatbot' => ['Diklat Pelaut', 'Diklat Fungsional', 'Informasi Umum', 'Lainnya'],

    /*
    | Kata kunci untuk perintah `php artisan bp2tl:kategorikan-faq` yang MENEBAK kategori
    | data latih lama. Ini tebakan sederhana: periksa hasilnya (--dry-run) sebelum disimpan.
    | "Lainnya" sengaja tidak punya aturan (dipilih manual).
    */
    'kategori_kata_kunci' => [
        'Diklat Pelaut' => [
            'pelaut', 'nautika', 'teknika', 'atkt', 'ankapin', 'antd', 'oru', 'rating', 'gmdss',
            'bst', 'basic safety training', 'stcw', 'buku pelaut', 'mualim', 'nakhoda', 'perwira',
            'kamar mesin', 'sertifikat keahlian', 'sertifikat keterampilan', 'coc', 'cop',
            'diklat pelaut', 'simulator', 'ijazah pelaut', 'seafarer',
        ],
        'Diklat Fungsional' => [
            'fungsional', 'teknis fungsional', 'diklat teknis', 'syahbandar', 'kesyahbandaran', 'pandu',
            'pemanduan', 'pemeriksa', 'inspektur', 'pengawas', 'auditor', 'ppns', 'penyidik',
            'jabatan fungsional', 'angka kredit', 'widyaiswara', 'lsp', 'sertifikasi profesi',
        ],
        'Informasi Umum' => [
            'kepala balai', 'alamat', 'lokasi', 'jam operasional', 'jam layanan', 'jam kerja', 'kontak',
            'telepon', 'telp', 'email', 'website', 'media sosial', 'instagram', 'visi', 'misi',
            'sejarah', 'struktur organisasi', 'profil', 'tugas', 'fungsi', 'sekretaris', 'asrama',
            'fasilitas', 'bp2tl',
        ],
    ],
    'faq_impor_maks_baris' => (int) env('BP2TL_FAQ_IMPOR_MAKS_BARIS', 2000),

];