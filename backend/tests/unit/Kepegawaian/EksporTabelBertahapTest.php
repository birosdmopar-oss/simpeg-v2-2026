<?php

declare(strict_types=1);

namespace Tests\Unit\Kepegawaian;

use App\Libraries\Kepegawaian\Pegawai\EksporTabel;
use CodeIgniter\Test\CIUnitTestCase;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use ZipArchive;

/**
 * CR-332: penulis bertahap {@see EksporTabel::csvBertahap()} / {@see EksporTabel::xlsxBertahap()} menghasilkan isi yang
 * sama dengan {@see EksporTabel::csv()} / {@see EksporTabel::xlsx()} (CSV byte demi byte; XLSX bagian demi bagian, karena
 * cap waktu ZIP berbeda), berkas sementara dihapus pemanggil, dan memori puncak jauh lebih kecil untuk banyak baris.
 *
 * @internal
 */
final class EksporTabelBertahapTest extends CIUnitTestCase
{
    private const HEADER = ['Nama', 'NIP', 'Jabatan', 'Catatan'];

    /**
     * @return list<list<string>>
     */
    private function data(int $n): array
    {
        $baris = [];

        for ($i = 0; $i < $n; $i++) {
            $baris[] = [
                'Pegawai ' . $i . ($i % 7 === 0 ? ", S.Kom., M.Si\nbaris dua" : ''),
                sprintf('1990010120150110%02d', $i % 100),
                $i % 5 === 0 ? '=HYPERLINK("x")' : 'Analis ' . str_repeat('panjang ', $i % 9) . '寛',
                $i % 11 === 0 ? '' : '@kutip & <tag> "ganda" ' . "\x01" . $i,
            ];
        }

        return $baris;
    }

    /**
     * @param list<list<string>> $baris
     */
    private function gen(array $baris): Generator
    {
        yield from $baris;
    }

    /**
     * @return array<string, array{int}>
     */
    public static function jumlahBaris(): array
    {
        return ['kosong' => [0], 'satu' => [1], 'di bawah sampel' => [499], 'tepat sampel' => [500], 'lewat sampel' => [1203]];
    }

    #[DataProvider('jumlahBaris')]
    public function testCsvBertahapSamaByteDenganVersiLama(int $n): void
    {
        $baris = $this->data($n);
        $lama  = EksporTabel::csv(self::HEADER, $baris, [1]);
        $path  = EksporTabel::csvBertahap(self::HEADER, $this->gen($baris), [1]);

        try {
            $this->assertSame($lama, (string) file_get_contents($path));
        } finally {
            @unlink($path);
        }
    }

    #[DataProvider('jumlahBaris')]
    public function testXlsxBertahapSamaIsiDenganVersiLama(int $n): void
    {
        $baris = $this->data($n);
        $lama  = $this->bagian(EksporTabel::xlsx(self::HEADER, $baris, 'Daftar Pegawai'), true);
        $path  = EksporTabel::xlsxBertahap(self::HEADER, $this->gen($baris), 'Daftar Pegawai');

        try {
            $this->assertSame($lama, $this->bagian((string) file_get_contents($path), true));
        } finally {
            @unlink($path);
        }
    }

    public function testBerkasSementaraDihapusBilaSumberBarisGagal(): void
    {
        $sebelum = $this->sementara();
        $gagal   = static function (): Generator {
            yield ['a', 'b', 'c', 'd'];

            throw new \RuntimeException('sumber gagal');
        };

        foreach (['csvBertahap', 'xlsxBertahap'] as $fn) {
            try {
                EksporTabel::$fn(self::HEADER, $gagal());
                $this->fail('Seharusnya melempar.');
            } catch (\RuntimeException $e) {
                $this->assertSame('sumber gagal', $e->getMessage());
            }
        }

        $this->assertSame($sebelum, $this->sementara());
    }

    public function testMemoriPuncakBertahapJauhDiBawahVersiLama(): void
    {
        $baris = $this->data(5000);

        gc_collect_cycles();
        $awal = memory_get_usage();
        memory_reset_peak_usage();
        $lama     = EksporTabel::xlsx(self::HEADER, $baris, 'X');
        $puncakLm = memory_get_peak_usage() - $awal;
        unset($lama);

        gc_collect_cycles();
        $awal = memory_get_usage();
        memory_reset_peak_usage();
        $gen = (static function () use ($baris): Generator {
            foreach ($baris as $r) {
                yield $r;
            }
        })();
        $path     = EksporTabel::xlsxBertahap(self::HEADER, $gen, 'X');
        $puncakBr = memory_get_peak_usage() - $awal;
        @unlink($path);

        fwrite(STDERR, sprintf("\n[CR-332] xlsx 5000 baris: puncak lama=%d B, bertahap=%d B\n", $puncakLm, $puncakBr));
        $this->assertLessThan($puncakLm / 2, $puncakBr);
    }

    /**
     * @return array<string, string>
     */
    private function bagian(string $zipIsi, bool $semua): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'cmp');
        file_put_contents($tmp, $zipIsi);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmp));
        $hasil = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nama         = (string) $zip->getNameIndex($i);
            $hasil[$nama] = (string) $zip->getFromIndex($i);
        }

        $zip->close();
        @unlink($tmp);
        ksort($hasil);

        return $semua ? $hasil : [];
    }

    /**
     * @return list<string>
     */
    private function sementara(): array
    {
        $daftar = glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . '{csv,xlsx,xlsxrows,xlsxsheet}*', GLOB_BRACE) ?: [];
        sort($daftar);

        return $daftar;
    }
}
