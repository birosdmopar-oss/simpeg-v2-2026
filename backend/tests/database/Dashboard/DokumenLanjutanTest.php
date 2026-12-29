<?php

declare(strict_types=1);

namespace Tests\Database\Dashboard;

use App\Constants\Role;
use App\Libraries\Dashboard\Beranda\ProyeksiTandaJasa;
use App\Libraries\Dashboard\Dokumen\DokumenService;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use CodeIgniter\Throttle\Throttler;
use Config\Dashboard;
use Config\Services;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\AuthTestTrait;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * CR-226 (putusan Horii 08-12-2026, spesifikasi `0812_cr226_spesifikasi_dokumen.md` R1) — lima dokumen legacy
 * `hr/document/{kp,kgb,tj,alamat_st,bday}`: aturan per jenis, filter, urutan, lingkup (K-4 per lingkup, K-5 Ulang Tahun
 * tanpa batas akun), XLSX ikut filter (K-1/K-3), PDF tidak ada (404), audit tampilan Alamat (K-10), matriks role × jenis
 * (KGB tanpa role 7), dan kesetaraan kartu beranda: KP & TJ = jumlah baris (kementerian). NIP/nama sintetis.
 *
 * @internal
 */
final class DokumenLanjutanTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    private const BASE = 'api/v1/dokumen';

    private int $unit;

    private int $satker;

    private int $satker2;

    private int $idPangkat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        config(Dashboard::class)->ttlRingkasanDetik = 0;
        Services::injectMock('throttler', new Throttler(new MockCache()));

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

        if ($this->db->table('group_jabatan')->where('id_group_jabatan', 1)->countAllResults() === 0) {
            $this->db->table('group_jabatan')->insert(['id_group_jabatan' => 1, 'group_jabatan' => 'Struktural', 'status' => 1]);
        }

        foreach ([1 => 'E.I (uji)', 2 => 'E.II (uji)', 3 => 'E.III (uji)'] as $id => $nama) {
            if ($this->db->table('sub_group_jabatan')->where('id_sub_group_jabatan', $id)->countAllResults() === 0) {
                $this->db->table('sub_group_jabatan')->insert(['id_sub_group_jabatan' => $id, 'id_group_jabatan' => 1, 'sub_group_jabatan' => $nama, 'status' => 1]);
            }
        }

        $this->db->table('pangkat')->insert(['pangkat' => 'Penata Muda', 'gol' => 'III', 'ruang' => 'a', 'gol_ruang' => 'III/a', 'order' => 16, 'status' => 1]);
        $this->idPangkat = (int) $this->db->insertID();
        $this->unit      = $this->buatUnit();
        $this->satker    = $this->buatSatker($this->unit);
        $this->satker2   = $this->buatSatker($this->buatUnit());
    }

    protected function tearDown(): void
    {
        config(Dashboard::class)->ttlRingkasanDetik = 900;
        Time::setTestNow();
        Services::reset(true);
        $this->clearAuthState();
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // KP
    // ------------------------------------------------------------------

    public function testKpTahunBerjalanPeriodeDanSamaDenganKartu(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $april   = $this->pnsKp('2022-03-01', ['nama' => 'Ani April']);   // reguler, TMT ≤ April → 1 April 2026
        $oktober = $this->pnsKp('2022-06-01', ['nama' => 'Budi Oktober']); // TMT Mei–Okt → 1 Oktober 2026
        $this->pnsKp('2023-03-01');                                        // bukan kelipatan 4 tahun
        $super = $this->akun(Role::SUPER_ADMIN);

        $data = $this->data($super, 'kp');
        $this->assertSame(['Ani April', 'Budi Oktober'], array_column($data['items'], 'nama'), 'gol & satker sama → nama ASC');
        $this->assertSame(['nama', 'nip', 'gol_ruang', 'tmtsk_pangkat', 'periode_kp', 'pangkat', 'jabatan', 'satker', 'strata'], array_keys(array_diff_key($data['items'][0], ['no' => 1])));
        $this->assertSame('Daftar pegawai yang akan naik pangkat pada tahun 2026', $data['subjudul']);
        $this->assertSame(['Apr 2026', 'Okt 2026'], array_column($data['items'], 'periode_kp'));

        $this->assertSame([$april], array_column($this->data($super, 'kp', ['periode_kp' => 'april'])['items'], 'nip'));
        $this->assertSame([$oktober], array_column($this->data($super, 'kp', ['periode_kp' => 'Oktober'])['items'], 'nip'));
        $this->assertSame(1, $this->data($super, 'kp', ['periode_kp' => 'april'])['total'], 'total sesudah filter');

        // Kartu beranda Naik Pangkat (kementerian) = jumlah baris dokumen.
        $this->assertSame($data['total'], $this->kartu($super, 'kp'));
    }

    /**
     * CR-386 (K-23, keputusan 25-12-2026): PNS tanpa pangkat tidak ikut Daftar Kenaikan Pangkat maupun kartunya (dulu ikut di
     * tahun berkelipatan 4 karena TMT kosong dibaca legacy sebagai tahun 1970).
     */
    public function testKpTanpaPangkatTidakIkut(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $ada   = $this->pnsKp('2022-03-01');
        $tanpa = $this->buatPegawaiDiSatker($this->satker, ['id_jenis_pegawai' => 1]);
        $this->db->table('pegawai_pendidikan')->insert(['nip' => $tanpa, 'tgl_lulus' => '2010-08-30', 'jenjang_pendidikan_singkat' => 'S.1']);
        $super = $this->akun(Role::SUPER_ADMIN);

        $this->assertSame([$ada], array_column($this->data($super, 'kp')['items'], 'nip'));
        $this->assertSame(1, $this->kartu($super, 'kp'));
        $this->assertSame(1, $this->kartu($this->adminSatker(), 'kp'));
    }

    public function testKpUrutanSekunderGolSatkerNamaNip(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $this->pnsKp('2022-03-01', ['nama' => 'Citra']);
        $this->pnsKp('2022-03-01', ['nama' => 'Abdi']);
        $this->pnsKp('2022-03-01', ['nama' => 'Bayu']);

        $this->assertSame(['Abdi', 'Bayu', 'Citra'], array_column($this->data($this->akun(Role::SUPER_ADMIN), 'kp')['items'], 'nama'));
    }

    // ------------------------------------------------------------------
    // KGB (K-4 = B per lingkup)
    // ------------------------------------------------------------------

    public function testKgbPopulasiPerLingkupFilterDanKartu(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $pns  = $this->pnsCpns('2024-03-01', ['nama' => 'Pns Kgb']);   // < 24 bulan → 2026-03-01
        $pppk = $this->buatPegawaiDiSatker($this->satker, ['id_jenis_pegawai' => 6, 'jenis_pegawai' => 'PPPK', 'nama' => 'Pppk Kgb']);
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $pppk)->update(['tmtsk' => '2024-03-01', 'gol_pppk' => 'IX']);
        $this->pnsCpns('2025-03-01');                                    // 2027 → bukan tahun ini
        $super = $this->akun(Role::SUPER_ADMIN);

        $kem = $this->data($super, 'kgb');
        $this->assertEqualsCanonicalizing([$pns, $pppk], array_column($kem['items'], 'nip'), 'kementerian: PNS + PPPK');
        $this->assertSame('IX', array_column($kem['items'], 'gol_ruang', 'nip')[$pppk], 'gol_ruang PPPK dari gol_pppk');
        $this->assertSame([$pppk], array_column($this->data($super, 'kgb', ['jenis_pegawai' => '6'])['items'], 'nip'));
        $this->assertCount(13, array_diff_key($kem['items'][0], ['no' => 1]), 'B-8: 13 kolom untuk semua role');

        // K-4 = B: lingkup satker → PNS saja, untuk role 1 maupun Admin Satker (sama dengan kartu satker).
        $satker = ['lingkup' => 'satker', 'id' => (string) $this->satker];
        $this->assertSame([$pns], array_column($this->data($super, 'kgb', $satker)['items'], 'nip'));
        $this->assertSame([$pns], array_column($this->data($this->adminSatker(), 'kgb')['items'], 'nip'));
        $this->assertSame([], $this->data($super, 'kgb', $satker + ['jenis_pegawai' => '6'])['items']);

        // Kartu KGB memakai "≤ tahun berjalan", dokumen "= tahun berjalan" (LD:276-283). Kalkulasi RekomendasiKgb tidak
        // pernah menghasilkan TMT KGB sebelum tahun berjalan (24–36 bulan = hari ini; > 36 → maju sampai ≥ hari ini), jadi
        // pada data mana pun angkanya sama; test mengunci kesamaan ini beserta aturannya.
        $this->assertSame($kem['total'], $this->kartu($super, 'kgb'));
        $this->assertSame(count($this->data($this->adminSatker(), 'kgb')['items']), $this->kartu($this->adminSatker(), 'kgb'));
    }

    /**
     * CR-320 (audit optimasi 17-12 P3): populasi daftar di-cache (MockCache) — pindah halaman tidak memuat ulang populasi,
     * total/isi sama dengan tanpa cache, hasil Admin Satker tidak memakai cache Super Admin, dan invalidasi statistik membuang
     * cache sehingga data baru terlihat.
     */
    public function testCachePopulasiDaftarPerLingkupDanInvalidasi(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $a      = $this->pnsCpns('2024-03-01', ['nama' => 'Kgb Satu']);
        $b      = $this->pnsCpns('2024-04-01', ['nama' => 'Kgb Dua']);
        $c      = $this->pnsCpns('2024-05-01', ['nama' => 'Kgb Lain'], $this->satker2);
        $super  = $this->akun(Role::SUPER_ADMIN);
        $tanpa1 = $this->data($super, 'kgb', ['per_page' => '1']);
        $tanpa2 = $this->data($super, 'kgb', ['per_page' => '1', 'page' => '2']);

        Services::injectMock('cacheService', new \App\Libraries\CacheService(new MockCache(), '')); // MockCache tanpa prefiks: deleteMatching cocok pola
        config(Dashboard::class)->ttlDokumenDetik = 900;

        try {
            $kueri  = 0;
            $hitung = static function () use (&$kueri): void {
                $kueri++;
            };
            \CodeIgniter\Events\Events::on('DBQuery', $hitung);
            $hal1      = $this->data($super, 'kgb', ['per_page' => '1']);
            $kueriHal1 = $kueri;
            $kueri     = 0;
            $hal2      = $this->data($super, 'kgb', ['per_page' => '1', 'page' => '2']);
            $kueriHal2 = $kueri;
            \CodeIgniter\Events\Events::removeListener('DBQuery', $hitung);

            $this->assertSame([$tanpa1['total'], $tanpa1['items'], $tanpa2['items']], [$hal1['total'], $hal1['items'], $hal2['items']], 'hasil sama dengan tanpa cache');
            $this->assertSame(3, $hal1['total']);
            $this->assertLessThan($kueriHal1, $kueriHal2, 'halaman 2 memakai populasi tersimpan');

            // Admin Satker: segmen scope berbeda → tidak memakai cache Super Admin.
            $this->assertEqualsCanonicalizing([$a, $b], array_column($this->data($this->adminSatker(), 'kgb')['items'], 'nip'));

            // Data baru tanpa invalidasi belum terlihat (≤ TTL); invalidasi statistik membuangnya.
            $d = $this->pnsCpns('2024-06-01', ['nama' => 'Kgb Baru']);
            $this->assertSame(3, $this->data($super, 'kgb')['total']);
            \App\Libraries\Dashboard\InvalidasiCacheDomain::buang(\App\Libraries\Dashboard\InvalidasiCacheDomain::DOKUMEN); // CR-326: awalan dokumen sendiri
            $this->assertContains($d, array_column($this->data($super, 'kgb')['items'], 'nip'));
            $this->assertNotContains($c, array_column($this->data($this->adminSatker(), 'kgb')['items'], 'nip'));
        } finally {
            config(Dashboard::class)->ttlDokumenDetik = 0;
        }
    }

    /**
     * CR-329 (B-7): kata cari menyaring populasi ter-cache tanpa kata cari — hasil identik dengan cari di SQL (huruf besar/kecil,
     * NIP sebagian, wildcard literal, tanpa hasil), dan berkas populasi tetap satu walau kata cari berganti.
     */
    public function testCariDariPopulasiTanpaCariIdentikDanSatuBerkas(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $a = $this->pnsCpns('2024-03-01', ['nama' => 'Kgb Satu']);
        $this->pnsCpns('2024-04-01', ['nama' => 'Kgb Dua']);
        $this->pnsCpns('2024-05-01', ['nama' => 'Kgb Lain'], $this->satker2);
        $super = $this->akun(Role::SUPER_ADMIN);
        $kata  = ['satu', 'KGB', substr($a, 4, 8), '%', 'tidak-ada', 'gb d'];
        $tanpa = [];

        foreach ($kata as $k) {
            $tanpa[$k] = $this->data($super, 'kgb', ['search' => $k]);
        }

        $mock = new MockCache();
        Services::injectMock('cacheService', new \App\Libraries\CacheService($mock, ''));
        config(Dashboard::class)->ttlDokumenDetik = 900;

        try {
            foreach ($kata as $k) {
                $dengan = $this->data($super, 'kgb', ['search' => $k]);
                $this->assertSame([$tanpa[$k]['total'], $tanpa[$k]['items']], [$dengan['total'], $dengan['items']], "cari '{$k}' identik");
            }

            $this->assertSame(1, $tanpa['satu']['total']);
            $berkas = array_filter($mock->getCacheInfo(), static fn ($k): bool => str_starts_with((string) $k, 'dokumen_populasi_'));
            $this->assertCount(1, $berkas, 'satu populasi untuk semua kata cari');
        } finally {
            config(Dashboard::class)->ttlDokumenDetik = 0;
        }
    }

    public function testKgbCabangTertunggakDanKartuSamaDenganDokumen(): void
    {
        // Cabang RekomendasiKgb [K] LE:4175-4192 per 2026-05-10: > 36 bulan → acuan + 4, lalu + 2 sampai ≥ hari ini;
        // 24–36 bulan → hari ini; < 24 bulan → acuan + 2.
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $lama36Lewat = $this->pnsCpns('2010-03-01', ['nama' => 'Lama Maret']); // … 2026-03-01 < hari ini → 2028-03-01
        $lama36      = $this->pnsCpns('2010-07-01', ['nama' => 'Lama Juli']);  // … 2026-07-01 ≥ hari ini
        $antara      = $this->pnsCpns('2023-12-01', ['nama' => 'Antara']);     // 29 bulan → hari ini
        $baru        = $this->pnsCpns('2024-06-01', ['nama' => 'Baru']);       // 23 bulan → 2026-06-01
        $super       = $this->akun(Role::SUPER_ADMIN);

        $tmt = array_column($this->data($super, 'kgb')['items'], 'tmtsk_kgb', 'nip');
        $this->assertEquals([$lama36 => '01 Jul 2026', $antara => '10 Mei 2026', $baru => '01 Jun 2026'], array_intersect_key($tmt, array_flip([$lama36, $antara, $baru])));
        $this->assertArrayNotHasKey($lama36Lewat, $tmt, 'TMT 2028 → bukan tahun berjalan');

        // Kartu "≤ tahun berjalan" = dokumen "= tahun berjalan" pada ketiga cabang (kementerian dan satker).
        $this->assertSame(count($tmt), $this->kartu($super, 'kgb'));
        $this->assertSame($this->data($this->adminSatker(), 'kgb')['total'], $this->kartu($this->adminSatker(), 'kgb'));
    }

    public function testAdminSatkerTidakMelihatSatkerLainKecualiUlangTahun(): void
    {
        // Lingkup F7-22 untuk KP/KGB/TJ (daftar & XLSX bawaan); Ulang Tahun ikut legacy (K-5) tetap menampilkan satker lain.
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $kpSendiri = $this->pnsKp('2022-03-01', ['nama' => 'Kp Sendiri']);
        $kpLain    = $this->pnsKp('2022-03-01', ['nama' => 'Kp Lain', 'tgl_lahir' => '1982-05-20'], $this->satker2);
        $kgbLain   = $this->pnsCpns('2024-03-01', ['nama' => 'Kgb Lain'], $this->satker2);
        $tjLain    = $this->pnsCpns('2016-03-01', ['nama' => 'Tj Lain'], $this->satker2);
        $super     = $this->akun(Role::SUPER_ADMIN);
        $admin     = $this->adminSatker();

        foreach (['kp' => [$kpLain, 'Kp Lain'], 'kgb' => [$kgbLain, 'Kgb Lain'], 'tanda-jasa' => [$tjLain, 'Tj Lain']] as $jenis => [$nip, $nama]) {
            $this->assertContains($nip, array_column($this->data($super, $jenis)['items'], 'nip'), "{$jenis}: memenuhi syarat (kementerian)");
            $this->assertNotContains($nip, array_column($this->data($admin, $jenis)['items'], 'nip'), "{$jenis}: bukan satker Admin Satker");
            $res = $this->asUser($admin)->get(self::BASE . "/{$jenis}/xlsx");
            $res->assertStatus(200);
            $teks = array_merge(...array_map(static fn (array $b): array => array_map('strval', $b), $this->sel((string) $res->response()->getBody())));
            $this->assertNotContains($nama, $teks, "{$jenis}: XLSX bawaan Admin Satker");
        }

        $this->assertContains($kpSendiri, array_column($this->data($admin, 'kp')['items'], 'nip'));
        // K-5: Ulang Tahun Mei menampilkan pegawai satker lain untuk Admin Satker.
        $mei = array_column($this->data($admin, 'ulang-tahun', ['bulan' => '5'])['items'], null, 'nip');
        $this->assertArrayHasKey($kpLain, $mei);
        // CR-364: DRH pegawai di luar satker tidak boleh dibuka → tombolnya disembunyikan.
        $this->assertFalse($mei[$kpLain]['boleh_drh'] ?? true);
        $this->assertArrayNotHasKey('boleh_drh', $this->data($admin, 'kp')['items'][0]);
    }

    public function testKgbRole7DitolakPutusanA(): void
    {
        $this->asUser($this->akun(Role::PPPK))->get(self::BASE . '/kgb')->assertStatus(403);
        $this->asUser($this->akun(Role::PPPK))->get(self::BASE . '/kgb/xlsx')->assertStatus(403);
    }

    // ------------------------------------------------------------------
    // Tanda Jasa
    // ------------------------------------------------------------------

    public function testTandaJasaSebelumSeptemberDanSamaDenganKartu(): void
    {
        Time::setTestNow('2026-08-31 09:00:00', 'Asia/Jakarta');
        $x     = $this->pnsCpns('2016-03-01', ['nama' => 'Eka']);       // X → 2026-08-01
        $xx    = $this->pnsCpns('2005-03-01', ['nama' => 'Fajar']);     // XX → 2025-08-01 (tertunggak, ikut)
        $punya = $this->pnsCpns('2016-03-01');
        $this->tandaJasa($punya, ProyeksiTandaJasa::ID_X, 'SL X', '2026-08-17');
        $this->tandaJasa($xx, ProyeksiTandaJasa::ID_X, 'SL X Tahun', '2015-08-17');
        $this->pnsCpns('2016-09-01');                                   // 9 tahun per 2026-08-01
        $super = $this->akun(Role::SUPER_ADMIN);

        $data = $this->data($super, 'tanda-jasa');
        $this->assertEqualsCanonicalizing([$x, $xx], array_column($data['items'], 'nip'));
        $this->assertSame('Daftar pegawai yang akan menerima penghargaan pada tahun 2026', $data['subjudul']);
        $baris = array_column($data['items'], null, 'nip')[$xx];
        $this->assertSame(['21 Tahun', 'SL X Tahun', '17 Agt 2015', 'Satyalancana Karya Satya XX Tahun'], [$baris['lama_bekerja'], $baris['tanda_jasa_terakhir'], $baris['tgl_penghargaan_terakhir'], $baris['tanda_jasa']]);
        $this->assertSame($data['total'], $this->kartu($super, 'tj'), 'kartu TJ kementerian = baris');

        // CR-386 (K-19, keputusan 25-12-2026): kartu satker = isi daftar yang dibukanya, termasuk yang tertunggak.
        $satker = $this->adminSatker();
        $this->assertSame(2, $this->data($satker, 'tanda-jasa')['total']);
        $this->assertSame(2, $this->kartu($satker, 'tj'), 'kartu TJ satker = baris');
    }

    public function testTandaJasaMulaiSeptemberAcuanTahunDepan(): void
    {
        Time::setTestNow('2026-09-01 09:00:00', 'Asia/Jakarta');
        $this->pnsCpns('2016-03-01');                                   // X 2026-08-01 (≤ 2027-08-01)
        $baru  = $this->pnsCpns('2016-09-01');                           // 10 th per 2027-08-01 → X 2027-08-01
        $super = $this->akun(Role::SUPER_ADMIN);

        $data = $this->data($super, 'tanda-jasa');
        $this->assertSame(2, $data['total']);
        $this->assertContains($baru, array_column($data['items'], 'nip'));
        $this->assertSame('Daftar pegawai yang akan menerima penghargaan pada tahun 2027', $data['subjudul']);
        $this->assertSame($data['total'], $this->kartu($super, 'tj'));
    }

    // ------------------------------------------------------------------
    // Alamat Struktural
    // ------------------------------------------------------------------

    public function testAlamatPopulasiEselonUrutanAuditDanRole3(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $es2   = $this->pejabat(['id_group_jabatan' => 1, 'id_sub_group_jabatan' => 2, 'kelas_jabatan' => 15, 'jabatan' => 'Direktur Uji'], ['nama' => 'Dewi', 'no_hp' => '0811']);
        $koord = $this->pejabat(['jenis_jabatan_koord' => 1, 'jabatan_koord' => 'Koordinator Uji', 'kelas_jabatan' => 9], ['nama' => 'Gita']);
        $sub   = $this->pejabat(['jenis_jabatan_koord' => 2, 'jabatan_koord' => 'Subkoordinator Uji', 'kelas_jabatan' => 8], ['nama' => 'Hadi']);
        // B-7: struktural eselon III memakai sub group asli 3 → tersaring bersama Koordinator pada eselon=3 (ikut legacy).
        $es3 = $this->pejabat(['id_group_jabatan' => 1, 'id_sub_group_jabatan' => 3, 'kelas_jabatan' => 11, 'jabatan' => 'Kepala Bagian Uji'], ['nama' => 'Iwan']);
        $this->pejabat(['jenis_jabatan_koord' => 3, 'kelas_jabatan' => 7], ['nama' => 'Staf']);                 // bukan pejabat
        $this->pejabat(['id_group_jabatan' => 1, 'id_sub_group_jabatan' => 2, 'jenis_jabatan' => 2], ['nama' => 'Plt']); // bukan Nomenklatur
        $this->alamatRumah($es2, ['alamat' => 'Jl. Uji 1', 'kelurahan' => 'MENTENG', 'kecamatan' => 'MENTENG', 'kabupaten_kota' => 'KOTA JAKARTA PUSAT', 'provinsi' => 'DKI JAKARTA', 'kd_pos' => '10310']);
        $this->db->table('pegawai')->where('nip', $es2)->update(['foto' => 'kolom/2026/uji.png']);
        $super = $this->akun(Role::SUPER_ADMIN);

        $data = $this->data($super, 'alamat-struktural');
        $this->assertSame([$es2, $es3, $koord, $sub], array_column($data['items'], 'nip'), 'kelas jabatan DESC');
        $this->assertSame(['Direktur Uji', 'Kepala Bagian Uji', 'Koordinator Uji', 'Subkoordinator Uji'], array_column($data['items'], 'jabatan'));
        $this->assertSame("Jl. Uji 1\nKel. Menteng, Kec. Menteng\nKota Jakarta Pusat, DKI Jakarta, 10310\nNo. HP : 0811", $data['items'][0]['alamat_rumah']);
        $this->assertSame([true, false, false, false], array_column($data['items'], 'ada_foto'));
        $this->assertSame(['nama', 'nip', 'jabatan', 'alamat_kantor', 'alamat_rumah', 'no_hp', 'email'], array_keys($data['kolom']));

        $this->assertSame([$es3, $koord], array_column($this->data($super, 'alamat-struktural', ['eselon' => '3'])['items'], 'nip'));
        $this->assertSame([$es2], array_column($this->data($super, 'alamat-struktural', ['eselon' => '2'])['items'], 'nip'));

        // K-10: tampilan JSON dicatat.
        $audit = $this->db->table('audit_logs')->where('entity', DokumenService::ENTITY_AUDIT_TAMPILAN)->orderBy('id_log', 'ASC')->get()->getResultArray();
        $this->assertCount(3, $audit);
        $this->assertSame('3', json_decode((string) $audit[1]['after_json'], true)['parameter']['eselon']);

        $this->asUser($this->adminSatker())->get(self::BASE . '/alamat-struktural', ['eselon' => 'x'])->assertStatus(403);
    }

    // ------------------------------------------------------------------
    // Ulang Tahun (K-5 = A)
    // ------------------------------------------------------------------

    public function testUlangTahunBulanUrutanDanAdminSatkerSeluruhKementerian(): void
    {
        Time::setTestNow('2026-02-10 09:00:00', 'Asia/Jakarta');
        $kabisat = $this->buatPegawaiDiSatker($this->satker, ['tgl_lahir' => '1992-02-29', 'nama' => 'Kabisat']);
        $lain    = $this->buatPegawaiDiSatker($this->satker2, ['tgl_lahir' => '1985-02-03', 'nama' => 'Satker Lain']);
        $tanpa   = $this->buatPegawai(['tgl_lahir' => '1990-02-15', 'nama' => 'Tanpa Jabatan', 'id_jenis_pegawai' => 6]);
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $tanpa)->delete();
        $this->buatPegawaiDiSatker($this->satker, ['tgl_lahir' => '1980-03-01']);

        $admin = $this->adminSatker();
        $data  = $this->data($admin, 'ulang-tahun');
        $this->assertSame('kementerian', $data['lingkup']['tipe'], 'K-5: Admin Satker tidak dibatasi akun');
        $this->assertSame([$lain, $tanpa, $kabisat], array_column($data['items'], 'nip'), 'urut tanggal; satker lain & tanpa pmj ikut');
        $this->assertSame(['29 Feb 1992', '33'], [$data['items'][2]['tgl_lahir'], $data['items'][2]['usia_th']]);
        $this->assertSame(['bulan' => '2'], $data['parameter']);
        $this->assertSame('Daftar pegawai yang berulang tahun per bulan', $data['subjudul'], 'Document.php:220');
        $this->assertSame(1, $this->data($admin, 'ulang-tahun', ['bulan' => '03'])['total']);
        $this->assertSame([$lain], array_column($this->data($admin, 'ulang-tahun', ['lingkup' => 'satker', 'id' => (string) $this->satker2])['items'], 'nip'));
        $this->asUser($admin)->get(self::BASE . '/ulang-tahun', ['bulan' => '13'])->assertStatus(422);
    }

    // ------------------------------------------------------------------
    // XLSX, PDF, urutan galat, matriks
    // ------------------------------------------------------------------

    public function testXlsxIkutFilterDanBarisAtas(): void
    {
        Time::setTestNow('2026-05-10 09:00:00', 'Asia/Jakarta');
        $this->pnsKp('2022-03-01', ['nama' => 'Ani April']);
        $this->pnsKp('2022-06-01', ['nama' => 'Budi Oktober']);
        $super = $this->akun(Role::SUPER_ADMIN);

        $res = $this->asUser($super)->get(self::BASE . '/kp/xlsx', ['periode_kp' => 'oktober', 'search' => 'budi']);
        $res->assertStatus(200);
        $this->assertMatchesRegularExpression('/filename="dokumen_kp_oktober_kementerian_\d{14}\.xlsx"/', $res->response()->getHeaderLine('Content-Disposition'));
        $sel  = $this->sel((string) $res->response()->getBody());
        $teks = array_map(static fn (array $b): string => (string) ($b[0] ?? ''), $sel);
        $this->assertSame(['Daftar Kenaikan Pangkat', 'Daftar pegawai yang akan naik pangkat pada tahun 2026'], array_slice($teks, 0, 2));
        $this->assertContains('Periode: Oktober', $teks);
        $this->assertContains('Pencarian: budi', $teks);
        $header = array_search('NO', $teks, true);
        $this->assertIsInt($header);
        $this->assertSame(['NO', 'NAMA', 'NIP', 'KP (GOL)', 'KP (TMT)', 'PERIODE KP', 'PANGKAT', 'JABATAN', 'SATKER', 'STRATA'], array_values(array_filter($sel[$header], static fn ($v): bool => $v !== null)));
        $this->assertCount($header + 2, $sel, 'satu baris data sesuai filter');
        $this->assertSame('Budi Oktober', $sel[$header + 1][1]);

        $audit = $this->db->table('audit_logs')->where('entity', DokumenService::ENTITY_AUDIT)->where('entity_id', 'kp')->get()->getRowArray();
        $this->assertIsArray($audit);
        $this->assertEquals(['periode_kp' => 'oktober', 'search' => 'budi'], json_decode((string) $audit['after_json'], true)['parameter']);
    }

    public function testPdfTidakAdaDanUrutanGalatF09(): void
    {
        $super = $this->akun(Role::SUPER_ADMIN);

        foreach (['kp', 'kgb', 'tanda-jasa', 'alamat-struktural', 'ulang-tahun'] as $jenis) {
            $this->asUser($super)->get(self::BASE . "/{$jenis}/pdf", ['lingkup' => 'satker', 'id' => (string) $this->satker])->assertStatus(404);
        }

        // Lingkup lebih dulu (422 lingkup), baru parameter per jenis (422 periode_kp).
        $r = $this->asUser($super)->get(self::BASE . '/kp', ['lingkup' => 'provinsi', 'periode_kp' => 'x']);
        $r->assertStatus(422);
        $this->assertSame(['lingkup'], array_keys($this->json($r)['errors']));
        $r = $this->asUser($super)->get(self::BASE . '/kp', ['periode_kp' => 'x']);
        $r->assertStatus(422);
        $this->assertSame(['periode_kp'], array_keys($this->json($r)['errors']));

        foreach ([['kgb', 'jenis_pegawai', '2'], ['alamat-struktural', 'eselon', '5'], ['ulang-tahun', 'bulan', '0']] as [$jenis, $param, $nilai]) {
            $r = $this->asUser($super)->get(self::BASE . "/{$jenis}", [$param => $nilai]);
            $r->assertStatus(422);
            $this->assertSame([$param], array_keys($this->json($r)['errors']), $jenis);
        }

        // Admin Satker meminta lingkup di luar akun pada KP → 403 (lingkup F-09).
        $this->asUser($this->adminSatker())->get(self::BASE . '/kp', ['lingkup' => 'satker', 'id' => (string) $this->satker2])->assertStatus(403);
    }

    public function testMatriksRolePerJenis(): void
    {
        $boleh = [
            'kp'                => [1, 3, 4, 5, 8],
            'kgb'               => [1, 3, 4, 5, 8],
            'tanda-jasa'        => [1, 3, 4, 5, 8],
            'alamat-struktural' => [1, 4, 5, 8],
            'ulang-tahun'       => [1, 3, 4, 5, 8],
        ];

        foreach (Role::all() as $role) {
            $akun = $role === Role::ADMIN_SATKER ? $this->adminSatker() : $this->akun($role);

            foreach ($boleh as $jenis => $roles) {
                $harap = in_array($role, $roles, true) ? 200 : 403;
                Services::injectMock('throttler', new Throttler(new MockCache()));
                $this->assertSame($harap, $this->asUser($akun)->get(self::BASE . "/{$jenis}")->response()->getStatusCode(), "role {$role} {$jenis}");
                $this->assertSame($harap, $this->asUser($akun)->get(self::BASE . "/{$jenis}/xlsx")->response()->getStatusCode(), "role {$role} {$jenis} xlsx");
            }
        }
    }

    // ------------------------------------------------------------------
    // Fixture
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $override
     */
    private function pnsKp(string $tmtPangkat, array $override = [], ?int $satker = null): string
    {
        $nip = $this->buatPegawaiDiSatker($satker ?? $this->satker, array_merge(['id_jenis_pegawai' => 1], $override));
        $this->db->table('riwayat_kp')->insert(['nip' => $nip, 'tmtsk' => $tmtPangkat, 'id_jenis_kp' => 3, 'id_pangkat' => $this->idPangkat, 'status' => 1]);
        $this->db->table('pegawai_kp')->insert([
            'nip'      => $nip, 'id_riwayat_kp' => (int) $this->db->insertID(), 'tmtsk' => $tmtPangkat, 'tgl_sk' => $tmtPangkat,
            'jenis_kp' => 'Reguler', 'id_jenis_kp' => 3, 'id_pangkat' => $this->idPangkat, 'gol' => 'III', 'ruang' => 'a', 'gol_ruang' => 'III/a', 'pangkat' => 'Penata Muda',
        ]);
        $this->db->table('pegawai_pendidikan')->insert(['nip' => $nip, 'tgl_lulus' => '2010-08-30', 'jenjang_pendidikan_singkat' => 'S.1']);
        // Bukan eselon (fixture sub group bisa bernomor 1–4): tanpa percepatan struktural.
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $nip)->update(['id_sub_group_jabatan' => null]);

        return $nip;
    }

    /**
     * @param array<string, mixed> $override
     */
    private function pnsCpns(string $tmtCpns, array $override = [], ?int $satker = null): string
    {
        $nip = $this->buatPegawaiDiSatker($satker ?? $this->satker, array_merge(['id_jenis_pegawai' => 1, 'jenis_pegawai' => 'PNS'], $override));
        $this->db->table('riwayat_kp')->insert(['nip' => $nip, 'tmtsk' => $tmtCpns, 'id_jenis_kp' => 3, 'id_pangkat' => $this->idPangkat, 'status' => 1]);
        $this->db->table('pegawai_cpns')->insert([
            'nip'      => $nip, 'id_riwayat_kp' => (int) $this->db->insertID(), 'tmtsk' => $tmtCpns, 'tgl_sk' => $tmtCpns,
            'jenis_kp' => 'CPNS', 'gol' => 'III', 'ruang' => 'a', 'gol_ruang' => 'III/a', 'pangkat' => 'Penata Muda',
        ]);

        return $nip;
    }

    private function tandaJasa(string $nip, int $id, string $nama, string $tgl): void
    {
        $this->db->table('riwayat_tanda_jasa')->insert(['nip' => $nip, 'id_tanda_jasa' => $id, 'tanda_jasa' => $nama, 'tgl_sertifikat' => $tgl, 'status' => 1]);
    }

    /**
     * Pegawai aktif dengan kolom `pegawai_mutasi_jabatan` $pmj (bawaan: Nomenklatur, bukan struktural, bukan koordinator).
     *
     * @param array<string, mixed> $pmj
     * @param array<string, mixed> $peg
     */
    private function pejabat(array $pmj, array $peg = []): string
    {
        $nip    = $this->buatPegawaiDiSatker($this->satker, $peg);
        $bawaan = ['jenis_jabatan' => 1, 'jenis_jabatan_koord' => 3];

        if (($pmj['id_group_jabatan'] ?? null) !== 1) {
            $bawaan['id_sub_group_jabatan'] = null;
        }

        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $nip)->update(array_merge($bawaan, $pmj));

        return $nip;
    }

    /**
     * @param array<string, mixed> $kolom
     */
    private function alamatRumah(string $nip, array $kolom): void
    {
        $this->db->table('riwayat_alamat')->insert(['nip' => $nip, 'status' => 1, 'alamat_utama' => 1]);
        $this->db->table('pegawai_alamat')->insert(array_merge(['nip' => $nip, 'id_riwayat_alamat' => (int) $this->db->insertID()], $kolom));
    }

    /**
     * @return array<string, mixed>
     */
    private function akun(int $role): array
    {
        return $this->buatAkunTanpaNip('dok226.' . $role . '.' . bin2hex(random_bytes(3)), $role);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminSatker(): array
    {
        return $this->buatAkunTanpaNip('dok226.satker.' . bin2hex(random_bytes(3)), Role::ADMIN_SATKER, ['id_unit' => (string) $this->unit, 'id_satker' => (string) $this->satker]);
    }

    /**
     * @param array<string, mixed> $akun
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    private function data(array $akun, string $jenis, array $query = []): array
    {
        $res = $this->asUser($akun)->get(self::BASE . "/{$jenis}", $query);
        $res->assertStatus(200);

        return $this->json($res)['data'];
    }

    /**
     * @param array<string, mixed> $akun
     */
    private function kartu(array $akun, string $kode): int
    {
        $res = $this->asUser($akun)->get('api/v1/dashboard/ringkasan');
        $res->assertStatus(200);

        return array_column($this->json($res)['data']['pengingat'], 'jumlah', 'kode')[$kode];
    }

    /**
     * @return list<list<mixed>>
     */
    private function sel(string $isi): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $isi);

        try {
            return array_values(array_map('array_values', IOFactory::load($tmp)->getActiveSheet()->toArray(null, false, false, false)));
        } finally {
            @unlink($tmp);
        }
    }
}
