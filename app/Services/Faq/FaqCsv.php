<?php

namespace App\Services\Faq;

use InvalidArgumentException;

/**
 * Membaca & menulis CSV data latih chatbot (tabel `chatbot_faq`).
 * Kelas ini murni (tidak menyentuh database/Laravel).
 * Kolom: pertanyaan, jawaban (wajib), kata_kunci (opsional).
 */
final class FaqCsv
{
    public const KOLOM = ['pertanyaan', 'jawaban', 'kata_kunci', 'kategori'];

    private const ALIAS = [
        'pertanyaan'           => 'pertanyaan',
        'question'             => 'pertanyaan',
        'jawaban'              => 'jawaban',
        'answer'               => 'jawaban',
        'kata_kunci'           => 'kata_kunci',
        'katakunci'            => 'kata_kunci',
        'kata_kunci_tambahan'  => 'kata_kunci',
        'keywords'             => 'kata_kunci',
        'keyword'              => 'kata_kunci',
        'kategori'             => 'kategori',
        'category'             => 'kategori',
        'topik'                => 'kategori',
        'klaster'              => 'kategori',
    ];

    /** Karakter awal yang membuat Excel menganggap sel sebagai rumus. */
    private const PEMICU_RUMUS = "=+-@\t\r";

    /**
     * @return array{punya_kata_kunci: bool, punya_kategori: bool, baris: list<array{no:int, pertanyaan:string, jawaban:string, kata_kunci?:string, kategori?:string}>}
     *
     * @throws InvalidArgumentException bila file kosong atau kolom wajib tidak ada.
     */
    public function parse(string $isi): array
    {
        $isi = $this->keUtf8($isi);
        $isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi) ?? $isi;

        // Excel kadang menaruh "sep=;" di baris pertama.
        if (preg_match('/^sep=(.)\r?\n/i', $isi, $m) === 1) {
            $pemisah = $m[1];
            $isi     = substr($isi, strlen($m[0]));
        } else {
            $pemisah = $this->deteksiPemisah($isi);
        }

        $h = fopen('php://temp', 'r+');
        fwrite($h, $isi);
        rewind($h);

        $records = (function () use ($h, $pemisah) {
            while (($rec = fgetcsv($h, null, $pemisah, '"', '')) !== false) {
                yield $rec;
            }
        })();

        try {
            return $this->dariRecords($records);
        } finally {
            fclose($h);
        }
    }

    /**
     * Mengubah daftar baris mentah (dari CSV maupun Excel) menjadi baris data berpeta kolom.
     * Baris pertama yang tidak kosong dianggap baris nama kolom. Nomor baris = urutan baris di file.
     *
     * @param iterable<int,array<int,?string>> $records
     * @return array{punya_kata_kunci: bool, baris: list<array{no:int, pertanyaan:string, jawaban:string, kata_kunci?:string}>}
     *
     * @throws InvalidArgumentException bila file kosong atau kolom wajib tidak ada.
     */
    public function dariRecords(iterable $records): array
    {
        $peta  = null;
        $baris = [];
        $no    = 0;

        foreach ($records as $rec) {
            $no++;

            if ($this->kosong($rec)) {
                continue;
            }

            if ($peta === null) {
                $peta = $this->petaKolom($rec);
                continue;
            }

            $row = [
                'no'         => $no,
                'pertanyaan' => $this->sel($rec, $peta['pertanyaan']),
                'jawaban'    => $this->sel($rec, $peta['jawaban']),
            ];
            if (isset($peta['kata_kunci'])) {
                $row['kata_kunci'] = $this->sel($rec, $peta['kata_kunci']);
            }
            if (isset($peta['kategori'])) {
                $row['kategori'] = $this->sel($rec, $peta['kategori']);
            }
            $baris[] = $row;
        }

        if ($peta === null) {
            throw new InvalidArgumentException('File kosong. Isi file minimal berupa baris nama kolom dan satu baris data.');
        }

        return [
            'punya_kata_kunci' => isset($peta['kata_kunci']),
            'punya_kategori'   => isset($peta['kategori']),
            'baris'            => $baris,
        ];
    }

    /**
     * Menulis header + baris ke stream (mis. php://output).
     *
     * @param resource $out
     * @param iterable<array{pertanyaan:?string,jawaban:?string,kata_kunci:?string}> $rows
     */
    public function tulis($out, iterable $rows, string $pemisah = ';'): void
    {
        $pemisah = in_array($pemisah, [',', ';', "\t"], true) ? $pemisah : ';';

        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, self::KOLOM, $pemisah, '"', '', "\r\n");

        foreach ($rows as $r) {
            fputcsv($out, [
                $this->amankan((string) ($r['pertanyaan'] ?? '')),
                $this->amankan((string) ($r['jawaban'] ?? '')),
                $this->amankan((string) ($r['kata_kunci'] ?? '')),
                $this->amankan((string) ($r['kategori'] ?? '')),
            ], $pemisah, '"', '', "\r\n");
        }
    }

    /** Versi string dari tulis(). */
    public function buat(iterable $rows, string $pemisah = ';'): string
    {
        $h = fopen('php://temp', 'r+');
        $this->tulis($h, $rows, $pemisah);
        rewind($h);
        $hasil = stream_get_contents($h);
        fclose($h);

        return $hasil === false ? '' : $hasil;
    }

    /** Kunci pembanding pertanyaan: huruf kecil, spasi berlebih dirapikan. */
    public static function kunci(string $pertanyaan): string
    {
        $rapi = preg_replace('/\s+/u', ' ', trim($pertanyaan)) ?? trim($pertanyaan);

        return mb_strtolower($rapi, 'UTF-8');
    }

    // ------------------------------------------------------------------

    private function keUtf8(string $isi): string
    {
        if (mb_check_encoding($isi, 'UTF-8')) {
            return $isi;
        }

        // CSV "biasa" dari Excel (ANSI) di Windows = Windows-1252.
        return mb_convert_encoding($isi, 'UTF-8', 'Windows-1252');
    }

    private function deteksiPemisah(string $isi): string
    {
        $pertama = strstr($isi, "\n", true);
        if ($pertama === false) {
            $pertama = $isi;
        }

        $hitung = [
            ';'  => substr_count($pertama, ';'),
            ','  => substr_count($pertama, ','),
            "\t" => substr_count($pertama, "\t"),
        ];
        arsort($hitung);
        $terbanyak = (string) array_key_first($hitung);

        return $hitung[$terbanyak] > 0 ? $terbanyak : ',';
    }

    /**
     * @param  array<int,?string> $header
     * @return array<string,int>
     *
     * @throws InvalidArgumentException
     */
    private function petaKolom(array $header): array
    {
        $peta = [];
        foreach ($header as $i => $nama) {
            $kunci = strtolower(trim((string) $nama));
            $kunci = preg_replace('/[\s\-]+/', '_', $kunci) ?? $kunci;

            $baku = self::ALIAS[$kunci] ?? null;
            if ($baku !== null && ! isset($peta[$baku])) {
                $peta[$baku] = (int) $i;
            }
        }

        if (! isset($peta['pertanyaan'], $peta['jawaban'])) {
            throw new InvalidArgumentException(
                'Nama kolom pada baris pertama tidak sesuai. File harus memiliki kolom "pertanyaan" dan "jawaban" '
                . '(opsional "kata_kunci" dan "kategori"). Unduh hasil ekspor untuk contoh format.'
            );
        }

        return $peta;
    }

    /** @param array<int,?string> $rec */
    private function kosong(array $rec): bool
    {
        foreach ($rec as $v) {
            if (trim((string) $v) !== '') {
                return false;
            }
        }

        return true;
    }

    /** @param array<int,?string> $rec */
    private function sel(array $rec, int $indeks): string
    {
        $v = (string) ($rec[$indeks] ?? '');
        $v = str_replace("\r\n", "\n", $v);

        // Buang awalan ' yang dipasang tulis() untuk mencegah rumus Excel.
        if (strlen($v) >= 2 && $v[0] === "'" && strpos(self::PEMICU_RUMUS, $v[1]) !== false) {
            $v = substr($v, 1);
        }

        return trim($v);
    }

    private function amankan(string $v): string
    {
        if ($v !== '' && strpos(self::PEMICU_RUMUS, $v[0]) !== false) {
            return "'" . $v;
        }

        return $v;
    }
}