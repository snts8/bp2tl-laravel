<?php

namespace App\Services\Faq;

use InvalidArgumentException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Menulis & membaca file Excel (.xlsx) untuk data latih chatbot (tabel `chatbot_faq`).
 *
 * Tanpa paket Composer tambahan: hanya memakai ekstensi PHP `zip` dan `SimpleXML`
 * (keduanya bawaan XAMPP). Kelas ini murni (tidak menyentuh database/Laravel).
 *
 * Hasil ekspor: satu lembar dengan 3 kolom (pertanyaan, jawaban, kata_kunci), judul tebal
 * di baris pertama (dibekukan + filter), teks membungkus, lebar kolom sudah diatur.
 */
final class FaqXlsx
{
    /** Batas karakter satu sel di Excel. */
    private const MAKS_SEL = 32767;

    /** Batas ukuran sheet setelah didekompresi (pelindung dari file zip berbahaya). */
    private const MAKS_UKURAN_XML = 50 * 1024 * 1024;

    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const NS_REL  = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    // ------------------------------------------------------------------
    //  TULIS
    // ------------------------------------------------------------------

    /**
     * Membuat file .xlsx sementara dan mengembalikan path-nya (hapus sendiri setelah dipakai).
     *
     * @param iterable<array{pertanyaan:?string,jawaban:?string,kata_kunci:?string}> $rows
     */
    public function buatFile(iterable $rows): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new \RuntimeException('Ekstensi PHP "zip" belum aktif. Aktifkan extension=zip di php.ini.');
        }

        $path = tempnam(sys_get_temp_dir(), 'faq');
        $zip  = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat file Excel sementara.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', $this->relsUtama());
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->relsWorkbook());
        $zip->addFromString('xl/styles.xml', $this->styles());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->sheet($rows));

        if ($zip->close() !== true) {
            throw new \RuntimeException('Gagal menyimpan file Excel.');
        }

        return $path;
    }

    private function sheet(iterable $rows): string
    {
        $judul = ['pertanyaan', 'jawaban', 'kata_kunci'];

        $data = '<row r="1" ht="24" customHeight="1">';
        foreach ($judul as $i => $nama) {
            $data .= $this->sel(chr(65 + $i) . '1', $nama, 1);
        }
        $data .= '</row>';

        $n = 1;
        foreach ($rows as $r) {
            $n++;
            $data .= '<row r="' . $n . '">'
                . $this->sel('A' . $n, (string) ($r['pertanyaan'] ?? ''), 2)
                . $this->sel('B' . $n, (string) ($r['jawaban'] ?? ''), 2)
                . $this->sel('C' . $n, (string) ($r['kata_kunci'] ?? ''), 2)
                . '</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="' . self::NS_MAIN . '">'
            . '<sheetViews><sheetView workbookViewId="0">'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            . '<selection pane="bottomLeft" activeCell="A2" sqref="A2"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols>'
            . '<col min="1" max="1" width="45" customWidth="1"/>'
            . '<col min="2" max="2" width="95" customWidth="1"/>'
            . '<col min="3" max="3" width="35" customWidth="1"/>'
            . '</cols>'
            . '<sheetData>' . $data . '</sheetData>'
            . '<autoFilter ref="A1:C' . $n . '"/>'
            . '</worksheet>';
    }

    /** Satu sel teks (inline string, jadi tidak pernah dianggap rumus oleh Excel). */
    private function sel(string $ref, string $teks, int $gaya): string
    {
        $teks = $this->bersihkan($teks);
        if ($teks === '') {
            return '<c r="' . $ref . '" s="' . $gaya . '"/>';
        }

        return '<c r="' . $ref . '" s="' . $gaya . '" t="inlineStr"><is><t xml:space="preserve">'
            . htmlspecialchars($teks, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</t></is></c>';
    }

    private function bersihkan(string $teks): string
    {
        // Buang karakter kontrol yang tidak sah di XML (selain tab, LF, CR), samakan baris baru.
        $teks = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $teks) ?? $teks;
        $teks = str_replace(["\r\n", "\r"], "\n", $teks);

        return mb_strlen($teks, 'UTF-8') > self::MAKS_SEL
            ? mb_substr($teks, 0, self::MAKS_SEL, 'UTF-8')
            : $teks;
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function relsUtama(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . self::NS_REL . '/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="' . self::NS_MAIN . '" xmlns:r="' . self::NS_REL . '">'
            . '<sheets><sheet name="Data Latih Chatbot" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function relsWorkbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . self::NS_REL . '/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="' . self::NS_REL . '/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    /** Gaya: 0 = bawaan, 1 = judul (tebal, putih di atas navy), 2 = isi (membungkus, rata atas, bergaris). */
    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="' . self::NS_MAIN . '">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0A2A43"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFC9CED6"/></left><right style="thin"><color rgb="FFC9CED6"/></right>'
            . '<top style="thin"><color rgb="FFC9CED6"/></top><bottom style="thin"><color rgb="FFC9CED6"/></bottom><diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            . '<alignment vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1">'
            . '<alignment vertical="top" wrapText="1"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    // ------------------------------------------------------------------
    //  BACA
    // ------------------------------------------------------------------

    /**
     * Membaca lembar PERTAMA sebuah file .xlsx menjadi daftar baris (tiap baris = daftar teks per kolom).
     * Baris kosong di tengah tetap dihitung agar nomor baris cocok dengan nomor baris di Excel.
     *
     * @return list<list<string>>
     *
     * @throws InvalidArgumentException bila file bukan .xlsx yang valid.
     */
    public function baca(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new InvalidArgumentException('Ekstensi PHP "zip" belum aktif di server, sehingga file Excel belum bisa dibaca. Gunakan file CSV.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('File Excel tidak valid atau rusak. Simpan ulang sebagai .xlsx atau gunakan CSV.');
        }

        try {
            $lembar  = $this->lokasiLembarPertama($zip);
            $dibagi  = $this->bacaSharedStrings($zip);
            $xmlSheet = $this->bacaEntri($zip, $lembar);
            if ($xmlSheet === null) {
                throw new InvalidArgumentException('Lembar pertama pada file Excel tidak ditemukan.');
            }
        } finally {
            $zip->close();
        }

        $xml = $this->xml($xmlSheet);
        $xml->registerXPathNamespace('m', self::NS_MAIN);

        $hasil = [];
        $akhir = 0;

        foreach ($xml->xpath('//m:sheetData/m:row') ?: [] as $row) {
            $no = (int) ($row['r'] ?? 0);
            if ($no <= 0) {
                $no = $akhir + 1;
            }
            while ($akhir + 1 < $no) {
                $hasil[] = [];
                $akhir++;
            }

            $rec   = [];
            $urut  = 0;
            $row->registerXPathNamespace('m', self::NS_MAIN);
            foreach ($row->xpath('m:c') ?: [] as $c) {
                $indeks = isset($c['r']) ? $this->indeksKolom((string) $c['r']) : $urut;
                $urut   = $indeks + 1;
                while (count($rec) < $indeks) {
                    $rec[] = '';
                }
                $rec[$indeks] = $this->nilaiSel($c, $dibagi);
            }

            $hasil[] = $rec;
            $akhir   = $no;
        }

        return $hasil;
    }

    private function nilaiSel(SimpleXMLElement $c, array $dibagi): string
    {
        $tipe = (string) ($c['t'] ?? '');

        if ($tipe === 'inlineStr') {
            $c->registerXPathNamespace('m', self::NS_MAIN);

            return $this->gabungTeks($c->xpath('m:is//m:t') ?: []);
        }

        $c->registerXPathNamespace('m', self::NS_MAIN);
        $v = $c->xpath('m:v');
        $v = $v ? (string) $v[0] : '';

        return match ($tipe) {
            's'     => $dibagi[(int) $v] ?? '',
            'e'     => '',
            default => $v,
        };
    }

    /** @return list<string> */
    private function bacaSharedStrings(ZipArchive $zip): array
    {
        $isi = $this->bacaEntri($zip, 'xl/sharedStrings.xml');
        if ($isi === null) {
            return [];
        }

        $xml = $this->xml($isi);
        $xml->registerXPathNamespace('m', self::NS_MAIN);

        $daftar = [];
        foreach ($xml->xpath('//m:si') ?: [] as $si) {
            $si->registerXPathNamespace('m', self::NS_MAIN);
            // Teks biasa (<t>) atau teks kaya (<r><t>); abaikan <rPh> (furigana).
            $daftar[] = $this->gabungTeks($si->xpath('m:t | m:r/m:t') ?: []);
        }

        return $daftar;
    }

    /** @param array<int,SimpleXMLElement> $nodes */
    private function gabungTeks(array $nodes): string
    {
        $s = '';
        foreach ($nodes as $n) {
            $s .= (string) $n;
        }

        return $s;
    }

    private function lokasiLembarPertama(ZipArchive $zip): string
    {
        $wb = $this->bacaEntri($zip, 'xl/workbook.xml');
        if ($wb === null) {
            throw new InvalidArgumentException('File ini bukan file Excel (.xlsx) yang valid.');
        }

        $xml = $this->xml($wb);
        $xml->registerXPathNamespace('m', self::NS_MAIN);
        $sheet = ($xml->xpath('//m:sheets/m:sheet') ?: [])[0] ?? null;
        $rid   = $sheet ? (string) $sheet->attributes(self::NS_REL)['id'] : '';

        $rels = $this->bacaEntri($zip, 'xl/_rels/workbook.xml.rels');
        if ($rid !== '' && $rels !== null) {
            $rx = $this->xml($rels);
            foreach ($rx->children() as $rel) {
                if ((string) $rel['Id'] === $rid) {
                    $target = (string) $rel['Target'];

                    return str_starts_with($target, '/')
                        ? ltrim($target, '/')
                        : 'xl/' . ltrim($target, '/');
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function bacaEntri(ZipArchive $zip, string $nama): ?string
    {
        $stat = $zip->statName($nama);
        if ($stat === false) {
            return null;
        }
        if ($stat['size'] > self::MAKS_UKURAN_XML) {
            throw new InvalidArgumentException('Isi file Excel terlalu besar untuk diproses.');
        }

        $isi = $zip->getFromName($nama);

        return $isi === false ? null : $isi;
    }

    private function xml(string $isi): SimpleXMLElement
    {
        $lama = libxml_use_internal_errors(true);
        $xml  = simplexml_load_string($isi, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($lama);

        if ($xml === false) {
            throw new InvalidArgumentException('Isi file Excel tidak dapat dibaca (XML rusak).');
        }

        return $xml;
    }

    /** "C12" -> 2 (indeks kolom berbasis 0). */
    private function indeksKolom(string $ref): int
    {
        $huruf = preg_replace('/[^A-Za-z]/', '', $ref) ?? '';
        $n = 0;
        foreach (str_split(strtoupper($huruf)) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return max(0, $n - 1);
    }
}
