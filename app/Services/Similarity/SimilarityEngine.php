<?php

namespace App\Services\Similarity;

/**
 * Mesin pencocok pertanyaan serupa — port 1:1 dari api/similarity.php lama.
 *
 * Kelas ini MURNI (tidak menyentuh database/Laravel) sehingga mudah diuji:
 * ia menerima daftar entri pengetahuan dan mengembalikan hasil pencocokan.
 * Pemuatan entri dari database ada di SimilarityService.
 *
 * Cara menilai kemiripan (bukan sekadar "ada satu kata yang sama"):
 *  - Kalimat dipecah jadi kata kunci; kata umum dibuang, sinonim disamakan.
 *  - Tiap kata dibobot: kata langka (mis. nama diklat "oru") jauh lebih
 *    bernilai daripada kata umum ("diklat", "biaya").
 *  - Salah ketik ringan pada kata panjang ditoleransi (Levenshtein).
 *  - Dua jawaban berbeda dengan skor nyaris sama = ambigu -> tawarkan pilihan.
 *
 * PENTING — jangan menambahkan `declare(strict_types=1)` di file ini.
 * Kunci array PHP yang berupa angka ("2026", "1") otomatis menjadi int; kode
 * ini mengandalkan koersi longgar (string <-> int) agar sama persis dengan
 * perilaku aplikasi lama.
 *
 * Hasil cari():
 *   status 'match' : ada pertanyaan yang cukup serupa -> pakai jawabannya
 *   status 'saran' : mirip sebagian/ambigu -> tampilkan pilihan pertanyaan
 *   status 'none'  : tidak ada yang serupa
 */
final class SimilarityEngine
{
    public const AMBANG_COCOK   = 0.70; // skor minimal untuk dianggap "pertanyaan yang sama"
    public const AMBANG_SARAN   = 0.45; // skor minimal untuk ditawarkan sebagai saran
    public const SELISIH_AMBIGU = 0.06; // selisih skor terlalu tipis = ambigu
    public const MAKS_DF_JAWABAN = 3;   // kata "khas jawaban" (mis. nama orang) dianggap pembeda bila ada di <= 3 jawaban
    public const SKOR_JAWABAN    = 0.74; // skor dasar bila kata pembeda ditemukan di jawaban (lihat skorJawaban)
    public const BOBOT_ASING    = 0.30; // pengali bobot untuk kata yang tidak ada di database mana pun

    /** @var array<string,int>|null */
    private static ?array $stopwords = null;

    /** @var array<string,string>|null */
    private static ?array $synonyms = null;

    /** @return array<string,int> */
    public static function stopwords(): array
    {
        if (self::$stopwords === null) {
            self::$stopwords = array_flip([
            'ada', 'adalah', 'admin', 'agar', 'akan', 'aku', 'apa', 'apakah',
            'atau', 'bagaimana', 'banget', 'bantu', 'bantuannya', 'bapak', 'belum', 'berapaan',
            'berpa', 'bgmn', 'bisa', 'bisakah', 'brp', 'bu', 'cara', 'dalam',
            'dan', 'dari', 'deh', 'dengan', 'dgn', 'di', 'dong', 'gimana',
            'hai', 'halo', 'harus', 'ibu', 'info', 'informasi', 'ingin', 'ini',
            'itu', 'jika', 'juga', 'kah', 'kak', 'kalau', 'kasih', 'ke',
            'kok', 'lah', 'lalu', 'lewat', 'makasih', 'malam', 'masih', 'mau',
            'melalui', 'min', 'minta', 'mohon', 'nih', 'nya', 'oleh', 'pada',
            'pagi', 'pak', 'para', 'perlu', 'saja', 'saya', 'sebagai', 'sebuah',
            'sekali', 'selamat', 'siang', 'sih', 'sore', 'suatu', 'sudah', 'supaya',
            'tdk', 'tentang', 'terima', 'tidak', 'tolong', 'tsb', 'untuk', 'utk',
            'via', 'ya', 'yaa', 'yang', 'yg',
            // kata pengantar/basa-basi yang tidak menentukan topik pertanyaan
            'assalamualaikum', 'bertanya', 'ditanyakan', 'hallo', 'kepo', 'mengenai',
            'menanyakan', 'mengetahui', 'ketahui', 'mo', 'nanya', 'nanyain', 'penasaran',
            'pengen', 'pengin', 'perihal', 'permisi', 'pertanyaan', 'pingin', 'seputar',
            'sebenarnya', 'sebetulnya', 'soal', 'tahu', 'tanya', 'tanyakan', 'terkait',
            'waalaikumsalam'
            ]);
        }

        return self::$stopwords;
    }

    /** @return array<string,string> */
    public static function synonyms(): array
    {
        if (self::$synonyms === null) {
            self::$synonyms = [
            'harga' => 'biaya', 'tarif' => 'biaya', 'ongkos' => 'biaya',
            'bayar' => 'bayar', 'membayar' => 'bayar', 'pembayaran' => 'bayar',
            'pembayarannya' => 'bayar', 'persyaratan' => 'syarat', 'persyaratannya' => 'syarat',
            'syaratnya' => 'syarat', 'mendaftar' => 'daftar', 'pendaftaran' => 'daftar',
            'registrasi' => 'daftar', 'mendaftarkan' => 'daftar', 'pelatihan' => 'diklat',
            'kursus' => 'diklat', 'pendidikan' => 'diklat', 'daring' => 'online',
            'luring' => 'offline', 'dikat' => 'diklat', 'diklat' => 'diklat',
            'lokasi' => 'kantor', 'alamat' => 'kantor', 'biayanya' => 'biaya',
            'hargany' => 'biaya', 'hargaya' => 'biaya'
            ];
        }

        return self::$synonyms;
    }

    /**
     * Memecah teks menjadi himpunan kata kunci: [kata => true].
     *
     * @return array<int|string,bool>
     */
    public function tokens(string $teks): array
    {
        $teks  = mb_strtolower($teks, 'UTF-8');
        $words = preg_split('/[^\p{L}\p{N}]+/u', $teks, -1, PREG_SPLIT_NO_EMPTY);
        if ($words === false) {
            return [];
        }

        $stop = self::stopwords();
        $syn  = self::synonyms();
        $out  = [];
        foreach ($words as $w) {
            $w = (string) $w;
            if (isset($syn[$w])) {
                $w = $syn[$w];
            }
            if (isset($stop[$w])) {
                continue;
            }
            $out[$w] = true;
        }

        return $out;
    }

    /** Bobot kata: makin jarang muncul di database, makin besar. */
    private function bobot(array $df, int $n, $kata): float
    {
        $d = $df[$kata] ?? 0;
        if ($d < 1) {
            // Kata yang tidak muncul di pertanyaan/kata kunci mana pun tidak bisa
            // membedakan satu entri dari yang lain (biasanya basa-basi atau salah
            // ketik). Bobot penuh akan menenggelamkan kata kunci yang sebenarnya.
            return log(1 + $n) * self::BOBOT_ASING;
        }

        return log(1 + $n / $d);
    }

    /**
     * Cari kata di $himpunan yang mirip $kata (salah ketik ringan).
     * Hanya untuk kata huruf saja & panjang >= 5, supaya kode seperti
     * "att" vs "ant" atau "1x" vs "2x" tidak dianggap sama.
     */
    private function kataMirip(string $kata, array $himpunan): ?string
    {
        $len = mb_strlen($kata, 'UTF-8');
        if ($len < 5 || !preg_match('/^\p{L}+$/u', $kata)) {
            return null;
        }
        $batas = $len < 9 ? 1 : 2;
        foreach ($himpunan as $c => $_) {
            $c = (string) $c;
            if (!preg_match('/^\p{L}+$/u', $c)) {
                continue;
            }
            if (abs(mb_strlen($c, 'UTF-8') - $len) > $batas) {
                continue;
            }
            if (levenshtein($kata, $c) <= $batas) {
                return $c;
            }
        }

        return null;
    }

    /**
     * Skor kemiripan 0..1 antara kata-kata pertanyaan pengguna ($qt) dan satu entri.
     */
    private function skor(array $qt, array &$x, array $df, int $n): float
    {
        $num    = 0.0;
        $den    = 0.0;
        $cocokE = [];

        foreach ($qt as $t => $_) {
            $t   = (string) $t;
            $wt  = $this->bobot($df, $n, $t);
            $den += $wt;
            $c   = 0.0;

            if (isset($x['q'][$t])) {
                $c = 1.0;
                $cocokE[$t] = true;
            } else {
                $f = $this->kataMirip($t, $x['q']);
                if ($f !== null) {
                    $c = 0.9;
                    $cocokE[$f] = true;
                } elseif (isset($x['k'][$t])) {
                    $c = 0.8;
                } else {
                    if ($x['a'] === null) {
                        $x['a'] = $this->tokens($x['j']); // dihitung hanya kalau perlu
                    }
                    if (isset($x['a'][$t])) {
                        $c = 0.45;
                    }
                }
            }
            $num += $wt * $c;
        }

        $cq = $den > 0 ? $num / $den : 0.0;

        $de = 0.0;
        foreach ($x['q'] as $e => $_) {
            $de += $this->bobot($df, $n, (string) $e);
        }
        $ne = 0.0;
        foreach ($cocokE as $e => $_) {
            $ne += $this->bobot($df, $n, (string) $e);
        }
        $ce = $de > 0 ? $ne / $de : 0.0;

        return $cq * (0.55 + 0.45 * $ce);
    }

    /**
     * Menyiapkan INDEKS pencarian: memecah kata tiap entri + menghitung sebaran kata (df).
     * Bagian ini yang paling berat, jadi hasilnya dirancang untuk di-cache (lihat SimilarityService)
     * dan dipakai berulang oleh cariDiIndeks() tanpa mengolah ulang seluruh database.
     *
     * @param  array<int,array{code:?string,p:string,j:string,kk:string}>  $entries
     * @return array{entries:array<int,array>,df:array<string,int>,dfa:array<string,int>,n:int}
     */
    public function siapkan(array $entries): array
    {
        $df  = [];
        $dfa = []; // berapa jawaban yang memuat tiap kata
        foreach ($entries as $i => $x) {
            $q = $this->tokens($x['p']);
            $k = $this->tokens($x['kk']);
            $a = $this->tokens($x['j']);
            $entries[$i]['q'] = $q;
            $entries[$i]['k'] = $k;
            $entries[$i]['a'] = $a; // kata dalam jawaban (petunjuk lemah, atau kata pembeda bila khas)
            foreach ($q + $k as $kata => $_) {
                $df[$kata] = ($df[$kata] ?? 0) + 1;
            }
            foreach ($a as $kata => $_) {
                $dfa[$kata] = ($dfa[$kata] ?? 0) + 1;
            }
        }

        return ['entries' => $entries, 'df' => $df, 'dfa' => $dfa, 'n' => count($entries)];
    }

    /**
     * Cari pertanyaan yang serupa di seluruh basis pengetahuan.
     *
     * @param  array<int,array{code:?string,p:string,j:string,kk:string}>  $entries
     *         p = pertanyaan, j = jawaban, kk = kata kunci, code = kode tiket (null untuk data latih),
     *         o = username admin penjawab/pelatih (opsional)
     * @return array{status:string,skor:float,pertanyaan:?string,jawaban:?string,code:?string,oleh:?string,saran:array,saran_detail:array}
     */
    public function cari(string $teks, array $entries): array
    {
        if ($this->tokens($teks) === [] || $entries === []) {
            return $this->hasilKosong();
        }

        return $this->cariDiIndeks($teks, $this->siapkan($entries));
    }

    /**
     * Mencari di indeks hasil siapkan().
     *
     * $kandidat (opsional) = daftar kunci entri yang boleh dinilai (mis. satu kategori/klaster).
     * Bobot kata tetap dihitung dari SELURUH indeks, sehingga skornya sebanding dengan pencarian
     * ke semua data dan ambang (AMBANG_COCOK dsb.) tetap berlaku sama.
     *
     * @param  array{entries:array<int,array>,df:array<string,int>,dfa?:array<string,int>,n:int}  $indeks
     * @param  list<int>|null  $kandidat
     */
    public function cariDiIndeks(string $teks, array $indeks, ?array $kandidat = null): array
    {
        $hasil = $this->hasilKosong();

        $qt = $this->tokens($teks);
        if (!$qt) {
            return $hasil;
        }

        $entries = $indeks['entries'];
        $df      = $indeks['df'];
        $dfa     = $indeks['dfa'] ?? [];
        $n       = $indeks['n'];
        if ($n === 0) {
            return $hasil;
        }

        // Kata "khas jawaban": tidak ada di pertanyaan/kata kunci mana pun, tetapi ada di (sedikit) jawaban,
        // mis. nama orang. Memungkinkan pertanyaan terbalik: "siapa ibu untari" -> jawaban yang memuat nama itu.
        $pembeda = [];
        foreach ($qt as $t => $_) {
            $t = (string) $t;
            if (($df[$t] ?? 0) === 0 && isset($dfa[$t]) && $dfa[$t] <= self::MAKS_DF_JAWABAN) {
                $pembeda[$t] = true;
            }
        }

        // --- nilai entri kandidat (atau semua) lewat kemiripan pertanyaan/kata kunci ---
        $skor = [];
        foreach ($kandidat ?? array_keys($entries) as $i) {
            if (!isset($entries[$i])) {
                continue;
            }
            $skor[$i] = $this->skor($qt, $entries[$i], $df, $n);
        }

        // --- cadangan: cari lewat isi JAWABAN, HANYA bila tak ada pertanyaan yang sudah cocok baik ---
        // (pertanyaan yang sebelumnya sudah cocok tidak pernah berubah hasilnya oleh jalur ini)
        $lewatJ = []; // entri yang skor akhirnya berasal dari jalur jawaban
        if ($pembeda && ($skor === [] || max($skor) < self::AMBANG_COCOK)) {
            foreach ($skor as $i => $s) {
                $sj = $this->skorJawaban($qt, $pembeda, $entries[$i], $df, $n);
                if ($sj > $s) {
                    $skor[$i]   = $sj;
                    $lewatJ[$i] = true;
                }
            }
        }
        arsort($skor);
        $urut = array_slice($skor, 0, 8, true); // [indeks => skor], skor terbesar dulu

        $idxTerbaik  = null;
        $skorTerbaik = 0.0;
        foreach ($urut as $i => $s) {
            $idxTerbaik  = $i;
            $skorTerbaik = $s;
            break;
        }
        if ($idxTerbaik === null || $skorTerbaik < self::AMBANG_SARAN) {
            return $hasil;
        }

        $terbaik = $entries[$idxTerbaik];

        // pesaing terdekat yang jawabannya BERBEDA (kalau terlalu dekat = ambigu)
        $pesaing = null;
        foreach ($urut as $i => $s) {
            if ($i === $idxTerbaik) {
                continue;
            }
            if ($entries[$i]['j'] !== $terbaik['j']) {
                $pesaing = $s;
                break;
            }
        }
        $ambigu = $pesaing !== null
            && ($skorTerbaik - $pesaing) < self::SELISIH_AMBIGU
            && $skorTerbaik < 0.97;

        $hasil['skor'] = $skorTerbaik;

        if ($skorTerbaik >= self::AMBANG_COCOK && !$ambigu) {
            $hasil['status']     = 'match';
            $hasil['pertanyaan'] = $terbaik['p'];
            $hasil['jawaban']    = $terbaik['j'];
            $hasil['code']       = $terbaik['code'];
            $hasil['oleh']       = $terbaik['o'] ?? null;
            $hasil['via_jawaban'] = isset($lewatJ[$idxTerbaik]);

            return $hasil;
        }

        // saran: sampai 3 pertanyaan berbeda yang cukup mirip
        $sudah = [];
        foreach ($urut as $i => $s) {
            if ($s < self::AMBANG_SARAN || count($hasil['saran']) >= 3) {
                break;
            }
            $teksSaran = $entries[$i]['p'];
            if (isset($sudah[$teksSaran])) {
                continue;
            }
            $sudah[$teksSaran]       = true;
            $hasil['saran'][]        = $teksSaran;
            $hasil['saran_detail'][] = ['pertanyaan' => $teksSaran, 'jawaban' => $entries[$i]['j'], 'oleh' => $entries[$i]['o'] ?? null];
        }
        $hasil['status'] = 'saran';

        return $hasil;
    }

    /**
     * Skor untuk pertanyaan terbalik: semua kata pembeda (khas jawaban) harus ada di jawaban entri ini.
     * Skor dasar SKOR_JAWABAN (langsung dianggap cocok), naik sampai 0.90 bila kata lainnya
     * (mis. "siapa") juga ada di pertanyaan entri. Entri yang jawabannya tak memuat semua kata pembeda -> 0.
     *
     * @param array<string,mixed> $qt
     * @param array<string,bool>  $pembeda
     */
    private function skorJawaban(array $qt, array $pembeda, array $x, array $df, int $n): float
    {
        foreach ($pembeda as $t => $_) {
            if (!isset($x['a'][$t])) {
                return 0.0;
            }
        }

        $lain = 0.0;
        $kena = 0.0;
        foreach ($qt as $t => $_) {
            $t = (string) $t;
            if (isset($pembeda[$t])) {
                continue;
            }
            $w     = $this->bobot($df, $n, $t);
            $lain += $w;
            if (isset($x['q'][$t])) {
                $kena += $w;
            }
        }

        return self::SKOR_JAWABAN + ($lain > 0 ? 0.16 * ($kena / $lain) : 0.0);
    }

    private function hasilKosong(): array
    {
        return [
            'status'       => 'none',
            'skor'         => 0.0,
            'pertanyaan'   => null,
            'jawaban'      => null,
            'code'         => null,
            'oleh'         => null, // username admin yang menjawab/melatih entri ini (bisa null)
            'via_jawaban'  => false, // true = ditemukan lewat isi JAWABAN (mis. nama orang), bukan lewat pertanyaannya
            'saran'        => [],
            'saran_detail' => [], // sama dengan 'saran' tapi lengkap dengan jawabannya
        ];
    }
}