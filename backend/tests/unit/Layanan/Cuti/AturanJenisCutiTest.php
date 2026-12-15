<?php

declare(strict_types=1);

namespace Tests\Unit\Layanan\Cuti;

use App\Libraries\Layanan\Cuti\AturanCuti;
use App\Libraries\Layanan\Cuti\AturanJenisCuti;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * CR-303 — aturan jenis cuti: masa kerja dihitung dari TMT CPNS (port `getMker`), Cuti Melahirkan hanya perempuan.
 *
 * @internal
 */
final class AturanJenisCutiTest extends CIUnitTestCase
{
    private const SEMUA = [1, 2, 3, 4, 5, 6];

    /**
     * @return iterable<string, array{string|null, string, int, int}>
     */
    public static function dataMasaKerja(): iterable
    {
        yield 'tepat 5 tahun' => ['2021-11-02', '2026-11-02', 5, 0];

        yield 'kurang sehari dari 5 tahun' => ['2021-11-03', '2026-11-02', 4, 11];

        yield '4 tahun 11 bulan' => ['2021-12-01', '2026-11-02', 4, 11];

        yield 'kurang dari setahun' => ['2026-01-15', '2026-11-02', 0, 9];

        yield 'tepat setahun' => ['2025-11-02', '2026-11-02', 1, 0];

        yield 'datetime dipotong ke tanggal' => ['2016-08-01 00:00:00', '2026-11-02', 10, 3];

        yield 'TMT di masa depan' => ['2027-01-01', '2026-11-02', 0, 0];

        yield 'kosong' => [null, '2026-11-02', 0, 0];

        yield 'string kosong' => ['', '2026-11-02', 0, 0];

        yield 'tanggal tidak valid' => ['0000-00-00', '2026-11-02', 0, 0];
    }

    #[DataProvider('dataMasaKerja')]
    public function testMasaKerjaDariTmt(?string $tmt, string $hariIni, int $tahun, int $bulan): void
    {
        $this->assertSame(['mker_th' => $tahun, 'mker_bl' => $bulan], AturanJenisCuti::masaKerja($tmt, $hariIni));
    }

    public function testCutiBesarDanCltnButuhMasaKerjaLimaTahun(): void
    {
        $this->assertNotContains(AturanCuti::JENIS_BESAR, $this->pns(mkerTh: 4));
        $this->assertNotContains(AturanCuti::JENIS_CLTN, $this->pns(mkerTh: 4, admin: true));
        $this->assertContains(AturanCuti::JENIS_BESAR, $this->pns(mkerTh: 5));
        $this->assertContains(AturanCuti::JENIS_CLTN, $this->pns(mkerTh: 5, admin: true));
    }

    public function testCutiTahunanTidakUntukCpnsDanMasaKerjaDiBawahSetahun(): void
    {
        $this->assertNotContains(AturanCuti::JENIS_TAHUNAN, $this->pns(idJenisKp: AturanJenisCuti::JENIS_KP_CPNS));
        $this->assertNotContains(AturanCuti::JENIS_TAHUNAN, $this->pns(idJenisKp: null));
        $this->assertNotContains(AturanCuti::JENIS_TAHUNAN, $this->pns(mkerTh: 0));
        $this->assertContains(AturanCuti::JENIS_TAHUNAN, $this->pns(mkerTh: 1));
    }

    public function testCutiMelahirkanHanyaUntukPerempuan(): void
    {
        $this->assertContains(AturanCuti::JENIS_MELAHIRKAN, $this->pns(jenisKelamin: 2));
        $this->assertNotContains(AturanCuti::JENIS_MELAHIRKAN, $this->pns(jenisKelamin: 1));
        $this->assertNotContains(AturanCuti::JENIS_MELAHIRKAN, $this->pns(jenisKelamin: null), 'jenis kelamin kosong');
        $this->assertNotContains(AturanCuti::JENIS_MELAHIRKAN, $this->pns(jenisKelamin: 0), 'jenis kelamin tidak dikenal');
    }

    /**
     * @return list<int>
     */
    private function pns(?int $idJenisKp = 2, int $mkerTh = 10, ?int $jenisKelamin = 1, bool $admin = false): array
    {
        return AturanJenisCuti::jenisBoleh(self::SEMUA, AturanJenisCuti::ID_PNS, $idJenisKp, $mkerTh, $jenisKelamin, null, false, $admin);
    }
}
