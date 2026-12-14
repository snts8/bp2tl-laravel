<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Models\ChatbotFaq;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Faq\FaqCsv;
use App\Services\Faq\FaqXlsx;
use App\Services\Similarity\SimilarityService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Data latih chatbot (chatbot_faq.php). Terpisah dari tiket masyarakat.
 *   GET  /api/admin/chatbot-faq?search=...
 *   POST /api/admin/chatbot-faq  { action: create|update|delete, ... }
 */
class ChatbotFaqController extends Controller
{
    use RespondsWithJson;

    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        $query = ChatbotFaq::query()
            ->select(['id', 'pertanyaan', 'jawaban', 'kata_kunci', 'kategori', 'dilatih_oleh', 'created_at', 'updated_at']);

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('pertanyaan', 'like', $like)
                  ->orWhere('jawaban', 'like', $like)
                  ->orWhere('kata_kunci', 'like', $like);
            });
        }

        return $this->ok([
            'data'     => $query->orderByDesc('created_at')->orderByDesc('id')->get(),
            'kategori' => SimilarityService::daftarKategori(),
        ]);
    }

    public function handle(Request $request): JsonResponse
    {
        return match ((string) $request->input('action', '')) {
            'create' => $this->create($request),
            'update' => $this->update($request),
            'delete' => $this->delete($request),
            default  => $this->fail('Aksi tidak dikenali.', 400),
        };
    }

    /**
     * GET /api/admin/chatbot-faq/export?format=xlsx|csv — seluruh data latih.
     * Bawaan: Excel (.xlsx) yang sudah rapi (kolom terpisah, teks membungkus, judul tebal).
     * CSV tetap tersedia untuk kebutuhan lain.
     */
    public function export(Request $request, FaqCsv $csv, FaqXlsx $xlsx): Response
    {
        $format = strtolower((string) $request->query('format', 'xlsx'));
        $format = in_array($format, ['xlsx', 'csv'], true) ? $format : 'xlsx';
        $nama   = 'data-latih-chatbot-' . now()->format('Ymd-His') . '.' . $format;

        ActivityLogger::log(
            'ekspor_faq_chatbot',
            'Mengekspor ' . ChatbotFaq::count() . ' data latih chatbot ke ' . strtoupper($format) . '.',
            $request->user('admin')
        );

        if ($format === 'xlsx') {
            $path = $xlsx->buatFile($this->barisEkspor());

            return response()->download($path, $nama, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        }

        $pemisah = (string) config('bp2tl.csv_delimiter', ';');

        return response()->streamDownload(function () use ($csv, $pemisah) {
            $out = fopen('php://output', 'w');
            $csv->tulis($out, $this->barisEkspor(), $pemisah);
            fclose($out);
        }, $nama, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * POST /api/admin/chatbot-faq/import  (multipart: file, duplikat = lewati|perbarui)
     * Baris valid disimpan dalam satu transaksi; baris bermasalah dilaporkan dengan nomor barisnya.
     */
    public function import(Request $request, FaqCsv $csv, FaqXlsx $xlsx): JsonResponse
    {
        $request->validate([
            'file'     => ['required', 'file', 'max:2048', 'extensions:csv,txt,xlsx'],
            'duplikat' => ['nullable', 'in:lewati,perbarui'],
        ], [
            'file.required' => 'Pilih file Excel atau CSV terlebih dahulu.',
            'file.file'     => 'File tidak valid.',
            'file.uploaded' => 'File gagal diunggah. Periksa ukuran file (maksimal 2 MB).',
            'file.max'      => 'Ukuran file maksimal 2 MB.',
            'file.extensions' => 'File harus berformat Excel (.xlsx) atau CSV (.csv).',
            'duplikat.in'   => 'Pilihan penanganan duplikat tidak dikenali.',
        ]);

        $mode = (string) $request->input('duplikat', 'lewati');
        $user = $request->user('admin');

        try {
            $path = $request->file('file')->getRealPath();
            $isi  = file_get_contents($path);
            $isi  = $isi === false ? '' : $isi;

            // File .xlsx adalah arsip zip (diawali "PK"); selain itu dianggap CSV.
            $hasil = str_starts_with($isi, "PK\x03\x04")
                ? $csv->dariRecords($xlsx->baca($path))
                : $csv->parse($isi);
        } catch (InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), 400);
        }

        $maks = (int) config('bp2tl.faq_impor_maks_baris', 2000);
        if (count($hasil['baris']) === 0) {
            return $this->fail('File tidak berisi baris data di bawah nama kolom.', 400);
        }
        if (count($hasil['baris']) > $maks) {
            return $this->fail("File berisi " . count($hasil['baris']) . " baris; batas sekali impor adalah {$maks} baris. Pecah file menjadi beberapa bagian.", 400);
        }

        // kunci pertanyaan -> id (entri tertua bila ada beberapa yang kembar)
        $ada = [];
        foreach (ChatbotFaq::query()->toBase()->orderBy('id')->get(['id', 'pertanyaan']) as $r) {
            $ada[FaqCsv::kunci((string) $r->pertanyaan)] ??= (int) $r->id;
        }

        $baru = [];
        $ubah = [];
        $galat = [];
        $lewati = 0;
        $dalamFile = [];

        foreach ($hasil['baris'] as $r) {
            if (($r['kategori'] ?? '') !== '') {
                $kanonik = SimilarityService::kategoriKanonik($r['kategori']);
                if ($kanonik === null) {
                    $galat[] = ['baris' => $r['no'], 'pesan' => 'Kategori "' . $r['kategori'] . '" tidak dikenal. Pilihan: ' . implode(', ', SimilarityService::daftarKategori()) . '.'];
                    continue;
                }
                $r['kategori'] = $kanonik;
            }

            if ($pesan = $this->cekBaris($r)) {
                $galat[] = ['baris' => $r['no'], 'pesan' => $pesan];
                continue;
            }

            $kunci = FaqCsv::kunci($r['pertanyaan']);

            if (isset($dalamFile[$kunci])) {
                $lewati++;
                continue;
            }
            $dalamFile[$kunci] = true;

            if (isset($ada[$kunci])) {
                if ($mode === 'perbarui') {
                    $ubah[$ada[$kunci]] = $r;
                } else {
                    $lewati++;
                }
                continue;
            }

            $baru[] = $r;
        }

        $waktu    = now()->format('Y-m-d H:i:s');
        $penjawab = $user->username;
        $punyaKk  = $hasil['punya_kata_kunci'];
        $punyaKat = $hasil['punya_kategori'];

        DB::transaction(function () use ($baru, $ubah, $waktu, $penjawab, $punyaKk, $punyaKat) {
            foreach (array_chunk($baru, 200) as $kelompok) {
                ChatbotFaq::query()->insert(array_map(fn (array $r) => [
                    'pertanyaan'   => $r['pertanyaan'],
                    'jawaban'      => $r['jawaban'],
                    'kata_kunci'   => ($r['kata_kunci'] ?? '') !== '' ? $r['kata_kunci'] : null,
                    'kategori'     => ($r['kategori'] ?? '') !== '' ? $r['kategori'] : null,
                    'dilatih_oleh' => $penjawab,
                    'created_at'   => $waktu,
                    'updated_at'   => $waktu,
                ], $kelompok));
            }

            foreach ($ubah as $id => $r) {
                $data = [
                    'jawaban'      => $r['jawaban'],
                    'dilatih_oleh' => $penjawab,
                    'updated_at'   => $waktu,
                ];
                if ($punyaKk) {
                    $data['kata_kunci'] = ($r['kata_kunci'] ?? '') !== '' ? $r['kata_kunci'] : null;
                }
                if ($punyaKat) {
                    $data['kategori'] = ($r['kategori'] ?? '') !== '' ? $r['kategori'] : null;
                }
                ChatbotFaq::query()->whereKey($id)->update($data);
            }
        });

        SimilarityService::lupakanCache(); // insert/update massal tidak memicu event model

        $tambah = count($baru);
        $diubah = count($ubah);
        $gagal  = count($galat);

        ActivityLogger::log(
            'impor_faq_chatbot',
            "Impor data latih chatbot: {$tambah} ditambahkan, {$diubah} diperbarui, {$lewati} dilewati, {$gagal} baris gagal.",
            $user
        );

        return $this->ok([
            'ditambah'       => $tambah,
            'diperbarui'     => $diubah,
            'dilewati'       => $lewati,
            'gagal'          => $gagal,
            'galat'          => array_slice($galat, 0, 20),
            'galat_dipotong' => $gagal > 20,
        ]);
    }

    /** @return \Generator<int,array{pertanyaan:?string,jawaban:?string,kata_kunci:?string}> */
    private function barisEkspor(): \Generator
    {
        $cursor = ChatbotFaq::query()->toBase()
            ->select(['pertanyaan', 'jawaban', 'kata_kunci', 'kategori'])
            ->orderBy('id')
            ->cursor();

        foreach ($cursor as $r) {
            yield [
                'pertanyaan' => $r->pertanyaan,
                'jawaban'    => $r->jawaban,
                'kata_kunci' => $r->kata_kunci,
                'kategori'   => $r->kategori,
            ];
        }
    }

    /** Pesan galat untuk satu baris CSV, atau null bila valid. */
    private function cekBaris(array $r): ?string
    {
        if ($r['pertanyaan'] === '') {
            return 'Pertanyaan kosong.';
        }
        if ($r['jawaban'] === '') {
            return 'Jawaban kosong.';
        }
        if (mb_strlen($r['pertanyaan']) > 500) {
            return 'Pertanyaan melebihi 500 karakter.';
        }
        if (isset($r['kata_kunci']) && mb_strlen($r['kata_kunci']) > 255) {
            return 'Kata kunci melebihi 255 karakter.';
        }
        if (strlen($r['jawaban']) > 60000) {
            return 'Jawaban terlalu panjang.';
        }

        return null;
    }
    
    private function create(Request $request): JsonResponse
    {
        [$pertanyaan, $jawaban, $kataKunci] = $this->fields($request);

        if ($pertanyaan === '' || $jawaban === '') {
            return $this->fail('Pertanyaan dan jawaban wajib diisi.', 400);
        }
        if ($err = $this->tooLong($pertanyaan, $kataKunci)) {
            return $err;
        }
        if (($kategori = $this->kategoriDariRequest($request)) === false) {
            return $this->fail('Kategori tidak valid.', 400);
        }

        $faq = ChatbotFaq::create([
            'pertanyaan' => $pertanyaan,
            'jawaban'    => $jawaban,
            'kata_kunci' => $kataKunci !== '' ? $kataKunci : null,
            'kategori'   => $kategori,
            'dilatih_oleh' => $request->user('admin')->username,
        ]);

        ActivityLogger::log('tambah_faq_chatbot', "Menambahkan data latih chatbot: \"{$pertanyaan}\".", $request->user('admin'));

        return $this->ok(['id' => (int) $faq->id]);
    }

    private function update(Request $request): JsonResponse
    {
        $id = (int) $request->input('id', 0);
        [$pertanyaan, $jawaban, $kataKunci] = $this->fields($request);

        if ($id <= 0 || $pertanyaan === '' || $jawaban === '') {
            return $this->fail('Data tidak lengkap.', 400);
        }
        if ($err = $this->tooLong($pertanyaan, $kataKunci)) {
            return $err;
        }
        if (($kategori = $this->kategoriDariRequest($request)) === false) {
            return $this->fail('Kategori tidak valid.', 400);
        }

        $faq = ChatbotFaq::find($id);
        if (! $faq) {
            return $this->fail('Data tidak ditemukan atau sudah dihapus.', 404);
        }

        $faq->update([
            'pertanyaan' => $pertanyaan,
            'jawaban'    => $jawaban,
            'kata_kunci' => $kataKunci !== '' ? $kataKunci : null,
            'kategori'   => $kategori,
            'dilatih_oleh' => $request->user('admin')->username, // admin terakhir yang mengubah
        ]);

        ActivityLogger::log('ubah_faq_chatbot', "Memperbarui data latih chatbot: \"{$pertanyaan}\".", $request->user('admin'));

        return $this->ok();
    }

    private function delete(Request $request): JsonResponse
    {
        $id = (int) $request->input('id', 0);
        if ($id <= 0) {
            return $this->fail('ID data wajib diisi.', 400);
        }

        $faq = ChatbotFaq::find($id);
        if (! $faq) {
            return $this->fail('Data tidak ditemukan atau sudah dihapus.', 404);
        }

        $teks = $faq->pertanyaan;
        $faq->delete();

        ActivityLogger::log('hapus_faq_chatbot', "Menghapus data latih chatbot: \"{$teks}\".", $request->user('admin'));

        return $this->ok();
    }

    /**
     * Kategori dari form: null = dikosongkan (belum dikategorikan), string = nama baku,
     * false = nama tidak dikenal.
     */
    private function kategoriDariRequest(Request $request): string|false|null
    {
        $nama = trim((string) $request->input('kategori', ''));
        if ($nama === '') {
            return null;
        }

        return SimilarityService::kategoriKanonik($nama) ?? false;
    }

    /** @return array{0:string,1:string,2:string} */
    private function fields(Request $request): array
    {
        return [
            trim((string) $request->input('pertanyaan', '')),
            trim((string) $request->input('jawaban', '')),
            trim((string) $request->input('kata_kunci', '')),
        ];
    }

    /** Batas kolom database (varchar 500 / 255) -> pesan ramah, bukan galat SQL. */
    private function tooLong(string $pertanyaan, string $kataKunci): ?JsonResponse
    {
        if (mb_strlen($pertanyaan) > 500) {
            return $this->fail('Pertanyaan maksimal 500 karakter.', 400);
        }
        if (mb_strlen($kataKunci) > 255) {
            return $this->fail('Kata kunci maksimal 255 karakter.', 400);
        }

        return null;
    }
}