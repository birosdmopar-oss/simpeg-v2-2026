<?php

declare(strict_types=1);

namespace App\Libraries\Xlsx;

use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Penata lembar ekspor XLSX "siap baca" (CR-213, permintaan Horii 02-12-2026) — SATU sumber aturan tampilan untuk semua
 * eksportir; isi sel dan urutan kolom TIDAK diubah:
 *
 * - header tebal, latar lembut, garis tepi tipis, rata tengah, wrap; data rata atas, wrap, garis tepi tipis;
 * - baris header dibekukan (freeze), plus kolom kunci di kiri bila ada ({@see self::kolomKunci()}: No / NIP / Nama);
 * - autofilter di baris header;
 * - lebar kolom mengikuti isi (sampel {@see self::SAMPEL} baris pertama — murah untuk berkas besar) dalam batas
 *   {@see self::LEBAR_MIN}..{@see self::LEBAR_MAKS}; teks lebih panjang di-wrap;
 * - cetak: kertas A4, lanskap bila kolom > {@see self::KOLOM_LANSKAP}, muat selebar halaman, baris header berulang;
 * - sel aktif A1, lembar pertama aktif.
 *
 * Dipakai penulis XML {@see \App\Libraries\Kepegawaian\Pegawai\EksporTabel::xlsx()} (aturan lebar/kunci/cetak dari kelas
 * ini) dan eksportir PhpSpreadsheet lewat {@see self::terapkan()}.
 */
final class PenataLembar
{
    public const SAMPEL = 500;

    public const LEBAR_MIN = 8;

    public const LEBAR_MAKS = 60;

    public const KOLOM_LANSKAP = 6;

    /** Latar header (biru muda lembut) dan warna garis tepi. */
    public const WARNA_HEADER = 'DDEBF7';

    public const WARNA_GARIS = 'A6A6A6';

    /** Kolom kunci di kiri yang ikut dibekukan (dibandingkan tanpa beda huruf besar/kecil, tanpa titik/spasi tepi). */
    private const KUNCI = ['no', 'nip', 'nama', 'nama pegawai', 'nip/nama'];

    private function __construct()
    {
    }

    /**
     * Lebar kolom (satuan karakter Excel) dari header dan sampel baris: baris terpanjang per sel (teks multi-baris
     * dihitung per baris), +2 ruang, dibatasi LEBAR_MIN..LEBAR_MAKS.
     *
     * @param list<string>       $header
     * @param list<list<string>> $baris
     *
     * @return list<int>
     */
    public static function lebarKolom(array $header, array $baris): array
    {
        $lebar = [];

        foreach ($header as $j => $h) {
            // Header boleh wrap: cukup kata terpanjangnya, tidak harus seluruh judul satu baris; +2 untuk tombol autofilter.
            $kata      = preg_split('/\s+/u', trim($h)) ?: [''];
            $lebar[$j] = max(array_map(self::panjang(...), $kata)) + 2;
        }

        foreach (array_slice($baris, 0, self::SAMPEL) as $r) {
            foreach ($r as $j => $v) {
                if ($v === '') {
                    continue;
                }

                foreach (preg_split('/\R/u', $v) ?: [] as $bagian) {
                    $lebar[$j] = max($lebar[$j] ?? 0, self::panjang($bagian));
                }
            }
        }

        $hasil = [];

        for ($j = 0, $n = max(count($header), $lebar === [] ? 0 : max(array_keys($lebar)) + 1); $j < $n; $j++) {
            $hasil[] = max(self::LEBAR_MIN, min(self::LEBAR_MAKS, ($lebar[$j] ?? 0) + 2));
        }

        return $hasil;
    }

    /**
     * Jumlah kolom kunci di kiri (berurutan dari kolom A) yang dibekukan: No, NIP, Nama. 0 bila kolom A bukan kunci.
     *
     * @param list<string> $header
     */
    public static function kolomKunci(array $header): int
    {
        $n = 0;

        foreach (array_slice($header, 0, 3) as $h) {
            if (! in_array(mb_strtolower(trim($h, " .\t")), self::KUNCI, true)) {
                break;
            }

            $n++;
        }

        // Hanya "No" saja tidak cukup berguna untuk dibekukan.
        return $n === 1 && mb_strtolower(trim($header[0] ?? '', ' .')) === 'no' ? 0 : $n;
    }

    public static function lanskap(int $jumlahKolom): bool
    {
        return $jumlahKolom > self::KOLOM_LANSKAP;
    }

    /**
     * Perkiraan tinggi baris (pt) untuk sel ber-wrap: jumlah baris terpanjang × 15; null bila satu baris (tinggi bawaan).
     *
     * @param list<string> $sel
     * @param list<int>    $lebar
     */
    public static function tinggiBaris(array $sel, array $lebar): ?int
    {
        $baris = 1;

        foreach ($sel as $j => $v) {
            $muat = max(1, ($lebar[$j] ?? self::LEBAR_MIN) - 1);

            if (strlen($v) <= $muat && ! str_contains($v, "\n")) {
                continue; // cepat: muat satu baris (byte ≥ karakter)
            }

            $n = 0;

            foreach (preg_split('/\R/u', $v) ?: [] as $bagian) {
                $n += max(1, (int) ceil(self::panjang($bagian) / $muat));
            }

            $baris = max($baris, $n);
        }

        return $baris > 1 ? min(409, 15 * $baris) : null;
    }

    /**
     * Terapkan aturan yang sama ke lembar PhpSpreadsheet.
     *
     * @param int  $barisHeader   nomor baris header TERAKHIR (data mulai baris berikutnya)
     * @param int  $barisHeaderAwal nomor baris header pertama (header dua baris → beda dengan $barisHeader)
     * @param bool $gayaHeader    beri gaya header/data dan lebar kolom (false untuk templat legacy yang tata letaknya dikunci)
     * @param bool $filter        autofilter di baris header (tidak untuk header dua baris bergabung)
     */
    public static function terapkan(Worksheet $sheet, int $barisHeaderAwal, int $barisHeader, int $jumlahKolom, int $kolomBeku = 0, bool $gayaHeader = true, bool $filter = true): void
    {
        $akhirKol = self::huruf($jumlahKolom - 1);
        $akhirBrs = max($barisHeader, $sheet->getHighestDataRow());

        if ($gayaHeader) {
            $header = [];
            $baris  = [];

            for ($j = 1; $j <= $jumlahKolom; $j++) {
                $header[] = (string) $sheet->getCell([$j, $barisHeader])->getFormattedValue();
            }

            for ($r = $barisHeader + 1, $batas = min($akhirBrs, $barisHeader + self::SAMPEL); $r <= $batas; $r++) {
                $baris[] = array_map(static fn (int $j): string => (string) $sheet->getCell([$j, $r])->getFormattedValue(), range(1, $jumlahKolom));
            }

            foreach (self::lebarKolom($header, $baris) as $j => $w) {
                $sheet->getColumnDimension(self::huruf($j))->setWidth($w);
            }

            $garis = ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::WARNA_GARIS]];
            $sheet->getStyle("A{$barisHeaderAwal}:{$akhirKol}{$barisHeader}")->applyFromArray([
                'font'      => ['bold' => true],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::WARNA_HEADER]],
                'borders'   => ['allBorders' => $garis],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);

            if ($akhirBrs > $barisHeader) {
                $sheet->getStyle('A' . ($barisHeader + 1) . ":{$akhirKol}{$akhirBrs}")->applyFromArray([
                    'borders'   => ['allBorders' => $garis],
                    'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                ]);
            }
        }

        $sheet->freezePane(self::huruf($kolomBeku) . ($barisHeader + 1));

        if ($filter) {
            $sheet->setAutoFilter("A{$barisHeader}:{$akhirKol}{$akhirBrs}");
        }

        $setup = $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd($barisHeaderAwal, $barisHeader);

        if (self::lanskap($jumlahKolom)) {
            $setup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        }

        $sheet->setSelectedCells('A1');
        $sheet->getParent()?->setActiveSheetIndex(0);
    }

    /** Huruf kolom Excel dari indeks 0 (A, B, …, Z, AA, …). */
    public static function huruf(int $i): string
    {
        $s = '';

        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }

        return $s;
    }

    /** Lebar tampilan teks (karakter lebar penuh dihitung 2). */
    private static function panjang(string $v): int
    {
        return mb_strwidth($v, 'UTF-8');
    }
}
