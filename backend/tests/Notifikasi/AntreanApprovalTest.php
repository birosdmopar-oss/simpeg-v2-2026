<?php

declare(strict_types=1);

namespace Tests\Notifikasi;

use App\Constants\Role;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Interfaces\Kepegawaian\RiwayatRegistryInterface;
use App\Libraries\Dashboard\Dokumen\DokumenService;
use App\Libraries\Kepegawaian\Riwayat\AlurRiwayat;
use App\Libraries\Kepegawaian\Riwayat\RiwayatDefinisi;
use App\Libraries\Kepegawaian\Riwayat\StatusRiwayat;
use App\Libraries\Kepegawaian\Scope\PegawaiScope;
use App\Libraries\Notifikasi\Pusat\AntreanApproval;
use App\Libraries\Notifikasi\Pusat\PusatNotifikasiService;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use CodeIgniter\Throttle\Throttler;
use Config\Services;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\AuthTestTrait;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * CR-240 (P-5, putusan Horii 09-12-2026 K-1..K-12) — antrean Butuh Approval terpadu `GET notifikasi/butuh-approval/antrean`
 * (+ `/xlsx`): matriks role, lingkup proses (satker, unit Destinasi + BPO), jenis per role (K-1 kartu & K-2 AK hanya role 1),
 * status `berlaku()` (K-11), label & keterangan legacy (K-3/K-4), filter + paginasi server (K-9), konsistensi badge (§3.3),
 * fail-closed (§3.4), `akses_approval` (K-5), ekspor XLSX (K-6). Data fiktif.
 *
 * @internal
 */
final class AntreanApprovalTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    private const BASE = 'api/v1/notifikasi';

    private int $unit1;
    private int $satker1;
    private int $satker2;
    private int $satkerDestinasi;

    /** Pegawai satker 1, satker 2, satker BPO 37 (unit 7), satker unit Destinasi 21. */
    private string $nipA;
    private string $nipB;
    private string $nipBpo;
    private string $nipDst;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        Services::injectMock('throttler', new Throttler(new MockCache()));

        $this->unit1   = $this->buatUnit(['unit' => 'Unit Satu']);
        $this->satker1 = $this->buatSatker($this->unit1, ['satker' => 'Satker Satu']);
        $this->satker2 = $this->buatSatker($this->buatUnit(), ['satker' => 'Satker Dua']);
        $this->buatUnit(['id_unit' => PegawaiScope::UNIT_LAIN, 'unit' => 'Unit Lain']);
        $bpo = $this->buatSatker(PegawaiScope::UNIT_LAIN, ['id_satker' => PegawaiScope::SATKER_BPO[0], 'satker' => 'Satker BPO']);
        $this->buatUnit(['id_unit' => PegawaiScope::UNIT_DESTINASI, 'unit' => 'Unit Destinasi']);
        $this->satkerDestinasi = $this->buatSatker(PegawaiScope::UNIT_DESTINASI, ['satker' => 'Satker Destinasi']);

        $this->nipA   = $this->buatPegawaiDiSatker($this->satker1, ['nama' => 'Andi Uji', 'glr_akhir' => 'S.E.']);
        $this->nipB   = $this->buatPegawaiDiSatker($this->satker2, ['nama' => 'Budi Uji']);
        $this->nipBpo = $this->buatPegawaiDiSatker($bpo, ['nama' => 'Citra Bpo']);
        $this->nipDst = $this->buatPegawaiDiSatker($this->satkerDestinasi, ['nama' => 'Dina Destinasi']);
    }

    protected function tearDown(): void
    {
        $this->clearAuthState();
        Services::reset(true);
        parent::tearDown();
    }

    public function testMatriksRole(): void
    {
        foreach ([Role::PEGAWAI, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PTT, Role::PPPK, Role::PIMPINAN] as $role) {
            $akun = $this->akun($role);
            $this->asUser($akun)->get(self::BASE . '/butuh-approval/antrean')->assertStatus(403);
            $this->asUser($akun)->get(self::BASE . '/butuh-approval/antrean/xlsx')->assertStatus(403);
        }

        $this->asUser($this->akun(Role::SUPER_ADMIN))->get(self::BASE . '/butuh-approval/antrean')->assertStatus(200);
        $this->asUser($this->adminSatker())->get(self::BASE . '/butuh-approval/antrean')->assertStatus(200);
    }

    public function testSuperAdminGabunganTerbaruDuluLabelKeteranganTautan(): void
    {
        $alamat = $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0, 'jenis_alamat' => 1, 'alamat' => 'Jl. Fiktif 1', 'updated_at' => '2026-12-01 01:00:00']);
        $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 1, 'updated_at' => '2026-12-05 01:00:00']);
        $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 10, 'updated_at' => '2026-12-05 01:00:00']);
        $pend   = $this->riwayat('riwayat_pendidikan', $this->nipB, ['status' => 0, 'tgl_lulus' => '2010-08-30', 'jenjang_pendidikan_singkat' => 'S.1', 'institusi_pendidikan' => 'Univ Contoh', 'updated_at' => '2026-12-02 01:00:00']);
        $kp     = $this->riwayat('riwayat_kp', $this->nipA, ['status' => 0, 'tmtsk' => '2026-04-01', 'jenis_kp' => 'Reguler', 'gol_ruang' => 'III/b', 'updated_at' => '2026-12-03 01:00:00']);
        $ak     = $this->riwayat('riwayat_ak', $this->nipB, ['status' => 0, 'nilai_ak' => 12.5, 'updated_at' => '2026-12-04 01:00:00']);
        $karpeg = $this->riwayat('riwayat_karpeg', $this->nipB, $this->berkasKarpeg() + ['status' => 0, 'jenis_permohonan' => 'Permohonan Pertama', 'created_at' => '2026-12-05 20:00:00', 'updated_at' => '2026-12-05 20:00:00']);
        $hist   = $this->biodata($this->nipA, ['updated_at' => '2026-12-06 01:00:00', 'kolom_diajukan' => 'npwp']);

        $data = $this->antrean($this->akun(Role::SUPER_ADMIN));

        $this->assertSame(["biodata:{$hist}", "karpeg:{$karpeg}", "ak:{$ak}", "kp:{$kp}", "pendidikan:{$pend}", "alamat:{$alamat}"], array_column($data['items'], 'ref'));
        $this->assertSame(6, $data['total']);
        $this->assertEquals(['biodata' => 1, 'alamat' => 1, 'pendidikan' => 1, 'kp' => 1, 'ak' => 1, 'karpeg' => 1], $data['jumlah_per_jenis']);
        $this->assertSame(
            ['Data Umum', 'Kartu Pegawai', 'Angka Kredit', 'Kenaikan Pangkat', 'Pendidikan', 'Alamat'],
            array_column($data['items'], 'label_jenis'),
        );
        $this->assertSame([
            'Pengajuan Perubahan Data Umum: NPWP',
            '(Permohonan Pertama) 6 Desember 2026',
            'Pengajuan Angka Kredit 12,500',
            '(Reguler) III/b',
            '(S.1) Univ Contoh',
            '(Alamat KTP) Jl. Fiktif 1',
        ], array_column($data['items'], 'keterangan'));

        $biodata = $data['items'][0];
        $this->assertSame(['fe' => null, 'api_detail' => "biodata/pengajuan/{$hist}", 'api_proses' => "biodata/pengajuan/{$hist}/process"], $biodata['tautan']);
        $this->assertSame('2026-12-06 01:00:00', $biodata['versi']);
        $this->assertSame('2026-12-06T01:00:00Z', $biodata['waktu']);
        $this->assertSame([$this->nipA, 'Andi Uji, S.E.', 'Satker Satu', $this->satker1, false], [$biodata['nip'], $biodata['nama'], $biodata['satker'], $biodata['id_satker'], $biodata['milik_sendiri']]);
        $this->assertSame('/karpeg-karis?jenis=karpeg', $data['items'][1]['tautan']['fe']);
        $this->assertSame("/pegawai/{$this->nipA}?tab=kp", $data['items'][3]['tautan']['fe']);
        $this->assertSame("pegawai/{$this->nipA}/riwayat/kp/{$kp}/process", $data['items'][3]['tautan']['api_proses']);
        $this->assertSame('2026-12-04T01:00:00Z', $data['items'][2]['waktu']);

        // Opsi jenis urut abjad label (LN:2387); SA memuat kartu + AK; lingkup SA = semua unit aktif.
        $label = array_column($data['opsi_jenis'], 'label');
        $urut  = $label;
        sort($urut);
        $this->assertSame($urut, $label);
        $this->assertContains('karpeg', array_column($data['opsi_jenis'], 'kode'));
        $this->assertContains('ak', array_column($data['opsi_jenis'], 'kode'));
        $this->assertContains($this->unit1, array_column($data['opsi_lingkup'], 'id'));
    }

    public function testStatusDiprosesTidakTampilSaatNonaktifK11(): void
    {
        $konfig = config('Kepegawaian');
        $this->assertFalse($konfig->statusDiprosesAktif);
        $tiga = $this->riwayat('riwayat_pendidikan', $this->nipA, ['status' => 3, 'tgl_lulus' => '2010-01-01', 'updated_at' => '2026-12-02 01:00:00']);
        $nol  = $this->riwayat('riwayat_pendidikan', $this->nipA, ['status' => 0, 'tgl_lulus' => '2011-01-01', 'updated_at' => '2026-12-01 01:00:00']);
        $sa   = $this->akun(Role::SUPER_ADMIN);

        // Status 3 tidak bisa diproses selama Diproses nonaktif (RiwayatEngine 422) → tidak tampil [V2] (legacy LN:1709 tampil).
        $this->assertSame(["pendidikan:{$nol}"], array_column($this->antrean($sa)['items'], 'ref'));

        try {
            $konfig->statusDiprosesAktif = true;
            $this->assertSame(["pendidikan:{$tiga}", "pendidikan:{$nol}"], array_column($this->antrean($sa)['items'], 'ref'), 'aktif → SA melihat 0 dan 3');
            $this->assertSame(["pendidikan:{$nol}"], array_column($this->antrean($this->adminSatker())['items'], 'ref'), 'role 3 tetap hanya 0');
        } finally {
            $konfig->statusDiprosesAktif = false;
        }
    }

    public function testAdminSatkerLingkupDanJenisTanpaKartuDanAk(): void
    {
        $a = $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0]);
        $this->riwayat('riwayat_alamat', $this->nipB, ['status' => 0]);
        $this->riwayat('riwayat_ak', $this->nipA, ['status' => 0]);
        $this->riwayat('riwayat_karpeg', $this->nipA, $this->berkasKarpeg() + ['status' => 0, 'jenis_permohonan' => 'Permohonan Pertama']);
        $kgb   = $this->riwayat('riwayat_kgb', $this->nipA, ['status' => 0, 'tmtsk' => '2026-04-01', 'tgl_sk' => '2026-03-01']);
        $admin = $this->adminSatker();

        $data = $this->antrean($admin);
        $this->assertEqualsCanonicalizing(["alamat:{$a}", "kgb:{$kgb}"], array_column($data['items'], 'ref'));
        $this->assertSame([], array_intersect(['karpeg', 'kariskarsu', 'ak'], array_column($data['opsi_jenis'], 'kode')), 'K-1/K-2: kartu & AK hanya role 1');
        $this->assertSame([], $data['opsi_lingkup'], 'admin bersatker: tanpa pilihan unit/satker');

        $this->asUser($admin)->get(self::BASE . '/butuh-approval/antrean', ['jenis' => 'karpeg'])->assertStatus(422);
        $this->asUser($admin)->get(self::BASE . '/butuh-approval/antrean', ['satker' => (string) $this->satker1])->assertStatus(403);
    }

    public function testAdminUnitDestinasiMemuatBpoDanFilterSatker(): void
    {
        $dst = $this->riwayat('riwayat_alamat', $this->nipDst, ['status' => 0]);
        $bpo = $this->riwayat('riwayat_alamat', $this->nipBpo, ['status' => 0]);
        $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0]);
        $admin = $this->adminDestinasi();

        $this->assertEqualsCanonicalizing(["alamat:{$dst}", "alamat:{$bpo}"], array_column($this->antrean($admin)['items'], 'ref'));

        $opsi = $this->antrean($admin)['opsi_lingkup'];
        $this->assertSame([PegawaiScope::UNIT_DESTINASI], array_column($opsi, 'id'));
        $this->assertEqualsCanonicalizing([$this->satkerDestinasi, PegawaiScope::SATKER_BPO[0]], array_column($opsi[0]['satker'], 'id'));

        $this->assertSame(["alamat:{$bpo}"], array_column($this->antrean($admin, ['satker' => (string) PegawaiScope::SATKER_BPO[0]])['items'], 'ref'));
        $this->asUser($admin)->get(self::BASE . '/butuh-approval/antrean', ['satker' => (string) $this->satker1])->assertStatus(403);
    }

    public function testFilterJenisCariPaginasiDanValidasi(): void
    {
        $sa = $this->akun(Role::SUPER_ADMIN);
        $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0, 'updated_at' => '2026-12-01 01:00:00']);
        $b2 = $this->riwayat('riwayat_alamat', $this->nipB, ['status' => 0, 'updated_at' => '2026-12-02 01:00:00']);
        $h  = $this->biodata($this->nipB, ['updated_at' => '2026-12-03 01:00:00']);
        $this->riwayat('riwayat_pendidikan', $this->nipA, ['status' => 0, 'tgl_lulus' => '2010-01-01']);

        $alamatBio = $this->antrean($sa, ['jenis' => 'alamat,biodata']);
        $this->assertSame(3, $alamatBio['total']);
        $this->assertSame(4, array_sum($alamatBio['jumlah_per_jenis']), 'jumlah_per_jenis tanpa filter jenis');

        $this->assertSame(["biodata:{$h}", "alamat:{$b2}"], array_column($this->antrean($sa, ['search' => 'Budi'])['items'], 'ref'));
        $this->assertSame(["alamat:{$b2}"], array_column($this->antrean($sa, ['satker' => (string) $this->satker2, 'jenis' => 'alamat'])['items'], 'ref'));
        $this->assertSame(2, $this->antrean($sa, ['unit' => (string) $this->unit1])['total'], 'alamat + pendidikan pegawai A');

        $hal2 = $this->antrean($sa, ['per_page' => '1', 'page' => '2', 'jenis' => 'alamat,biodata']);
        $this->assertSame([3, 2, 1, ["alamat:{$b2}"]], [$hal2['total'], $hal2['page'], $hal2['per_page'], array_column($hal2['items'], 'ref')]);

        foreach ([['jenis' => 'tidak-ada'], ['jenis' => 'hukdis'], ['unit' => (string) $this->unit1, 'satker' => (string) $this->satker1], ['unit' => 'x']] as $q) {
            $this->asUser($sa)->get(self::BASE . '/butuh-approval/antrean', $q)->assertStatus(422);
        }
    }

    public function testBadgeSamaDenganHitunganAntreanTigaLingkup(): void
    {
        $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0]);
        $this->riwayat('riwayat_kp', $this->nipA, ['status' => 0, 'tmtsk' => '2026-04-01']);
        $this->riwayat('riwayat_alamat', $this->nipB, ['status' => 0]);
        $this->riwayat('riwayat_ak', $this->nipB, ['status' => 0]);
        $this->riwayat('riwayat_alamat', $this->nipDst, ['status' => 0]);
        $this->riwayat('riwayat_alamat', $this->nipBpo, ['status' => 0]);
        $this->biodata($this->nipBpo);
        $this->db->table('absen_ijin')->insert(['nip' => $this->nipA, 'date_start' => '2026-11-03 07:30:00', 'date_end' => '2026-11-03 16:00:00', 'kategori' => 1, 'alasan' => 'Uji', 'status' => 'W']);

        foreach (['sa' => [$this->akun(Role::SUPER_ADMIN), 7], 'satker' => [$this->adminSatker(), 2], 'destinasi' => [$this->adminDestinasi(), 3]] as $nama => [$akun, $antrean]) {
            $data       = $this->antrean($akun);
            $grup       = $this->json($this->asUser($akun)->get(self::BASE . '/butuh-approval'))['data']['grup'];
            $jumlahGrup = array_column($grup, 'jumlah', 'kode');
            $ringkasan  = $this->json($this->asUser($akun)->get(self::BASE . '/ringkasan'))['data'];

            $this->assertSame($antrean, array_sum($data['jumlah_per_jenis']), "{$nama}: isi antrean lingkup ini");
            $this->assertSame(array_sum($data['jumlah_per_jenis']), $data['total'], "{$nama}: total tanpa filter = Σ jumlah_per_jenis");
            $this->assertSame(array_sum($data['jumlah_per_jenis']), $jumlahGrup['antrean'] ?? 0, "{$nama}: grup antrean = Σ jumlah_per_jenis");
            $this->assertSame(array_sum($jumlahGrup), $ringkasan['butuh_approval'], "{$nama}: badge = Σ grup (antrean + konket/berita)");
        }
    }

    public function testFailClosedTanpaScopeProses(): void
    {
        $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0]);
        $this->biodata($this->nipA);
        $scope   = $this->createMock(PegawaiScopeInterface::class);
        $antrean = new AntreanApproval($this->db, service('riwayatRegistry'), $scope);
        $auth    = $this->authUntukAkun((int) $this->akun(Role::SUPER_ADMIN)['id_pengguna']);

        $this->assertSame([], $antrean->hitung($auth));
        $this->assertSame([], $antrean->daftar($auth, [])['items']);
    }

    public function testAksesApprovalIkutPenandaPetugasLegacyK5(): void
    {
        $pegawai = $this->akunPegawai($this->nipB, Role::PEGAWAI);
        $this->assertFalse($this->ringkasan($pegawai)['akses_approval']);

        // Petugas layanan aktif tetapi jenis layanannya nonaktif → tetap false.
        $this->db->table('jenis_layanan')->insert(['jenis_layanan' => 'Uji', 'table' => 'riwayat_tb', 'module_name' => 'tb', 'url_process' => '-', 'status' => 2]);
        $jl = (int) $this->db->insertID();
        $this->db->table('petugas_layanan')->insert(['id_jenis_layanan' => $jl, 'nip' => $this->nipB, 'status' => 1]);
        $this->assertFalse($this->ringkasan($pegawai)['akses_approval']);

        $this->db->table('jenis_layanan')->where('id_jenis_layanan', $jl)->update(['status' => 1]);
        $this->assertTrue($this->ringkasan($pegawai)['akses_approval']);

        // Atasan LKH (status apa pun) → true; role 7 dengan penanda yang sama → false (legacy hanya UserLevel 2).
        $atasan = $this->akunPegawai($this->nipA, Role::PEGAWAI);
        $this->assertFalse($this->ringkasan($atasan)['akses_approval']);
        $this->db->table('riwayat_lckh')->insert(['nip' => $this->nipBpo, 'tgl_laporan' => '2026-11-03', 'nama' => 'Bawahan', 'nip_atasan' => $this->nipA, 'nama_atasan' => 'Atasan', 'kegiatan' => 'Uji', 'output' => 'Uji', 'status' => 1]);
        $this->assertTrue($this->ringkasan($atasan)['akses_approval']);
        $this->db->table('pengguna')->where('id_pengguna', $atasan['id_pengguna'])->update(['user_level' => Role::PPPK]);
        $this->assertFalse($this->ringkasan(array_merge($atasan, ['user_level' => Role::PPPK]))['akses_approval']);
    }

    /**
     * CR-240 R2 (putusan Horii 09-12-2026): role 2 tanpa `akses_approval` (hanya approver cuti) → `butuh_approval` 0 dan
     * `butuh-approval` kosong; begitu punya penanda petugas (atasan LKH / petugas layanan aktif) antrean cutinya
     * terhitung. Badge ringkasan selalu = total halaman Butuh Approval.
     */
    public function testRole2TanpaAksesApprovalTidakPunyaBadgeR2(): void
    {
        // Atasan langsung cuti langkah tunggal (PyB kosong) → antrean persetujuan cuti nipA berisi 1.
        $this->cutiMenunggu($this->nipBpo, $this->nipA);
        $this->cutiMenunggu($this->nipBpo, $this->nipB);
        $atasan  = $this->akunPegawai($this->nipA, Role::PEGAWAI);
        $petugas = $this->akunPegawai($this->nipB, Role::PEGAWAI);

        foreach ([$atasan, $petugas] as $akun) {
            $r = $this->ringkasan($akun);
            $this->assertFalse($r['akses_approval']);
            $this->assertSame(0, $r['butuh_approval'], 'approver cuti tanpa penanda petugas tidak punya badge');
            $this->assertSame(['total' => 0, 'grup' => [], 'riwayat' => null], $this->butuhApproval($akun));
        }

        // Atasan LKH (LKH sudah diverifikasi, jadi grup LKH 0) → akses; antrean cuti ikut terhitung.
        $this->db->table('riwayat_lckh')->insert(['nip' => $this->nipBpo, 'tgl_laporan' => '2026-11-03', 'nama' => 'Bawahan', 'nip_atasan' => $this->nipA, 'nama_atasan' => 'Atasan', 'kegiatan' => 'Uji', 'output' => 'Uji', 'status' => 1]);
        $r    = $this->ringkasan($atasan);
        $data = $this->butuhApproval($atasan);
        $this->assertTrue($r['akses_approval']);
        $this->assertSame(['cuti' => 1], array_column($data['grup'], 'jumlah', 'kode'));
        $this->assertSame($data['total'], $r['butuh_approval']);
        $this->assertSame(1, $r['butuh_approval']);

        // Petugas layanan aktif (jenis layanan aktif) → akses; antrean cuti terhitung, konsisten dengan halaman.
        $this->db->table('jenis_layanan')->insert(['jenis_layanan' => 'Uji R2', 'table' => 'riwayat_tb', 'module_name' => 'tb', 'url_process' => '-', 'status' => 1]);
        $this->db->table('petugas_layanan')->insert(['id_jenis_layanan' => (int) $this->db->insertID(), 'nip' => $this->nipB, 'status' => 1]);
        $r    = $this->ringkasan($petugas);
        $data = $this->butuhApproval($petugas);
        $this->assertTrue($r['akses_approval']);
        $this->assertSame(1, array_column($data['grup'], 'jumlah', 'kode')['cuti'] ?? null);
        $this->assertSame($data['total'], $r['butuh_approval']);
    }

    public function testEksporXlsxIkutFilterKolomLegacyAuditDanBatas(): void
    {
        $sa = $this->akun(Role::SUPER_ADMIN);
        $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0, 'jenis_alamat' => 2, 'alamat' => 'Jl. Dua', 'updated_at' => '2026-12-01 01:00:00']);
        $this->riwayat('riwayat_alamat', $this->nipB, ['status' => 0, 'updated_at' => '2026-12-02 01:00:00']);

        $res = $this->asUser($sa)->get(self::BASE . '/butuh-approval/antrean/xlsx', ['satker' => (string) $this->satker1]);
        $res->assertStatus(200);
        $this->assertStringStartsWith('attachment; filename="butuh_approval_', $res->response()->getHeaderLine('Content-Disposition'));
        $sel = $this->sel((string) $res->response()->getBody());
        $this->assertSame(PusatNotifikasiService::KOLOM_EKSPOR, $sel[0]);
        $this->assertSame('DIPERBARUI', $sel[0][0], 'CR-397 U-38: bukan "UPDATED AT"');
        $this->assertSame(['01 Des 2026, 08:00', 'Alamat', '(Alamat DOMISILI) Jl. Dua', $this->nipA, 'Andi Uji, S.E.', 'Satker Satu'], array_map('strval', $sel[1]));
        $this->assertCount(2, $sel, 'hanya satker 1');

        $audit = $this->db->table('audit_logs')->where('entity', DokumenService::ENTITY_AUDIT)->where('entity_id', 'butuh-approval')->get()->getRowArray();
        $this->assertNotNull($audit);
        $this->assertSame(1, json_decode((string) $audit['after_json'], true)['jumlah_baris']);

        // Batas baris: lebih dari batas → total dilaporkan tanpa baris (pemanggil 422).
        $auth  = $this->authUntukAkun((int) $sa['id_pengguna']);
        $semua = (new AntreanApproval($this->db, service('riwayatRegistry'), service('pegawaiScope')))->semua($auth, [], 1);
        $this->assertSame([2, []], [$semua['total'], $semua['items']]);
    }

    public function testThrottleEkspor(): void
    {
        $sa = $this->akun(Role::SUPER_ADMIN);

        for ($i = 0; $i < DokumenService::UNDUH_PER_MENIT; $i++) {
            $this->asUser($sa)->get(self::BASE . '/butuh-approval/antrean/xlsx')->assertStatus(200);
        }

        $this->asUser($sa)->get(self::BASE . '/butuh-approval/antrean/xlsx')->assertStatus(429);
    }

    public function testR1JenisTanpaStatusMenungguBerlakuTidakMenghasilkanInKosong(): void
    {
        $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0]);
        $tanpaMenunggu = $this->createMock(RiwayatDefinisi::class);
        $tanpaMenunggu->method('jenis')->willReturn('alamat');
        $tanpaMenunggu->method('alur')->willReturn(AlurRiwayat::SelfService);
        $tanpaMenunggu->method('izin')->willReturn(['lihat' => [Role::SUPER_ADMIN], 'tambah' => [], 'ubah' => [], 'hapus' => [], 'proses' => [Role::SUPER_ADMIN]]);
        $tanpaMenunggu->method('tabel')->willReturn('riwayat_alamat');
        $tanpaMenunggu->method('primaryKey')->willReturn('id_riwayat_alamat');
        $tanpaMenunggu->method('kolomNip')->willReturn('nip');
        $tanpaMenunggu->method('kolomStatus')->willReturn('status');
        $tanpaMenunggu->method('pemetaanStatus')->willReturn([StatusRiwayat::Disetujui->value => StatusRiwayat::Disetujui]);
        $registry = $this->createMock(RiwayatRegistryInterface::class);
        $registry->method('semua')->willReturn([$tanpaMenunggu]);
        $antrean = new AntreanApproval($this->db, $registry, service('pegawaiScope'));
        $auth    = $this->authUntukAkun((int) $this->akun(Role::SUPER_ADMIN)['id_pengguna']);

        $this->assertSame([], $antrean->hitung($auth), 'cabang alamat = 1 = 0, bukan galat SQL IN ()');
        $this->assertSame([], $antrean->daftar($auth, ['jenis' => 'alamat'])['items']);
    }

    public function testR1AdminUnitMemfilterUnitLainDitolak(): void
    {
        $admin = $this->adminDestinasi();
        $this->asUser($admin)->get(self::BASE . '/butuh-approval/antrean', ['unit' => (string) $this->unit1])->assertStatus(403);
        $this->asUser($admin)->get(self::BASE . '/butuh-approval/antrean', ['unit' => (string) PegawaiScope::UNIT_DESTINASI])->assertStatus(200);
    }

    public function testR1CariPersenDanGarisBawahLiteral(): void
    {
        $persen = $this->buatPegawaiDiSatker($this->satker1, ['nama' => 'Eko 100% Uji']);
        $garis  = $this->buatPegawaiDiSatker($this->satker1, ['nama' => 'Eko_Uji']);
        $p      = $this->riwayat('riwayat_alamat', $persen, ['status' => 0]);
        $g      = $this->riwayat('riwayat_alamat', $garis, ['status' => 0]);
        $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0]);
        $sa = $this->akun(Role::SUPER_ADMIN);

        $this->assertSame(["alamat:{$p}"], array_column($this->antrean($sa, ['search' => '%'])['items'], 'ref'), '% literal, bukan wildcard');
        $this->assertSame(["alamat:{$g}"], array_column($this->antrean($sa, ['search' => '_'])['items'], 'ref'), '_ literal, bukan wildcard');
    }

    public function testR1KeteranganJabatanKgbTandaJasaLewatHttp(): void
    {
        $this->riwayat('riwayat_mutasi_jabatan', $this->nipA, ['status' => 0, 'tmtsk' => '2026-01-01', 'jabatan' => 'Analis Uji', 'satker' => 'Satker Satu', 'updated_at' => '2026-12-03 01:00:00']);
        $this->riwayat('riwayat_kgb', $this->nipA, ['status' => 0, 'tmtsk' => '2026-04-01', 'tgl_sk' => '2026-03-01', 'gaji_pokok' => 3456789, 'mker_gol_th' => 12, 'updated_at' => '2026-12-02 01:00:00']);
        $this->riwayat('riwayat_tanda_jasa', $this->nipA, ['status' => 0, 'tgl_sertifikat' => '2015-08-17', 'tanda_jasa' => 'Satyalancana Uji', 'updated_at' => '2026-12-01 01:00:00']);

        $data = $this->antrean($this->akun(Role::SUPER_ADMIN));
        $this->assertSame(['Jabatan', 'KGB', 'Tanda Jasa'], array_column($data['items'], 'label_jenis'));
        $this->assertSame(['Analis Uji - Satker Satu', '(Rp.3.456.789) 12 Tahun', '(17 Agustus 2015) Satyalancana Uji'], array_column($data['items'], 'keterangan'));
    }

    public function testR1EksporMelebihiBatas422LewatHttpSebelumThrottle(): void
    {
        $sa = $this->akun(Role::SUPER_ADMIN);
        $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0]);

        // Jatah unduhan habis: permintaan yang pasti 422 tetap 422 (hitung lebih dulu, throttle sesudahnya — pola F-09).
        for ($i = 0; $i < DokumenService::UNDUH_PER_MENIT; $i++) {
            $this->asUser($sa)->get(self::BASE . '/butuh-approval/antrean/xlsx')->assertStatus(200);
        }

        // Deret 0..99.999 dari perkalian digit (portabel MySQL 8 / MariaDB 10.4, tanpa CTE rekursif).
        $digit = '(SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9)';
        $this->db->query(
            'INSERT INTO ' . $this->db->prefixTable('riwayat_alamat') . " (`nip`, `status`) SELECT ?, 0 FROM {$digit} a CROSS JOIN {$digit} b CROSS JOIN {$digit} c CROSS JOIN {$digit} e CROSS JOIN {$digit} f LIMIT " . PusatNotifikasiService::MAKS_EKSPOR,
            [$this->nipB],
        );

        $res = $this->asUser($sa)->get(self::BASE . '/butuh-approval/antrean/xlsx');
        $res->assertStatus(422);
        $this->assertStringContainsString('20.000', (string) $res->response()->getBody());

        // Dalam batas tetapi jatah habis → 429.
        $this->asUser($sa)->get(self::BASE . '/butuh-approval/antrean/xlsx', ['satker' => (string) $this->satker1])->assertStatus(429);
    }

    public function testR1AuditEksporMenyimpanCariMentah(): void
    {
        $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0]);
        $this->asUser($this->akun(Role::SUPER_ADMIN))->get(self::BASE . '/butuh-approval/antrean/xlsx', ['search' => 'An_di%'])->assertStatus(200);

        $audit = $this->db->table('audit_logs')->where('entity', DokumenService::ENTITY_AUDIT)->where('entity_id', 'butuh-approval')->get()->getRowArray();
        $this->assertSame('An_di%', json_decode((string) $audit['after_json'], true)['parameter']['search']);
    }

    /**
     * @param array<string, mixed> $kolom
     */
    private function riwayat(string $tabel, string $nip, array $kolom): int
    {
        $this->db->table($tabel)->insert($kolom + ['nip' => $nip]);

        return (int) $this->db->insertID();
    }

    /**
     * @param array<string, mixed> $kolom
     */
    private function biodata(string $nip, array $kolom = []): int
    {
        $nama = (string) $this->db->table('pegawai')->select('nama')->where('nip', $nip)->get()->getRow('nama');
        $this->db->table('pegawai_hist')->insert($kolom + ['nip' => $nip, 'nama' => $nama, 'glr_akhir' => $nip === $this->nipA ? 'S.E.' : null, 'tgl_lahir' => '1990-01-01', 'flag_update' => 1]);

        return (int) $this->db->insertID();
    }

    /**
     * @return array<string, string>
     */
    private function berkasKarpeg(): array
    {
        return ['file_1' => 'x', 'file_2' => 'x', 'file_3' => 'x', 'file_4' => 'x', 'file_5' => 'x'];
    }

    /**
     * @return array<string, mixed>
     */
    private function akun(int $role): array
    {
        return $this->buatAkunTanpaNip('cr240.' . $role . '.' . bin2hex(random_bytes(3)), $role);
    }

    /**
     * @return array<string, mixed>
     */
    private function akunPegawai(string $nip, int $role): array
    {
        $id = $this->buatAkunUntuk($nip, $role);

        return (array) $this->db->table('pengguna')->where('id_pengguna', $id)->get()->getRowArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function adminSatker(): array
    {
        return $this->buatAkunTanpaNip('cr240.satker.' . bin2hex(random_bytes(3)), Role::ADMIN_SATKER, ['id_unit' => (string) $this->unit1, 'id_satker' => (string) $this->satker1]);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminDestinasi(): array
    {
        return $this->buatAkunTanpaNip('cr240.dst.' . bin2hex(random_bytes(3)), Role::ADMIN_SATKER, ['id_unit' => (string) PegawaiScope::UNIT_DESTINASI, 'id_satker' => null]);
    }

    /**
     * @param array<string, mixed> $akun
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    private function antrean(array $akun, array $query = []): array
    {
        $res = $this->asUser($akun)->get(self::BASE . '/butuh-approval/antrean', $query);
        $res->assertStatus(200);

        return $this->json($res)['data'];
    }

    /**
     * @param array<string, mixed> $akun
     *
     * @return array<string, mixed>
     */
    private function ringkasan(array $akun): array
    {
        return $this->json($this->asUser($akun)->get(self::BASE . '/ringkasan'))['data'];
    }

    /**
     * Cuti menunggu langkah tunggal oleh atasan langsung `$nipAl` (PyB kosong, status 0).
     */
    private function cutiMenunggu(string $nip, string $nipAl): void
    {
        $this->db->table('riwayat_cuti')->insert([
            'nip'                 => $nip, 'status' => 0, 'id_jenis_cuti' => 1, 'nama_jenis_cuti' => 'Cuti Tahunan',
            'tgl_mulai'           => '2026-12-21', 'tgl_akhir' => '2026-12-21', 'lama_cuti' => 1,
            'nip_atasan_langsung' => $nipAl, 'nama_atasan_langsung' => 'Atasan Uji', 'nip_yang_menyetujui' => '',
        ]);
    }

    /**
     * @param array<string, mixed> $akun
     *
     * @return array<string, mixed>
     */
    private function butuhApproval(array $akun): array
    {
        $res = $this->asUser($akun)->get(self::BASE . '/butuh-approval');
        $res->assertStatus(200);

        return $this->json($res)['data'];
    }

    /**
     * @return list<list<mixed>>
     */
    private function sel(string $isi): array
    {
        $tmp = (string) tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $isi);

        try {
            return array_values(array_map('array_values', IOFactory::load($tmp)->getActiveSheet()->toArray(null, false, false, false)));
        } finally {
            @unlink($tmp);
        }
    }
}
