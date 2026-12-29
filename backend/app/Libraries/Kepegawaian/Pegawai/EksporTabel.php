<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Pegawai;

use App\Libraries\Xlsx\PenataLembar;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Penulis tabel ekspor (B-20 penutup, MAKE-014; keputusan user 13-10-2026 Q-M6-2): CSV UTF-8 ber-BOM (pemisah `,`,
 * dibuka Excel tanpa salah enkode) dan XLSX minimal (OOXML SpreadsheetML lewat ZipArchive, tanpa library baru). Semua sel
 * teks (`inlineStr`) sehingga NIP 18 digit tidak berubah menjadi angka ilmiah dan tidak pernah dievaluasi sebagai rumus.
 * CSV: nilai yang (setelah spasi awal) diawali `=`, `+`, `-`, `@`, atau diawali TAB/CR diberi apostrof (cegah CSV/formula
 * injection, OWASP).
 *
 * CSV tidak punya tipe sel, jadi kolom IDENTITAS (NIP, NIP lama; CR-050 temuan QA A-F1) ditulis sebagai rumus teks Excel
 * `="<nilai>"` agar Excel/LibreOffice membacanya sebagai teks (NIP 18 digit tidak menjadi angka ilmiah, nol depan utuh).
 * Hanya untuk nilai berkarakter aman `[0-9A-Za-z./ -]` (tanpa `"`, tidak bisa keluar dari literal string → tidak bisa
 * menyisipkan rumus lain); nilai lain di kolom itu tetap lewat aman(). Pembaca CSV non-Excel melihat `="…"`; XLSX
 * (bawaan UI) tetap sel teks murni.
 */
final class EksporTabel
{
    public const CSV  = 'csv';
    public const XLSX = 'xlsx';

    public const MIME = [
        self::CSV  => 'text/csv; charset=UTF-8',
        self::XLSX => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /** Nilai sel CSV aman dari formula injection. */
    public static function aman(string $nilai): string
    {
        $awal = ltrim($nilai);

        return ($awal !== '' && str_contains('=+-@', $awal[0])) || ($nilai !== '' && str_contains("\t\r", $nilai[0])) ? "'" . $nilai : $nilai;
    }

    /**
     * Nilai sel CSV kolom identitas: `="<nilai>"` bila berkarakter aman (lihat docblock kelas), selain itu aman().
     */
    public static function teks(string $nilai): string
    {
        return preg_match('/^[0-9A-Za-z.\/ -]+$/', $nilai) === 1 ? '="' . $nilai . '"' : self::aman($nilai);
    }

    /**
     * @param list<string>       $header
     * @param list<list<string>> $baris
     * @param list<int>          $kolomTeks indeks kolom identitas (NIP dsb.) yang ditulis sebagai teks Excel — teks()
     */
    public static function csv(array $header, array $baris, array $kolomTeks = []): string
    {
        $f = fopen('php://temp', 'w+b');

        if ($f === false) {
            throw new RuntimeException('Tidak dapat membuat berkas ekspor.');
        }

        fwrite($f, "\xEF\xBB\xBF");

        fputcsv($f, array_map(self::aman(...), $header), ',', '"', '');

        foreach ($baris as $r) {
            $sel = [];

            foreach ($r as $i => $v) {
                $sel[] = in_array($i, $kolomTeks, true) ? self::teks($v) : self::aman($v);
            }

            fputcsv($f, $sel, ',', '"', '');
        }

        rewind($f);
        $isi = (string) stream_get_contents($f);
        fclose($f);

        return $isi;
    }

    /**
     * @param list<string>       $header
     * @param list<list<string>> $baris
     * @param list<array{teks: string, gaya?: string}> $atas baris di ATAS header (judul/subjudul/teks, mis. Baperjakat): satu
     *                                                       sel di kolom A digabung selebar header; `gaya` = `judul` (tebal),
     *                                                       `wrap` (teks multi-baris, tinggi baris mengikuti jumlah baris),
     *                                                       selain itu biasa; `teks` kosong = baris kosong. Tetap sel teks
     *                                                       murni (inlineStr), anti formula injection.
     */
    public static function xlsx(array $header, array $baris, string $judulSheet = 'Data', array $atas = []): string
    {
        return self::xlsxBanyak([['judul' => $judulSheet, 'header' => $header, 'baris' => $baris, 'atas' => $atas]]);
    }

    /**
     * XLSX beberapa sheet (CR-224 "unduh semua"), tiap sheet persis seperti {@see xlsx()} (gaya, lebar, beku, autofilter,
     * cetak). Sheet pertama aktif. Satu sheet = keluaran {@see xlsx()} yang sama byte demi byte.
     *
     * @param non-empty-list<array{judul: string, header: list<string>, baris: list<list<string>>, atas?: list<array{teks: string, gaya?: string}>}> $sheet
     */
    public static function xlsxBanyak(array $sheet): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');

        if ($tmp === false) {
            throw new RuntimeException('Tidak dapat membuat berkas ekspor.');
        }

        $zip = new ZipArchive();

        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);

            throw new RuntimeException('Tidak dapat membuat berkas ekspor.');
        }

        $override = '';
        $daftar   = '';
        $nama     = '';
        $relasi   = '';
        $jumlah   = count($sheet);
        $isiSheet = [];

        foreach ($sheet as $i => $s) {
            $no        = $i + 1;
            $namaSheet = mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/u', ' ', $s['judul']) ?? 'Data', 0, 31);
            $kutip     = self::esc("'" . str_replace("'", "''", $namaSheet) . "'");
            $isi       = self::xmlSheet($s['header'], $s['baris'], $s['atas'] ?? [], $i === 0);

            $override .= '<Override PartName="/xl/worksheets/sheet' . $no . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $daftar .= '<sheet name="' . self::esc($namaSheet) . '" sheetId="' . $no . '" r:id="rId' . $no . '"/>';
            $nama .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">' . $kutip . '!$A$' . $isi['barisHeader'] . ':$' . $isi['akhir'] . '$' . $isi['barisAkhir'] . '</definedName>'
                . '<definedName name="_xlnm.Print_Titles" localSheetId="' . $i . '">' . $kutip . '!$' . $isi['barisHeader'] . ':$' . $isi['barisHeader'] . '</definedName>';
            $relasi .= '<Relationship Id="rId' . $no . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $no . '.xml"/>';
            $isiSheet[$no] = $isi['xml'];
        }

        self::tambahPaket($zip, $override, $daftar, $nama, $relasi, $jumlah);

        foreach ($isiSheet as $no => $xml) {
            $zip->addFromString('xl/worksheets/sheet' . $no . '.xml', $xml);
        }

        $zip->close();

        $isi = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $isi;
    }

    /**
     * CR-332: CSV yang sama byte demi byte dengan {@see csv()}, tetapi baris dibaca dan ditulis satu per satu ke berkas
     * sementara (memori tidak tumbuh mengikuti jumlah baris). Pemanggil WAJIB menghapus berkas hasil.
     *
     * @param list<string>             $header
     * @param iterable<list<string>>   $baris
     * @param list<int>                $kolomTeks
     *
     * @return string path berkas sementara
     */
    public static function csvBertahap(array $header, iterable $baris, array $kolomTeks = []): string
    {
        $tmp = self::berkasSementara('csv');
        $f   = fopen($tmp, 'wb');

        if ($f === false) {
            @unlink($tmp);

            throw new RuntimeException('Tidak dapat membuat berkas ekspor.');
        }

        try {
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, array_map(self::aman(...), $header), ',', '"', '');

            foreach ($baris as $r) {
                $sel = [];

                foreach ($r as $i => $v) {
                    $sel[] = in_array($i, $kolomTeks, true) ? self::teks($v) : self::aman($v);
                }

                fputcsv($f, $sel, ',', '"', '');
            }
        } catch (Throwable $e) {
            fclose($f);
            @unlink($tmp);

            throw $e;
        }

        fclose($f);

        return $tmp;
    }

    /**
     * CR-332: XLSX satu sheet yang sama isinya dengan {@see xlsx()} (tanpa baris atas), tetapi baris dibaca dan ditulis
     * bertahap: lebar kolom hanya memakai {@see PenataLembar::SAMPEL} baris pertama sehingga cukup menahan sebanyak itu;
     * sisanya mengalir ke berkas sementara. Pemanggil WAJIB menghapus berkas hasil.
     *
     * @param list<string>           $header
     * @param iterable<list<string>> $baris
     *
     * @return string path berkas sementara
     */
    public static function xlsxBertahap(array $header, iterable $baris, string $judulSheet = 'Data'): string
    {
        $isi = self::berkasSementara('xlsxrows');
        $f   = fopen($isi, 'wb');

        if ($f === false) {
            @unlink($isi);

            throw new RuntimeException('Tidak dapat membuat berkas ekspor.');
        }

        $akhir = self::kolom(max(1, count($header)) - 1);
        $lebar = null;
        $buf   = [];
        $n     = 1; // baris 1 = header

        try {
            foreach ($baris as $r) {
                if ($lebar === null) {
                    $buf[] = $r;

                    if (count($buf) >= PenataLembar::SAMPEL) {
                        $lebar = PenataLembar::lebarKolom($header, $buf);
                        fwrite($f, self::barisXml(1, $header, true, $lebar));

                        foreach ($buf as $b) {
                            fwrite($f, self::barisXml(++$n, $b, false, $lebar));
                        }

                        $buf = [];
                    }

                    continue;
                }

                fwrite($f, self::barisXml(++$n, $r, false, $lebar));
            }

            if ($lebar === null) {
                $lebar = PenataLembar::lebarKolom($header, $buf);
                fwrite($f, self::barisXml(1, $header, true, $lebar));

                foreach ($buf as $b) {
                    fwrite($f, self::barisXml(++$n, $b, false, $lebar));
                }
            }

        } catch (Throwable $e) {
            fclose($f);
            @unlink($isi);

            throw $e;
        }

        fclose($f);

        $jumlahKol   = max(1, count($header));
        $kunci       = PenataLembar::kolomKunci($header);
        $barisHeader = 1;
        $cols        = '';

        foreach ($lebar as $j => $w) {
            $cols .= '<col min="' . ($j + 1) . '" max="' . ($j + 1) . '" width="' . $w . '" customWidth="1"/>';
        }

        $pane = '<pane' . ($kunci > 0 ? ' xSplit="' . $kunci . '"' : '') . ' ySplit="' . $barisHeader . '" topLeftCell="' . self::kolom($kunci) . ($barisHeader + 1)
            . '" activePane="' . ($kunci > 0 ? 'bottomRight' : 'bottomLeft') . '" state="frozen"/>';
        $view   = '<sheetViews><sheetView tabSelected="1" workbookViewId="0">' . $pane . '<selection activeCell="A1" sqref="A1"/></sheetView></sheetViews>';
        $kepala = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:' . $akhir . max(1, $n) . '"/>' . $view
            . ($cols === '' ? '' : '<cols>' . $cols . '</cols>') . '<sheetData>';
        $ekor = '</sheetData><autoFilter ref="A' . $barisHeader . ':' . $akhir . $n . '"/>'
            . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="' . (PenataLembar::lanskap($jumlahKol) ? 'landscape' : 'portrait') . '" fitToWidth="1" fitToHeight="0"/></worksheet>';

        $sheetBerkas = self::berkasSementara('xlsxsheet');
        $out         = fopen($sheetBerkas, 'wb');
        $in          = fopen($isi, 'rb');

        if ($out === false || $in === false) {
            @unlink($isi);
            @unlink($sheetBerkas);

            throw new RuntimeException('Tidak dapat membuat berkas ekspor.');
        }

        fwrite($out, $kepala);
        stream_copy_to_stream($in, $out);
        fwrite($out, $ekor);
        fclose($in);
        fclose($out);
        @unlink($isi);

        $hasil = self::berkasSementara('xlsx');
        $zip   = new ZipArchive();

        if ($zip->open($hasil, ZipArchive::OVERWRITE) !== true) {
            @unlink($sheetBerkas);
            @unlink($hasil);

            throw new RuntimeException('Tidak dapat membuat berkas ekspor.');
        }

        $namaSheet = mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/u', ' ', $judulSheet) ?? 'Data', 0, 31);
        $kutip     = self::esc("'" . str_replace("'", "''", $namaSheet) . "'");
        self::tambahPaket(
            $zip,
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>',
            '<sheet name="' . self::esc($namaSheet) . '" sheetId="1" r:id="rId1"/>',
            '<definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">' . $kutip . '!$A$' . $barisHeader . ':$' . $akhir . '$' . $n . '</definedName>'
            . '<definedName name="_xlnm.Print_Titles" localSheetId="0">' . $kutip . '!$' . $barisHeader . ':$' . $barisHeader . '</definedName>',
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>',
            1,
        );
        $zip->addFile($sheetBerkas, 'xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($sheetBerkas);

        return $hasil;
    }

    /**
     * Satu `<row>` data/header (sama dengan isi loop {@see xmlSheet()}).
     *
     * @param list<string> $r
     * @param list<int>    $lebar
     */
    private static function barisXml(int $n, array $r, bool $header, array $lebar): string
    {
        $sel  = '';
        $gaya = $header ? ' s="3"' : ' s="4"';

        foreach ($r as $j => $v) {
            $sel .= '<c r="' . self::kolom($j) . $n . '" t="inlineStr"' . $gaya . '><is><t xml:space="preserve">' . self::esc($v) . '</t></is></c>';
        }

        $ht = PenataLembar::tinggiBaris($r, $header ? array_map(static fn (int $w): int => $w - 2, $lebar) : $lebar);

        return '<row r="' . $n . '"' . ($ht === null ? '' : ' ht="' . $ht . '" customHeight="1"') . '>' . $sel . '</row>';
    }

    private static function berkasSementara(string $awalan): string
    {
        $tmp = tempnam(sys_get_temp_dir(), $awalan);

        if ($tmp === false) {
            throw new RuntimeException('Tidak dapat membuat berkas ekspor.');
        }

        return $tmp;
    }

    /** Bagian paket OOXML selain worksheet (tipe konten, relasi, workbook, gaya) — dipakai {@see xlsxBanyak()} dan {@see xlsxBertahap()}. */
    private static function tambahPaket(ZipArchive $zip, string $override, string $daftar, string $nama, string $relasi, int $jumlah): void
    {
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . $override
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<bookViews><workbookView activeTab="0"/></bookViews>'
            . '<sheets>' . $daftar . '</sheets>'
            . '<definedNames>' . $nama . '</definedNames></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $relasi
            . '<Relationship Id="rId' . ($jumlah + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
        // Gaya (CR-213 R1): 0 = bawaan POLOS (sel tanpa `s` dan semua sel di luar tabel — tanpa garis, format General, supaya
        // angka yang diketik pengguna di luar tabel tetap angka), 1 = judul (tebal), 2 = teks atas multi-baris, 3 = header
        // (tebal, latar lembut, garis tepi, rata tengah, wrap), 4 = data tabel (ditulis eksplisit: garis tepi, rata atas,
        // wrap, format "@" teks).
        $tepi  = static fn (string $sisi): string => '<' . $sisi . ' style="thin"><color rgb="FF' . PenataLembar::WARNA_GARIS . '"/></' . $sisi . '>';
        $garis = $tepi('left') . $tepi('right') . $tepi('top') . $tepi('bottom') . '<diagonal/>';
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF' . PenataLembar::WARNA_HEADER . '"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border>' . $garis . '</border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="5">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            . '<xf numFmtId="49" fontId="1" fillId="2" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    }

    /**
     * XML satu worksheet + koordinat yang dipakai workbook (definedNames).
     *
     * @param list<string>                             $header
     * @param list<list<string>>                       $baris
     * @param list<array{teks: string, gaya?: string}> $atas
     *
     * @return array{xml: string, akhir: string, barisHeader: int, barisAkhir: int}
     */
    private static function xmlSheet(array $header, array $baris, array $atas, bool $terpilih): array
    {
        // CR-213: tampilan "siap baca" lewat aturan bersama PenataLembar — isi sel tetap teks (inlineStr), urutan kolom tetap.
        $jumlahKol   = max(1, count($header));
        $akhir       = self::kolom($jumlahKol - 1);
        $lebar       = PenataLembar::lebarKolom($header, $baris);
        $barisHeader = count($atas) + 1;
        $barisAkhir  = $barisHeader + count($baris);
        $kunci       = PenataLembar::kolomKunci($header);

        $rows   = '';
        $n      = 0;
        $gabung = [];

        // Baris atas (judul/subjudul/teks): satu sel A, digabung selebar header.
        foreach ($atas as $a) {
            $n++;
            $teks   = $a['teks'];
            $gaya   = ($a['gaya'] ?? '') === 'judul' ? ' s="1"' : (($a['gaya'] ?? '') === 'wrap' ? ' s="2"' : '');
            $tinggi = ($a['gaya'] ?? '') === 'wrap' ? ' ht="' . (15 * (substr_count(str_replace("\r\n", "\n", $teks), "\n") + 1)) . '" customHeight="1"' : '';
            $sel    = $teks === '' ? '' : '<c r="A' . $n . '" t="inlineStr"' . $gaya . '><is><t xml:space="preserve">' . self::esc($teks) . '</t></is></c>';

            if ($teks !== '' && $akhir !== 'A') {
                $gabung[] = '<mergeCell ref="A' . $n . ':' . $akhir . $n . '"/>';
            }

            $rows .= '<row r="' . $n . '"' . $tinggi . '>' . $sel . '</row>';
        }

        foreach ([$header, ...$baris] as $i => $r) {
            $n++;
            $sel  = '';
            $gaya = $i === 0 ? ' s="3"' : ' s="4"';

            foreach ($r as $j => $v) {
                $sel .= '<c r="' . self::kolom($j) . $n . '" t="inlineStr"' . $gaya . '><is><t xml:space="preserve">' . self::esc($v) . '</t></is></c>';
            }

            // Header: ruang tombol autofilter (±2 karakter) tidak dipakai teks, jadi tinggi dihitung dengan lebar dikurangi 2.
            $ht = PenataLembar::tinggiBaris($r, $i === 0 ? array_map(static fn (int $w): int => $w - 2, $lebar) : $lebar);
            $rows .= '<row r="' . $n . '"' . ($ht === null ? '' : ' ht="' . $ht . '" customHeight="1"') . '>' . $sel . '</row>';
        }

        $merge = $gabung === [] ? '' : '<mergeCells count="' . count($gabung) . '">' . implode('', $gabung) . '</mergeCells>';
        $cols  = '';

        foreach ($lebar as $j => $w) {
            $cols .= '<col min="' . ($j + 1) . '" max="' . ($j + 1) . '" width="' . $w . '" customWidth="1"/>';
        }

        $pane = '<pane' . ($kunci > 0 ? ' xSplit="' . $kunci . '"' : '') . ' ySplit="' . $barisHeader . '" topLeftCell="' . self::kolom($kunci) . ($barisHeader + 1)
            . '" activePane="' . ($kunci > 0 ? 'bottomRight' : 'bottomLeft') . '" state="frozen"/>';
        $view   = '<sheetViews><sheetView' . ($terpilih ? ' tabSelected="1"' : '') . ' workbookViewId="0">' . $pane . '<selection activeCell="A1" sqref="A1"/></sheetView></sheetViews>';
        $saring = '<autoFilter ref="A' . $barisHeader . ':' . $akhir . $barisAkhir . '"/>';
        $cetak  = '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="' . (PenataLembar::lanskap($jumlahKol) ? 'landscape' : 'portrait') . '" fitToWidth="1" fitToHeight="0"/>';

        return [
            'xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:' . $akhir . max(1, $n) . '"/>' . $view
                . ($cols === '' ? '' : '<cols>' . $cols . '</cols>') . '<sheetData>' . $rows . '</sheetData>' . $saring . $merge . $cetak . '</worksheet>',
            'akhir'       => $akhir,
            'barisHeader' => $barisHeader,
            'barisAkhir'  => $barisAkhir,
        ];
    }

    /** Huruf kolom Excel dari indeks 0 (A, B, …, Z, AA, …). */
    public static function kolom(int $i): string
    {
        $s = '';

        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }

        return $s;
    }

    private static function esc(string $v): string
    {
        // Buang karakter kontrol yang tidak sah di XML 1.0.
        $v = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $v);

        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
