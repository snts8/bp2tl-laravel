<?php

namespace Tests\Unit;

use App\Services\Similarity\SimilarityEngine;
use PHPUnit\Framework\TestCase;

/** Pertanyaan terbalik: kata khas jawaban (mis. nama orang) harus menemukan jawaban yang memuatnya. */
class PencarianJawabanTest extends TestCase
{
    private function basis(): array
    {
        $e = fn (string $p, string $j) => ['code' => null, 'p' => $p, 'j' => $j, 'kk' => '', 'o' => 'admin', 'kat' => null];

        return [
            $e('Siapa Kepala Seksi Sarana dan Prasarana BP2TL?', 'Ibu Untari Ratna Ika Setyaningsih S.SI.T., M.M.TR.'),
            $e('Siapa Kepala Balai BP2TL?', 'Capt. Contoh Nama, M.M.'),
            $e('Siapa Kepala Seksi Program dan Evaluasi?', 'Bapak Budi Santoso, S.E.'),
            $e('Apa syarat diklat ATKT?', 'Ijazah, medical check up, pas foto.'),
            $e('Di mana alamat BP2TL?', 'Jl. Contoh No. 1 Jakarta. Jakarta Utara.'),
        ];
    }

    public function test_nama_orang_di_jawaban_menemukan_jawabannya(): void
    {
        $engine = new SimilarityEngine();

        foreach (['siapa ibu untari', 'ibu untari siapa', 'untari'] as $q) {
            $r = $engine->cari($q, $this->basis());
            $this->assertSame('match', $r['status']);
            $this->assertSame('Siapa Kepala Seksi Sarana dan Prasarana BP2TL?', $r['pertanyaan']);
            $this->assertTrue($r['via_jawaban']);
        }

        $r = $engine->cari('siapa bapak budi santoso', $this->basis());
        $this->assertSame('Bapak Budi Santoso, S.E.', $r['jawaban']);
    }

    public function test_pertanyaan_biasa_tidak_lewat_jalur_jawaban(): void
    {
        $r = (new SimilarityEngine())->cari('siapa kepala balai', $this->basis());

        $this->assertSame('match', $r['status']);
        $this->assertSame('Capt. Contoh Nama, M.M.', $r['jawaban']);
        $this->assertSame(false, $r['via_jawaban']);
    }

    public function test_kata_umum_di_banyak_jawaban_atau_tidak_dikenal_tetap_tidak_menjawab(): void
    {
        $engine = new SimilarityEngine();

        // "jakarta" ada di jawaban tapi bukan kata pembeda yang khas; "cuaca" tidak ada di mana pun
        $this->assertSame('none', $engine->cari('cuaca hari ini', $this->basis())['status']);
        $this->assertSame('none', $engine->cari('siapa ibu zulaikha', $this->basis())['status']);
    }

    public function test_jalur_jawaban_hanya_cadangan_dan_tidak_mengalahkan_pertanyaan_yang_sudah_cocok(): void
    {
        $basis = $this->basis();
        // sebuah jawaban kebetulan memuat kata "sekarang"
        $basis[] = ['code' => null, 'p' => 'Kapan kantor buka?', 'j' => 'Kantor buka sekarang hingga pukul 16.00.', 'kk' => '', 'o' => null, 'kat' => null];

        $r = (new SimilarityEngine())->cari('siapa kepala balai sekarang', $basis);

        $this->assertSame('match', $r['status']);
        $this->assertSame('Capt. Contoh Nama, M.M.', $r['jawaban']);
        $this->assertSame(false, $r['via_jawaban']);
    }

    public function test_dua_jawaban_dengan_nama_sama_tidak_memilih_sembarang(): void
    {
        $basis = $this->basis();
        $basis[] = ['code' => null, 'p' => 'Siapa pejabat sebelumnya di seksi sarana?', 'j' => 'Ibu Untari yang lama telah pindah tugas.', 'kk' => '', 'o' => null, 'kat' => null];

        $r = (new SimilarityEngine())->cari('untari', $basis);

        // dua jawaban berbeda sama-sama memuat nama itu: tidak boleh dijawab seolah pasti
        $this->assertSame('saran', $r['status']);
        $this->assertCount(2, $r['saran']);
    }
}
