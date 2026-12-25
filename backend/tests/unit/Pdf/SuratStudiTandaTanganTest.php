<?php

declare(strict_types=1);

namespace Tests\Unit\Pdf;

use App\Libraries\Pdf\DokumenPdf;
use App\Libraries\Pdf\KopResmi;
use App\Libraries\Pdf\TcpdfRenderer;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * CR-366 (L-09): blok tanda tangan surat Tugas/Izin Belajar tidak boleh terbelah dua halaman, berapa pun panjang isinya.
 *
 * @internal
 */
final class SuratStudiTandaTanganTest extends CIUnitTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function surat(): iterable
    {
        yield 'Tugas Belajar' => ['tb', 'pdf/surat_tb'];

        yield 'Izin Belajar' => ['ib', 'pdf/surat_ib'];
    }

    #[DataProvider('surat')]
    public function testBlokTandaTanganUtuhSatuHalaman(string $kunci, string $view): void
    {
        $halaman = [];

        // Perihal dipanjangkan bertahap supaya batas halaman jatuh sebelum, di dalam, dan sesudah blok tanda tangan.
        for ($baris = 0; $baris <= 24; $baris += 2) {
            $data = array_fill_keys(["ds_{$kunci}", "no_ds_{$kunci}", "tgl_ds_{$kunci}", 'gol_ruang', 'institusi_pendidikan', 'jabatan', 'jenjang_pendidikan_singkat', 'jurusan_pendidikan', 'lembaga_yang_mendanai', 'nama', 'nip', 'no_sk', 'pangkat', 'satker', 'tembusan', 'up'], '')
                + ["perihal_ds_{$kunci}" => str_repeat('Perihal surat yang panjang sekali untuk mengisi satu baris penuh surat ', $baris), 'lama_tahun' => '1.90', 'tgl_mulai' => '2027-01-10', 'tgl_akhir' => '2029-01-09', 'created_at' => '2026-12-22 08:00:00', 'updated_at' => '2026-12-22 08:00:00'];
            $html = view($view, [$kunci => $data, 'kabiro' => ['nip' => 'NIPKABIRO', 'nama' => 'NAMAKABIRO', 'jabatan' => 'JABATANKABIRO'], 'tujuan' => 'Biro', 'pangkat' => 'Penata (III/c)']);
            $pdf  = (new TcpdfRenderer())->render(new DokumenPdf('Surat', $html, KopResmi::html('K', 'U', 'Jalan Uji'), marginAtasKop: 42.0));

            [$atas, $yAtas]   = $this->letak($pdf, 'Ditetapkan');
            [$bawah, $yBawah] = $this->letak($pdf, 'NIPKABIRO');

            $this->assertSame($atas, $bawah, "{$baris} baris perihal: tanda tangan satu halaman");
            $this->assertGreaterThan($yBawah, $yAtas, "{$baris} baris perihal: \"Ditetapkan\" di atas NIP");
            $halaman[$atas] = true;

            // CR-385 (U-41): tanda tangan surat Tugas Belajar tidak sendirian; butir 3 selalu ikut di halamannya.
            if ($kunci === 'tb') {
                $this->assertSame($atas, $this->letak($pdf, 'mengabdikan')[0], "{$baris} baris perihal: butir 3 sehalaman");
            }
        }

        $this->assertCount(2, $halaman, 'uji mencakup tanda tangan yang pindah halaman');
    }

    /**
     * @return array{int, float} urutan aliran halaman dan koordinat y (dari bawah halaman)
     */
    private function letak(string $pdf, string $cari): array
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $aliran);

        foreach ($aliran[1] as $ke => $mentah) {
            $isi = @gzuncompress($mentah);

            if ($isi === false || ($pos = strpos($isi, $cari)) === false) {
                continue;
            }

            $this->assertGreaterThan(0, preg_match_all('/BT\s+[-\d.]+\s+([-\d.]+)\s+Td/', substr($isi, 0, $pos), $m));

            return [$ke, (float) end($m[1])];
        }

        $this->fail('teks "' . $cari . '" tidak ditemukan di PDF');
    }
}
