<?php

namespace App\Console\Commands;

use App\Models\ChatbotFaq;
use App\Services\Faq\PenebakKategori;
use App\Services\Similarity\SimilarityService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Memberi kategori (klaster) pada data latih chatbot yang belum punya kategori.
 *
 *   php artisan bp2tl:kategorikan-faq --dry-run     (hanya melihat hasil tebakan)
 *   php artisan bp2tl:kategorikan-faq               (simpan tebakan)
 *   php artisan bp2tl:kategorikan-faq --sisanya="Informasi Umum"
 *   php artisan bp2tl:kategorikan-faq --semua       (timpa juga yang sudah punya kategori)
 */
class KategorikanFaq extends Command
{
    protected $signature = 'bp2tl:kategorikan-faq
        {--dry-run : Hanya tampilkan hasil, tidak menyimpan}
        {--semua : Timpa juga data yang sudah punya kategori}
        {--sisanya= : Kategori untuk data yang tidak cocok aturan mana pun (bawaan: dibiarkan kosong)}';

    protected $description = 'Menebak kategori data latih chatbot dari kata kuncinya (aturan di config/bp2tl.php)';

    public function handle(): int
    {
        if (! Schema::hasColumn('chatbot_faq', 'kategori')) {
            $this->error('Kolom "kategori" belum ada. Jalankan dulu: php artisan migrate');

            return self::FAILURE;
        }

        $sisanya = null;
        if ($this->option('sisanya') !== null && $this->option('sisanya') !== '') {
            $sisanya = SimilarityService::kategoriKanonik((string) $this->option('sisanya'));
            if ($sisanya === null) {
                $this->error('Kategori untuk --sisanya tidak dikenal. Pilihan: ' . implode(', ', SimilarityService::daftarKategori()));

                return self::FAILURE;
            }
        }

        $penebak = new PenebakKategori((array) config('bp2tl.kategori_kata_kunci', []));
        $dry     = (bool) $this->option('dry-run');

        $query = ChatbotFaq::query()->toBase()->orderBy('id');
        if (! $this->option('semua')) {
            $query->whereNull('kategori');
        }

        $hitung = [];
        $contoh = [];
        $total  = 0;
        $ubah   = [];

        foreach ($query->get(['id', 'pertanyaan', 'kata_kunci', 'jawaban', 'kategori']) as $r) {
            $total++;
            $tebak = $penebak->tebak((string) $r->pertanyaan, (string) ($r->kata_kunci ?? ''), (string) $r->jawaban) ?? $sisanya;
            $label = $tebak ?? '(tidak yakin - dibiarkan kosong)';
            $hitung[$label] = ($hitung[$label] ?? 0) + 1;

            if (count($contoh[$label] ?? []) < 3) {
                $contoh[$label][] = mb_strimwidth((string) $r->pertanyaan, 0, 70, '...');
            }
            if ($tebak !== null && $tebak !== $r->kategori) {
                $ubah[$r->id] = $tebak;
            }
        }

        if ($total === 0) {
            $this->info('Tidak ada data latih yang perlu dikategorikan.');

            return self::SUCCESS;
        }

        $this->info("Diperiksa: {$total} data latih.");
        $baris = [];
        foreach ($hitung as $label => $n) {
            $baris[] = [$label, $n, implode(' | ', $contoh[$label] ?? [])];
        }
        $this->table(['Kategori hasil tebakan', 'Jumlah', 'Contoh pertanyaan'], $baris);

        if ($dry) {
            $this->warn('Mode --dry-run: belum ada yang disimpan.');

            return self::SUCCESS;
        }

        foreach ($ubah as $id => $kategori) {
            ChatbotFaq::query()->whereKey($id)->update(['kategori' => $kategori]);
        }
        SimilarityService::lupakanCache();

        $this->info(count($ubah) . ' data latih diberi kategori. Koreksi satuan bisa dilakukan lewat tombol Edit di dashboard admin.');

        return self::SUCCESS;
    }
}
