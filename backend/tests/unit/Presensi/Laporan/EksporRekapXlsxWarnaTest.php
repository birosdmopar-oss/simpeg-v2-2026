<?php

declare(strict_types=1);

namespace Tests\Unit\Presensi\Laporan;

use App\Libraries\Presensi\Laporan\EksporRekapXlsx;
use App\Libraries\Presensi\Rekap\KlasifikasiKehadiran;
use CodeIgniter\Test\CIUnitTestCase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * CR-321: warna hari non-kerja XLSX Rekap Kehadiran harian diterapkan per rentang vertikal berurutan, bukan per sel.
 * Warna & isi tiap sel harus sama dengan aturan lama: Sabtu/Minggu `C5D9F1`, libur `F2DCDB`, hari lain tanpa isian warna —
 * termasuk pegawai yang masuk di hari Sabtu (memutus rentang) dan rentang yang berlanjut sampai baris terakhir. Data fiktif.
 *
 * @internal
 */
final class EksporRekapXlsxWarnaTest extends CIUnitTestCase
{
    public function testWarnaPerSelSamaDenganAturanLama(): void
    {
        $W       = KlasifikasiKehadiran::WEEKEND;
        $L       = KlasifikasiKehadiran::LIBUR;
        $tanggal = ['2026-12-04', '2026-12-05', '2026-12-25'];
        // Kolom 2026-12-05 (Sabtu): weekend, weekend, H (masuk Sabtu), weekend, weekend → dua rentang terpisah.
        $pola = [
            ['TK', $W, $L],
            ['H', $W, $L],
            ['C', 'H', $L],
            [null, $W, 'H'],
            ['DL', $W, $L],
        ];
        $baris = [];

        foreach ($pola as $i => $kode) {
            $baris[] = ['no' => $i + 1, 'nama' => 'Pegawai ' . $i, 'nip' => sprintf('1990010120150110%02d', $i), 'unit' => 'U', 'satker' => 'S', 'harian' => array_combine($tanggal, $kode)];
        }

        $berkas = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($berkas, EksporRekapXlsx::harian('Judul', $tanggal, ['2026-12-25'], $baris));

        try {
            $sheet = IOFactory::load($berkas)->getActiveSheet();

            foreach ($pola as $i => $kode) {
                $r = 9 + $i;

                foreach ($kode as $k => $nilai) {
                    $sel   = [6 + $k, $r];
                    $fill  = $sheet->getStyle($sel)->getFill();
                    $warna = match ($nilai) {
                        $W      => 'C5D9F1',
                        $L      => 'F2DCDB',
                        default => null,
                    };

                    if ($warna === null) {
                        $this->assertSame(Fill::FILL_NONE, $fill->getFillType(), "sel kolom {$k} baris {$r} tanpa warna");
                        $this->assertSame($nilai ?? '', (string) $sheet->getCell($sel)->getValue());
                    } else {
                        $this->assertSame(Fill::FILL_SOLID, $fill->getFillType(), "sel kolom {$k} baris {$r} berwarna");
                        $this->assertSame($warna, $fill->getStartColor()->getRGB());
                        $this->assertSame('', (string) $sheet->getCell($sel)->getValue(), 'hari non-kerja kosong');
                    }
                }
            }

            // Baris sesudah data tidak ikut berwarna (rentang terakhir ditutup di baris data terakhir).
            $this->assertSame(Fill::FILL_NONE, $sheet->getStyle([7, 9 + count($pola)])->getFill()->getFillType());
        } finally {
            @unlink($berkas);
        }
    }
}
