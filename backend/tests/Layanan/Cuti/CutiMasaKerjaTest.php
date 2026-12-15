<?php

declare(strict_types=1);

namespace Tests\Layanan\Cuti;

use App\Exceptions\ValidationException;
use App\Libraries\Layanan\Cuti\AturanJenisCuti;
use ReflectionMethod;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Layanan\CutiUjiTrait;

/**
 * CR-303 — masa kerja untuk aturan jenis cuti dihitung dari TMT CPNS (port legacy `getMker`), bukan `pegawai_kp.mker_th`
 * (masa kerja golongan SK KP terakhir). Hari uji 2026-11-02. NIP fixture: digit 9–14 = 201501.
 *
 * @internal
 */
final class CutiMasaKerjaTest extends DatabaseTestCase
{
    use CutiUjiTrait;

    protected $seed = MasterDataSeeder::class;

    public function testEmpatTahunSebelasBulanTanpaCutiBesarLimaTahunTepatDapat(): void
    {
        $kurang = $this->buatPemohon();
        $this->snapshotCpns($kurang['nip'], '2021-12-01');
        $tepat = $this->buatPemohon();
        $this->snapshotCpns($tepat['nip'], '2021-11-02');

        $this->assertSame([1, 3, 5], $this->jenis($kurang));
        $this->assertSame(['mker_th' => 4, 'mker_bl' => 11], $this->masaKerja($kurang['nip']));
        $this->assertSame([1, 2, 3, 5], $this->jenis($tepat));
        $this->assertSame(['mker_th' => 5, 'mker_bl' => 0], $this->masaKerja($tepat['nip']));
    }

    public function testMasaKerjaGolonganSkKpTerakhirTidakDipakai(): void
    {
        // SK KP terakhir mencatat 20 tahun, tetapi TMT CPNS baru 3 tahun 10 bulan lalu → Cuti Besar tidak tersedia.
        $baru = $this->buatPemohon(2, [], ['mker_th' => 20, 'mker_bl' => 0]);
        $this->snapshotCpns($baru['nip'], '2023-01-01');
        // SK KP terakhir mencatat 0 tahun, tetapi TMT CPNS 16 tahun lalu → Tahunan dan Besar tersedia.
        $lama = $this->buatPemohon(2, [], ['mker_th' => 0, 'mker_bl' => 2]);
        $this->snapshotCpns($lama['nip'], '2010-03-01');

        $this->assertSame([1, 3, 5], $this->jenis($baru));
        $this->assertSame(['mker_th' => 3, 'mker_bl' => 10], $this->masaKerja($baru['nip']));
        $this->assertSame([1, 2, 3, 5], $this->jenis($lama));
        $this->assertSame(['mker_th' => 16, 'mker_bl' => 8], $this->masaKerja($lama['nip']));
    }

    public function testCpnsTidakMendapatCutiTahunanPnsMendapat(): void
    {
        $cpns = $this->buatPemohon(2, [], ['id_jenis_kp' => AturanJenisCuti::JENIS_KP_CPNS, 'jenis_kp' => 'CPNS']);
        $this->snapshotCpns($cpns['nip'], '2025-03-01');
        $pns = $this->buatPemohon();
        $this->snapshotCpns($pns['nip'], '2025-03-01');
        $belumSetahun = $this->buatPemohon();
        $this->snapshotCpns($belumSetahun['nip'], '2026-03-01');

        $this->assertSame([3, 5], $this->jenis($cpns));
        $this->assertSame([1, 3, 5], $this->jenis($pns));
        $this->assertSame([3, 5], $this->jenis($belumSetahun), 'PNS dengan masa kerja di bawah 1 tahun');
    }

    public function testCutiMelahirkanHanyaPerempuan(): void
    {
        // Skema menolak jenis kelamin selain 1/2 (NOT NULL + `chk_pegawai_jenis_kelamin`); nilai kosong diuji di
        // AturanJenisCutiTest.
        $perempuan = $this->buatPemohon(2, ['jenis_kelamin' => 2]);
        $laki      = $this->buatPemohon(2, ['jenis_kelamin' => 1]);

        $this->assertContains(4, $this->jenis($perempuan));
        $this->assertNotContains(4, $this->jenis($laki));
    }

    public function testTanpaBarisCpnsMemakaiPerkiraanDariNipDanBarisCpnsMenang(): void
    {
        $tanpa = $this->buatPemohon();
        $ada   = $this->buatPemohon();
        $this->snapshotCpns($ada['nip'], '2024-06-01');

        $this->assertSame(['mker_th' => 11, 'mker_bl' => 10], $this->masaKerja($tanpa['nip']), 'digit 9–14 NIP = 2015-01');
        $this->assertSame(['mker_th' => 2, 'mker_bl' => 5], $this->masaKerja($ada['nip']));
    }

    public function testPppkMemakaiTanggalMulaiMasaHubunganPerjanjianKerja(): void
    {
        $pppk = $this->buatPemohon(7, ['id_jenis_pegawai' => AturanJenisCuti::ID_PPPK], [], ['mhpk_mulai' => '2023-05-01']);
        $this->snapshotCpns($pppk['nip'], '2010-01-01');
        $tanpaMhpk = $this->buatPemohon(7, ['id_jenis_pegawai' => AturanJenisCuti::ID_PPPK]);

        $this->assertSame(['mker_th' => 3, 'mker_bl' => 6], $this->masaKerja($pppk['nip']), 'bukan dari pegawai_cpns');
        $this->assertSame(['mker_th' => 0, 'mker_bl' => 0], $this->masaKerja($tanpaMhpk['nip']), 'PPPK tanpa mhpk_mulai: tanpa perkiraan NIP');
        $this->assertNotContains(2, $this->jenis($pppk), 'PPPK tidak mendapat Cuti Besar');
    }

    public function testSimpanCutiBesarDitolakBilaMasaKerjaDariTmtCpnsKurangLimaTahun(): void
    {
        $a = $this->buatAlurDuaLangkah();
        $this->db->table('pegawai_kp')->where('nip', $a['pemohon']['nip'])->update(['mker_th' => 20]);
        $this->snapshotCpns($a['pemohon']['nip'], '2022-01-01');
        $this->buatSaldo($a['pemohon']['nip'], 2026);

        try {
            $this->cutiService()->tambah($a['pemohon']['auth'], $this->isianCuti($a['al']['nip'], $a['pyb']['nip'], ['id_jenis_cuti' => 2]), null);
            $this->fail('Cuti Besar harus ditolak');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('id_jenis_cuti', $e->getErrors() ?? []);
        }
    }

    public function testSnapshotPengajuanMenyimpanMasaKerjaDariTmtCpns(): void
    {
        $a = $this->buatAlurDuaLangkah();
        $this->snapshotCpns($a['pemohon']['nip'], '2018-02-01');
        $this->buatSaldo($a['pemohon']['nip'], 2026);

        $hasil = $this->cutiService()->tambah($a['pemohon']['auth'], $this->isianCuti($a['al']['nip'], $a['pyb']['nip']), null);

        $this->assertSame(8, (int) $hasil['mker_th']);
        $this->assertSame(9, (int) $hasil['mker_bl']);
    }

    /**
     * @param array<string, mixed> $pemohon
     *
     * @return list<int>
     */
    private function jenis(array $pemohon): array
    {
        return array_map('intval', array_column($this->cutiService()->opsi($pemohon['auth'], null)['jenis_cuti'], 'id_jenis_cuti'));
    }

    /**
     * @return array{mker_th: int, mker_bl: int}
     */
    private function masaKerja(string $nip): array
    {
        $profil = (new ReflectionMethod($this->cutiService(), 'profil'))->invoke($this->cutiService(), $nip);

        return ['mker_th' => (int) $profil['mker_th'], 'mker_bl' => (int) $profil['mker_bl']];
    }

    private function snapshotCpns(string $nip, string $tmt): void
    {
        $this->db->table('riwayat_kp')->insert(['nip' => $nip, 'id_jenis_kp' => 1, 'gol' => 'III', 'ruang' => 'a', 'gol_ruang' => 'III/a', 'tmtsk' => $tmt, 'status' => 1]);
        $this->db->table('pegawai_cpns')->insert([
            'nip'      => $nip, 'id_riwayat_kp' => (int) $this->db->insertID(), 'tmtsk' => $tmt, 'tgl_sk' => $tmt,
            'jenis_kp' => 'CPNS', 'gol' => 'III', 'ruang' => 'a', 'gol_ruang' => 'III/a', 'pangkat' => 'Penata Muda',
        ]);
    }
}
