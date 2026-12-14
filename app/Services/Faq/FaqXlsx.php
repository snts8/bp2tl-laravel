<?php

namespace Tests\Unit;

use App\Services\Faq\FaqCsv;
use App\Services\Faq\FaqXlsx;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Ekspor Excel data latih chatbot: ditulis rapi, dan bisa dibaca kembali tanpa kehilangan isi. */
class FaqXlsxTest extends TestCase
{
    private function ekspor(array $rows): string
    {
        return (new FaqXlsx())->buatFile($rows);
    }

    public function test_hasil_ekspor_bisa_diimpor_kembali_dengan_isi_yang_sama(): void
    {
        $jawabanPanjang = "BP2TL Jakarta menyelenggarakan fungsi:\n· Penyusunan rencana & program;\n\n· Sertifikasi \"profesi\"; 'ok' <b>";
        $path = $this->ekspor([
            ['pertanyaan' => 'Apa fungsi BP2TL?', 'jawaban' => $jawabanPanjang, 'kata_kunci' => 'fungsi; tugas', 'kategori' => 'Informasi Umum'],
            ['pertanyaan' => '=SUM(1+1) rumus?',  'jawaban' => '+62 812 é ü',     'kata_kunci' => null],
        ]);

        try {
            $hasil = (new FaqCsv())->dariRecords((new FaqXlsx())->baca($path));
        } finally {
            unlink($path);
        }

        $this->assertTrue($hasil['punya_kata_kunci']);
        $this->assertCount(2, $hasil['baris']);
        $this->assertSame($jawabanPanjang, $hasil['baris'][0]['jawaban']);
        $this->assertSame('fungsi; tugas', $hasil['baris'][0]['kata_kunci']);
        $this->assertTrue($hasil['punya_kategori']);
        $this->assertSame('Informasi Umum', $hasil['baris'][0]['kategori']);
        $this->assertSame('', $hasil['baris'][1]['kategori']);
        $this->assertSame('=SUM(1+1) rumus?', $hasil['baris'][1]['pertanyaan']); // tidak diberi awalan '
        $this->assertSame(2, $hasil['baris'][0]['no']);
    }

    public function test_data_kosong_tetap_menghasilkan_template_dengan_nama_kolom(): void
    {
        $path = $this->ekspor([]);
        try {
            $records = (new FaqXlsx())->baca($path);
        } finally {
            unlink($path);
        }

        $this->assertSame(['pertanyaan', 'jawaban', 'kata_kunci', 'kategori'], $records[0]);
        $this->assertCount(1, $records);
    }

    public function test_karakter_kontrol_dibuang_dan_sel_dipotong_di_batas_excel(): void
    {
        $path = $this->ekspor([['pertanyaan' => "a\x01b", 'jawaban' => str_repeat('x', 40000), 'kata_kunci' => '']]);
        try {
            $records = (new FaqXlsx())->baca($path);
        } finally {
            unlink($path);
        }

        $this->assertSame('ab', $records[1][0]);
        $this->assertSame(32767, mb_strlen($records[1][1]));
    }

    public function test_file_bukan_xlsx_ditolak_dengan_pesan_jelas(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bad');
        file_put_contents($path, "PK\x03\x04 ini bukan zip yang sah");

        try {
            $this->expectException(InvalidArgumentException::class);
            (new FaqXlsx())->baca($path);
        } finally {
            unlink($path);
        }
    }
}