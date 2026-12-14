<?php

namespace Tests\Unit;

use App\Services\Similarity\DiagnosaPencarian;
use App\Services\Similarity\SimilarityEngine;
use PHPUnit\Framework\TestCase;

class DiagnosaPencarianTest extends TestCase
{
    private function basis(): array
    {
        $e = fn (string $p, string $j) => ['code' => null, 'p' => $p, 'j' => $j, 'kk' => '', 'o' => 'admin', 'kat' => null];

        return [
            $e('Siapa Kepala Seksi Sarana dan Prasarana BP2TL?', 'Ibu Untari Ratna Ika Setyaningsih S.SI.T., M.M.TR.'),
            $e('Siapa Kepala Balai BP2TL?', 'Capt. Contoh Nama, M.M.'),
        ];
    }

    public function test_menjelaskan_peran_tiap_kata_dan_hasilnya(): void
    {
        $d = (new DiagnosaPencarian(new SimilarityEngine()))->analisa('siapa ibu untari', $this->basis());
        $per = [];
        foreach ($d['kata'] as $k) {
            $per[$k['kata']] = $k['peran'];
        }

        $this->assertSame(2, $d['jumlah_entri']);
        $this->assertTrue(str_starts_with($per['untari'], 'PEMBEDA'));
        $this->assertTrue(str_starts_with($per['siapa'], 'ada di pertanyaan'));
        $this->assertSame('match', $d['hasil']['status']);
        $this->assertSame(['Siapa Kepala Seksi Sarana dan Prasarana BP2TL?'], $d['kata'][1]['jawaban_memuat']);
    }

    public function test_kata_yang_tidak_ada_di_data_dilaporkan(): void
    {
        $d = (new DiagnosaPencarian(new SimilarityEngine()))->analisa('siapa ibu zulaikha', $this->basis());

        $this->assertSame('tidak ada di data mana pun', $d['kata'][1]['peran']);
        $this->assertSame('none', $d['hasil']['status']);
    }
}
