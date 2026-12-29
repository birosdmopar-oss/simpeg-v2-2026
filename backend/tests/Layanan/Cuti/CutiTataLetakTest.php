<?php

declare(strict_types=1);

namespace Tests\Layanan\Cuti;

use App\Constants\Role;
use App\Libraries\Layanan\Cuti\AturanJenisCuti;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Layanan\CutiUjiTrait;

/**
 * CR-304 — kartu detail pegawai di `GET cuti/opsi` (objek `pegawai`) dan urutan Daftar Cuti terbaru dulu di semua tab
 * (`tgl_mulai DESC`, pemecah seri `id_riwayat_cuti DESC`). Hari uji 2026-11-02.
 *
 * @internal
 */
final class CutiTataLetakTest extends DatabaseTestCase
{
    use CutiUjiTrait;

    protected $seed = MasterDataSeeder::class;

    public function testOpsiRolePegawaiMemuatKartuDirinyaDenganMasaKerjaDariTmtCpns(): void
    {
        $a = $this->buatAlurDuaLangkah();
        $this->db->table('pegawai')->where('nip', $a['pemohon']['nip'])->update(['glr_awal' => 'Dr.', 'glr_akhir' => 'M.Si.']);
        // pegawai_kp mencatat 10 th 3 bl (masa kerja golongan); kartu wajib memakai nilai CR-303 dari TMT CPNS.
        $this->snapshotCpns($a['pemohon']['nip'], '2018-02-01');

        $pegawai = $this->cutiService()->opsi($a['pemohon']['auth'], null)['pegawai'];
        $pmj     = $a['pemohon']['jabatan'];
        $nama    = (string) $this->db->table('pegawai')->select('nama')->where('nip', $a['pemohon']['nip'])->get()->getRow('nama');

        $this->assertSame([
            'nip'        => $a['pemohon']['nip'],
            'nama'       => 'Dr. ' . $nama . ', M.Si.',
            'jabatan'    => $pmj['jabatan'],
            'pangkat'    => 'Penata Muda',
            'golongan'   => 'III/a',
            'satker'     => $pmj['satker'],
            'masa_kerja' => ['tahun' => 8, 'bulan' => 9],
        ], $pegawai);
    }

    public function testOpsiSuperAdminMemuatKartuPegawaiTerpilihBukanDirinya(): void
    {
        $a     = $this->buatAlurDuaLangkah();
        $admin = $this->buatPemohon(Role::SUPER_ADMIN);

        $pegawai = $this->cutiService()->opsi($admin['auth'], $a['pemohon']['nip'])['pegawai'];

        $this->assertSame($a['pemohon']['nip'], $pegawai['nip']);
        $this->assertSame(['tahun' => 11, 'bulan' => 10], $pegawai['masa_kerja'], 'tanpa baris CPNS: perkiraan NIP (CR-303)');
    }

    public function testOpsiRoleTanpaHakAjukanTanpaKartu(): void
    {
        $satker = $this->buatPemohon(Role::ADMIN_SATKER);

        $this->assertNull($this->cutiService()->opsi($satker['auth'], null)['pegawai']);
    }

    public function testOpsiPppkGolonganDariGolPppkDanIsianKosongMenjadiNull(): void
    {
        $pppk = $this->buatPemohon(Role::PPPK, ['id_jenis_pegawai' => AturanJenisCuti::ID_PPPK], ['pangkat' => '', 'gol_ruang' => ''], ['gol_pppk' => 'IX', 'mhpk_mulai' => '2023-05-01']);

        $pegawai = $this->cutiService()->opsi($pppk['auth'], null)['pegawai'];

        $this->assertNull($pegawai['pangkat']);
        $this->assertSame('IX', $pegawai['golongan']);
        $this->assertSame(['tahun' => 3, 'bulan' => 6], $pegawai['masa_kerja']);
    }

    public function testDaftarSemuaModeTerbaruDuluDenganPemecahSeriId(): void
    {
        $a     = $this->buatAlurDuaLangkah();
        $nip   = $a['pemohon']['nip'];
        $antre = ['nip_atasan_langsung' => $a['al']['nip'], 'nip_yang_menyetujui' => $a['pyb']['nip']];

        $lama   = $this->buatBarisCuti($nip, $antre + ['tgl_mulai' => '2026-11-04', 'tgl_akhir' => '2026-11-04']);
        $seri1  = $this->buatBarisCuti($nip, $antre + ['tgl_mulai' => '2026-12-07', 'tgl_akhir' => '2026-12-07']);
        $baru   = $this->buatBarisCuti($nip, $antre + ['tgl_mulai' => '2027-01-05', 'tgl_akhir' => '2027-01-05']);
        $seri2  = $this->buatBarisCuti($nip, $antre + ['tgl_mulai' => '2026-12-07', 'tgl_akhir' => '2026-12-07']);
        $harap  = [$baru, $seri2, $seri1, $lama];
        $svc    = $this->cutiService();
        $admin  = $this->buatPemohon(Role::SUPER_ADMIN);
        $urutan = static fn (array $hasil): array => array_map(static fn (array $r): int => (int) $r['id_riwayat_cuti'], $hasil['items']);

        $this->assertSame($harap, $urutan($svc->daftar($a['pemohon']['auth'], ['mode' => 'saya'])), 'Cuti Saya');
        $this->assertSame($harap, $urutan($svc->daftar($a['al']['auth'], ['mode' => 'persetujuan'])), 'Perlu Persetujuan (dulu ASC)');
        $this->assertSame($harap, $urutan($svc->daftar($admin['auth'], ['mode' => 'admin'])), 'Monitoring');

        // Paging stabil: halaman 2 berukuran 2 melanjutkan urutan yang sama.
        $this->assertSame([$seri1, $lama], $urutan($svc->daftar($a['pemohon']['auth'], ['mode' => 'saya', 'per_page' => '2', 'page' => '2'])));
    }

    public function testPengingatTetapAntreanTerdekatDulu(): void
    {
        $a     = $this->buatAlurDuaLangkah();
        $antre = ['nip_atasan_langsung' => $a['al']['nip'], 'nip_yang_menyetujui' => $a['pyb']['nip']];
        $jauh  = $this->buatBarisCuti($a['pemohon']['nip'], $antre + ['tgl_mulai' => '2026-12-07', 'tgl_akhir' => '2026-12-07']);
        $dekat = $this->buatBarisCuti($a['pemohon']['nip'], $antre + ['tgl_mulai' => '2026-11-04', 'tgl_akhir' => '2026-11-04']);

        $items = $this->cutiService()->pengingat($a['al']['auth'])['items'];

        $this->assertSame([$dekat, $jauh], array_map(static fn (array $r): int => (int) $r['id_riwayat_cuti'], $items));
    }

    private function snapshotCpns(string $nip, string $tmt): void
    {
        $this->db->table('riwayat_kp')->insert(['nip' => $nip, 'id_jenis_kp' => 1, 'gol' => 'III', 'ruang' => 'a', 'gol_ruang' => 'III/a', 'tmtsk' => $tmt, 'status' => 1]);
        $this->db->table('pegawai_cpns')->insert([
            'nip'      => $nip, 'id_riwayat_kp' => (int) $this->db->insertID(), 'tmtsk' => $tmt, 'tgl_sk' => $tmt,
            'jenis_kp' => 'CPNS', 'gol' => 'III', 'ruang' => 'a', 'gol_ruang' => 'III/a', 'pangkat' => 'Penata Muda',
        ]);
    }

    /**
     * CR-362: PTT tidak punya jenis cuti; form menampilkan alasannya.
     */
    public function testOpsiPttMemuatAlasanTidakBisaCuti(): void
    {
        $a = $this->buatAlurDuaLangkah();
        $this->db->table('pegawai')->where('nip', $a['pemohon']['nip'])->update(['id_jenis_pegawai' => 2]);

        $opsi = $this->cutiService()->opsi($a['pemohon']['auth'], null);

        $this->assertSame([[], 'PTT tidak memiliki hak cuti.'], [$opsi['jenis_cuti'], $opsi['pesan_tidak_bisa']]);
    }

    /**
     * CR-391 (P-K): golongan tanpa aturan petugas approval → opsi dan galat simpan menyebut siapa yang harus dihubungi.
     */
    public function testTanpaAturanPejabatMemuatPesanSiapaDihubungi(): void
    {
        $a    = $this->buatAlurDuaLangkah();
        $svc  = $this->cutiService();
        $awal = $svc->opsi($a['pemohon']['auth'], null);
        $this->assertNull($awal['pesan_tanpa_pejabat']);

        $this->db->table('pa_layanan')->where('id_jenis_pa', 1)->update(['status' => 2]);

        $opsi = $svc->opsi($a['pemohon']['auth'], null);
        $this->assertSame([], $opsi['pyb']);
        $this->assertTrue($opsi['can_create']);
        $this->assertStringContainsString('Hubungi admin kepegawaian satuan kerja Anda', $opsi['pesan_tanpa_pejabat']);
        $this->assertStringContainsString('menu Petugas Approval Cuti', $svc->opsi($this->buatPemohon(1)['auth'], $a['pemohon']['nip'])['pesan_tanpa_pejabat']);

        try {
            $svc->tambah($a['pemohon']['auth'], $this->isianCuti($a['al']['nip'], ''), null);
            $this->fail('Harus 422');
        } catch (\App\Exceptions\ValidationException $e) {
            $this->assertSame([$opsi['pesan_tanpa_pejabat']], (array) ($e->getErrors()['nip_yang_menyetujui'] ?? null));
        }
    }

    /**
     * CR-394: bila yang kosong data kepegawaian pemohon (di sini golongan), pesannya mengarahkan untuk melengkapi data itu,
     * bukan Petugas Approval Cuti; opsi form dan galat simpan memakai pesan yang sama. Data lengkap tanpa aturan → pesan lama
     * (diuji di atas).
     */
    public function testDataPemohonKosongMemuatPesanLengkapiDataKepegawaian(): void
    {
        $a   = $this->buatAlurDuaLangkah();
        $svc = $this->cutiService();
        $this->assertNull($svc->opsi($a['pemohon']['auth'], null)['pesan_tanpa_pejabat']);

        $this->db->table('pegawai_kp')->where('nip', $a['pemohon']['nip'])->delete(); // pegawai tanpa data pangkat → golongan kosong

        $pesan = $svc->opsi($a['pemohon']['auth'], null)['pesan_tanpa_pejabat'];
        $this->assertStringContainsString('Data kepegawaian Anda belum lengkap (golongan)', (string) $pesan);
        $this->assertStringContainsString('melengkapi data tersebut', (string) $pesan);
        $this->assertStringNotContainsString('Petugas Approval Cuti', (string) $pesan);

        $admin = $svc->opsi($this->buatPemohon(1)['auth'], $a['pemohon']['nip'])['pesan_tanpa_pejabat'];
        $this->assertStringContainsString('Data kepegawaian pegawai ini belum lengkap (golongan)', (string) $admin);
        $this->assertStringNotContainsString('Petugas Approval Cuti', (string) $admin);

        try {
            $svc->tambah($a['pemohon']['auth'], $this->isianCuti($a['al']['nip'], ''), null);
            $this->fail('Harus 422');
        } catch (\App\Exceptions\ValidationException $e) {
            $this->assertSame([$pesan], (array) ($e->getErrors()['nip_yang_menyetujui'] ?? null));
        }
    }
}
