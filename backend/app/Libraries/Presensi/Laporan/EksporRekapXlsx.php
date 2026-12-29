<?php

declare(strict_types=1);

namespace App\Libraries\Presensi\Laporan;

use App\Libraries\Presensi\Rekap\KlasifikasiKehadiran;
use App\Libraries\Xlsx\PenataLembar;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Penulis XLSX rekap D-09b ringkas dan harian (PhpSpreadsheet, ADR-032), dibangun server [V2] (legacy: ekspor DataTables
 * di browser untuk ringkas; `.xls` Excel 97 untuk harian). NIP & tanggal ditulis sebagai teks eksplisit (NIP 18 digit
 * tidak menjadi angka ilmiah); semua nilai teks ditulis sebagai string (tidak pernah dievaluasi sebagai rumus).
 *
 * Rekap uang makan TIDAK ditulis di sini sejak CR-183: dua kolom teks itu (hanya header tebal) ditulis
 * `Kepegawaian\Pegawai\EksporTabel::xlsx()` dari {@see RekapUangMakanService::xlsx()} (±110.000 baris lewat
 * PhpSpreadsheet melewati target memori ADR-035).
 */
final class EksporRekapXlsx
{
    public const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const WARNA_WEEKEND = 'C5D9F1';

    private const WARNA_LIBUR = 'F2DCDB';

    private function __construct()
    {
    }

    /**
     * Tabel ringkas: baris judul, satu baris kosong, header, data. Kolom ke-3 (NIP) teks; angka sebagai angka.
     *
     * @param list<string>                   $judul
     * @param list<string>                   $header
     * @param list<list<int|string>>         $baris
     */
    public static function ringkas(array $judul, array $header, array $baris, string $namaSheet = 'Rekap Presensi', ?int $kolomNip = 3): string
    {
        $buku  = new Spreadsheet();
        $sheet = $buku->getActiveSheet()->setTitle($namaSheet);
        $r     = 1;

        foreach ($judul as $teks) {
            self::teks($sheet, 1, $r++, $teks);
        }

        if ($judul !== []) {
            $r++;
        }

        foreach ($header as $i => $teks) {
            self::teks($sheet, $i + 1, $r, $teks);
        }

        $sheet->getStyle([1, $r, count($header), $r])->getFont()->setBold(true);
        $barisHeader = $r;

        foreach ($baris as $isi) {
            $r++;

            foreach ($isi as $i => $nilai) {
                is_int($nilai) && $i + 1 !== $kolomNip
                    ? $sheet->setCellValue([$i + 1, $r], $nilai)
                    : self::teks($sheet, $i + 1, $r, (string) $nilai);
            }
        }

        // CR-213: tampilan siap baca (gaya header/data, lebar, freeze, autofilter, cetak); isi sel tidak berubah.
        PenataLembar::terapkan($sheet, $barisHeader, $barisHeader, max(1, count($header)), PenataLembar::kolomKunci($header));

        return self::tulis($buku);
    }

    /**
     * Grid harian [K `L_presensi.php:1156-1424`]: judul gabungan baris 1–6; header baris 7 `NO, NAMA, NIP, UNIT ES.I,
     * UNIT ES.II, TANGGAL…, KETERANGAN` (KETERANGAN digabung baris 7–8, isinya kosong [K `:1340-1341`]); baris 8 nomor hari;
     * data mulai baris 9; hari non-kerja kosong berwarna (Sabtu/Minggu `C5D9F1`, libur `F2DCDB`).
     *
     * @param list<string> $tanggal semua tanggal kalender sampai batas
     * @param list<string> $libur
     * @param list<array{no: int, nama: string, nip: string, unit: string, satker: string, harian: array<string, string|null>}> $baris
     */
    public static function harian(string $judul, array $tanggal, array $libur, array $baris): string
    {
        $buku   = new Spreadsheet();
        $sheet  = $buku->getActiveSheet()->setTitle('Laporan Kehadiran');
        $jumlah = count($tanggal);
        $akhir  = 5 + max(1, $jumlah) + 1;
        $libur  = array_fill_keys($libur, true);

        $sheet->mergeCells([1, 1, $akhir, 6]);
        self::teks($sheet, 1, 1, $judul);
        $sheet->getStyle([1, 1, $akhir, 6])->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

        foreach (['NO', 'NAMA', 'NIP', 'UNIT ES.I', 'UNIT ES.II'] as $i => $teks) {
            $sheet->mergeCells([$i + 1, 7, $i + 1, 8]);
            self::teks($sheet, $i + 1, 7, $teks);
        }

        self::teks($sheet, 6, 7, 'TANGGAL');
        $sheet->mergeCells([6, 7, max(6, 5 + $jumlah), 7]);
        $sheet->mergeCells([$akhir, 7, $akhir, 8]);
        self::teks($sheet, $akhir, 7, 'KETERANGAN');

        foreach ($tanggal as $i => $t) {
            $sheet->setCellValue([6 + $i, 8], (int) substr($t, 8, 2));
        }

        $sheet->getStyle([1, 7, $akhir, 8])->getFont()->setBold(true);
        $r = 8;
        // CR-321: warna hari non-kerja diterapkan per rentang vertikal berurutan (kolom tanggal × baris berturut-turut dengan
        // warna sama), bukan per sel — warna tiap sel tetap sama persis, objek gaya jauh lebih sedikit. [kolom => [warna, baris awal]]
        $rentang = [];

        foreach ($baris as $b) {
            $r++;
            $sheet->setCellValue([1, $r], $b['no']);
            self::teks($sheet, 2, $r, $b['nama']);
            self::teks($sheet, 3, $r, $b['nip']);
            self::teks($sheet, 4, $r, $b['unit']);
            self::teks($sheet, 5, $r, $b['satker']);

            foreach ($tanggal as $i => $t) {
                $kode = $b['harian'][$t] ?? null;

                $warna = match ($kode) {
                    KlasifikasiKehadiran::WEEKEND => self::WARNA_WEEKEND,
                    KlasifikasiKehadiran::LIBUR   => self::WARNA_LIBUR,
                    default                       => null,
                };

                if (isset($rentang[$i]) && $rentang[$i][0] !== $warna) {
                    self::warnai($sheet, 6 + $i, $rentang[$i][1], $r - 1, $rentang[$i][0]);
                    unset($rentang[$i]);
                }

                if ($warna !== null) {
                    $rentang[$i] ??= [$warna, $r];

                    continue;
                }

                if ($kode !== null) {
                    self::teks($sheet, 6 + $i, $r, $kode);
                }
            }
        }

        foreach ($rentang as $i => [$warna, $awal]) {
            self::warnai($sheet, 6 + $i, $awal, $r, $warna);
        }

        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);

        // CR-213: templat grid legacy (header dua baris bergabung) — tata letak tetap; hanya lebar kolom (identitas mengikuti
        // isi, tanggal sempit), freeze NO/NAMA/NIP + header, judul cetak berulang, sel aktif A1. Tanpa autofilter.
        $sampel = array_map(static fn (array $b): array => [(string) $b['no'], $b['nama'], $b['nip'], $b['unit'], $b['satker']], array_slice($baris, 0, PenataLembar::SAMPEL));

        foreach (PenataLembar::lebarKolom(['NO', 'NAMA', 'NIP', 'UNIT ES.I', 'UNIT ES.II'], $sampel) as $j => $w) {
            $sheet->getColumnDimension(PenataLembar::huruf($j))->setWidth($w);
        }

        for ($i = 0; $i < $jumlah; $i++) {
            $sheet->getColumnDimension(PenataLembar::huruf(5 + $i))->setWidth(5);
        }

        $sheet->getColumnDimension(PenataLembar::huruf($akhir - 1))->setWidth(20);
        PenataLembar::terapkan($sheet, 7, 8, $akhir, 3, false, false);

        return self::tulis($buku);
    }

    /** Isi solid `$warna` pada kolom `$kolom` baris `$awal`..`$akhir` (CR-321). */
    private static function warnai(Worksheet $sheet, int $kolom, int $awal, int $akhir, string $warna): void
    {
        $sheet->getStyle([$kolom, $awal, $kolom, $akhir])->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($warna);
    }

    private static function teks(Worksheet $sheet, int $kolom, int $baris, string $nilai): void
    {
        $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($kolom) . $baris, $nilai, DataType::TYPE_STRING);
    }

    private static function tulis(Spreadsheet $buku): string
    {
        $aliran = fopen('php://memory', 'w+b');

        if ($aliran === false) {
            throw new \RuntimeException('Gagal membuat berkas XLSX.');
        }

        try {
            (new Xlsx($buku))->save($aliran);
            rewind($aliran);

            return (string) stream_get_contents($aliran);
        } finally {
            fclose($aliran);
            $buku->disconnectWorksheets();
        }
    }
}
