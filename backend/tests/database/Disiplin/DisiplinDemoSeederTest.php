<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Libraries\Disiplin\AksesKasus;
use App\Libraries\Disiplin\HariKerjaDisiplin;
use App\Libraries\Disiplin\KasusDisiplin;
use App\Libraries\Layanan\NotifikasiService;
use Config\Database;
use Config\Services;
use RuntimeException;
use Tests\Support\Database\Seeds\DisiplinDemoSeeder;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\FakeStorageAdapter;

/**
 * MAKE-518 — seeder data sintetis modul Disiplin untuk app demo lokal: penjaga nama database demo/test, kasus contoh di setiap
 * tahap 1–9 (termasuk berdampak keuangan, upaya dalam/lewat batas, tidak terbukti, Plt, koreksi FD-21, permohonan Koreksi Data),
 * dan idempoten (jalan dua kali tidak menambah data). Kasus dibangun lewat pustaka modul (sama dengan endpoint). MAKE-519: DEMO-DIS-15
 * lewat tenggat dan DEMO-DIS-16 mendekati tenggat (≤ 2 HK) terhitung di KPI `GET disiplin/tugas`; seeder versi lama (01–14) yang
 * dijalankan ulang dengan versi baru hanya menambah 15–16.
 *
 * @internal
 */
final class DisiplinDemoSeederTest extends DatabaseTestCase
{
    protected $seed = MasterDataSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Services::injectMock('storageAdapter', new FakeStorageAdapter());
        Services::resetSingle('attachmentService');
        Services::injectMock('notifikasiLayanan', new NotifikasiService($this->db, static fn (int $id): bool => true));
    }

    protected function tearDown(): void
    {
        Services::resetSingle('storageAdapter');
        Services::resetSingle('attachmentService');
        Services::resetSingle('notifikasiLayanan');
        service('authContext')->clear();
        parent::tearDown();
    }

    public function testMenolakDatabaseYangBukanDemoAtauTest(): void
    {
        foreach (['simpeg_v2', 'simpeg_prod', 'kepegawaian'] as $nama) {
            try {
                DisiplinDemoSeeder::pastikanDatabaseDemo($nama, 'development');
                $this->fail("{$nama} seharusnya ditolak");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('"demo" atau "test"', $e->getMessage());
            }
        }

        DisiplinDemoSeeder::pastikanDatabaseDemo('simpeg_v2_demo', 'development');
        DisiplinDemoSeeder::pastikanDatabaseDemo('SIMPEG_V2_TESTING', 'development');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('production');
        DisiplinDemoSeeder::pastikanDatabaseDemo('simpeg_v2_demo', 'production');
    }

    public function testKasusContohSetiapTahapDanIdempoten(): void
    {
        $this->jalankan();
        $hitung = $this->hitung();

        $this->assertSame(count(DisiplinDemoSeeder::KASUS), $hitung['dis_kasus']);

        // Setiap tahap 1–9 punya kasus berjalan (mode normal).
        for ($tahap = 1; $tahap <= 9; $tahap++) {
            $this->assertGreaterThan(0, $this->db->table('dis_kasus')->like('nomor_sumber', DisiplinDemoSeeder::PENANDA, 'after')
                ->where('tahap', $tahap)->where('keadaan', 'berjalan')->where('mode', 'normal')->countAllResults(), "tahap {$tahap}");
        }

        $k = fn (string $kode): array => $this->kasus($kode);

        $this->assertSame(DisiplinDemoSeeder::NIP_TIDAK_AKTIF, $k('01')['nip_terlapor'], 'terlapor tidak aktif');
        $this->assertSame(2, (int) $this->db->table('pegawai')->where('nip', DisiplinDemoSeeder::NIP_TIDAK_AKTIF)->get()->getRow('status'));
        $this->assertSame('pegawai', $k('02')['pelapor_jenis']);
        $this->assertSame(0, (int) $this->db->table('dis_verifikasi')->where('id_kasus', $k('03')['id_kasus'])->get()->getRow('pola_perkiraan'));
        $this->assertSame('plt', $this->db->table('dis_keputusan')->where('id_kasus', $k('05')['id_kasus'])->get()->getRow('penandatangan_sebagai'));
        $this->assertSame('ba', $this->db->table('dis_penyampaian')->where('id_kasus', $k('06')['id_kasus'])->get()->getRow('fase'));

        // Upaya administratif: dalam batas oleh terlapor; lewat batas dicatat PIC.
        foreach (['07' => ['terlapor', false], '08' => ['pic', true]] as $kode => [$peran, $lewat]) {
            $id    = (int) $k($kode)['id_kasus'];
            $upaya = $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->get()->getRowArray();
            $batas = (string) $this->db->table('dis_penyampaian')->where('id_kasus', $id)->get()->getRow('batas_upaya');
            $this->assertIsArray($upaya, $kode);
            $this->assertSame([$peran, $lewat], [$upaya['dicatat_peran'], (string) $upaya['tgl_pengajuan'] > $batas], $kode);
        }

        $this->assertSame([8, 1], [(int) $k('10')['tahap'], (int) $this->db->table('dis_keputusan')
            ->where('id_kasus', $k('10')['id_kasus'])->get()->getRow('hk_berdampak_keuangan')], 'Tahap 8 berdampak keuangan');
        $this->assertSame('PPPK', $k('10')['jenis_asn']);
        $this->assertSame(['selesai', 'terbukti'], [$k('12')['keadaan'], $this->hasil($k('12'))]);
        $this->assertSame(['selesai', 'tidak_terbukti'], [$k('13')['keadaan'], $this->hasil($k('13'))]);
        $this->assertSame(['koreksi', 'berjalan'], [$k('14')['mode'], $k('14')['keadaan']]);
        $this->assertSame(1, $this->db->table('dis_koreksi')->where('id_kasus', $k('14')['id_kasus'])->where('selesai_at', null)->where('dibatalkan_at', null)->countAllResults());
        $this->assertSame(1, $this->db->table('dis_koreksi_data')->where('id_kasus', $k('12')['id_kasus'])->where('status', 'diajukan')->countAllResults());
        $this->assertGreaterThan(0, $this->db->table('riwayat_hukdis')->where('nip', DisiplinDemoSeeder::NIP_TERLAPOR_PNS)->countAllResults(), 'riwayat Tahap 7');
        $this->assertSame(['keuangan', 'pic', 'pic'], array_column($this->db->table('dis_petugas')->select('peran')->where('status', 1)->orderBy('peran', 'ASC')->get()->getResultArray(), 'peran'));
        $this->assertSame(1, $this->db->table('dis_matriks_kewenangan')->where('penetap', DisiplinDemoSeeder::MATRIKS_DEMO[0])->where('level', 'jptm')->countAllResults());
        $this->assertGreaterThan(0, $hitung['dis_dokumen']);

        // MAKE-519: kartu KPI Tugas Saya PIC demo (pada hari seeder dijalankan).
        $tugas = (new KasusDisiplin($this->db))->tugas($this->aksesPic(), []);
        $this->assertSame(['perlu_ditindak' => 14, 'lewat_tenggat' => 1, 'mendekati_tenggat' => 1, 'koreksi_data' => 1], $tugas['kpi']);
        $item = array_column($tugas['items'], null, 'id');
        $k15  = $item[(int) $k('15')['id_kasus']] ?? null;
        $k16  = $item[(int) $k('16')['id_kasus']] ?? null;
        $this->assertIsArray($k15);
        $this->assertIsArray($k16);
        $this->assertSame([1, null], [$k15['tahap'], $k15['sisa_hari_kerja']], 'DEMO-DIS-15 lewat tenggat');
        $this->assertGreaterThanOrEqual(DisiplinDemoSeeder::LEWAT_DEMO_HK, $k15['lewat_hari']);
        $this->assertSame(1, $k16['tahap']);
        $this->assertContains($k16['sisa_hari_kerja'], range(0, KasusDisiplin::BATAS_MENDEKATI_TENGGAT_HK), 'DEMO-DIS-16 mendekati tenggat');

        // Tenggat = tanggal mulai + P08 hari kerja (hitungan aplikasi); log tahap ikut dimundurkan.
        foreach (['15', '16'] as $kode) {
            $row = $k($kode);
            $this->assertSame($row['batas_tahap'], HariKerjaDisiplin::kalenderTambah((string) $row['tahap_mulai'], (new KasusDisiplin($this->db))->batasHari('P08')), $kode);
            $this->assertSame($row['tahap_mulai'], $this->db->table('dis_tahap_log')->where('id_kasus', $row['id_kasus'])->where('tahap', 1)->get()->getRow('mulai'), $kode);
        }

        // Jalan kedua: tidak ada data baru.
        $this->jalankan();
        $this->assertSame($hitung, $this->hitung());
    }

    public function testSeederVersiLamaDitambahKasus15Dan16Saja(): void
    {
        // Seeder versi MAKE-518 (hanya 01–14) sudah dijalankan di database demo.
        $lama = new class (config(Database::class), $this->db) extends DisiplinDemoSeeder {
            protected function kodeKasus(): array
            {
                return array_values(array_filter(parent::kodeKasus(), static fn (string $k): bool => $k <= '14'));
            }
        };
        $lama->run();
        $this->assertSame(14, $this->db->table('dis_kasus')->countAllResults());
        $sebelum = $this->db->table('dis_kasus')->select('id_kasus, nomor_sumber, tahap, keadaan, mode, tahap_mulai, batas_tahap, updated_at')
            ->orderBy('id_kasus', 'ASC')->get()->getResultArray();
        $dokumen = $this->db->table('dis_dokumen')->countAllResults();

        // Versi baru: hanya DEMO-DIS-15 dan DEMO-DIS-16 yang ditambah; kasus lama tidak berubah.
        $this->jalankan();
        $baru = array_column($this->db->table('dis_kasus')->select('nomor_sumber')->whereNotIn('id_kasus', array_column($sebelum, 'id_kasus'))
            ->orderBy('nomor_sumber', 'ASC')->get()->getResultArray(), 'nomor_sumber');
        $this->assertSame([DisiplinDemoSeeder::PENANDA . '15', DisiplinDemoSeeder::PENANDA . '16'], $baru);
        $this->assertSame($sebelum, $this->db->table('dis_kasus')->select('id_kasus, nomor_sumber, tahap, keadaan, mode, tahap_mulai, batas_tahap, updated_at')
            ->whereIn('id_kasus', array_column($sebelum, 'id_kasus'))->orderBy('id_kasus', 'ASC')->get()->getResultArray());
        $this->assertSame($dokumen, $this->db->table('dis_dokumen')->countAllResults(), 'kasus 15/16 tanpa dokumen; dokumen lama tetap');

        // Jalan ulang: tidak menduplikasi.
        $hitung = $this->hitung();
        $this->jalankan();
        $this->assertSame($hitung, $this->hitung());
    }

    private function jalankan(): void
    {
        (new DisiplinDemoSeeder(config(Database::class), $this->db))->run();
    }

    private function aksesPic(): AksesKasus
    {
        $akun = $this->db->table('pengguna')->where('nip', DisiplinDemoSeeder::NIP_PIC)->get()->getRowArray();
        $this->assertIsArray($akun);

        return new AksesKasus($this->db, (int) $akun['id_pengguna'], (int) $akun['user_level'], DisiplinDemoSeeder::NIP_PIC);
    }

    /**
     * @return array<string, int>
     */
    private function hitung(): array
    {
        $hasil = [];

        foreach (['dis_kasus', 'dis_dokumen', 'dis_petugas', 'dis_matriks_kewenangan', 'dis_koreksi', 'dis_koreksi_data', 'dis_upaya_administratif', 'pegawai', 'pegawai_kp', 'riwayat_hukdis'] as $tabel) {
            $hasil[$tabel] = $this->db->table($tabel)->countAllResults();
        }

        return $hasil;
    }

    /**
     * @return array<string, mixed>
     */
    private function kasus(string $kode): array
    {
        $row = $this->db->table('dis_kasus')->where('nomor_sumber', DisiplinDemoSeeder::PENANDA . $kode)->get()->getRowArray();
        $this->assertIsArray($row, $kode);

        return $row;
    }

    /**
     * @param array<string, mixed> $kasus
     */
    private function hasil(array $kasus): string
    {
        return (string) $this->db->table('dis_keputusan')->where('id_kasus', (int) $kasus['id_kasus'])->get()->getRow('hasil');
    }
}
