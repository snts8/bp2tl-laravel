<?php

namespace App\Services\Similarity;

use App\Models\ChatbotFaq;
use App\Models\PertanyaanHistory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Memuat basis pengetahuan dari database lalu menyerahkannya ke SimilarityEngine.
 *
 * Sumber pengetahuan:
 *  1) chatbot_faq        : data latih chatbot (hasil impor + input manual admin)
 *  2) pertanyaan_history : salinan permanen tiket yang SUDAH dijawab admin
 *     (kecuali "Pengaduan Layanan"). Diisi saat admin menjawab, ikut terhapus saat
 *     admin menghapus satu tiket, tetapi TIDAK terhapus saat Super Admin hapus massal.
 *
 * Supaya ringan, ada dua lapis penghematan:
 *  - INDEKS (kata tiap entri + sebaran kata) dibangun sekali lalu di-cache; dibuang otomatis
 *    saat admin mengubah data (lupakanCache()), dan kedaluwarsa sendiri tiap CACHE_TTL detik.
 *  - KLASTER = kategori. Bila pengunjung memilih topik (mis. "Diklat Pelaut"), pencarian
 *    dilakukan di entri kategori itu dulu. Bila belum ada yang cocok, otomatis mencari
 *    ke SEMUA data, jadi jawaban tidak hilang hanya karena salah kategori.
 *
 * Urutan entri (chatbot_faq dulu berurut id, lalu history berurut code) sengaja
 * dibuat eksplisit karena menentukan hasil saat dua entri berskor sama.
 */
class SimilarityService
{
    public const CACHE_KEY = 'bp2tl.indeks_chatbot.v2'; // naikkan versi bila bentuk indeks berubah
    public const CACHE_TTL = 600; // detik; jaring pengaman bila ada perubahan data yang terlewat

    public function __construct(private readonly SimilarityEngine $engine)
    {
    }

    // ------------------------------------------------------------------
    //  Pencarian
    // ------------------------------------------------------------------

    /**
     * @param  ?string  $kategori  topik yang dipilih pengunjung (opsional)
     * @return array{status:string,skor:float,pertanyaan:?string,jawaban:?string,code:?string,oleh:?string,saran:array,saran_detail:array,klaster:?string}
     */
    public function cariSerupa(string $teks, ?string $kategori = null): array
    {
        // Kalimat yang isinya hanya kata umum/basa-basi: tak perlu membaca database.
        if ($this->engine->tokens($teks) === []) {
            return $this->engine->cari($teks, []) + ['klaster' => null];
        }

        $indeks   = $this->indeks();
        $kategori = self::kategoriKanonik($kategori);

        if ($kategori !== null) {
            $kandidat = $this->kunciKategori($indeks, $kategori);
            if ($kandidat !== []) {
                $hasil = $this->engine->cariDiIndeks($teks, $indeks, $kandidat);
                if ($hasil['status'] === 'match') {
                    return $hasil + ['klaster' => $kategori];
                }
            }
        }

        // Tanpa topik, atau belum ada yang cocok di topiknya -> cari ke semua data.
        return $this->engine->cariDiIndeks($teks, $indeks) + ['klaster' => null];
    }

    // ------------------------------------------------------------------
    //  Kategori
    // ------------------------------------------------------------------

    /** @return list<string> */
    public static function daftarKategori(): array
    {
        return array_values(array_map('strval', (array) config('bp2tl.kategori_chatbot', [])));
    }

    /** Nama kategori baku (huruf besar/kecil disamakan dengan config), atau null bila tidak dikenal. */
    public static function kategoriKanonik(?string $nama): ?string
    {
        $nama = trim((string) $nama);
        if ($nama === '') {
            return null;
        }
        foreach (self::daftarKategori() as $k) {
            if (mb_strtolower($k, 'UTF-8') === mb_strtolower($nama, 'UTF-8')) {
                return $k;
            }
        }

        return null;
    }

    /**
     * Daftar topik untuk tombol di chatbot + jumlah entri tiap topik.
     *
     * @return list<array{nama:string,jumlah:int}>
     */
    public function ringkasKategori(): array
    {
        $hitung = [];
        foreach ($this->indeks()['entries'] as $x) {
            $k = $x['kat'] ?? null;
            if ($k !== null) {
                $hitung[$k] = ($hitung[$k] ?? 0) + 1;
            }
        }

        $hasil = [];
        foreach (self::daftarKategori() as $nama) {
            $hasil[] = ['nama' => $nama, 'jumlah' => (int) ($hitung[$nama] ?? 0)];
        }

        return $hasil;
    }

    /**
     * Beberapa contoh pertanyaan dari satu topik (untuk tombol pilihan setelah topik diklik).
     *
     * @return list<string>
     */
    public function contohPertanyaan(string $kategori, int $maks = 6): array
    {
        $indeks = $this->indeks();
        $contoh = [];
        $sudah  = [];

        // Data latih (code null) lebih dulu, lalu tiket yang pernah dijawab.
        foreach ($this->kunciKategori($indeks, $kategori) as $i) {
            $p = trim((string) $indeks['entries'][$i]['p']);
            $k = mb_strtolower($p, 'UTF-8');
            if ($p === '' || mb_strlen($p, 'UTF-8') > 110 || isset($sudah[$k])) {
                continue;
            }
            $sudah[$k] = true;
            $contoh[]  = $p;
            if (count($contoh) >= $maks) {
                break;
            }
        }

        return $contoh;
    }

    /** @return list<int> */
    private function kunciKategori(array $indeks, string $kategori): array
    {
        $kunci = [];
        foreach ($indeks['entries'] as $i => $x) {
            if (($x['kat'] ?? null) === $kategori) {
                $kunci[] = $i;
            }
        }

        return $kunci;
    }

    // ------------------------------------------------------------------
    //  Indeks & cache
    // ------------------------------------------------------------------

    /** Buang indeks ter-cache. Panggil setiap kali data latih / jawaban tiket berubah. */
    public static function lupakanCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array{entries:array<int,array>,df:array<string,int>,n:int} */
    private function indeks(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, fn () => $this->bangunIndeks());
        } catch (Throwable $e) {
            // Cache bermasalah tidak boleh mematikan chatbot: bangun langsung dari database.
            report($e);

            return $this->bangunIndeks();
        }
    }

    private function bangunIndeks(): array
    {
        return $this->engine->siapkan($this->muatEntri());
    }

    /**
     * @return array<int,array{code:?string,p:string,j:string,kk:string,o:?string,kat:?string}>
     */
    public function muatEntri(): array
    {
        $entries = [];

        // Kolom `kategori` baru ada setelah migrasi; jangan sampai chatbot mati bila belum dimigrasi.
        $punyaKategori = Schema::hasColumn('chatbot_faq', 'kategori');
        $kolom = ['pertanyaan', 'jawaban', 'kata_kunci', 'dilatih_oleh'];
        if ($punyaKategori) {
            $kolom[] = 'kategori';
        }

        $faq = ChatbotFaq::query()->toBase()->orderBy('id')->get($kolom);
        foreach ($faq as $r) {
            $entries[] = [
                'code' => null,
                'p'    => (string) $r->pertanyaan,
                'j'    => (string) $r->jawaban,
                'kk'   => (string) ($r->kata_kunci ?? ''),
                'o'    => $r->dilatih_oleh,
                'kat'  => $punyaKategori ? self::kategoriKanonik($r->kategori) : null,
            ];
        }

        // Sumber tiket = pertanyaan_history (bukan tabel pertanyaan), supaya otak chatbot
        // tetap utuh walau Super Admin mengosongkan seluruh tabel tiket.
        $tiket = PertanyaanHistory::query()->toBase()
            ->whereNotNull('jawaban')
            ->where('jawaban', '<>', '')
            ->orderBy('code')
            ->get(['code', 'pertanyaan', 'jawaban', 'dijawab_oleh', 'kategori']);
        foreach ($tiket as $r) {
            $entries[] = [
                'code' => (string) $r->code,
                'p'    => (string) $r->pertanyaan,
                'j'    => (string) $r->jawaban,
                'kk'   => '',
                'o'    => $r->dijawab_oleh,
                'kat'  => self::kategoriKanonik($r->kategori),
            ];
        }

        return $entries;
    }
}