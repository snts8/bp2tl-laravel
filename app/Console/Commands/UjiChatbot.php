<?php

namespace App\Console\Commands;

use App\Services\Similarity\DiagnosaPencarian;
use App\Services\Similarity\SimilarityService;
use Illuminate\Console\Command;

/**
 * Menelusuri mengapa chatbot menjawab / tidak menjawab sebuah pertanyaan.
 *
 *   php artisan bp2tl:uji-chatbot "siapa ibu untari"
 *   php artisan bp2tl:uji-chatbot "siapa ibu untari" --kategori="Informasi Umum"
 */
class UjiChatbot extends Command
{
    protected $signature = 'bp2tl:uji-chatbot
        {pertanyaan : Pertanyaan yang ingin diuji}
        {--kategori= : Topik pilihan pengunjung (opsional)}';

    protected $description = 'Menelusuri mengapa chatbot menjawab atau tidak menjawab sebuah pertanyaan';

    public function handle(DiagnosaPencarian $diagnosa, SimilarityService $service): int
    {
        $teks = (string) $this->argument('pertanyaan');
        $d    = $diagnosa->analisa($teks, $service->muatEntri());

        $this->info('Pertanyaan  : ' . $teks);
        $this->info('Basis data  : ' . $d['jumlah_entri'] . ' entri (data latih + jawaban tiket)');
        $this->newLine();

        $baris = [];
        foreach ($d['kata'] as $k) {
            $baris[] = [$k['kata'], $k['peran']];
        }
        $this->table(['Kata dari pertanyaan', 'Perannya di data Anda'], $baris ?: [['(tidak ada kata bermakna)', 'pertanyaan hanya berisi kata umum']]);

        foreach ($d['kata'] as $k) {
            if ($k['jawaban_memuat'] !== []) {
                $this->line('Jawaban yang memuat "' . $k['kata'] . '" (pertanyaan induknya):');
                foreach ($k['jawaban_memuat'] as $p) {
                    $this->line('   - ' . $p);
                }
            }
        }

        $h = $d['hasil'];
        $this->newLine();
        $this->line('Hasil pencarian SEGAR (tanpa cache): status=' . $h['status']
            . ', skor=' . round($h['skor'], 2)
            . ', lewat_jawaban=' . (($h['via_jawaban'] ?? false) ? 'ya' : 'tidak')
            . ', pertanyaan=' . ($h['pertanyaan'] ?? '-'));

        $kategori = (string) $this->option('kategori');
        $c = $service->cariSerupa($teks, $kategori !== '' ? $kategori : null);
        $this->line('Hasil lewat layanan chatbot (pakai cache): status=' . $c['status']
            . ', skor=' . round($c['skor'], 2)
            . ', pertanyaan=' . ($c['pertanyaan'] ?? '-'));

        if ($c['status'] !== $h['status']) {
            $this->newLine();
            $this->warn('Hasilnya berbeda: cache chatbot masih usang. Jalankan: php artisan cache:clear');
        }

        return self::SUCCESS;
    }
}
