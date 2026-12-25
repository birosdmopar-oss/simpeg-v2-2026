<?php

declare(strict_types=1);

namespace Tests\Database\Dashboard;

use App\Constants\Role;
use App\Libraries\Dashboard\Beranda\ProyeksiTandaJasa;
use App\Libraries\Integrasi\Stat\KalenderStat;
use App\Libraries\Integrasi\Stat\RekomendasiKgb;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Dashboard;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * MAKE-087 (F-13 M2) — 4 kartu pengingat beranda admin (`pengingat` di `GET dashboard/ringkasan`), ikut `L_user::dashboard_*`
 * + `L_employee::get_*` legacy: Pensiun tahun berjalan; Tanda Jasa kementerian (≤ tahun acuan, acuan tahun depan bila bulan ≥ 9)
 * vs satker (tepat 1 Agustus tahun berjalan/depan, proyeksi tahun berjalan); KGB kementerian PNS + PPPK vs satker PNS;
 * label & urutan kartu legacy. NIP sintetis.
 *
 * @internal
 */
final class PengingatBerandaTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    private const URL = 'api/v1/dashboard/ringkasan';

    private int $unit;

    private int $satker;

    private int $idPangkat;

    protected function setUp(): void
    {
        parent::setUp();
        config(Dashboard::class)->ttlRingkasanDetik = 0;

        foreach ([1 => 'PNS', 6 => 'PPPK'] as $id => $nama) {
            if ($this->db->table('jenis_pegawai')->where('id_jenis_pegawai', $id)->countAllResults() === 0) {
                $this->db->table('jenis_pegawai')->insert(['id_jenis_pegawai' => $id, 'jenis_pegawai' => $nama, 'status' => 1]);
            }
        }

        foreach ([ProyeksiTandaJasa::ID_XXX => 'SL XXX', ProyeksiTandaJasa::ID_XX => 'SL XX', ProyeksiTandaJasa::ID_X => 'SL X'] as $id => $nama) {
            if ($this->db->table('tanda_jasa')->where('id_tanda_jasa', $id)->countAllResults() === 0) {
                $this->db->table('tanda_jasa')->insert(['id_tanda_jasa' => $id, 'tanda_jasa' => $nama, 'status' => 1]);
            }
        }

        if ($this->db->table('jenis_kp')->where('id_jenis_kp', 3)->countAllResults() === 0) {
            $this->db->table('jenis_kp')->insert(['id_jenis_kp' => 3, 'jenis_kp' => 'Reguler', 'status' => 1]);
        }

        $this->db->table('pangkat')->insert(['pangkat' => 'Penata Muda', 'gol' => 'III', 'ruang' => 'a', 'gol_ruang' => 'III/a', 'order' => 16, 'status' => 1]);
        $this->idPangkat = (int) $this->db->insertID();

        $this->unit   = $this->buatUnit();
        $this->satker = $this->buatSatker($this->unit);
    }

    protected function tearDown(): void
    {
        config(Dashboard::class)->ttlRingkasanDetik   = 900;
        config(Dashboard::class)->tandaJasaIkutLegacy = false;
        Time::setTestNow();
        Services::reset(true);
        $this->clearAuthState();
        parent::tearDown();
    }

    public function testUrutanLabelKartuLegacy(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $data = $this->ringkasan($this->kementerian());

        $this->assertSame(['pensiun', 'kp', 'tj', 'kgb'], array_column($data['pengingat'], 'kode'));
        $this->assertSame(['Pensiun', 'Naik Pangkat', 'Tanda Jasa', 'KGB'], array_column($data['pengingat'], 'label'));
        $this->assertSame([0, 0, 0, 0], array_column($data['pengingat'], 'jumlah'));
    }

    /**
     * CR-329: pengingat ber-cache sampai pergantian hari WIB; perubahan data tanpa pembuangan belum terlihat, pembuangan domain
     * Dokumen (CR-326) mengganti versi pengingat sehingga angka baru terlihat. Angka sama dengan tanpa cache.
     */
    public function testCachePengingatSampaiGantiHariDanDibuangDomainDokumen(): void
    {
        Time::setTestNow('2026-05-10 21:00:00', 'Asia/Jakarta');
        $this->pns(['tgl_lahir' => '1968-03-15']);
        $tanpa = $this->kartu($this->ringkasan($this->kementerian()), 'pensiun');

        $mock = new \CodeIgniter\Test\Mock\MockCache();
        Services::injectMock('cacheService', new \App\Libraries\CacheService($mock, ''));
        config(Dashboard::class)->ttlRingkasanDetik = 900;

        $this->assertSame($tanpa, $this->kartu($this->ringkasan($this->kementerian()), 'pensiun'));
        $kunci = array_values(array_filter($mock->getCacheInfo(), static fn ($k): bool => str_starts_with((string) $k, 'dashboard_beranda_pengingat_') && ! str_ends_with((string) $k, '_versi')));
        $this->assertCount(1, $kunci);
        $this->assertSame(Time::parse('2026-05-11 00:00:00', 'Asia/Jakarta')->getTimestamp(), (new \ReflectionProperty($mock, 'expirations'))->getValue($mock)[$kunci[0]], 'berlaku sampai 00:00 WIB (getMetaData MockCache terbalik → baca langsung)');

        $this->pns(['tgl_lahir' => '1968-04-15']); // BUP 58 → 1 Mei 2026, tulis mentah tanpa pembuangan
        $this->assertSame($tanpa, $this->kartu($this->ringkasan($this->kementerian()), 'pensiun'), 'masih dari cache');

        \App\Libraries\Dashboard\InvalidasiCacheDomain::buang(\App\Libraries\Dashboard\InvalidasiCacheDomain::DOKUMEN);
        $this->assertSame($tanpa + 1, $this->kartu($this->ringkasan($this->kementerian()), 'pensiun'));
    }

    /**
     * CR-329 R1: ubah master `jabatan` (umur_pensiun) lewat MasterService → domain Dokumen dibuang sesudah commit, sehingga
     * pengingat dan populasi Dokumen dihitung ulang.
     */
    public function testUbahMasterJabatanMembuangPengingatDanDokumen(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $nip  = $this->pns(['tgl_lahir' => '1968-03-15']);
        $mock = new \CodeIgniter\Test\Mock\MockCache();
        Services::injectMock('cacheService', new \App\Libraries\CacheService($mock, ''));
        config(Dashboard::class)->ttlRingkasanDetik = 900;

        $this->assertSame(1, $this->kartu($this->ringkasan($this->kementerian()), 'pensiun'));
        $mock->save('dokumen_populasi_uji', ['x'], 900);

        $idJab = (int) $this->db->table('pegawai_mutasi_jabatan')->select('id_jabatan')->where('nip', $nip)->get()->getRow('id_jabatan');
        $this->db->table('jabatan')->where('id_jabatan', $idJab)->update(['umur_pensiun' => 60]); // BUP 60 → 2028
        $this->assertSame(1, $this->kartu($this->ringkasan($this->kementerian()), 'pensiun'), 'tulis mentah: masih cache');

        $svc = Services::masterService(false);
        (new \ReflectionMethod($svc, 'invalidate'))->invoke($svc, $svc->registry()->get('jabatan'));

        $this->assertSame(0, $this->kartu($this->ringkasan($this->kementerian()), 'pensiun'), 'pengingat dihitung ulang');
        $this->assertNull($mock->get('dokumen_populasi_uji'), 'populasi Dokumen dibuang');
    }

    public function testPensiunTahunBerjalanPnsBerjabatan(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $this->pns(['tgl_lahir' => '1968-03-15']);                   // BUP 58 → 1 April 2026
        $this->pns(['tgl_lahir' => '1969-03-15']);                   // 2027
        $this->bup58($this->buatPegawaiDiSatker($this->satker, ['id_jenis_pegawai' => 6, 'tgl_lahir' => '1968-03-15'])); // PPPK: bukan BUP

        $this->assertSame(1, $this->kartu($this->ringkasan($this->kementerian()), 'pensiun'));
        $this->assertSame(1, $this->kartu($this->ringkasan($this->adminSatker()), 'pensiun'));
    }

    public function testTandaJasaSebelumSeptemberSamaDiKeduaMode(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $this->pnsCpns('2016-03-01');                                // X → 2026-08-01
        $this->pnsCpns('2005-03-01');                                // XX → 2025-08-01 (terlewat, belum diberikan)
        $punya = $this->pnsCpns('2016-03-01');                       // sudah punya X → tidak ada
        $this->tandaJasa($punya, ProyeksiTandaJasa::ID_X);
        $this->pnsCpns('2016-09-01');                                // 9 tahun → tidak ada

        foreach ([false, true] as $legacy) {
            config(Dashboard::class)->tandaJasaIkutLegacy = $legacy;
            $mode                                         = $legacy ? 'legacy' : 'v2';
            $this->assertSame(2, $this->kartu($this->ringkasan($this->kementerian()), 'tj'), "kementerian ≤ acuan ({$mode})");
            // CR-386 (K-19, keputusan 25-12-2026): bawaan satker/unit ikut menghitung yang terlewat (≤), sama dengan daftar
            // Dokumen Tanda Jasa yang dibuka kartunya; dulu tepat 1 Agustus tahun acuan (1). Saklar legacy tetap tepat.
            $this->assertSame($legacy ? 1 : 2, $this->kartu($this->ringkasan($this->adminSatker()), 'tj'), "satker ({$mode})");
            $this->assertSame($legacy ? 1 : 2, $this->kartu($this->ringkasan($this->adminUnit()), 'tj'), "unit ({$mode})");
        }
    }

    public function testTandaJasaMulaiSeptemberSatkerUnitV2TidakLagiNol(): void
    {
        Time::setTestNow('2026-10-10 09:00:00', 'Asia/Jakarta');
        $this->pnsCpns('2016-03-01');                                // acuan 2027: X 2026-08-01 (terlewat)
        $this->pnsCpns('2016-09-01');                                // acuan 2027: 10 th per 2027-08-01 → X 2027-08-01

        // [V2] bawaan: satker/unit memakai tahun acuan kementerian (2027) → pegawai yang genap pada 01-08-2027 terhitung.
        // CR-386 (K-19, keputusan 25-12-2026): yang terlewat (2026-08-01) ikut terhitung, sama dengan daftarnya (dulu 1).
        config(Dashboard::class)->tandaJasaIkutLegacy = false;
        $this->assertSame(2, $this->kartu($this->ringkasan($this->kementerian()), 'tj'), 'kementerian tidak berubah');
        $this->assertSame(2, $this->kartu($this->ringkasan($this->adminSatker()), 'tj'));
        $this->assertSame(2, $this->kartu($this->ringkasan($this->adminUnit()), 'tj'));

        // Saklar rollback: persis legacy — proyeksi tahun berjalan (2016-09-01 baru 9 th), sasaran 2027-08-01 → 0.
        config(Dashboard::class)->tandaJasaIkutLegacy = true;
        $this->assertSame(2, $this->kartu($this->ringkasan($this->kementerian()), 'tj'), 'kementerian tidak terpengaruh saklar');
        $this->assertSame(0, $this->kartu($this->ringkasan($this->adminSatker()), 'tj'));
        $this->assertSame(0, $this->kartu($this->ringkasan($this->adminUnit()), 'tj'));
    }

    public function testKgbKementerianTermasukPppkSatkerHanyaPns(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $pns  = $this->pnsCpns('2024-03-01');
        $pppk = $this->buatPegawaiDiSatker($this->satker, ['id_jenis_pegawai' => 6]);
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $pppk)->update(['tmtsk' => '2024-03-01']);

        $oracle = new RekomendasiKgb('2026-05-10');
        $jatuh  = static fn (array $r): int => ($k = $oracle->hitung($r)['tmtsk_kgb']) !== '' && KalenderStat::tahunLegacy($k) <= 2026 ? 1 : 0;
        $hPns   = $jatuh(['nip' => $pns, 'id_jenis_pegawai' => 1, 'tmtsk_kgb' => null, 'tmtsk_cpns' => '2024-03-01', 'gol_ruang' => 'III/a', 'tmtsk_pmj' => '2015-01-01', 'gol_pppk' => null]);
        $hPppk  = $jatuh(['nip' => $pppk, 'id_jenis_pegawai' => 6, 'tmtsk_kgb' => null, 'tmtsk_cpns' => null, 'gol_ruang' => null, 'tmtsk_pmj' => '2024-03-01', 'gol_pppk' => null]);
        $this->assertSame([1, 1], [$hPns, $hPppk], 'prasyarat fixture: keduanya jatuh tempo menurut kalkulasi legacy');

        $this->assertSame(2, $this->kartu($this->ringkasan($this->kementerian()), 'kgb'), 'kementerian: PNS + PPPK');
        $this->assertSame(1, $this->kartu($this->ringkasan($this->adminSatker()), 'kgb'), 'satker: PNS saja');
    }

    public function testLingkupSatkerMenyaringPegawaiSatkerLain(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $this->pns(['tgl_lahir' => '1968-03-15']);
        $this->bup58($this->buatPegawaiDiSatker($this->buatSatker($this->unit), ['id_jenis_pegawai' => 1, 'tgl_lahir' => '1968-03-15']));

        $this->assertSame(2, $this->kartu($this->ringkasan($this->kementerian()), 'pensiun'));
        $this->assertSame(1, $this->kartu($this->ringkasan($this->adminSatker()), 'pensiun'));
        $this->assertSame(2, $this->kartu($this->ringkasan($this->adminUnit()), 'pensiun'), 'unit mencakup semua satker di unit itu');
    }

    /**
     * @param array<string, mixed> $override
     */
    private function pns(array $override = []): string
    {
        return $this->bup58($this->buatPegawaiDiSatker($this->satker, array_merge(['id_jenis_pegawai' => 1], $override)));
    }

    /**
     * BUP tetap 58 lewat `jabatan.umur_pensiun` (id grup/subgrup jabatan fixture bisa jatuh ke "struktural Eselon I/II").
     */
    private function bup58(string $nip): string
    {
        $pmj = $this->db->table('pegawai_mutasi_jabatan')->select('id_jabatan')->where('nip', $nip)->get()->getRowArray();
        $this->db->table('jabatan')->where('id_jabatan', $pmj['id_jabatan'])->update(['umur_pensiun' => 58]);

        return $nip;
    }

    private function pnsCpns(string $tmtCpns): string
    {
        $nip = $this->pns();
        $this->db->table('riwayat_kp')->insert(['nip' => $nip, 'tmtsk' => $tmtCpns, 'id_jenis_kp' => 3, 'id_pangkat' => $this->idPangkat, 'status' => 1]);
        $this->db->table('pegawai_cpns')->insert([
            'nip'      => $nip, 'id_riwayat_kp' => (int) $this->db->insertID(), 'tmtsk' => $tmtCpns, 'tgl_sk' => $tmtCpns,
            'jenis_kp' => 'CPNS', 'gol' => 'III', 'ruang' => 'a', 'gol_ruang' => 'III/a', 'pangkat' => 'Penata Muda',
        ]);

        return $nip;
    }

    private function tandaJasa(string $nip, int $id): void
    {
        $this->db->table('riwayat_tanda_jasa')->insert(['nip' => $nip, 'id_tanda_jasa' => $id, 'tgl_sertifikat' => '2020-08-17', 'status' => 1]);
    }

    /**
     * @return array<string, mixed>
     */
    private function kementerian(): array
    {
        return $this->buatAkunTanpaNip('admin.pengingat.' . bin2hex(random_bytes(3)), Role::SUPER_ADMIN);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminSatker(): array
    {
        return $this->buatAkunTanpaNip('satker.pengingat.' . bin2hex(random_bytes(3)), Role::ADMIN_SATKER, ['id_unit' => (string) $this->unit, 'id_satker' => (string) $this->satker]);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminUnit(): array
    {
        return $this->buatAkunTanpaNip('unit.pengingat.' . bin2hex(random_bytes(3)), Role::ADMIN_SATKER, ['id_unit' => (string) $this->unit, 'id_satker' => null]);
    }

    /**
     * @param array<string, mixed> $akun
     *
     * @return array<string, mixed>
     */
    private function ringkasan(array $akun): array
    {
        $res = $this->asUser($akun)->get(self::URL);
        $res->assertStatus(200);

        return json_decode($res->getJSON(), true)['data'];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function kartu(array $data, string $kode): int
    {
        return array_column($data['pengingat'], 'jumlah', 'kode')[$kode];
    }
}
