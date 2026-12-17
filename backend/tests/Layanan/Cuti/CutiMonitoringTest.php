<?php

declare(strict_types=1);

namespace Tests\Layanan\Cuti;

use App\Constants\Role;
use App\Libraries\Layanan\Cuti\StatusCuti;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Layanan\CutiUjiTrait;

/**
 * CR-305 — tab Monitoring gabungan (`mode=monitoring`): role 1/3 = lingkup mode admin (≥ tahun−2) + antrean persetujuan
 * sendiri; role 2/6/7 = antrean + cuti yang pernah diproses sebagai AL/PyB (≥ tahun−2). `tindakan=1` = hanya antrean
 * (chip "Perlu tindakan saya"). Urutan `tgl_mulai DESC, id DESC` (CR-304). Hari uji 2026-11-02 → batas tahun 2024.
 *
 * @internal
 */
final class CutiMonitoringTest extends DatabaseTestCase
{
    use CutiUjiTrait;

    protected $seed = MasterDataSeeder::class;

    public function testAtasanRole2MelihatAntreanDanCutiYangPernahDiproses(): void
    {
        $a     = $this->buatAlurDuaLangkah();
        $nip   = $a['pemohon']['nip'];
        $jalur = ['nip_atasan_langsung' => $a['al']['nip'], 'nip_yang_menyetujui' => $a['pyb']['nip']];
        $lain  = ['nip_atasan_langsung' => $this->buatPejabat(2)['nip'], 'nip_yang_menyetujui' => $a['pyb']['nip']];

        $antre    = $this->baris($nip, $jalur, '2026-11-09');
        $antreTua = $this->baris($nip, $jalur, '2023-03-06');
        $diAl     = $this->baris($nip, $jalur + ['status' => StatusCuti::DISETUJUI_AL, 'status_al' => 1], '2026-11-16');
        $ditolak  = $this->baris($nip, $jalur + ['status' => StatusCuti::DITOLAK, 'status_al' => 2], '2026-10-05');
        $final    = $this->baris($nip, $jalur + ['status' => StatusCuti::DISETUJUI, 'status_al' => 1, 'status_pyb' => 1], '2026-09-07');
        $this->baris($nip, $jalur + ['status' => StatusCuti::DISETUJUI, 'status_al' => 1, 'status_pyb' => 1], '2023-05-08'); // < 2024
        $this->baris($nip, $lain, '2026-11-23'); // AL lain: bukan urusan AL ini

        $svc = $this->cutiService();

        $al = $svc->daftar($a['al']['auth'], ['mode' => 'monitoring']);
        $this->assertSame('monitoring', $al['mode']);
        $this->assertSame([$diAl, $antre, $ditolak, $final, $antreTua], $this->ids($al), 'antrean tanpa batas tahun + yang pernah diproses');
        $this->assertSame(5, $al['total']);

        $perId = array_column($al['items'], null, 'id_riwayat_cuti');
        $this->assertTrue($perId[$antre]['aksi']['proses'], 'baris antrean = aksi setujui/tolak');
        $this->assertFalse($perId[$diAl]['aksi']['proses'], 'sudah diproses AL: menunggu PyB');
        $this->assertArrayNotHasKey('perlu_atas_nama', $perId[$antre], 'penanda atas nama hanya untuk lingkup admin');

        $this->assertSame([$antre, $antreTua], $this->ids($svc->daftar($a['al']['auth'], ['mode' => 'monitoring', 'tindakan' => '1'])), 'chip Perlu tindakan saya');

        // PyB: antrean status 3 + keputusan final miliknya; pengajuan status 0 (belum sampai PyB) tidak tampil.
        $pyb = $svc->daftar($a['pyb']['auth'], ['mode' => 'monitoring']);
        $this->assertSame([$diAl, $final], $this->ids($pyb));
        $this->assertTrue(array_column($pyb['items'], null, 'id_riwayat_cuti')[$diAl]['aksi']['proses']);
        $this->assertSame([$diAl], $this->ids($svc->daftar($a['pyb']['auth'], ['mode' => 'monitoring', 'tindakan' => '1'])));

        // Pemohon tanpa peran atasan: Monitoring kosong (cutinya sendiri ada di Cuti Saya).
        $this->assertSame([], $this->ids($svc->daftar($a['pemohon']['auth'], ['mode' => 'monitoring'])));
    }

    public function testAtasanRole6Dan7JugaMendapatMonitoring(): void
    {
        $a     = $this->buatAlurDuaLangkah(Role::PTT, Role::PPPK);
        $jalur = ['nip_atasan_langsung' => $a['al']['nip'], 'nip_yang_menyetujui' => $a['pyb']['nip']];
        $antre = $this->baris($a['pemohon']['nip'], $jalur, '2026-11-09');
        $final = $this->baris($a['pemohon']['nip'], $jalur + ['status' => StatusCuti::DITOLAK, 'status_al' => 1, 'status_pyb' => 2], '2026-10-12');
        $svc   = $this->cutiService();

        $this->assertSame([$antre, $final], $this->ids($svc->daftar($a['al']['auth'], ['mode' => 'monitoring'])), 'role 6 sebagai AL');
        $this->assertSame([$final], $this->ids($svc->daftar($a['pyb']['auth'], ['mode' => 'monitoring'])), 'role 7 sebagai PyB');
        $this->assertSame([], $this->ids($svc->daftar($a['pyb']['auth'], ['mode' => 'monitoring', 'tindakan' => '1'])));
    }

    public function testSuperAdminLingkupSemuaDitambahAntreanSendiriTanpaBatasTahun(): void
    {
        $admin = $this->buatPemohon(Role::SUPER_ADMIN);
        $a     = $this->buatAlurDuaLangkah();
        $nip   = $a['pemohon']['nip'];

        $baru     = $this->baris($nip, ['nip_atasan_langsung' => $a['al']['nip'], 'nip_yang_menyetujui' => $a['pyb']['nip']], '2026-11-09');
        $antreTua = $this->baris($nip, ['nip_atasan_langsung' => $admin['nip'], 'nip_yang_menyetujui' => $a['pyb']['nip']], '2022-02-07');
        $this->baris($nip, ['nip_atasan_langsung' => $a['al']['nip'], 'nip_yang_menyetujui' => $a['pyb']['nip']], '2022-03-07'); // < 2024

        $svc   = $this->cutiService();
        $hasil = $svc->daftar($admin['auth'], ['mode' => 'monitoring']);

        $this->assertSame([$baru, $antreTua], $this->ids($hasil));
        $this->assertArrayHasKey('perlu_atas_nama', $hasil['items'][0], 'lingkup admin tetap menandai atas nama');
        $this->assertSame([$antreTua], $this->ids($svc->daftar($admin['auth'], ['mode' => 'monitoring', 'tindakan' => '1'])));
        $this->assertSame([$baru], $this->ids($svc->daftar($admin['auth'], ['mode' => 'admin'])), 'mode admin lama tidak berubah');
    }

    public function testAdminSatkerLingkupTetapDitambahAntreanDiLuarLingkup(): void
    {
        $satker = $this->buatSatker();
        $nipAdm = $this->buatPegawaiDiSatker($satker);
        $admin  = $this->authUntukAkun($this->buatAkunUntuk($nipAdm, Role::ADMIN_SATKER));
        $pyb    = $this->buatPejabat(2)['nip'];

        $dalam = $this->baris($this->buatPegawaiDiSatker($satker), ['nip_atasan_langsung' => $pyb], '2026-11-09');
        $antre = $this->baris($this->buatPejabat(2)['nip'], ['nip_atasan_langsung' => $this->buatPejabat(2)['nip'], 'nip_yang_menyetujui' => $nipAdm, 'status' => StatusCuti::DISETUJUI_AL, 'status_al' => 1], '2026-10-05');
        $this->baris($this->buatPejabat(2)['nip'], ['nip_atasan_langsung' => $pyb], '2026-11-16'); // satker lain

        $svc = $this->cutiService();

        $this->assertSame([$dalam, $antre], $this->ids($svc->daftar($admin, ['mode' => 'monitoring'])));
        $this->assertSame([$antre], $this->ids($svc->daftar($admin, ['mode' => 'monitoring', 'tindakan' => '1'])));
        $this->assertSame([$dalam], $this->ids($svc->daftar($admin, ['mode' => 'admin'])), 'lingkup role 3 tidak melebar');
    }

    public function testPagingDanFilterBerlakuPadaGabungan(): void
    {
        $admin = $this->buatPemohon(Role::SUPER_ADMIN);
        $a     = $this->buatAlurDuaLangkah();
        $nip   = $a['pemohon']['nip'];
        $jalur = ['nip_atasan_langsung' => $a['al']['nip'], 'nip_yang_menyetujui' => $a['pyb']['nip']];

        $antreTua = $this->baris($nip, ['nip_atasan_langsung' => $admin['nip'], 'nip_yang_menyetujui' => $a['pyb']['nip']], '2022-02-07');
        $ids      = [];

        foreach (['2026-11-09', '2026-11-16', '2026-11-23'] as $tgl) {
            $ids[] = $this->baris($nip, $jalur + ['status' => StatusCuti::DISETUJUI, 'status_al' => 1, 'status_pyb' => 1], $tgl);
        }

        $svc  = $this->cutiService();
        $hal2 = $svc->daftar($admin['auth'], ['mode' => 'monitoring', 'per_page' => '2', 'page' => '2']);

        $this->assertSame(4, $hal2['total']);
        $this->assertSame([$ids[0], $antreTua], $this->ids($hal2));

        $menunggu = $svc->daftar($admin['auth'], ['mode' => 'monitoring', 'status' => (string) StatusCuti::PENGAJUAN]);
        $this->assertSame([$antreTua], $this->ids($menunggu), 'filter status berlaku untuk kedua bagian');
    }

    public function testModeLamaTetapBerlaku(): void
    {
        $a     = $this->buatAlurDuaLangkah();
        $antre = $this->baris($a['pemohon']['nip'], ['nip_atasan_langsung' => $a['al']['nip'], 'nip_yang_menyetujui' => $a['pyb']['nip']], '2026-11-09');

        // `mode=persetujuan` tetap dipakai hitungan Butuh Approval.
        $this->assertSame([$antre], $this->ids($this->cutiService()->daftar($a['al']['auth'], ['mode' => 'persetujuan'])));

        // CR-311: penghitung badge = total daftar persetujuan (AL 1, PyB 0 karena masih tahap AL, pemohon 0).
        foreach ([[$a['al']['auth'], 1], [$a['pyb']['auth'], 0], [$a['pemohon']['auth'], 0]] as [$auth, $n]) {
            $this->assertSame($n, $this->cutiService()->jumlahPersetujuan($auth));
            $this->assertSame($n, $this->cutiService()->daftar($auth, ['mode' => 'persetujuan'])['total']);
        }
    }

    /**
     * @param array<string, mixed> $lebih
     */
    private function baris(string $nip, array $lebih, string $tgl): int
    {
        return $this->buatBarisCuti($nip, $lebih + ['tgl_mulai' => $tgl, 'tgl_akhir' => $tgl]);
    }

    /**
     * @param array<string, mixed> $hasil
     *
     * @return list<int>
     */
    private function ids(array $hasil): array
    {
        return array_map(static fn (array $r): int => (int) $r['id_riwayat_cuti'], $hasil['items']);
    }
}
