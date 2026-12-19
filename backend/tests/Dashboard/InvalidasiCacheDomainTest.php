<?php

declare(strict_types=1);

namespace Tests\Dashboard;

use App\Constants\Role;
use App\Libraries\Dashboard\Beranda\UlangTahunBeranda;
use App\Libraries\Dashboard\Dokumen\DokumenService;
use App\Libraries\Dashboard\InvalidasiCacheDomain;
use App\Libraries\Dashboard\Statistik\StatistikCache;
use App\Libraries\Database\SesudahCommit;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\Kepegawaian\Riwayat\RiwayatEngine;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\Layanan\NotifikasiService;
use App\Libraries\Notifikasi\Pusat\CacheRingkasan;
use App\Models\Kepegawaian\PegawaiModel;
use CodeIgniter\Events\Events;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\Dashboard\StatistikUjiTrait;
use Tests\Support\Database\Seeds\AuthSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;
use Tests\Support\Kepegawaian\Riwayat\UjiKp;
use Tests\Support\Kepegawaian\RiwayatUjiTrait;

/**
 * CR-326 (putusan Horii 19-12-2026: awalan cache terpisah per domain; Langkah 0 disetujui reviewer) — cache Statistik, Ulang
 * Tahun, Struktur, dan Dokumen dibuang terarah dan sesudah commit:
 * - pengajuan riwayat (status Menunggu) tidak membuang apa pun; persetujuan / admin langsung Disetujui / ubah baris Disetujui /
 *   hapus baris Disetujui membuang domain jenis itu (`SnapshotSync::sinkronkan`) — tiga jalur admin dulu tidak membuang apa pun;
 * - event riwayat tidak lagi membuang cache;
 * - kolom `pegawai` → domain yang membacanya; insert/delete → semua;
 * - master struktur, Web Config, Plt → Struktur; sinkron BKN SKP periodik → Statistik;
 * - di dalam transaksi aplikasi pembuangan menunggu commit; cache lonceng penerima notifikasi juga.
 *
 * @internal
 */
final class InvalidasiCacheDomainTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;
    use RiwayatUjiTrait;
    use StatistikUjiTrait;

    protected $seed = AuthSeeder::class;

    private const KUNCI = [
        InvalidasiCacheDomain::STATISTIK => StatistikCache::PREFIKS . 'usia_kementerian_0_all',
        InvalidasiCacheDomain::ULTAH     => UlangTahunBeranda::PREFIKS . 'uji',
        InvalidasiCacheDomain::STRUKTUR  => StrukturService::PREFIKS_CACHE . 'uji',
        InvalidasiCacheDomain::DOKUMEN   => DokumenService::PREFIKS_CACHE . 'uji',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->pasangCacheUji();
        $this->siapkanMasterStatistik();
    }

    protected function tearDown(): void
    {
        SesudahCommit::jalankanSemua();
        Services::reset(true);
        parent::tearDown();
    }

    public function testPetaJenisDanKolomSesuaiLangkah0(): void
    {
        $this->assertSame(InvalidasiCacheDomain::SEMUA, InvalidasiCacheDomain::untukJenis('jabatan'));
        $this->assertSame(['statistik', 'struktur', 'dokumen'], InvalidasiCacheDomain::untukJenis('kp'));
        $this->assertSame(['dokumen'], InvalidasiCacheDomain::untukJenis('alamat'));
        $this->assertSame([], InvalidasiCacheDomain::untukJenis('hukdis'));
        $this->assertSame(InvalidasiCacheDomain::SEMUA, InvalidasiCacheDomain::untukKolomPegawai(null));
        $this->assertSame(['statistik', 'ultah', 'dokumen'], InvalidasiCacheDomain::untukKolomPegawai(['tgl_lahir', 'updated_at']));
        $this->assertSame([], InvalidasiCacheDomain::untukKolomPegawai(['email', 'updated_at']));
        // Awalan per domain tidak saling menyapu.
        $this->assertSame(['dashboard_stat_', 'beranda_ultah_', 'struktur_bagan_', 'dokumen_populasi_'], [StatistikCache::PREFIKS, UlangTahunBeranda::PREFIKS, StrukturService::PREFIKS_CACHE, DokumenService::PREFIKS_CACHE]);
    }

    public function testPengajuanDanTolakTidakMembuangPersetujuanMembuangDomainJenis(): void
    {
        [$nip, $admin] = $this->siapkanKp();

        // Pengajuan Menunggu (KP diajukan lewat alur usulan, bukan self-service: baris disiapkan langsung) + event pengajuan.
        $this->isiSemua();
        $tolak = $this->sisipRiwayat(new UjiKp(), $nip, $this->barisKp(3, '2024-03-01') + ['status' => 0]);
        $id    = $this->sisipRiwayat(new UjiKp(), $nip, $this->barisKp(3, '2024-04-01') + ['status' => 0]);
        Events::trigger(RiwayatEngine::EVENT_NOTIFIKASI, ['tipe' => RiwayatEngine::NOTIF_DIAJUKAN, 'jenis' => 'kp', 'nip' => $nip, 'id' => $id]);
        $this->assertSame(InvalidasiCacheDomain::SEMUA, $this->sisa(), 'pengajuan + event riwayat tidak membuang apa pun');

        // Tolak dari Menunggu: data final tidak berubah → tidak membuang apa pun (dulu membuang semua lewat event).
        service('riwayatService')->proses($admin, $nip, 'kp', $tolak, 'tolak', 'Tidak lengkap');
        $this->assertSame(InvalidasiCacheDomain::SEMUA, $this->sisa(), 'tolak tidak membuang');

        service('riwayatService')->proses($admin, $nip, 'kp', $id, 'setujui', null);
        $this->assertSame(['ultah'], $this->sisa(), 'persetujuan KP: Statistik, Struktur, Dokumen dibuang; Ulang Tahun tidak');

        $this->lepasEngine();
    }

    public function testTigaJalurAdminLangsungDisetujuiKiniMembuangCache(): void
    {
        [$nip, $admin] = $this->siapkanKp();
        $svc           = service('riwayatService');

        $this->isiSemua();
        $baris = $svc->tambah($admin, $nip, 'kp', $this->dataKp(3, '2024-04-01'));
        $this->assertSame('1', (string) $baris['status'], 'prasyarat: admin langsung Disetujui (tanpa event riwayat)');
        $this->assertSame(['ultah'], $this->sisa(), 'tambah langsung Disetujui');

        $this->isiSemua();
        $svc->ubah($admin, $nip, 'kp', (int) $baris['id_riwayat_kp'], $this->dataKp(3, '2024-05-01'));
        $this->assertSame(['ultah'], $this->sisa(), 'ubah baris Disetujui');

        $this->isiSemua();
        $svc->hapus($admin, $nip, 'kp', (int) $baris['id_riwayat_kp']);
        $this->assertSame(['ultah'], $this->sisa(), 'hapus baris Disetujui');

        $this->lepasEngine();
    }

    public function testKolomPegawaiMenentukanDomain(): void
    {
        $nip   = $this->buatPegawaiDiSatker($this->satker['A1'], ['id_jenis_pegawai' => 1]);
        $model = new PegawaiModel();
        $aktor = $this->admin();

        $this->isiSemua();
        $model->withActor($aktor, static fn () => $model->update($nip, ['tgl_lahir' => '1980-02-02']));
        $this->assertSame(['struktur'], $this->sisa(), 'tgl lahir: Statistik, Ulang Tahun, Dokumen');

        $this->isiSemua();
        $model->withActor($aktor, static fn () => $model->update($nip, ['npwp' => '123456789012345']));
        $this->assertSame(InvalidasiCacheDomain::SEMUA, $this->sisa(), 'kolom yang tidak dibaca domain mana pun');

        $this->isiSemua();
        $model->withActor($aktor, static fn () => $model->update($nip, ['nama' => 'Nama Baru']));
        $this->assertSame(['statistik'], $this->sisa(), 'nama: Statistik tidak membaca nama');
    }

    public function testMasterStrukturWebConfigPltDanBkn(): void
    {
        $this->isiSemua();
        $unit = service('masterRegistry')->get('unit');
        service('masterService')->update($unit, (string) $this->unit['A'], ['unit' => 'Unit A Baru']);
        $this->assertSame(['statistik', 'ultah', 'dokumen'], $this->sisa(), 'master unit → Struktur saja');

        $this->isiSemua();
        service('webConfigService')->set('nama_kementerian', ['config_value' => 'Kementerian Uji ' . bin2hex(random_bytes(3))]);
        $this->assertSame(['statistik', 'ultah', 'dokumen'], $this->sisa(), 'Web Config → Struktur');

        $this->isiSemua();
        $nip = $this->buatPegawaiDiSatker($this->satker['A1']);
        $this->isiSemua();
        $this->db->table('jabatan')->insert(['jabatan' => 'Jabatan Plt Uji', 'status' => 1]);
        (new \App\Models\Kepegawaian\PegawaiPltModel())->insert(['nip_plt' => $nip, 'id_jabatan' => (int) $this->db->insertID(), 'status' => 1]);
        $this->assertSame(['statistik', 'ultah', 'dokumen'], $this->sisa(), 'Plt → Struktur');

        $this->isiSemua();
        InvalidasiCacheDomain::tandai($this->db, InvalidasiCacheDomain::STATISTIK); // jalur SinkronEkinerja (diuji terpisah di test BKN)
        $this->assertSame(['ultah', 'struktur', 'dokumen'], $this->sisa(), 'sinkron BKN SKP periodik → Statistik');
    }

    public function testDiDalamTransaksiMenungguCommit(): void
    {
        $this->isiSemua();
        $this->db->transBegin();
        InvalidasiCacheDomain::tandai($this->db, InvalidasiCacheDomain::STRUKTUR);
        InvalidasiCacheDomain::tandai($this->db, InvalidasiCacheDomain::DOKUMEN);
        $this->assertSame(InvalidasiCacheDomain::SEMUA, $this->sisa(), 'belum commit: belum dibuang');
        SesudahCommit::jalankanBilaBebas($this->db);
        $this->assertSame(InvalidasiCacheDomain::SEMUA, $this->sisa(), 'masih di dalam transaksi');
        $this->db->transCommit();

        SesudahCommit::jalankanBilaBebas($this->db);
        $this->assertSame(['statistik', 'ultah'], $this->sisa(), 'sesudah commit: dua domain yang ditandai, sekali');
        $this->assertSame([], SesudahCommit::tertunda());
    }

    public function testCacheLoncengPenerimaDibuangSesudahCommit(): void
    {
        $nip = AuthSeeder::nipForRole(Role::PEGAWAI);
        $this->daftarkanPegawai($nip);
        $kunci = CacheRingkasan::kunci(CacheRingkasan::JENIS_NOTIFIKASI, $nip, null);
        $this->cacheUji->set((string) $kunci, ['sidik' => 'x', 'data' => []], 60);

        $pelaku = new \App\Libraries\Auth\AuthContext();
        $pelaku->setClaims(['sub' => 1, 'role' => Role::SUPER_ADMIN, 'nip' => AuthSeeder::nipForRole(Role::SUPER_ADMIN)]);
        Services::injectMock('authContext', $pelaku);

        $this->db->transBegin();
        (new NotifikasiService())->kirim('cuti', 7, 1, [$nip], 'Pengajuan cuti', 'Isi', null, 0, '/layanan/cuti/7');
        $this->assertNotNull($this->cacheUji->get((string) $kunci), 'sebelum commit: cache penerima belum dibuang');
        $this->db->transCommit();
        SesudahCommit::jalankanBilaBebas($this->db);

        $this->assertNull($this->cacheUji->get((string) $kunci), 'sesudah commit: dibuang');
    }

    /**
     * @return array{0: string, 1: \App\Libraries\Auth\AuthContext}
     */
    private function siapkanKp(): array
    {
        $this->pasangEngineNyata([new UjiKp()]);

        foreach ([1 => 'CPNS', 2 => 'PNS', 3 => 'Reguler', 6 => 'Lainnya'] as $id => $nama) {
            $this->buatJenisKp($id, $nama);
        }

        $this->idPangkatUji = $this->pangkat['III/a'];
        $nip                = $this->pegawaiStatistik('A2', ['jenis' => 1, 'lahir' => date('Y-m-d', strtotime(TanggalBisnis::hariIni() . ' -40 years'))]);

        return [$nip, $this->admin()];
    }

    private function isiSemua(): void
    {
        SesudahCommit::jalankanSemua();

        foreach (self::KUNCI as $kunci) {
            $this->cacheUji->set($kunci, ['x' => 1], 900);
        }
    }

    /**
     * @return list<string> domain yang kuncinya masih ada
     */
    private function sisa(): array
    {
        SesudahCommit::jalankanBilaBebas($this->db);

        return array_keys(array_filter(self::KUNCI, fn (string $k): bool => $this->cacheUji->get($k) !== null));
    }
}
