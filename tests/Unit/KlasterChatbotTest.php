<?php

namespace Tests\Unit;

use App\Services\Faq\PenebakKategori;
use App\Services\Similarity\SimilarityEngine;
use PHPUnit\Framework\TestCase;

/** Pencarian per kategori (klaster) + indeks ter-cache harus memberi hasil yang sama dengan pencarian biasa. */
class KlasterChatbotTest extends TestCase
{
    private function basis(): array
    {
        $e = fn (string $p, string $j, string $kat, string $kk = '') => ['code' => null, 'p' => $p, 'j' => $j, 'kk' => $kk, 'o' => 'admin1', 'kat' => $kat];

        return [
            $e('syarat mengikuti diklat ATKT nautika', 'Syarat ATKT: ijazah, medical check up.', 'Diklat Pelaut'),
            $e('biaya diklat ANKAPIN', 'Biaya ANKAPIN sesuai tarif PNBP.', 'Diklat Pelaut'),
            $e('syarat diklat teknis fungsional syahbandar', 'Syarat syahbandar: SK jabatan.', 'Diklat Fungsional'),
            $e('siapakah kepala balai', 'Kepala Balai saat ini adalah Capt. X.', 'Informasi Umum'),
            $e('alamat BP2TL Jakarta', 'Jl. Contoh No. 1, Jakarta.', 'Informasi Umum'),
            $e('apa itu LSP', 'Lembaga Sertifikasi Profesi.', 'Lainnya'),
        ];
    }

    public function test_indeks_memberi_hasil_sama_dengan_pencarian_biasa(): void
    {
        $engine = new SimilarityEngine();
        $basis  = $this->basis();
        $indeks = $engine->siapkan($basis);

        foreach (['syarat diklat atkt', 'biaya ankapin', 'siapa kepala balai', 'alamat balai', 'cuaca hari ini'] as $q) {
            $a = $engine->cari($q, $basis);
            $b = $engine->cariDiIndeks($q, $indeks);
            $this->assertSame($a['status'], $b['status']);
            $this->assertSame($a['skor'], $b['skor']);
            $this->assertSame($a['pertanyaan'], $b['pertanyaan']);
        }
    }

    public function test_indeks_tetap_utuh_setelah_disimpan_ke_cache(): void
    {
        $indeks = (new SimilarityEngine())->siapkan($this->basis());

        $this->assertTrue(unserialize(serialize($indeks)) === $indeks);
    }

    public function test_pencarian_dibatasi_pada_kandidat_klaster(): void
    {
        $engine = new SimilarityEngine();
        $indeks = $engine->siapkan($this->basis());
        $pelaut = [0, 1]; // dua entri "Diklat Pelaut"

        $dalam = $engine->cariDiIndeks('syarat diklat atkt', $indeks, $pelaut);
        $this->assertSame('match', $dalam['status']);
        $this->assertSame('syarat mengikuti diklat ATKT nautika', $dalam['pertanyaan']);

        // Pertanyaan umum tidak boleh "menemukan" jawaban dari klaster yang salah...
        $luar = $engine->cariDiIndeks('siapa kepala balai', $indeks, $pelaut);
        $this->assertTrue($luar['status'] !== 'match');

        // ...tetapi tetap ketemu bila dicari di semua data (inilah cadangan di SimilarityService).
        $semua = $engine->cariDiIndeks('siapa kepala balai', $indeks);
        $this->assertSame('match', $semua['status']);
        $this->assertSame('siapakah kepala balai', $semua['pertanyaan']);
    }

    public function test_penebak_kategori_memilih_kategori_dengan_kata_kunci_terbanyak(): void
    {
        $penebak = new PenebakKategori([
            'Diklat Pelaut'     => ['atkt', 'nautika', 'buku pelaut', 'oru'],
            'Diklat Fungsional' => ['fungsional', 'syahbandar', 'pandu'],
            'Informasi Umum'    => ['kepala balai', 'alamat'],
        ]);

        $this->assertSame('Diklat Pelaut', $penebak->tebak('Syarat diklat ATKT nautika'));
        $this->assertSame('Diklat Fungsional', $penebak->tebak('Diklat teknis fungsional syahbandar'));
        $this->assertSame('Informasi Umum', $penebak->tebak('Siapakah Kepala Balai?'));
        // kata utuh: "oru" tidak boleh cocok dengan "koruptor"
        $this->assertSame(null, $penebak->tebak('Apakah ada koruptor di sini'));
        // tidak yakin -> null (dibiarkan kosong)
        $this->assertSame(null, $penebak->tebak('Bagaimana cuaca hari ini'));
        // jawaban saja (bobot 1 per kata) belum cukup untuk menebak
        $this->assertSame(null, $penebak->tebak('Info lengkap', '', 'tersedia untuk atkt'));
    }
}
