<?php

declare(strict_types=1);

namespace Tests\Kepegawaian;

use App\Constants\Role;
use App\Libraries\Kepegawaian\Pegawai\PegawaiService;
use App\Libraries\Kepegawaian\Riwayat\Definisi\Hukdis;
use App\Libraries\Kepegawaian\Riwayat\Definisi\Kp;
use App\Libraries\Kepegawaian\Riwayat\Definisi\Pendidikan;
use App\Libraries\Kepegawaian\Scope\PegawaiScope;
use CodeIgniter\Events\Events;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\RiwayatUjiTrait;

/**
 * B-20 dasar (MAKE-010): `GET pegawai` (role 1, 3, 4, 5, 8; lingkup jalur daftar CR-045) dan `GET pegawai/{nip}`
 * (UL_ALL + `bolehLihat`, `tabs` = `RiwayatRegistryInterface::descriptorUntuk()`), dengan PegawaiScope NYATA.
 *
 * @internal
 */
final class PegawaiEndpointTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use RiwayatUjiTrait;

    private const NIP_TIDAK_ADA = '999999999999999999';

    protected function setUp(): void
    {
        parent::setUp();

        $this->pasangEngine(null, [new Pendidikan(), new Kp(), new Hukdis()]);
        Services::injectMock('pegawaiScope', new PegawaiScope());
    }

    protected function tearDown(): void
    {
        $this->lepasEngine();
        Services::resetSingle('pegawaiScope');

        parent::tearDown();
    }

    public function testDaftarTanpaToken401DanRolePegawai403(): void
    {
        $this->get('api/v1/pegawai')->assertStatus(401);

        foreach ([Role::PEGAWAI, Role::PTT, Role::PPPK] as $role) {
            [, , $akun] = $this->aktor($role);
            $this->asUser($akun)->get('api/v1/pegawai')->assertStatus(403);
        }
    }

    public function testDaftarRole1StatusPencarianDanPaginasi(): void
    {
        [, , $super] = $this->aktor(Role::SUPER_ADMIN);
        $a           = $this->buatPegawai(['nama' => 'Zulkarnaen Uji']);
        $b           = $this->buatPegawai(['nama' => 'Ahmad Uji', 'status' => 2]);
        $hapus       = $this->buatPegawai(['nama' => 'Dihapus Uji', 'status' => 10]);
        $this->db->table('pegawai_kp')->insert(['nip' => $a, 'tmtsk' => '2020-04-01', 'tgl_sk' => '2020-03-01', 'jenis_kp' => 'Reguler', 'gol' => 'III', 'ruang' => 'a', 'gol_ruang' => 'III/a', 'pangkat' => 'Penata Muda']);

        $data = $this->json($this->asUser($super)->get('api/v1/pegawai?search=Uji&per_page=100'))['data'];
        $nips = array_column($data['items'], 'nip');

        $this->assertContains($a, $nips);
        $this->assertContains($b, $nips, 'status 2 (Tidak Aktif) ikut daftar legacy');
        $this->assertNotContains($hapus, $nips, 'status 10 tidak tampil');
        $this->assertSame(['Ahmad Uji', 'Zulkarnaen Uji'], array_values(array_intersect(array_column($data['items'], 'nama'), ['Ahmad Uji', 'Zulkarnaen Uji'])));

        $baris = $data['items'][array_search($a, $nips, true)];
        $this->assertSame('III/a', $baris['gol_ruang']);
        $this->assertNotNull($baris['jabatan']);
        $this->assertArrayNotHasKey('foto', $baris);
        $this->assertFalse($baris['ada_foto']);

        $aktif = $this->json($this->asUser($super)->get('api/v1/pegawai?search=Uji&status=1'))['data'];
        $this->assertNotContains($b, array_column($aktif['items'], 'nip'));

        $halaman = $this->json($this->asUser($super)->get('api/v1/pegawai?search=Uji&per_page=1&page=2'))['data'];
        $this->assertSame([1, 2, 2], [count($halaman['items']), $halaman['page'], $halaman['total']]);

        $this->asUser($super)->get('api/v1/pegawai?page=abc')->assertStatus(422);
    }

    public function testCr298FilterGroupDanSubGroupJabatan(): void
    {
        [, , $super] = $this->aktor(Role::SUPER_ADMIN);
        $jabA        = $this->buatJabatan();
        $jabB        = $this->buatJabatan();
        $a           = $this->buatPegawai(['nama' => 'Filter Group Alfa'], ['id_jabatan' => $jabA['id_jabatan']]);
        $b           = $this->buatPegawai(['nama' => 'Filter Group Beta'], ['id_jabatan' => $jabB['id_jabatan']]);
        $nip         = fn (string $q): array => array_column($this->json($this->asUser($super)->get('api/v1/pegawai?search=Filter+Group&' . $q))['data']['items'], 'nip');

        $this->assertSame([$a], $nip('id_group_jabatan=' . $jabA['id_group_jabatan']));
        $this->assertSame([$b], $nip('id_sub_group_jabatan=' . $jabB['id_sub_group_jabatan']));
        $this->assertSame([$a], $nip('id_group_jabatan=' . $jabA['id_group_jabatan'] . '&id_sub_group_jabatan=' . $jabA['id_sub_group_jabatan']));
        $this->assertSame([], $nip('id_group_jabatan=' . $jabA['id_group_jabatan'] . '&id_sub_group_jabatan=' . $jabB['id_sub_group_jabatan']), 'group dan sub group berbeda rantai');
        $this->assertSame([], $nip('id_group_jabatan=abc'), 'nilai bukan angka tidak cocok dengan apa pun');
        $this->assertSame([$a, $b], $nip('id_group_jabatan='), 'kosong = tanpa filter');
    }

    public function testCr298PencarianMencocokkanNamaUnitDanSatker(): void
    {
        [, , $super] = $this->aktor(Role::SUPER_ADMIN);
        $idUnit      = $this->buatUnit(['unit' => 'Deputi Uji Cr298 Zeta']);
        $idSatker    = $this->buatSatker($idUnit, ['satker' => 'Biro Uji Cr298 Kappa']);
        $dalam       = $this->buatPegawaiDiSatker($idSatker, ['nama' => 'Orang Pertama']);
        $luar        = $this->buatPegawai(['nama' => 'Orang Kedua']);
        $nip         = fn (string $cari): array => array_column($this->json($this->asUser($super)->get('api/v1/pegawai?per_page=100&search=' . rawurlencode($cari)))['data']['items'], 'nip');

        $this->assertSame([$dalam], $nip('Cr298 Zeta'), 'nama unit');
        $this->assertSame([$dalam], $nip('cr298 kappa'), 'nama satker, tanpa peka huruf besar');
        $this->assertSame([$luar], $nip('Orang Kedua'), 'nama pegawai tetap dicari');
        $this->assertSame([$dalam], $nip($dalam), 'NIP tetap dicari');
        $this->assertSame([], $nip('Cr298 %'), 'wildcard tetap teks biasa');
    }

    /**
     * CR-308 (K-5) R1 (putusan Horii 16-12): `periode_skp` = id periode dari `GET pegawai/periode-skp` (semua jenis periode,
     * seperti dropdown legacy); hanya SKP final (status 1); id tak dikenal → 422; tanpa periode tidak ada kunci SKP;
     * nilai `ucwords`; ekspor ikut kolom SKP.
     */
    public function testCr308PeriodeSkpPeriodik(): void
    {
        [, , $super] = $this->aktor(Role::SUPER_ADMIN);
        $final       = $this->buatPegawai(['nama' => 'Skp Periodik Final']);
        $tanpa       = $this->buatPegawai(['nama' => 'Skp Periodik Tanpa']);
        $menunggu    = $this->buatPegawai(['nama' => 'Skp Periodik Menunggu']);
        $this->db->table('bkn_periode_ekinper')->insertBatch([
            ['id' => 'uji-cr308-2026-11', 'nama' => 'November 2026', 'tahun' => 2026, 'bulan' => '11', 'periode_awal' => '11-01', 'periode_akhir' => '11-30', 'jenis_periode' => null, 'status' => 1],
            ['id' => 'uji-cr308-2026-tw4', 'nama' => 'Triwulan IV 2026', 'tahun' => 2026, 'bulan' => '12', 'periode_awal' => '10-01', 'periode_akhir' => '12-31', 'jenis_periode' => 'triwulan', 'status' => 1],
            ['id' => 'uji-cr308-nonaktif', 'nama' => 'Nonaktif', 'tahun' => 2026, 'bulan' => '10', 'periode_awal' => '10-01', 'periode_akhir' => '10-31', 'jenis_periode' => null, 'status' => 0],
            ['id' => 'uji-cr308-2023', 'nama' => 'Lama 2023', 'tahun' => 2023, 'bulan' => '01', 'periode_awal' => '01-01', 'periode_akhir' => '01-31', 'jenis_periode' => null, 'status' => 1],
        ]);
        $baris = static fn (string $nip, string $per, string $hasil, int $status = 1): array => ['id_pns' => 'pns-' . $nip . $per, 'nip' => $nip, 'nama' => 'x', 'periode_id' => $per, 'hasil_kerja' => $hasil, 'perilaku_kerja' => 'sesuai ekspektasi', 'hasil_akhir' => 'baik', 'status' => $status];
        $this->db->table('riwayat_skp_periodik')->insertBatch([
            $baris($final, 'uji-cr308-2026-11', 'di atas ekspektasi'),
            $baris($final, 'uji-cr308-2026-tw4', 'triwulan'),
            $baris($menunggu, 'uji-cr308-2026-11', 'belum final', 0),
        ]);

        // Daftar pilihan: status 1, tahun ≥ 2024, semua jenis periode (termasuk triwulan).
        $opsi = $this->json($this->asUser($super)->get('api/v1/pegawai/periode-skp'))['data'];
        $id   = array_column($opsi, 'label', 'id');
        $this->assertSame('November 2026', $id['uji-cr308-2026-11']);
        $this->assertSame('Triwulan IV 2026', $id['uji-cr308-2026-tw4']);
        $this->assertArrayNotHasKey('uji-cr308-nonaktif', $id);
        $this->assertArrayNotHasKey('uji-cr308-2023', $id);

        $daftar = fn (string $q): array => array_column($this->json($this->asUser($super)->get('api/v1/pegawai?per_page=100&search=Skp+Periodik' . $q))['data']['items'], null, 'nip');

        $this->assertArrayNotHasKey('skp_hasil_akhir', $daftar('')[$final]);

        $dgn = $daftar('&periode_skp=uji-cr308-2026-11');
        $this->assertSame(['2026-11-01', '2026-11-30', 'Di Atas Ekspektasi', 'Sesuai Ekspektasi', 'Baik'], [
            $dgn[$final]['skp_periode_awal'], $dgn[$final]['skp_periode_akhir'], $dgn[$final]['skp_hasil_kerja'], $dgn[$final]['skp_perilaku_kerja'], $dgn[$final]['skp_hasil_akhir'],
        ]);
        $this->assertNull($dgn[$tanpa]['skp_hasil_akhir']);
        $this->assertNull($dgn[$menunggu]['skp_hasil_akhir'], 'hanya SKP final (status 1)');
        $this->assertCount(3, $dgn, 'join tidak menggandakan baris');

        // CR-322: COUNT tidak lagi memuat subkueri Periode SKP Periodik (tidak memengaruhi total); data tetap memuatnya.
        $sql      = [];
        $pencatat = static function ($query) use (&$sql): void {
            $sql[] = (string) $query->getQuery();
        };
        Events::on('DBQuery', $pencatat);

        try {
            $res = $this->json($this->asUser($super)->get('api/v1/pegawai?per_page=100&search=Skp+Periodik&periode_skp=uji-cr308-2026-11'))['data'];
        } finally {
            Events::removeListener('DBQuery', $pencatat);
        }

        $this->assertSame(3, $res['total']);
        $hitung = array_values(array_filter($sql, static fn (string $q): bool => str_contains($q, 'COUNT(') && str_contains($q, 'pegawai')));
        $this->assertNotSame([], $hitung);
        $this->assertSame([], array_values(array_filter($hitung, static fn (string $q): bool => str_contains($q, 'riwayat_skp_periodik'))), 'COUNT tanpa join SKP');
        $this->assertNotSame([], array_values(array_filter($sql, static fn (string $q): bool => str_contains($q, 'riwayat_skp_periodik') && ! str_contains($q, 'COUNT('))), 'query data tetap memuat kolom SKP');

        $tw = $daftar('&periode_skp=uji-cr308-2026-tw4');
        $this->assertSame(['2026-10-01', 'Triwulan'], [$tw[$final]['skp_periode_awal'], $tw[$final]['skp_hasil_kerja']]);

        $this->asUser($super)->get('api/v1/pegawai?periode_skp=tidak-ada')->assertStatus(422);
        $this->asUser($super)->get('api/v1/pegawai?periode_skp=uji-cr308-nonaktif')->assertStatus(422);

        $berkas = $this->asUser($super)->get('api/v1/pegawai/export?format=csv&kolom=skp_hasil_akhir&search=Skp+Periodik+Final&periode_skp=uji-cr308-2026-11');
        $berkas->assertStatus(200);
        $isi = (string) $berkas->response()->getBody();
        $this->assertStringContainsString('Nilai Akhir SKP Periodik', $isi);
        $this->assertStringContainsString('Baik', $isi);
    }

    /**
     * CR-328: total Daftar Pegawai tanpa pencarian/filter jabatan dihitung tanpa join jabatan/KP; angkanya identik dengan
     * perhitungan langsung, dan dengan pencarian (jalur join) total tetap sama dengan jumlah baris.
     */
    public function testCr328TotalTanpaJoinSamaDenganHitungLangsung(): void
    {
        [, , $super] = $this->aktor(Role::SUPER_ADMIN);
        $this->buatPegawai(['nama' => 'Hitung Tanpa Join A']);
        $this->buatPegawai(['nama' => 'Hitung Tanpa Join B']);
        $this->buatPegawai(['nama' => 'Hitung Tanpa Join C', 'status' => 2]);

        $sql      = [];
        $pencatat = static function ($query) use (&$sql): void {
            $sql[] = (string) $query->getQuery();
        };
        Events::on('DBQuery', $pencatat);

        try {
            $semua = $this->json($this->asUser($super)->get('api/v1/pegawai?per_page=5'))['data'];
        } finally {
            Events::removeListener('DBQuery', $pencatat);
        }

        $this->assertSame($this->db->table('pegawai')->whereIn('status', [1, 2])->countAllResults(), $semua['total']);
        $hitung = array_values(array_filter($sql, static fn (string $q): bool => str_contains($q, 'COUNT(') && str_contains($q, 'pegawai')));
        $this->assertNotSame([], $hitung);
        $this->assertSame([], array_values(array_filter($hitung, static fn (string $q): bool => str_contains($q, 'pegawai_mutasi_jabatan') || str_contains($q, 'pegawai_kp'))), 'COUNT tanpa join jabatan/KP');

        $aktif = $this->json($this->asUser($super)->get('api/v1/pegawai?per_page=5&status=2'))['data'];
        $this->assertSame($this->db->table('pegawai')->where('status', 2)->countAllResults(), $aktif['total']);

        $cari = $this->json($this->asUser($super)->get('api/v1/pegawai?per_page=100&search=Hitung+Tanpa+Join'))['data'];
        $this->assertSame(3, $cari['total']);
        $this->assertCount(3, $cari['items']);
    }

    public function testCr298PerPageSemuaMengembalikanSeluruhHasilDalamSatuHalaman(): void
    {
        [, , $super] = $this->aktor(Role::SUPER_ADMIN);

        for ($i = 1; $i <= 12; $i++) {
            $this->buatPegawai(['nama' => sprintf('Semua Baris %02d', $i)]);
        }

        $bawaan = $this->json($this->asUser($super)->get('api/v1/pegawai?search=Semua+Baris'))['data'];
        $this->assertSame([10, 12, 10], [count($bawaan['items']), $bawaan['total'], $bawaan['per_page']]);

        foreach (['semua', 'SEMUA'] as $nilai) {
            $semua = $this->json($this->asUser($super)->get('api/v1/pegawai?search=Semua+Baris&per_page=' . $nilai))['data'];
            $this->assertSame([12, 12, 1, PegawaiService::PER_PAGE_SEMUA_MAKS], [count($semua['items']), $semua['total'], $semua['page'], $semua['per_page']]);
        }

        $seratus = $this->json($this->asUser($super)->get('api/v1/pegawai?search=Semua+Baris&per_page=100'))['data'];
        $this->assertSame([12, 100], [count($seratus['items']), $seratus['per_page']]);
        $dijepit = $this->json($this->asUser($super)->get('api/v1/pegawai?search=Semua+Baris&per_page=5000'))['data'];
        $this->assertSame(PegawaiService::PER_PAGE_MAX, $dijepit['per_page'], 'angka di atas 100 tetap dijepit; hanya "semua" yang melewati');
        $this->assertSame(20000, PegawaiService::PER_PAGE_SEMUA_MAKS);
    }

    public function testDaftarRole4Dan5TanpaBatasLingkup(): void
    {
        $a = $this->buatPegawaiDiSatker($this->buatSatker());
        $b = $this->buatPegawaiDiSatker($this->buatSatker());

        foreach ([Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PIMPINAN] as $role) {
            [, , $akun] = $this->aktor($role);
            $nips       = array_column($this->json($this->asUser($akun)->get('api/v1/pegawai?per_page=100'))['data']['items'], 'nip');
            $this->assertContains($a, $nips, "role {$role}");
            $this->assertContains($b, $nips, "role {$role}");
        }
    }

    public function testDaftarAdminSatkerHanyaLingkup(): void
    {
        $idSatker        = $this->buatSatker();
        $dalam           = $this->buatPegawaiDiSatker($idSatker);
        $luar            = $this->buatPegawaiDiSatker($this->buatSatker());
        [$diri, , $akun] = $this->aktor(Role::ADMIN_SATKER, [], $idSatker);

        $nips = array_column($this->json($this->asUser($akun)->get('api/v1/pegawai?per_page=100'))['data']['items'], 'nip');

        $this->assertContains($dalam, $nips);
        $this->assertContains($diri, $nips);
        $this->assertNotContains($luar, $nips);

        $filter = array_column($this->json($this->asUser($akun)->get('api/v1/pegawai?per_page=100&id_satker=' . $idSatker))['data']['items'], 'nip');
        $this->assertContains($dalam, $filter);
    }

    public function testAdminUnitKelembagaanDaftarMemuatUptDetailTidak(): void
    {
        // CR-045 [K]: daftar admin unit 20 tanpa satker = unit 20 + UPT (unit 6); detail hanya unit 20.
        $satker20    = $this->buatSatker($this->buatUnit(['id_unit' => PegawaiScope::UNIT_KELEMBAGAAN]));
        $satkerUpt   = $this->buatSatker($this->buatUnit(['id_unit' => PegawaiScope::UNIT_UPT]));
        $kelembagaan = $this->buatPegawaiDiSatker($satker20);
        $upt         = $this->buatPegawaiDiSatker($satkerUpt);
        [, , $admin] = $this->aktor(Role::ADMIN_SATKER, ['id_unit' => (string) PegawaiScope::UNIT_KELEMBAGAAN, 'id_satker' => null]);

        $nips = array_column($this->json($this->asUser($admin)->get('api/v1/pegawai?per_page=100'))['data']['items'], 'nip');

        $this->assertContains($kelembagaan, $nips);
        $this->assertContains($upt, $nips);
        $this->asUser($admin)->get("api/v1/pegawai/{$kelembagaan}")->assertStatus(200);
        $this->asUser($admin)->get("api/v1/pegawai/{$upt}")->assertStatus(403);
    }

    public function testDetailTabsSamaDenganDescriptorUntuk(): void
    {
        $nip = $this->buatPegawai(['foto' => 'kolom/2026/10/x.png']);
        $this->buatAkunUntuk($nip, Role::PEGAWAI, ['email' => 'pegawai@contoh.test']);
        [, $auth, $super] = $this->aktor(Role::SUPER_ADMIN);

        $data = $this->json($this->asUser($super)->get("api/v1/pegawai/{$nip}"))['data'];

        // Descriptor engine lalu non-engine WS-2 `lkh` (MAKE-014).
        $lkh = ['jenis' => 'lkh', 'label' => 'Laporan Kerja Harian', 'alur' => null, 'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true, 'can_process' => false];
        $this->assertSame([...service('riwayatRegistry')->descriptorUntuk($auth, $nip), $lkh], $data['tabs']);
        $this->assertSame(['kp', 'pendidikan', 'hukdis', 'lkh'], array_column($data['tabs'], 'jenis'));
        $this->assertSame('pegawai@contoh.test', $data['email']);
        $this->assertTrue($data['ada_foto']);
        $this->assertArrayNotHasKey('foto', $data);
        $this->assertSame(['ubah_biodata' => true, 'ubah_langsung' => true, 'koreksi_nip' => true, 'lihat_riwayat_perubahan' => true, 'proses_biodata' => false], $data['aksi']);
        $this->assertNotNull($data['jabatan_aktif']);
        $this->assertNull($data['pengajuan']);
    }

    public function testDetailLingkupDanUrutanPemeriksaan(): void
    {
        [$diri, , $pegawai] = $this->aktor(Role::PEGAWAI);
        $lain               = $this->buatPegawai();

        $this->get("api/v1/pegawai/{$lain}")->assertStatus(401);

        $milik = $this->json($this->asUser($pegawai)->get("api/v1/pegawai/{$diri}"))['data'];
        $this->assertContains('lkh', array_column($milik['tabs'], 'jenis'), 'pemilik melihat tab LKH miliknya');
        $this->assertSame(['ubah_biodata' => true, 'ubah_langsung' => false, 'koreksi_nip' => false, 'lihat_riwayat_perubahan' => false, 'proses_biodata' => false], $milik['aksi']);

        $this->asUser($pegawai)->get("api/v1/pegawai/{$lain}")->assertStatus(403);
        $this->asUser($pegawai)->get('api/v1/pegawai/' . self::NIP_TIDAK_ADA)->assertStatus(403);

        [, , $super] = $this->aktor(Role::SUPER_ADMIN);
        $this->asUser($super)->get('api/v1/pegawai/' . self::NIP_TIDAK_ADA)->assertStatus(404);

        // Role 8: semua pegawai bisa dilihat, tanpa hak ubah biodata.
        [, , $pimpinan] = $this->aktor(Role::PIMPINAN);
        $lihat          = $this->json($this->asUser($pimpinan)->get("api/v1/pegawai/{$lain}"))['data'];
        $this->assertFalse($lihat['aksi']['ubah_biodata']);
        // Tab LKH hanya role LKH (1/2/3/6/7, Matriks `hr/rwy/lkh/*`): role 8 tidak.
        $this->assertNotContains('lkh', array_column($lihat['tabs'], 'jenis'));
    }

    public function testTabLkhRole3IkutLingkup(): void
    {
        $satker            = $this->buatSatker();
        $dalam             = $this->buatPegawaiDiSatker($satker);
        $luarSatker        = $this->buatPegawaiDiSatker($this->buatSatker());
        [, $auth, $admin3] = $this->aktor(Role::ADMIN_SATKER, [], $satker);

        $tab = array_values(array_filter($this->json($this->asUser($admin3)->get("api/v1/pegawai/{$dalam}"))['data']['tabs'], static fn (array $t): bool => $t['jenis'] === 'lkh'));
        $this->assertSame([[true, true, false]], array_map(static fn (array $t): array => [$t['can_view'], $t['can_create'], $t['can_process']], $tab));
        $this->assertNull(service('lkhService')->descriptorTab($auth, $luarSatker));
    }

    public function testDetailMenampilkanStatusPengajuan(): void
    {
        [$nip, , $pegawai] = $this->aktor(Role::PEGAWAI);
        $this->db->table('pegawai')->where('nip', $nip)->update(['flag_update' => 2]);
        $this->db->table('pegawai_hist')->insert(['nip' => $nip, 'nama' => 'X', 'tgl_lahir' => '1990-01-01', 'flag_update' => 2, 'reason_note' => 'Lengkapi NPWP']);

        $data = $this->json($this->asUser($pegawai)->get("api/v1/pegawai/{$nip}"))['data'];

        $this->assertSame(['2', 'Lengkapi NPWP'], [(string) $data['pengajuan']['flag_update'], $data['pengajuan']['reason_note']]);

        // CR-361: pengajuan yang masih menunggu didahulukan walau ada yang lebih baru dan sudah diproses.
        $this->db->table('pegawai_hist')->insert(['nip' => $nip, 'nama' => 'X', 'tgl_lahir' => '1990-01-01', 'flag_update' => 1]);
        $menunggu = (int) $this->db->insertID();
        $this->db->table('pegawai_hist')->insert(['nip' => $nip, 'nama' => 'X', 'tgl_lahir' => '1990-01-01', 'flag_update' => 3]);

        $data = $this->json($this->asUser($pegawai)->get("api/v1/pegawai/{$nip}"))['data'];
        $this->assertSame([$menunggu, '1'], [(int) $data['pengajuan']['id_pegawai_hist'], (string) $data['pengajuan']['flag_update']]);
    }
}
