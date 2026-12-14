<?php

namespace App\Services\Similarity;

/**
 * Menelusuri MENGAPA sebuah pertanyaan dijawab / tidak dijawab chatbot.
 * Murni (tanpa database/Laravel): menerima daftar entri, membangun indeks segar tanpa cache.
 */
final class DiagnosaPencarian
{
    public function __construct(private readonly SimilarityEngine $engine)
    {
    }

    /**
     * @param  array<int,array> $entries  keluaran SimilarityService::muatEntri()
     * @return array{jumlah_entri:int,kata:list<array{kata:string,df:int,dfa:int,peran:string,jawaban_memuat:list<string>}>,hasil:array}
     */
    public function analisa(string $teks, array $entries): array
    {
        $indeks = $this->engine->siapkan($entries);
        $maks   = SimilarityEngine::MAKS_DF_JAWABAN;

        $kata = [];
        foreach (array_keys($this->engine->tokens($teks)) as $t) {
            $t   = (string) $t;
            $df  = (int) ($indeks['df'][$t] ?? 0);
            $dfa = (int) ($indeks['dfa'][$t] ?? 0);

            if ($df > 0) {
                $peran = "ada di pertanyaan/kata kunci ({$df} entri)";
            } elseif ($dfa === 0) {
                $peran = 'tidak ada di data mana pun';
            } elseif ($dfa <= $maks) {
                $peran = "PEMBEDA: khas jawaban ({$dfa} jawaban)";
            } else {
                $peran = "ada di terlalu banyak jawaban ({$dfa} > batas {$maks})";
            }

            $memuat = [];
            if ($dfa > 0) {
                foreach ($indeks['entries'] as $x) {
                    if (isset($x['a'][$t])) {
                        $memuat[] = (string) $x['p'];
                        if (count($memuat) >= 5) {
                            break;
                        }
                    }
                }
            }

            $kata[] = ['kata' => $t, 'df' => $df, 'dfa' => $dfa, 'peran' => $peran, 'jawaban_memuat' => $memuat];
        }

        return [
            'jumlah_entri' => count($entries),
            'kata'         => $kata,
            'hasil'        => $this->engine->cariDiIndeks($teks, $indeks),
        ];
    }
}
