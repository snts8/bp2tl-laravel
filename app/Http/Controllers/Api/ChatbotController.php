<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Services\Similarity\SimilarityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * POST /api/chatbot (api/chatbot.php). Jawaban berasal dari basis pengetahuan
 * di database, BUKAN dari AI.
 *
 *   ditemukan = true  -> jawaban langsung ditampilkan
 *   ditemukan = false -> 'saran' berisi sampai 3 pertanyaan yang mungkin dimaksud
 *                        (boleh kosong = benar-benar tidak ada yang serupa)
 *
 * Parameter opsional `kategori` = topik pilihan pengunjung (klaster). Pencarian dimulai dari
 * topik itu dan otomatis melebar ke semua data bila belum ada yang cocok.
 */
class ChatbotController extends Controller
{
    use RespondsWithJson;

    public function ask(Request $request, SimilarityService $similarity): JsonResponse
    {
        $pesan = trim((string) $request->input('pesan', ''));

        if ($pesan === '') {
            return $this->ok(['ditemukan' => false, 'saran' => []]);
        }

        // Topik yang dipilih pengunjung (opsional): pencarian dimulai dari kategori itu.
        $kategori = $request->input('kategori');
        $kategori = is_string($kategori) ? $kategori : null;

        try {
            $cocok = $similarity->cariSerupa($pesan, $kategori);
        } catch (Throwable $e) {
            report($e);

            return $this->fail('Maaf, chatbot sedang mengalami kendala. Coba lagi sebentar lagi.', 500);
        }

        if ($cocok['status'] === 'match') {
            return $this->ok([
                'ditemukan'          => true,
                'pertanyaan_terkait' => $cocok['pertanyaan'],
                'jawaban'            => $cocok['jawaban'],
                'code'               => $cocok['code'], // null kalau sumbernya data latih chatbot_faq
                'dijawab_oleh'       => $cocok['oleh'], // username admin; null bila tidak tercatat
                'kategori'           => $cocok['klaster'], // topik tempat jawaban ditemukan; null = dicari di semua data
                // Bila ditemukan lewat isi jawaban (mis. nama orang), tampilkan pertanyaan aslinya sebagai konteks.
                'pertanyaan_terkait' => ($cocok['via_jawaban'] ?? false) ? $cocok['pertanyaan'] : null,
                'saran'              => [],
            ]);
        }

        return $this->ok([
            'ditemukan' => false,
            'saran'     => $cocok['saran'],
        ]);
    }

    /**
     * GET /api/chatbot/kategori            -> daftar topik untuk tombol di chatbot
     * GET /api/chatbot/kategori?nama=...   -> contoh pertanyaan pada satu topik
     */
    public function kategori(Request $request, SimilarityService $similarity): JsonResponse
    {
        $nama = trim((string) $request->query('nama', ''));

        try {
            if ($nama === '') {
                return $this->ok(['kategori' => $similarity->ringkasKategori()]);
            }

            $valid = SimilarityService::kategoriKanonik($nama);
            if ($valid === null) {
                return $this->fail('Topik tidak dikenali.', 404);
            }

            return $this->ok(['nama' => $valid, 'contoh' => $similarity->contohPertanyaan($valid)]);
        } catch (Throwable $e) {
            report($e);

            return $this->fail('Maaf, daftar topik belum bisa dimuat.', 500);
        }
    }
}