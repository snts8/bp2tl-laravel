<?php

namespace App\Services\Faq;

/**
 * Menebak kategori sebuah data latih dari kata-katanya (aturan sederhana, BUKAN AI).
 *
 * Skor tiap kategori = (jumlah kata kunci yang muncul di pertanyaan/kata kunci data × 3)
 *                    + (jumlah kata kunci yang muncul di jawaban × 1).
 * Kategori dipilih bila skor tertinggi minimal AMBANG_SKOR dan lebih tinggi dari runner-up;
 * selain itu hasilnya null (dibiarkan belum dikategorikan, lebih baik daripada salah tebak).
 *
 * Kelas ini murni (tanpa database/Laravel) agar mudah diuji.
 */
final class PenebakKategori
{
    public const AMBANG_SKOR = 3;

    /** @param array<string,list<string>> $aturan  [nama kategori => daftar kata kunci] */
    public function __construct(private readonly array $aturan)
    {
    }

    public function tebak(string $pertanyaan, string $kataKunci = '', string $jawaban = ''): ?string
    {
        $inti = $this->normal($pertanyaan . ' ' . $kataKunci);
        $isi  = $this->normal($jawaban);

        $skor = [];
        foreach ($this->aturan as $kategori => $daftar) {
            $s = 0;
            foreach ($daftar as $kata) {
                $kata = $this->normal((string) $kata);
                if ($kata === '') {
                    continue;
                }
                if ($this->memuat($inti, $kata)) {
                    $s += 3;
                }
                if ($this->memuat($isi, $kata)) {
                    $s += 1;
                }
            }
            $skor[$kategori] = $s;
        }

        arsort($skor);
        $kunci = array_keys($skor);
        $nilai = array_values($skor);

        if ($nilai === [] || $nilai[0] < self::AMBANG_SKOR) {
            return null;
        }
        if (isset($nilai[1]) && $nilai[1] === $nilai[0]) {
            return null; // seri: tidak yakin
        }

        return (string) $kunci[0];
    }

    private function normal(string $teks): string
    {
        $teks = mb_strtolower($teks, 'UTF-8');

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $teks) ?? $teks);
    }

    /** Kata/frasa utuh (bukan potongan kata), mis. "oru" tidak cocok dengan "koruptor". */
    private function memuat(string $teks, string $kata): bool
    {
        return $teks !== '' && str_contains(' ' . $teks . ' ', ' ' . $kata . ' ');
    }
}
