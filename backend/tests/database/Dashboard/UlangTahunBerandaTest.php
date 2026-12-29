<?php

declare(strict_types=1);

namespace Tests\Database\Dashboard;

use App\Constants\Role;
use App\Interfaces\Kepegawaian\BiodataServiceInterface;
use App\Libraries\CacheService;
use App\Libraries\Dashboard\Beranda\UlangTahunBeranda;
use App\Libraries\Dashboard\Statistik\StatistikCache;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Dashboard;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * MAKE-087 (F-13 M2, Q7-45 ikut legacy) — `GET dashboard/ulang-tahun?hari=ini|besok` + `GET dashboard/ulang-tahun/{nip}/foto`:
 * pemilihan `function_helper.php:1419-1475` (bulan-hari lahir, status 1, satker 171 dikecualikan, tanpa snapshot jabatan
 * tersaring, urut NIP), field view `dashboard_ad.php:250-298` (baris khusus `nip = '1'`), foto hanya untuk NIP di daftar
 * (Q-D19) dan boleh dilihat role 2. Hari ini 10-11-2026 WIB. Data sintetis.
 *
 * @internal
 */
final class UlangTahunBerandaTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    private const URL = 'api/v1/dashboard/ulang-tahun';

    /** @var list<int> */
    private array $satkerAsli;

    protected function setUp(): void
    {
        parent::setUp();
        Time::setTestNow('2026-11-10 09:00:00', 'Asia/Jakarta');
        $this->satkerAsli                                   = config(Dashboard::class)->idSatkerDikecualikanUlangTahun;
        config(Dashboard::class)->nipDikecualikanUlangTahun = '';
    }

    protected function tearDown(): void
    {
        config(Dashboard::class)->idSatkerDikecualikanUlangTahun = $this->satkerAsli;
        config(Dashboard::class)->nipDikecualikanUlangTahun      = '';
        Time::setTestNow();
        Services::reset(true);
        $this->clearAuthState();
        parent::tearDown();
    }

    public function testHariIniDanBesokDenganAturanPemilihanLegacy(): void
    {
        $satker                                                  = $this->buatSatker(null, ['satker' => 'Satker Fixture']);
        $kecuali                                                 = $this->buatSatker();
        config(Dashboard::class)->idSatkerDikecualikanUlangTahun = [$kecuali];

        $b = $this->buatPegawaiDiSatker($satker, ['nip' => '198011102005011002', 'nama' => 'Budi', 'glr_akhir' => 'S.T.', 'tgl_lahir' => '1980-11-10', 'jenis_pegawai' => 'PNS']);
        $a = $this->buatPegawaiDiSatker($satker, ['nip' => '198511102010012001', 'nama' => 'Ani', 'tgl_lahir' => '1985-11-10', 'jenis_pegawai' => 'PNS']);
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $a)->update(['jabatan' => 'Analis', 'jabatan_koord' => 'Ketua Tim']);
        $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1990-11-11', 'nama' => 'Besok']);
        $this->buatPegawaiDiSatker($kecuali, ['tgl_lahir' => '1982-11-10', 'nama' => 'Satker Dikecualikan']);
        $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1983-11-10', 'nama' => 'Nonaktif', 'status' => 2]);
        $tanpaPmj = $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1984-11-10', 'nama' => 'Tanpa Jabatan']);
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $tanpaPmj)->delete();

        $hariIni = $this->items($this->buatAkunTanpaNip('admin.ultah', Role::SUPER_ADMIN), 'ini');

        $this->assertSame([$b, $a], array_column($hariIni, 'nip'), 'urut NIP ASC [I]; satker dikecualikan, nonaktif, tanpa jabatan tersaring');
        $this->assertSame([
            'nip'     => $a, 'nama' => 'Ani', 'tanggal_lahir' => '10 November 1985', 'jenis_pegawai' => 'PNS',
            'jabatan' => 'Analis (Ketua Tim)', 'satker' => 'Satker Fixture', 'khusus' => false, 'ada_foto' => false, 'foto_kunci' => $a,
        ], $hariIni[1]);
        $this->assertSame('Budi, S.T.', $hariIni[0]['nama']);

        $besok = $this->items($this->buatAkunTanpaNip('admin.ultah2', Role::SUPER_ADMIN), 'besok');
        $this->assertSame(['Besok'], array_column($besok, 'nama'));
    }

    public function testBarisKhususNipSatuHanyaNamaTanggalDanLabel(): void
    {
        $this->buatPegawaiDiSatker($this->buatSatker(), ['nip' => '1', 'nama' => 'Pejabat', 'tgl_lahir' => '1970-11-10']);

        $item = $this->items($this->buatAkunTanpaNip('admin.ultah3', Role::SUPER_ADMIN), 'ini')[0];

        $this->assertSame([null, 'Pejabat', '10 November 1970', null, config(Dashboard::class)->labelJabatanNipSatu, null, true], [
            $item['nip'], $item['nama'], $item['tanggal_lahir'], $item['jenis_pegawai'], $item['jabatan'], $item['satker'], $item['khusus'],
        ]);
    }

    public function testSemuaRoleMelihatDaftarYangSamaDanHariSalah422(): void
    {
        $this->buatPegawaiDiSatker($this->buatSatker(), ['tgl_lahir' => '1980-11-10']);

        foreach ([Role::ADMIN_SATKER, Role::MENTERI] as $role) {
            $this->assertCount(1, $this->items($this->buatAkunTanpaNip('ultah.r' . $role, $role), 'ini'), (string) $role);
        }

        $nip  = $this->buatPegawaiDiSatker($this->buatSatker(), ['tgl_lahir' => '1991-01-01']);
        $akun = $this->db->table('pengguna')->where('id_pengguna', $this->buatAkunUntuk($nip, Role::PEGAWAI))->get()->getRowArray();
        $this->assertCount(1, $this->items($akun, 'ini'), 'role 2 melihat daftar kementerian');
        $this->asUser($this->buatAkunTanpaNip('ultah.salah', Role::SUPER_ADMIN))->get(self::URL . '?hari=lusa')->assertStatus(422);
    }

    public function testFotoHanyaUntukNipDiDaftarDanRole2BolehMelihatRekan(): void
    {
        $satker = $this->buatSatker();
        $ultah  = $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1980-11-10', 'foto' => 'foto/x.png']);
        $lain   = $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1980-05-05', 'foto' => 'foto/y.png']);

        $biodata = $this->createMock(BiodataServiceInterface::class);
        $biodata->method('fotoSistem')->willReturnCallback(static fn (string $nip): array => ['isi' => "PNG-{$nip}", 'mime' => 'image/png', 'nama' => "foto_{$nip}.png"]);
        Services::injectMock('biodataService', $biodata);

        $rekan = $this->buatPegawaiDiSatker($this->buatSatker());
        $akun  = $this->db->table('pengguna')->where('id_pengguna', $this->buatAkunUntuk($rekan, Role::PEGAWAI))->get()->getRowArray();

        $res = $this->asUser($akun)->get(self::URL . '/' . $ultah . '/foto');
        $res->assertStatus(200);
        $this->assertSame('PNG-' . $ultah, $res->response()->getBody());
        $this->assertStringStartsWith('image/png', $res->response()->getHeaderLine('Content-Type'));

        $this->asUser($akun)->get(self::URL . '/' . $lain . '/foto')->assertStatus(404);
        $this->asUser($akun)->get(self::URL . '/199999999999999999/foto')->assertStatus(404);
    }

    public function testPengecualianNipUlangTahunDariEnvJugaUntukFotoQd18(): void
    {
        $satker                                             = $this->buatSatker();
        $tampil                                             = $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1980-11-10']);
        $kecuali                                            = $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1981-11-10', 'foto' => 'foto/k.png']);
        $besok                                              = $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1981-11-11']);
        config(Dashboard::class)->nipDikecualikanUlangTahun = " {$kecuali} ,{$besok}, ";

        $akun = $this->buatAkunTanpaNip('admin.ultah.kecuali', Role::SUPER_ADMIN);

        $this->assertSame([$tampil], array_column($this->items($akun, 'ini'), 'nip'));
        $this->assertSame([], $this->items($akun, 'besok'));
        $this->asUser($akun)->get(self::URL . '/' . $kecuali . '/foto')->assertStatus(404);
    }

    public function testDaftarDariCacheIdentikDenganTanpaCacheDanTanpaQueryKeduaCR313(): void
    {
        $satker = $this->buatSatker(null, ['satker' => 'Satker Fixture']);
        $this->buatPegawaiDiSatker($satker, ['nip' => '198011102005011002', 'nama' => 'Budi', 'tgl_lahir' => '1980-11-10']);
        $this->buatPegawaiDiSatker($satker, ['nip' => '198511102010012001', 'nama' => 'Ani', 'tgl_lahir' => '1985-11-10']);
        $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1990-11-11', 'nama' => 'Besok']);

        $tanpaCache  = new UlangTahunBeranda(db_connect(), config(Dashboard::class), '2026-11-10');
        $denganCache = new UlangTahunBeranda(db_connect(), config(Dashboard::class), '2026-11-10', $this->cacheUji());

        foreach ([UlangTahunBeranda::HARI_INI, UlangTahunBeranda::BESOK] as $hari) {
            $this->assertSame($tanpaCache->daftar($hari), $denganCache->daftar($hari), "paritas {$hari} (panggilan pertama)");
        }

        $query = $this->hitungQuery(function () use ($tanpaCache, $denganCache): void {
            foreach ([UlangTahunBeranda::HARI_INI, UlangTahunBeranda::BESOK] as $hari) {
                $this->assertSame($tanpaCache->daftar($hari), $denganCache->daftar($hari), "paritas {$hari} (dari cache)");
            }
        });
        // Dua panggilan tanpa cache = 2 query; dengan cache 0 → total hanya milik instance tanpa cache.
        $this->assertSame(2, $query, 'daftar ber-cache tidak menjalankan query lagi');
    }

    public function testAdaDiDaftarMemakaiCacheDanTetapMenolakNipDiLuarDaftarQd19CR313(): void
    {
        $satker = $this->buatSatker();
        $ini    = $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1980-11-10']);
        $besok  = $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1981-11-11']);
        $lain   = $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1982-05-05']);
        $b      = new UlangTahunBeranda(db_connect(), config(Dashboard::class), '2026-11-10', $this->cacheUji());

        // Pemanasan: NIP di luar daftar memaksa kedua daftar (ini + besok) terisi ke cache; sesudahnya cek NIP tanpa query.
        $this->assertFalse($b->adaDiDaftar($lain));
        $this->assertTrue($b->adaDiDaftar($ini));
        $query = $this->hitungQuery(function () use ($b, $ini, $besok, $lain): void {
            $this->assertTrue($b->adaDiDaftar($ini));
            $this->assertTrue($b->adaDiDaftar($besok));
            $this->assertFalse($b->adaDiDaftar($lain));
            $this->assertFalse($b->adaDiDaftar('199999999999999999'));
        });
        $this->assertSame(0, $query);
    }

    public function testBatasTanggalDanTahunKabisat29FebruariCR313(): void
    {
        $satker  = $this->buatSatker();
        $kabisat = $this->buatPegawaiDiSatker($satker, ['tgl_lahir' => '1980-02-29']);
        $cache   = $this->cacheUji();

        $tgl28 = new UlangTahunBeranda(db_connect(), config(Dashboard::class), '2028-02-28', $cache);
        $tgl29 = new UlangTahunBeranda(db_connect(), config(Dashboard::class), '2028-02-29', $cache);
        $this->assertSame([], array_column($tgl28->daftar(UlangTahunBeranda::HARI_INI), 'nip'));
        $this->assertSame([$kabisat], array_column($tgl28->daftar(UlangTahunBeranda::BESOK), 'nip'), '28-02 kabisat: besok = 29-02');
        $this->assertSame([$kabisat], array_column($tgl29->daftar(UlangTahunBeranda::HARI_INI), 'nip'));
        // Kunci cache memuat tanggal: tanggal berbeda tidak memakai hasil tanggal lain.
        $this->assertSame([], array_column($tgl29->daftar(UlangTahunBeranda::BESOK), 'nip'));

        // Tahun biasa: 28-02 → besok 01-03, pegawai 29-02 tidak tampil (sama dengan perilaku sebelum cache).
        $biasa = new UlangTahunBeranda(db_connect(), config(Dashboard::class), '2027-02-28', $cache);
        $this->assertSame([], array_column($biasa->daftar(UlangTahunBeranda::BESOK), 'nip'));
    }

    public function testInvalidasiMenghapusCacheDaftarUlangTahunCR313(): void
    {
        $satker = $this->buatSatker();
        $a      = $this->buatPegawaiDiSatker($satker, ['nip' => '198011102005011002', 'tgl_lahir' => '1980-11-10']);
        $cache  = $this->cacheUji();
        $b      = new UlangTahunBeranda(db_connect(), config(Dashboard::class), '2026-11-10', $cache);

        $this->assertSame([$a], array_column($b->daftar(UlangTahunBeranda::HARI_INI), 'nip'));
        $baru = $this->buatPegawaiDiSatker($satker, ['nip' => '198511102010012001', 'tgl_lahir' => '1985-11-10']);
        $this->assertSame([$a], array_column($b->daftar(UlangTahunBeranda::HARI_INI), 'nip'), 'masih dari cache');

        // CR-326: awalan ulang tahun terpisah — invalidasi statistik TIDAK lagi menyapunya; buang domain ultah yang menghapusnya.
        StatistikCache::invalidasi($cache);
        $this->assertSame([$a], array_column($b->daftar(UlangTahunBeranda::HARI_INI), 'nip'), 'invalidasi statistik tidak menyentuh ulang tahun');
        $cache->invalidateMatching(UlangTahunBeranda::PREFIKS . '*'); // = InvalidasiCacheDomain::buang(ULTAH) pada cacheService ini
        $this->assertSame([$a, $baru], array_column($b->daftar(UlangTahunBeranda::HARI_INI), 'nip'), 'buang domain ultah menghapus cache ulang tahun');
    }

    public function testFotoTetapPrivateNoStoreCR313(): void
    {
        $ultah   = $this->buatPegawaiDiSatker($this->buatSatker(), ['tgl_lahir' => '1980-11-10', 'foto' => 'foto/x.png']);
        $biodata = $this->createMock(BiodataServiceInterface::class);
        $biodata->method('fotoSistem')->willReturn(['isi' => 'PNG', 'mime' => 'image/png', 'nama' => 'x.png']);
        Services::injectMock('biodataService', $biodata);

        $res = $this->asUser($this->buatAkunTanpaNip('admin.ultah.cc', Role::SUPER_ADMIN))->get(self::URL . '/' . $ultah . '/foto');

        $res->assertStatus(200);
        $this->assertStringContainsString('private', $res->response()->getHeaderLine('Cache-Control'));
        $this->assertStringContainsString('no-store', $res->response()->getHeaderLine('Cache-Control'), 'foto pegawai tidak boleh tertinggal di cache disk browser');
    }

    /**
     * CacheService di atas MockCache aktif dengan prefiks kosong (sama dengan MockCache yang tidak memberi prefiks; pola
     * StatistikCacheParitasTest) supaya `invalidateMatching()` cocok dengan kunci.
     */
    private function cacheUji(): CacheService
    {
        return new CacheService(service('cache'), '');
    }

    /**
     * Jumlah query yang dijalankan selama $kerja (event `DBQuery`).
     */
    private function hitungQuery(callable $kerja): int
    {
        $jumlah   = 0;
        $pencatat = static function () use (&$jumlah): void {
            $jumlah++;
        };
        Events::on('DBQuery', $pencatat);

        try {
            $kerja();
        } finally {
            Events::removeListener('DBQuery', $pencatat);
        }

        return $jumlah;
    }

    public function testTanpaToken401(): void
    {
        $this->get(self::URL)->assertStatus(401);
    }

    /**
     * @param array<string, mixed> $akun
     *
     * @return list<array<string, mixed>>
     */
    private function items(array $akun, string $hari): array
    {
        $res = $this->asUser($akun)->get(self::URL . '?hari=' . $hari);
        $res->assertStatus(200);
        $data = json_decode($res->getJSON(), true)['data'];
        $this->assertSame($hari, $data['hari']);

        return $data['items'];
    }
}
