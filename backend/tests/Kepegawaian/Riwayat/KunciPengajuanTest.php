<?php

declare(strict_types=1);

namespace Tests\Kepegawaian\Riwayat;

use App\Constants\Role;
use App\Libraries\Kepegawaian\Riwayat\AlurRiwayat;
use App\Libraries\Kepegawaian\Riwayat\KunciPengajuan;
use App\Libraries\Kepegawaian\Riwayat\RiwayatDefinisi;
use App\Libraries\Kepegawaian\Riwayat\StatusRiwayat;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\Kepegawaian\GalatApiTrait;

/**
 * CR-228 (Horii 07-12-2026, K4/K5/D-2): baris riwayat yang sedang ditinjau terkunci untuk semua role; alur Admin bebas.
 *
 * @internal
 */
final class KunciPengajuanTest extends CIUnitTestCase
{
    use GalatApiTrait;

    public function testBarisSedangDitinjauTerkunciPerRole(): void
    {
        $d = $this->definisi(AlurRiwayat::SelfService);

        foreach ([StatusRiwayat::Menunggu, StatusRiwayat::Diproses] as $status) {
            foreach (Role::UL_PEGAWAI as $role) {
                $this->assertGalatApi(422, KunciPengajuan::KODE_PEMILIK, ['status'], static fn () => KunciPengajuan::jaga($d, $role, $status));
            }

            foreach ([Role::SUPER_ADMIN, Role::ADMIN_SATKER] as $role) {
                $this->assertGalatApi(422, KunciPengajuan::KODE_ADMIN, ['status'], static fn () => KunciPengajuan::jaga($d, $role, $status));
            }
        }
    }

    public function testIsiPelengkapBarisDitinjauBolehUntukPemilikSaja(): void
    {
        // S-2: anak/lampiran → pemilik boleh (true = naikkan versi); admin tetap 422.
        $d = $this->definisi(AlurRiwayat::SelfService);

        foreach (Role::UL_PEGAWAI as $role) {
            $this->assertTrue(KunciPengajuan::jaga($d, $role, StatusRiwayat::Menunggu, true));
            $this->assertFalse(KunciPengajuan::jaga($d, $role, StatusRiwayat::Ditolak, true), 'bukan ditinjau → tanpa naik versi');
        }

        foreach ([Role::SUPER_ADMIN, Role::ADMIN_SATKER] as $role) {
            $this->assertGalatApi(422, KunciPengajuan::KODE_ADMIN, ['status'], static fn () => KunciPengajuan::jaga($d, $role, StatusRiwayat::Menunggu, true));
        }
    }

    public function testBarisDiputusDataLamaDanAlurAdminTidakTerkunci(): void
    {
        $self = $this->definisi(AlurRiwayat::Usulan);

        foreach ([StatusRiwayat::Disetujui, StatusRiwayat::Ditolak, null] as $status) {
            KunciPengajuan::jaga($self, Role::PEGAWAI, $status);
            KunciPengajuan::jaga($self, Role::SUPER_ADMIN, $status);
        }

        KunciPengajuan::jaga($this->definisi(AlurRiwayat::Admin), Role::SUPER_ADMIN, StatusRiwayat::Menunggu);
        $this->assertFalse(KunciPengajuan::sedangDitinjau(null), 'status NULL (impor legacy) bukan pengajuan');
        $this->assertTrue(KunciPengajuan::sedangDitinjau(StatusRiwayat::Menunggu));
    }

    private function definisi(AlurRiwayat $alur): RiwayatDefinisi
    {
        $d = $this->createMock(RiwayatDefinisi::class);
        $d->method('alur')->willReturn($alur);

        return $d;
    }
}
