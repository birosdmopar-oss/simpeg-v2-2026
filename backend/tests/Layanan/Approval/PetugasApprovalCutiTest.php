<?php

declare(strict_types=1);

namespace Tests\Layanan\Approval;

use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Libraries\Layanan\Cuti\PejabatBerwenangCuti;
use App\Libraries\Layanan\Cuti\PetugasApprovalCutiService;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Layanan\CutiUjiTrait;

/**
 * MAKE-022 M3 (PRD Fase 4 §6.4.8, QASMTASK-067) — aturan petugas approval cuti `pa_layanan`: validasi per kolom,
 * whitelist, role 3 hanya unit sendiri (tambah wajib unit sendiri), ubah hanya status 1, hapus fisik + audit,
 * resolusi petugas (jabatan struktural / pegawai tertaut).
 *
 * @internal
 */
final class PetugasApprovalCutiTest extends DatabaseTestCase
{
    use CutiUjiTrait;

    protected $seed = MasterDataSeeder::class;

    private function service(): PetugasApprovalCutiService
    {
        return new PetugasApprovalCutiService($this->db);
    }

    /**
     * @param array<string, mixed> $lebih
     *
     * @return array<string, mixed>
     */
    private function isian(array $lebih = []): array
    {
        $j = $this->buatJabatan();
        $u = $this->buatJabatan();

        return $lebih + [
            'id_jenis_pa'                  => 1, 'id_jenis_pegawai' => 1,
            'id_unit_pemohon'              => $j['id_unit'], 'id_group_jabatan_pemohon' => $j['id_group_jabatan'], 'id_sub_group_jabatan_pemohon' => $j['id_sub_group_jabatan'],
            'id_unit_petugas'              => $u['id_unit'], 'id_satker_petugas' => $u['id_satker'], 'id_group_jabatan_petugas' => $u['id_group_jabatan'],
            'id_sub_group_jabatan_petugas' => $u['id_sub_group_jabatan'], 'petugas' => 'struk_' . $u['id_jabatan'],
        ];
    }

    public function testTambahStrukturalMenulisBarisAktifDanMeresolusiPetugas(): void
    {
        $admin          = $this->buatPemohon(1);
        $isi            = $this->isian();
        $pej            = $this->buatPejabat(2);
        $isi['petugas'] = 'struk_' . $pej['id_jabatan'];

        $hasil = $this->service()->tambah($admin['auth'], $isi);

        $this->assertSame(1, (int) $hasil['status']);
        $this->assertSame($pej['id_jabatan'], (int) $hasil['id_jabatan']);
        $this->assertNull($hasil['nip']);
        $this->assertSame($pej['nip'], $hasil['petugas']['nip']);
        $this->seeInDatabase('audit_logs', ['entity' => 'pa_layanan', 'event' => 'create']);
    }

    public function testPetugasLainnyaMemakaiNipDanGolRuangUntukGroupJf(): void
    {
        $admin = $this->buatPemohon(1);
        $pej   = $this->buatPejabat(2);
        $j     = $this->buatJabatan();
        $this->db->table('group_jabatan')->where('id_group_jabatan', $j['id_group_jabatan'])->get();
        $isi = $this->isian(['petugas' => 'other_' . $pej['nip'], 'id_group_jabatan_pemohon' => 2, 'gol_ruang_pemohon' => 'III/a']);
        unset($isi['id_sub_group_jabatan_pemohon']);
        $this->db->table('group_jabatan')->ignore(true)->insert(['id_group_jabatan' => 2, 'group_jabatan' => 'JF', 'status' => 1]);

        $hasil = $this->service()->tambah($admin['auth'], $isi);

        $this->assertSame($pej['nip'], $hasil['nip']);
        $this->assertSame('III/a', $hasil['gol_ruang_pemohon']);
        $this->assertNull($hasil['id_sub_group_jabatan_pemohon']);
    }

    /**
     * CR-352 (UAT T-05): form dulu mengirim ID pangkat ("9"), sehingga aturan tidak pernah cocok dengan golongan pemohon.
     */
    public function testGolRuangHarusPilihanJenisPegawaiDanCocokDenganPemohon(): void
    {
        $admin = $this->buatPemohon(1);
        $pej   = $this->buatPejabat(2);
        $this->db->table('group_jabatan')->ignore(true)->insert(['id_group_jabatan' => 2, 'group_jabatan' => 'JF', 'status' => 1]);
        $this->db->table('gol_pppk')->ignore(true)->insert(['id_gol_pppk' => 9, 'gol_pppk' => 'IX', 'order' => 9, 'status' => 1]);
        $isi = fn (int $jenis, string $gol): array => $this->isian(['petugas' => 'struk_' . $pej['id_jabatan'], 'id_jenis_pegawai' => $jenis, 'id_group_jabatan_pemohon' => 2, 'gol_ruang_pemohon' => $gol]);

        foreach ([[1, '9'], [1, 'IX'], [1, 'II/a'], [6, 'III/a'], [6, '9']] as [$jenis, $gol]) {
            try {
                $this->service()->tambah($admin['auth'], $isi($jenis, $gol));
                $this->fail("{$jenis}/{$gol} seharusnya ditolak");
            } catch (ValidationException $e) {
                $this->assertSame(['gol_ruang_pemohon'], array_keys($e->getErrors()), "{$jenis}/{$gol}");
            }
        }

        $pilihan = array_column($this->service()->opsi($admin['auth'])['gol_ruang_pemohon'], 'pilihan', 'id_jenis_pegawai');
        $this->assertSame(['I', 'II', 'III/a', 'III/b', 'III/c', 'III/d', 'IV/a', 'IV/b', 'IV/c', 'IV/d', 'IV/e'], $pilihan[1]);
        $this->assertContains('IX', $pilihan[6]);

        // Aturan yang disimpan benar-benar ditemukan untuk pemohon bergolongan sama.
        foreach ([[1, 'III/a', ['gol' => 'III', 'ruang' => 'a']], [1, 'II', ['gol' => 'II', 'ruang' => 'c']], [6, 'IX', ['gol_pppk' => 'IX']]] as [$jenis, $gol, $golPemohon]) {
            $aturan  = $this->service()->tambah($admin['auth'], $isi($jenis, $gol));
            $pejabat = (new PejabatBerwenangCuti($this->db))->daftar($golPemohon + [
                'id_jenis_pegawai' => $jenis, 'id_group_jabatan' => 2, 'id_sub_group_jabatan' => 1,
                'id_unit'          => $aturan['id_unit_pemohon'], 'id_satker' => $aturan['id_satker_petugas'],
            ], date('Y-m-d'));
            $this->assertSame([$pej['nip']], array_column($pejabat, 'nip'), "{$jenis}/{$gol}");
        }
    }

    public function testValidasiKolomWajibDikumpulkanBersama(): void
    {
        $admin = $this->buatPemohon(1);

        try {
            $this->service()->tambah($admin['auth'], ['id_jenis_pegawai' => 3, 'petugas' => 'ngawur']);
            $this->fail('Harus 422');
        } catch (ValidationException $e) {
            foreach (['id_jenis_pa', 'id_jenis_pegawai', 'id_unit_pemohon', 'id_group_jabatan_pemohon', 'id_sub_group_jabatan_pemohon', 'id_unit_petugas', 'id_satker_petugas', 'petugas'] as $f) {
                $this->assertArrayHasKey($f, $e->getErrors() ?? [], $f);
            }
        }
    }

    public function testMassAssignmentDiabaikanStatusDipaksaSatu(): void
    {
        $admin = $this->buatPemohon(1);

        $hasil = $this->service()->tambah($admin['auth'], $this->isian(['status' => 10, 'id_pa_layanan' => 999, 'created_at' => '2000-01-01 00:00:00']));

        $this->assertSame(1, (int) $hasil['status']);
        $this->assertNotSame(999, (int) $hasil['id_pa_layanan']);
        $this->assertNotSame('2000-01-01 00:00:00', $hasil['created_at']);
    }

    public function testUbahHanyaBarisAktifDanHapusFisik(): void
    {
        $admin = $this->buatPemohon(1);
        $baris = $this->service()->tambah($admin['auth'], $this->isian());
        $id    = (int) $baris['id_pa_layanan'];
        $pej   = $this->buatPejabat(2);

        $ubah = $this->service()->ubah($admin['auth'], $id, $this->isian(['id_unit_pemohon' => $baris['id_unit_pemohon'], 'id_group_jabatan_pemohon' => $baris['id_group_jabatan_pemohon'], 'id_sub_group_jabatan_pemohon' => $baris['id_sub_group_jabatan_pemohon'], 'petugas' => 'struk_' . $pej['id_jabatan']]));
        $this->assertSame($pej['id_jabatan'], (int) $ubah['id_jabatan']);

        $this->db->table('pa_layanan')->where('id_pa_layanan', $id)->update(['status' => 2]);

        try {
            $this->service()->ubah($admin['auth'], $id, $this->isian());
            $this->fail('Baris nonaktif tidak boleh diubah');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->getErrors() ?? []);
        }

        $this->assertSame(['deleted' => true, 'id' => $id], $this->service()->hapus($admin['auth'], $id));
        $this->dontSeeInDatabase('pa_layanan', ['id_pa_layanan' => $id]);
        $this->seeInDatabase('audit_logs', ['entity' => 'pa_layanan', 'event' => 'delete']);
    }

    public function testRole3TambahWajibUnitSendiriDanEditHapusHanyaUnitSendiri(): void
    {
        $admin3 = $this->buatPejabat(3);
        $unit3  = (int) $this->db->table('pegawai_mutasi_jabatan')->where('nip', $admin3['nip'])->get()->getRowArray()['id_unit'];
        $this->db->table('pengguna')->where('id_pengguna', $admin3['id_pengguna'])->update(['id_unit' => (string) $unit3]);
        $auth3 = $this->authUntukAkun((int) $admin3['id_pengguna']);

        // Unit pemohon bukan unit sendiri -> 422.
        try {
            $this->service()->tambah($auth3, $this->isian());
            $this->fail('Unit lain harus 422');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('id_unit_pemohon', $e->getErrors() ?? []);
        }

        // Unit sendiri -> boleh; baris unit lain tidak terlihat dan tidak dapat dihapus (403).
        $j       = $this->buatJabatan((int) $this->db->table('pegawai_mutasi_jabatan')->where('nip', $admin3['nip'])->get()->getRowArray()['id_satker']);
        $sendiri = $this->service()->tambah($auth3, $this->isian(['id_unit_pemohon' => $unit3, 'id_group_jabatan_pemohon' => $j['id_group_jabatan'], 'id_sub_group_jabatan_pemohon' => $j['id_sub_group_jabatan']]));
        $admin   = $this->buatPemohon(1);
        $lain    = $this->service()->tambah($admin['auth'], $this->isian());

        $ids = array_column($this->service()->daftar($auth3, [])['items'], 'id_pa_layanan');
        $this->assertSame([(int) $sendiri['id_pa_layanan']], array_map('intval', $ids));
        $this->assertSame(2, $this->service()->daftar($admin['auth'], [])['total']);

        $this->expectException(ForbiddenException::class);
        $this->service()->hapus($auth3, (int) $lain['id_pa_layanan']);
    }

    /**
     * CR-253 K-5: `search` = kolom tampil legacy + Nama/NIP petugas dengan semantik `petugas()`/`pemegang()` (review T-4):
     * hanya pemegang terbaru yang aktif; PLT hanya bila jabatan tanpa pemegang definitif; `pa.nip` didahulukan. Teks
     * literal, `total` ikut tersaring, role 3 tetap dibatasi unit sendiri.
     */
    public function testCariPetugasIkutSemantikPemegangDanKolomTampilK5(): void
    {
        $admin = $this->buatPemohon(1);
        $j1    = $this->buatJabatan();
        $j2    = $this->buatJabatan();
        $unit  = $j1['id_unit'];

        // Jabatan J1: pemegang lama (2015), pemegang baru (2020), pegawai nonaktif lebih baru (2024), PLT di samping.
        $this->buatPegawai(['nama' => 'Lama Pemegang'], ['id_jabatan' => $j1['id_jabatan'], 'tmtsk' => '2015-01-01']);
        $baru = $this->buatPegawai(['nama' => 'Baru Pemegang'], ['id_jabatan' => $j1['id_jabatan'], 'tmtsk' => '2020-01-01']);
        $this->buatPegawai(['nama' => 'Nonaktif Pemegang', 'status' => 2], ['id_jabatan' => $j1['id_jabatan'], 'tmtsk' => '2024-01-01']);
        $this->db->table('pegawai_plt')->insert(['nip_plt' => $this->buatPegawai(['nama' => 'Plt Samping']), 'id_jabatan' => $j1['id_jabatan'], 'status' => 1]);
        // Jabatan J2 tanpa pemegang definitif: PLT aktif menjadi petugas.
        $this->db->table('pegawai_mutasi_jabatan')->where('id_jabatan', $j2['id_jabatan'])->delete();
        $this->db->table('pegawai_plt')->insert(['nip_plt' => $this->buatPegawai(['nama' => 'Plt Tunggal']), 'id_jabatan' => $j2['id_jabatan'], 'status' => 1]);
        $eksplisit = $this->buatPegawai(['nama' => 'Nip Eksplisit']);

        $baris = static fn (array $lebih): array => $lebih + ['id_jenis_pa' => 1, 'id_jenis_pegawai' => 1, 'id_unit_pemohon' => $unit, 'status' => 1];
        $this->db->table('pa_layanan')->insert($baris(['id_jabatan' => $j1['id_jabatan']]));
        $a = (int) $this->db->insertID();
        $this->db->table('pa_layanan')->insert($baris(['id_jabatan' => $j2['id_jabatan']]));
        $b = (int) $this->db->insertID();
        // `pa.nip` terisi → petugas = pegawai itu walau id_jabatan menunjuk J1.
        $this->db->table('pa_layanan')->insert($baris(['nip' => $eksplisit, 'id_jabatan' => $j1['id_jabatan']]));
        $c = (int) $this->db->insertID();

        $cari = function (string $teks) use ($admin): array {
            $hasil = $this->service()->daftar($admin['auth'], ['search' => $teks]);
            $ids   = array_map('intval', array_column($hasil['items'], 'id_pa_layanan'));
            sort($ids);
            $this->assertSame(count($ids), $hasil['total'], "total ikut tersaring: {$teks}");

            return $ids;
        };

        $this->assertSame([$a], $cari('Baru Pemegang'));
        $this->assertSame([$a], $cari($baru), 'NIP pemegang');
        $this->assertSame([], $cari('Lama Pemegang'), 'mantan/pemegang lebih lama tidak cocok');
        $this->assertSame([], $cari('Nonaktif Pemegang'), 'pegawai nonaktif bukan pemegang');
        $this->assertSame([], $cari('Plt Samping'), 'PLT tidak cocok bila ada pemegang definitif');
        $this->assertSame([$b], $cari('Plt Tunggal'), 'PLT = petugas bila mutasi kosong');
        $this->assertSame([$c], $cari('Nip Eksplisit'));
        $this->assertSame([], $cari('%'), 'wildcard literal');
        $this->assertSame([], $cari('_'), 'wildcard literal');
        $this->assertSame([$a, $b, $c], $cari('   '), 'spasi saja = tanpa filter');

        // Nama yang dicari = nama yang ditampilkan (`petugas.nama`).
        foreach (['Baru Pemegang' => $a, 'Plt Tunggal' => $b, 'Nip Eksplisit' => $c] as $nama => $id) {
            $item = $this->service()->daftar($admin['auth'], ['search' => $nama])['items'][0];
            $this->assertSame($id, (int) $item['id_pa_layanan']);
            $this->assertStringContainsString($nama, (string) $item['petugas']['nama']);
        }

        // Kolom tampil: jabatan petugas dan unit pemohon.
        $jabatanJ2 = (string) $this->db->table('jabatan')->where('id_jabatan', $j2['id_jabatan'])->get()->getRowArray()['jabatan'];
        $this->assertSame([$b], $cari($jabatanJ2));
        $namaUnit = (string) $this->db->table('unit')->where('id_unit', $unit)->get()->getRowArray()['unit'];
        $this->assertSame([$a, $b, $c], $cari($namaUnit));

        // Role 3 unit lain: pencarian tidak menembus lingkup.
        $admin3 = $this->buatPejabat(3);
        $unit3  = (string) $this->db->table('pegawai_mutasi_jabatan')->where('nip', $admin3['nip'])->get()->getRowArray()['id_unit'];
        $this->assertNotSame((string) $unit, $unit3);
        $this->db->table('pengguna')->where('id_pengguna', $admin3['id_pengguna'])->update(['id_unit' => $unit3]);
        $hasil3 = $this->service()->daftar($this->authUntukAkun((int) $admin3['id_pengguna']), ['search' => 'Baru Pemegang']);
        $this->assertSame([], $hasil3['items']);
        $this->assertSame(0, $hasil3['total']);
    }

    /**
     * CR-253 R1 (B-2): cabang pemegang jabatan koordinasi (`pa.id_jabatan_koord`, didahulukan dari `id_jabatan`), `!`
     * literal (karakter ESCAPE), NIP `pa.nip`, dan kolom petugas (unit/satker/group petugas).
     */
    public function testCariCabangKoordinasiEscapeNipDanKolomPetugasK5(): void
    {
        $admin = $this->buatPemohon(1);
        $j     = $this->buatJabatan();
        $k     = $this->buatJabatanKoordinasi();

        // Pemegang koordinasi: lama vs terbaru; pemegang struktural J pada baris yang sama tidak dipakai (koord didahulukan).
        $this->buatPegawai(['nama' => 'Koord Lama'], ['id_jabatan_koord' => $k, 'tmtsk' => '2015-01-01']);
        $this->buatPegawai(['nama' => 'Koord!Baru'], ['id_jabatan_koord' => $k, 'tmtsk' => '2021-01-01']);
        $this->buatPegawai(['nama' => 'Struktural Abaikan'], ['id_jabatan' => $j['id_jabatan'], 'tmtsk' => '2022-01-01']);
        $eksplisit = $this->buatPegawai(['nama' => 'Pemilik Nip']);

        $petugas = $this->buatJabatan();
        $this->db->table('unit')->where('id_unit', $petugas['id_unit'])->update(['unit' => 'Unit Petugas Unik R1']);
        $this->db->table('satker')->where('id_satker', $petugas['id_satker'])->update(['satker' => 'Satker Petugas Unik R1']);
        $this->db->table('group_jabatan')->where('id_group_jabatan', $petugas['id_group_jabatan'])->update(['group_jabatan' => 'Group Petugas Unik R1']);

        $baris = static fn (array $lebih): array => $lebih + ['id_jenis_pa' => 1, 'id_jenis_pegawai' => 1, 'id_unit_pemohon' => $j['id_unit'], 'status' => 1];
        $this->db->table('pa_layanan')->insert($baris(['id_jabatan_koord' => $k, 'id_jabatan' => $j['id_jabatan']]));
        $koord = (int) $this->db->insertID();
        $this->db->table('pa_layanan')->insert($baris(['nip' => $eksplisit, 'id_unit_petugas' => $petugas['id_unit'], 'id_satker_petugas' => $petugas['id_satker'], 'id_group_jabatan_petugas' => $petugas['id_group_jabatan']]));
        $nip = (int) $this->db->insertID();

        $cari = function (string $teks) use ($admin): array {
            $hasil = $this->service()->daftar($admin['auth'], ['search' => $teks]);
            $ids   = array_map('intval', array_column($hasil['items'], 'id_pa_layanan'));
            sort($ids);
            $this->assertSame(count($ids), $hasil['total'], "total ikut tersaring: {$teks}");

            return $ids;
        };

        $this->assertSame([$koord], $cari('Koord!Baru'), 'pemegang koordinasi terbaru; `!` literal');
        $this->assertSame([$koord], $cari('!'), '`!` bukan karakter escape yang bocor');
        $this->assertSame([], $cari('Koord Lama'));
        $this->assertSame([], $cari('Struktural Abaikan'), 'id_jabatan_koord didahulukan dari id_jabatan');
        $this->assertSame('Koord!Baru', $this->service()->daftar($admin['auth'], ['search' => 'Koord!Baru'])['items'][0]['petugas']['nama']);
        $this->assertSame([$nip], $cari($eksplisit), 'NIP pa.nip');
        $this->assertSame([$nip], $cari('Unit Petugas Unik R1'));
        $this->assertSame([$nip], $cari('Satker Petugas Unik R1'));
        $this->assertSame([$nip], $cari('Group Petugas Unik R1'));
    }

    /**
     * CR-320 (audit optimasi 17-12 P3): petugas per baris dihitung batch per halaman — NIP sama dengan ekspresi SQL pencarian
     * (`ekspresiNipPetugas`, satu sumber semantik) untuk semua cabang, nama = nama bergelar pegawai itu, dan jumlah kueri
     * daftar tidak bertambah per baris.
     */
    public function testPetugasBatchSamaDenganEkspresiSqlDanKueriTetap(): void
    {
        $admin  = $this->buatPemohon(1);
        $unit   = $this->buatJabatan()['id_unit'];
        $baris  = static fn (array $lebih): array => $lebih + ['id_jenis_pa' => 1, 'id_jenis_pegawai' => 1, 'id_unit_pemohon' => $unit, 'status' => 1];
        $tambah = function (array $lebih) use ($baris): void {
            $this->db->table('pa_layanan')->insert($baris($lebih));
        };

        // Struktural: dua pemegang tmtsk sama → nip terkecil; satu pemegang nonaktif lebih baru diabaikan.
        $j1 = $this->buatJabatan();
        $this->buatPegawai(['nama' => 'Seri B'], ['id_jabatan' => $j1['id_jabatan'], 'tmtsk' => '2020-01-01']);
        $this->buatPegawai(['nama' => 'Seri A'], ['id_jabatan' => $j1['id_jabatan'], 'tmtsk' => '2020-01-01']);
        $this->buatPegawai(['nama' => 'Nonaktif', 'status' => 2], ['id_jabatan' => $j1['id_jabatan'], 'tmtsk' => '2025-01-01']);
        // Tanpa pemegang: dua PLT aktif → id terkecil; jabatan tanpa pemegang & PLT → null.
        $j2 = $this->buatJabatan();
        $j3 = $this->buatJabatan();
        $this->db->table('pegawai_mutasi_jabatan')->whereIn('id_jabatan', [$j2['id_jabatan'], $j3['id_jabatan']])->delete();
        $this->db->table('pegawai_plt')->insert(['nip_plt' => $this->buatPegawai(['nama' => 'Plt Pertama']), 'id_jabatan' => $j2['id_jabatan'], 'status' => 1]);
        $this->db->table('pegawai_plt')->insert(['nip_plt' => $this->buatPegawai(['nama' => 'Plt Kedua']), 'id_jabatan' => $j2['id_jabatan'], 'status' => 1]);
        // Koordinasi: pemegang terbaru; koordinasi kedua hanya PLT.
        $k1 = $this->buatJabatanKoordinasi();
        $k2 = $this->buatJabatanKoordinasi();
        $this->buatPegawai(['nama' => 'Koord Lama'], ['id_jabatan_koord' => $k1, 'tmtsk' => '2015-01-01']);
        $this->buatPegawai(['nama' => 'Koord Baru'], ['id_jabatan_koord' => $k1, 'tmtsk' => '2022-01-01']);
        $this->db->table('pegawai_plt')->insert(['nip_plt' => $this->buatPegawai(['nama' => 'Plt Koord']), 'id_jabatan_koord' => $k2, 'status' => 1]);

        foreach ([['id_jabatan' => $j1['id_jabatan']], ['id_jabatan' => $j2['id_jabatan']], ['id_jabatan' => $j3['id_jabatan']], ['id_jabatan_koord' => $k1, 'id_jabatan' => $j1['id_jabatan']], ['id_jabatan_koord' => $k2], ['nip' => $this->buatPegawai(['nama' => 'Eksplisit'])], ['id_jabatan' => $j1['id_jabatan']]] as $lebih) {
            $tambah($lebih);
        }

        $ekspresi = (new \ReflectionMethod(PetugasApprovalCutiService::class, 'ekspresiNipPetugas'))->invoke($this->service());
        $acuan    = [];

        foreach ($this->db->table('pa_layanan pa')->select("pa.id_pa_layanan, {$ekspresi} AS nip_petugas", false)->where('pa.id_unit_pemohon', $unit)->get()->getResultArray() as $r) {
            $acuan[(int) $r['id_pa_layanan']] = $r['nip_petugas'] === null ? null : (string) $r['nip_petugas'];
        }

        $kueri  = 0;
        $hitung = static function () use (&$kueri): void {
            $kueri++;
        };
        \CodeIgniter\Events\Events::on('DBQuery', $hitung);
        $items = $this->service()->daftar($admin['auth'], ['per_page' => 100])['items'];
        \CodeIgniter\Events\Events::removeListener('DBQuery', $hitung);

        $items = array_values(array_filter($items, static fn (array $i): bool => isset($acuan[(int) $i['id_pa_layanan']]) || array_key_exists((int) $i['id_pa_layanan'], $acuan)));
        $this->assertCount(7, $items);
        // Urutan sisip (daftar `id DESC` dibalik): pemegang seri (nip terkecil), PLT pertama, kosong, koordinasi terbaru, PLT
        // koordinasi, pa.nip, pemegang seri lagi.
        $nama = ['Seri', 'Plt Pertama', null, 'Koord Baru', 'Plt Koord', 'Eksplisit', 'Seri'];

        foreach (array_reverse($items) as $i => $item) {
            $nip = $acuan[(int) $item['id_pa_layanan']];
            $this->assertSame($nip, $item['petugas']['nip'], "baris {$i}: nip = ekspresi SQL");

            if ($nama[$i] === null) {
                $this->assertNull($nip);
                $this->assertNull($item['petugas']['nama']);

                continue;
            }

            $this->assertStringContainsString($nama[$i], (string) $item['petugas']['nama'], "baris {$i}");
            $this->assertStringContainsString((string) $this->db->table('pegawai')->where('nip', $nip)->get()->getRow('nama'), (string) $item['petugas']['nama']);
        }

        $seri = array_column($this->db->table('pegawai')->select('nip')->whereIn('nama', ['Seri A', 'Seri B'])->orderBy('nip')->get()->getResultArray(), 'nip');
        $this->assertSame($seri[0], $acuan[array_key_first($acuan)], 'tmtsk sama → nip terkecil');

        // 2 (hitung + daftar) + paling banyak 5 kueri petugas (pemegang ×2, PLT ×2, nama), tidak tumbuh per baris.
        $this->assertLessThanOrEqual(7, $kueri);
    }

    public function testOpsiMemuatJabatanKoordinasiJenisPegawaiDanUnitTerkunciRole3(): void
    {
        $idKoord = $this->buatJabatanKoordinasi();
        $admin   = $this->buatPemohon(1);

        $opsi = $this->service()->opsi($admin['auth']);

        $this->assertSame(1, $opsi['id_jenis_pa']);
        $this->assertSame([1, 6], array_column($opsi['jenis_pegawai'], 'id_jenis_pegawai'));
        $this->assertSame([2, 3], $opsi['group_jabatan_pakai_gol']);
        $this->assertContains($idKoord, array_column($opsi['jabatan_koordinasi'], 'id_jabatan_koordinasi'));
        $this->assertNull($opsi['unit_terkunci'], 'role 1 tidak terkunci');

        $admin3 = $this->buatPejabat(3);
        $unit3  = (int) $this->db->table('pegawai_mutasi_jabatan')->where('nip', $admin3['nip'])->get()->getRowArray()['id_unit'];
        $this->db->table('pengguna')->where('id_pengguna', $admin3['id_pengguna'])->update(['id_unit' => (string) $unit3]);

        $opsi3 = $this->service()->opsi($this->authUntukAkun((int) $admin3['id_pengguna']));
        $this->assertSame($unit3, $opsi3['unit_terkunci']['id_unit']);
        $this->assertNotSame('', $opsi3['unit_terkunci']['unit']);
    }

    public function testOpsiRoleSelainSatuDanTigaDitolak(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->service()->opsi($this->buatPemohon(2)['auth']);
    }

    public function testRoleSelainSatuDanTigaDitolak(): void
    {
        $p = $this->buatPemohon(2);

        $this->expectException(ForbiddenException::class);
        $this->service()->daftar($p['auth'], []);
    }
}
