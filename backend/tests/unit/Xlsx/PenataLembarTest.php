<?php

declare(strict_types=1);

namespace Tests\Unit\Xlsx;

use App\Libraries\Kepegawaian\Pegawai\EksporTabel;
use App\Libraries\Presensi\Laporan\EksporRekapXlsx;
use App\Libraries\Presensi\Laporan\EksporTukinXlsx;
use App\Libraries\Xlsx\PenataLembar;
use CodeIgniter\Test\CIUnitTestCase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use ZipArchive;

/**
 * CR-213 (permintaan Horii 02-12-2026): semua ekspor XLSX "siap baca" lewat satu penata {@see PenataLembar} — header
 * bergaya, freeze, autofilter, lebar kolom mengikuti isi (dibatasi), wrap, NIP tetap teks, cetak — tanpa mengubah isi sel
 * dan urutan kolom. Berkas dibaca ulang dengan PhpSpreadsheet (struktur OOXML sah). Data fiktif.
 *
 * @internal
 */
final class PenataLembarTest extends CIUnitTestCase
{
    private const NIP = '199001012015011001';

    public function testEksporTabelIsiSelTidakBerubahDanTampilanSiapBaca(): void
    {
        $header = ['No', 'NIP', 'Nama', 'Unit', 'Keterangan', 'A', 'B'];
        $baris  = [
            ['1', self::NIP, 'Ana Contoh', 'Biro Contoh', str_repeat('teks panjang ', 20), '=1+1', '0012'],
            ['2', '000000000000000002', 'Budi', '', "baris satu\nbaris dua", '', '3,5'],
        ];
        $isi = EksporTabel::xlsx($header, $baris, 'Daftar Pegawai');

        // Isi sel identik (dibaca ulang), semua teks: NIP 18 digit dan nol depan utuh, rumus tidak dievaluasi.
        $buku  = $this->baca($isi);
        $sheet = $buku->getActiveSheet();
        $this->assertSame([$header, ...$baris], $sheet->toArray(null, false, false, false));
        $this->assertSame('inlineStr', $sheet->getCell('B2')->getDataType(), 'NIP sel teks (bukan angka)');

        // Freeze header + kolom kunci (No, NIP, Nama), autofilter header..akhir data, sel aktif A1.
        $this->assertSame('D2', $sheet->getFreezePane());
        $this->assertSame('A1:G3', $sheet->getAutoFilter()->getRange());
        $this->assertSame('A1', $sheet->getSelectedCells());

        // Gaya header: tebal + latar lembut + garis tepi; data: garis tepi, rata atas, wrap.
        $h = $sheet->getStyle('A1');
        $this->assertTrue($h->getFont()->getBold());
        $this->assertSame(PenataLembar::WARNA_HEADER, $h->getFill()->getStartColor()->getRGB());
        $this->assertSame('thin', $h->getBorders()->getBottom()->getBorderStyle());
        $this->assertTrue($sheet->getStyle('E2')->getAlignment()->getWrapText());
        $this->assertSame('top', $sheet->getStyle('E2')->getAlignment()->getVertical());

        // Lebar mengikuti isi dalam batas; teks panjang dibatasi 60 dan baris setinggi isi.
        $this->assertGreaterThanOrEqual(20, $sheet->getColumnDimension('B')->getWidth(), 'NIP 18 digit muat');
        $this->assertSame((float) PenataLembar::LEBAR_MAKS, $sheet->getColumnDimension('E')->getWidth());
        $this->assertSame((float) PenataLembar::LEBAR_MIN, $sheet->getColumnDimension('F')->getWidth());
        $this->assertGreaterThan(15, $sheet->getRowDimension(2)->getRowHeight());

        // Cetak: > 6 kolom → lanskap, muat selebar halaman, header berulang.
        $this->assertSame(PageSetup::ORIENTATION_LANDSCAPE, $sheet->getPageSetup()->getOrientation());
        $this->assertSame(1, $sheet->getPageSetup()->getFitToWidth());
        $this->assertSame([1, 1], $sheet->getPageSetup()->getRowsToRepeatAtTop());
    }

    public function testBarisAtasHeaderBergeserDanTanpaKolomKunci(): void
    {
        $isi   = EksporTabel::xlsx(['Jenis', 'Jumlah'], [['A', '10']], 'Statistik', [['teks' => 'Judul', 'gaya' => 'judul'], ['teks' => '']]);
        $sheet = $this->baca($isi)->getActiveSheet();

        $this->assertSame('A4', $sheet->getFreezePane(), 'header baris 3, tanpa kolom kunci');
        $this->assertSame('A3:B4', $sheet->getAutoFilter()->getRange());
        $this->assertSame([3, 3], $sheet->getPageSetup()->getRowsToRepeatAtTop());
        $this->assertSame(PageSetup::ORIENTATION_PORTRAIT, $sheet->getPageSetup()->getOrientation());
        $this->assertSame(['Judul', ''], [(string) $sheet->getCell('A1')->getValue(), (string) $sheet->getCell('B1')->getValue()]);
    }

    /**
     * Review CR-213 M-1: gaya bawaan (xf 0) POLOS — sel di luar tabel (mis. Z500) dan baris judul gabungan tanpa garis dan
     * tanpa format "@" (angka yang diketik pengguna tetap angka); hanya header/data tabel yang bergaris dan berformat teks.
     */
    public function testGayaBawaanPolosDiLuarTabel(): void
    {
        $isi   = EksporTabel::xlsx(['NIP', 'Nama'], [[self::NIP, 'Ana']], 'Data', [['teks' => 'Judul', 'gaya' => 'judul'], ['teks' => 'Subjudul'], ['teks' => '']]);
        $sheet = $this->baca($isi)->getActiveSheet();

        foreach (['Z500', 'C3', 'B1', 'A2', 'B2', 'A7'] as $sel) {
            $gaya = $sheet->getStyle($sel);
            $this->assertSame('none', $gaya->getBorders()->getBottom()->getBorderStyle(), "{$sel} tanpa garis");
            $this->assertSame('General', $gaya->getNumberFormat()->getFormatCode(), "{$sel} format General");
        }

        foreach (['A4', 'B5'] as $sel) {
            $this->assertSame('thin', $sheet->getStyle($sel)->getBorders()->getBottom()->getBorderStyle(), "{$sel} tabel bergaris");
            $this->assertSame('@', $sheet->getStyle($sel)->getNumberFormat()->getFormatCode(), "{$sel} teks");
        }

        $styles = (string) $this->zip($isi)->getFromName('xl/styles.xml');
        $this->assertStringContainsString('<cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>', $styles, 'xf 0 polos');
    }

    public function testTanpaKolomTidakMenulisColsKosong(): void
    {
        $sheet = (string) $this->zip(EksporTabel::xlsx([], [], 'Kosong'))->getFromName('xl/worksheets/sheet1.xml');

        $this->assertStringNotContainsString('<cols></cols>', $sheet, 'review CR-213 L-1: <cols> kosong memicu perbaikan Excel');
    }

    public function testNamaSheetBertandaKutipAmanDiDefinedName(): void
    {
        $zip = $this->zip(EksporTabel::xlsx(['NIP'], [[self::NIP]], "Pegawai's <Data>"));
        $wb  = (string) $zip->getFromName('xl/workbook.xml');

        $this->assertStringContainsString('&apos;Pegawai&apos;&apos;s &lt;Data&gt;&apos;!$1:$1', $wb);
        $this->assertSame([[self::NIP]], array_slice($this->baca(EksporTabel::xlsx(['NIP'], [[self::NIP]], "Pegawai's <Data>"))->getActiveSheet()->toArray(null, false, false, false), 1));
    }

    public function testKolomKunciDanLebar(): void
    {
        $this->assertSame(3, PenataLembar::kolomKunci(['NO', 'NIP', 'NAMA', 'X']));
        $this->assertSame(2, PenataLembar::kolomKunci(['NIP', 'Nama Pegawai', 'Unit']));
        $this->assertSame(0, PenataLembar::kolomKunci(['No', 'Tag', 'Status']), '"No" saja tidak dibekukan');
        $this->assertSame(0, PenataLembar::kolomKunci(['Jenis', 'NIP']));
        $this->assertSame([8, 24, 60], PenataLembar::lebarKolom(['A', 'NIP', 'C'], [['x', self::NIP . '1234', str_repeat('y', 200)]]));
        $this->assertNull(PenataLembar::tinggiBaris(['pendek'], [20]));
        $this->assertSame(30, PenataLembar::tinggiBaris(["a\nb"], [20]));
    }

    public function testRekapRingkasPhpSpreadsheetIkutPenataIsiTetap(): void
    {
        $isi   = EksporRekapXlsx::ringkas(['Rekap Kehadiran', 'Periode: Oktober 2026'], ['NO', 'NAMA', 'NIP', 'HADIR'], [[1, 'Ana Contoh', self::NIP, 20]]);
        $sheet = $this->baca($isi)->getActiveSheet();

        $this->assertSame('D5', $sheet->getFreezePane(), 'judul 2 + kosong 1 → header baris 4');
        $this->assertSame('A4:D5', $sheet->getAutoFilter()->getRange());
        $this->assertSame(self::NIP, $sheet->getCell('C5')->getValue());
        $this->assertSame('s', $sheet->getCell('C5')->getDataType());
        $this->assertSame(20, $sheet->getCell('D5')->getValue(), 'angka tetap angka');
        $this->assertSame(PenataLembar::WARNA_HEADER, $sheet->getStyle('A4')->getFill()->getStartColor()->getRGB());
    }

    public function testTukinTemplatLegacyHanyaFreezeDanJudulCetak(): void
    {
        $isi   = EksporTukinXlsx::rekap('LAPORAN', 'Kementerian', 'Oktober 2026', [], ['kasus' => '', 'jabatan' => 'Kepala', 'nama' => 'Pejabat', 'nip' => '']);
        $sheet = $this->baca($isi)->getActiveSheet();

        $this->assertSame('D9', $sheet->getFreezePane());
        $this->assertSame('', $sheet->getAutoFilter()->getRange(), 'header dua baris bergabung: tanpa autofilter');
        $this->assertSame([7, 8], $sheet->getPageSetup()->getRowsToRepeatAtTop());
        $this->assertSame('NIP', $sheet->getCell('C7')->getValue(), 'tata letak paritas tetap');
        $this->assertSame(21.0, $sheet->getColumnDimension('C')->getWidth(), 'lebar templat tetap');
    }

    /**
     * Semua penulis XLSX lewat penata: penulis XML hanya {@see EksporTabel}, eksportir PhpSpreadsheet wajib memanggil
     * {@see PenataLembar::terapkan()} — penulis baru tanpa penata gagal di sini.
     */
    public function testSemuaPenulisXlsxMemakaiPenata(): void
    {
        $penulis = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(APPPATH, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->getExtension() !== 'php') {
                continue;
            }

            $kode = (string) file_get_contents($f->getPathname());

            // Review CR-213 L-4: semua cara menulis XLSX (writer PhpSpreadsheet langsung/IOFactory, XML mentah); penata wajib
            // DIPANGGIL (bukan sekadar disebut di use/komentar).
            // `new Xlsx(` saja tidak dipakai: reader (ImporQna) juga bernama Xlsx; writer dikenali dari impor `Writer\Xlsx`.
            if (preg_match('/Writer\\\\Xlsx\b|createWriter\(|spreadsheetml\.sheet\.main\+xml/', $kode) === 1) {
                $penulis[str_replace('\\', '/', substr($f->getPathname(), strlen(APPPATH)))] = preg_match('/PenataLembar::(terapkan|lebarKolom)\(/', $kode) === 1;
            }
        }

        ksort($penulis);
        $this->assertSame([
            'Libraries/Kepegawaian/Pegawai/EksporTabel.php'  => true,
            'Libraries/Presensi/Laporan/EksporRekapXlsx.php' => true,
            'Libraries/Presensi/Laporan/EksporTukinXlsx.php' => true,
        ], $penulis);
    }

    private function baca(string $isi): Spreadsheet
    {
        $f = tempnam(sys_get_temp_dir(), 'pl');
        file_put_contents((string) $f, $isi);

        try {
            return IOFactory::createReader('Xlsx')->load((string) $f);
        } finally {
            @unlink((string) $f);
        }
    }

    private function zip(string $isi): ZipArchive
    {
        $f = (string) tempnam(sys_get_temp_dir(), 'pl');
        file_put_contents($f, $isi);
        $zip = new ZipArchive();
        $zip->open($f);

        return $zip;
    }
}
