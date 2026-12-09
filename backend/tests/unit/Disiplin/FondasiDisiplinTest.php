<?php

declare(strict_types=1);

namespace Tests\Unit\Disiplin;

use App\Libraries\Disiplin\HariKerjaDisiplin;
use App\Libraries\Disiplin\PenomoranDisiplin;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Disiplin;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * MAKE-503 — fondasi murni modul Disiplin: hitung hari kerja (BPD-5, AC-D02.3), penempatan dari nama satker (DBV-501 §8.1), dan
 * format nomor (K-9).
 *
 * @internal
 */
final class FondasiDisiplinTest extends CIUnitTestCase
{
    /**
     * @return iterable<string, array{0: string, 1: int, 2: list<string>, 3: string}>
     */
    public static function kasusTambah(): iterable
    {
        yield 'Jumat + 1 = Senin' => ['2026-12-11', 1, [], '2026-12-14'];
        yield 'n = 0 tanggal awal' => ['2026-12-11', 0, [], '2026-12-11'];
        yield 'tanggal awal tidak dihitung' => ['2026-12-14', 1, [], '2026-12-15'];
        yield 'libur bersambung' => ['2026-12-23', 1, ['2026-12-24', '2026-12-25'], '2026-12-28'];
        yield 'akhir tahun' => ['2026-12-30', 3, ['2026-12-31', '2027-01-01'], '2027-01-06'];
        yield 'mulai dari hari libur' => ['2026-12-12', 1, [], '2026-12-14'];
        yield '15 hari kerja' => ['2026-12-01', 15, ['2026-12-25'], '2026-12-22'];
    }

    /**
     * @param list<string> $libur
     */
    #[DataProvider('kasusTambah')]
    public function testTambahHariKerja(string $tgl, int $n, array $libur, string $harapan): void
    {
        $this->assertSame($harapan, HariKerjaDisiplin::tambah($tgl, $n, $libur));
    }

    public function testSelisihHariKerja(): void
    {
        $this->assertSame(1, HariKerjaDisiplin::selisih('2026-12-11', '2026-12-14', []));
        $this->assertSame(0, HariKerjaDisiplin::selisih('2026-12-14', '2026-12-14', []));
        $this->assertSame(0, HariKerjaDisiplin::selisih('2026-12-14', '2026-12-11', []));
        $this->assertSame(3, HariKerjaDisiplin::selisih('2026-12-21', '2026-12-28', ['2026-12-24', '2026-12-25']));
        $this->assertSame(2, HariKerjaDisiplin::selisih('2026-12-30', '2027-01-05', ['2026-12-31', '2027-01-01']));

        // tambah() dan selisih() saling balik.
        $libur = ['2026-12-24', '2026-12-25', '2026-12-31', '2027-01-01'];
        $this->assertSame(10, HariKerjaDisiplin::selisih('2026-12-17', HariKerjaDisiplin::tambah('2026-12-17', 10, $libur), $libur));
    }

    public function testMasukanTidakValidDitolak(): void
    {
        foreach ([
            static fn () => HariKerjaDisiplin::tambah('2026-12-11', -1, []),
            static fn () => HariKerjaDisiplin::tambah('2026-02-30', 1, []),
            static fn () => HariKerjaDisiplin::selisih('11-12-2026', '2026-12-14', []),
        ] as $panggil) {
            try {
                $panggil();
                $this->fail('Seharusnya InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testPenempatanDariNamaSatker(): void
    {
        $config = new Disiplin();

        $this->assertSame('politeknik', $config->penempatan('Politeknik Pariwisata Bali'));
        $this->assertSame('politeknik', $config->penempatan('  politeknik   pariwisata NHI bandung '));
        $this->assertSame('bpop', $config->penempatan('Badan Pelaksana Otorita Labuan Bajo Flores'));
        $this->assertSame('pusat', $config->penempatan('Biro Sumber Daya Manusia dan Organisasi'));
        $this->assertSame('pusat', $config->penempatan('Politeknik Pariwisata'));
        $this->assertSame('pusat', $config->penempatan(null));
        $this->assertCount(6, $config->satkerPoliteknik);
        $this->assertCount(3, $config->satkerBpop);
    }

    public function testFormatNomorDanTahunWib(): void
    {
        $this->assertSame('DT-2026-0001', PenomoranDisiplin::nomorKasus(2026, 1));
        $this->assertSame('KD-2026-0123', PenomoranDisiplin::nomorKoreksiData(2026, 123));
        $this->assertSame('ARS-DIS-2026-0012', PenomoranDisiplin::nomorArsip(2026, 12));
        $this->assertSame('DT-2026-12345', PenomoranDisiplin::nomorKasus(2026, 12345));

        // 31-12-2026 17:30 UTC = 1-1-2027 00:30 WIB.
        $this->assertSame(2027, PenomoranDisiplin::tahunWib(new DateTimeImmutable('2026-12-31T17:30:00Z')));
        $this->assertSame(2026, PenomoranDisiplin::tahunWib(new DateTimeImmutable('2026-12-31T16:59:59Z')));
    }
}
