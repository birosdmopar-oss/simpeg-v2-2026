<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Constants\Role;
use App\Libraries\Disiplin\HariKerjaDisiplin;
use App\Libraries\Disiplin\PenyampaianPenutupan;
use App\Libraries\Kepegawaian\Kalkulasi\HukumanDisiplin;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\Layanan\NotifikasiService;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Tests\Support\AuthTestTrait;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\FakeStorageAdapter;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * MAKE-508 — Penyampaian–Penutupan BE (PRD Disiplin §7.7): Tahap 6–9 lewat endpoint `kasus/{id}/isian`, `kasus/{id}/selesaikan`,
 * `kasus/{id}/dokumen`; AC-D07.1..AC-D07.9, AC-D07.13 (sebagian), AC-D07.15. Data uji sintetis (NIP fixture, nama "Uji").
 *
 * @internal
 */
final class PenyampaianPenutupanTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    private const URL = 'api/v1/disiplin/';

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private const PP = 'PP 94/2021';

    private const PENURUNAN = 'Penurunan pangkat setingkat lebih rendah selama 1 tahun';

    private const PENUNDAAN_PANGKAT = 'Penundaan kenaikan pangkat selama 1 tahun';

    /** `jenis_hukdis` MasterDataSeeder: id 4 tingkat Sedang. */
    private const JENIS_HUKDIS_SEDANG = 4;

    protected $seed = MasterDataSeeder::class;

    private FakeStorageAdapter $storage;

    private string $pic;

    private string $keuangan;

    /** @var list<int> */
    private array $antre = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        $this->storage = new FakeStorageAdapter();
        Services::injectMock('storageAdapter', $this->storage);
        Services::resetSingle('attachmentService');
        $this->antre = [];
        Services::injectMock('notifikasiLayanan', new NotifikasiService($this->db, function (int $id): bool {
            $this->antre[] = $id;

            return true;
        }));

        $this->pic = $this->buatPegawai(['id_jenis_pegawai' => 1]);
        $this->db->table('dis_petugas')->insert(['id_pengguna' => $this->buatAkunUntuk($this->pic, Role::PEGAWAI), 'peran' => 'pic', 'status' => 1]);
        $this->keuangan = $this->buatPegawai(['id_jenis_pegawai' => 1]);
        $this->db->table('dis_petugas')->insert(['id_pengguna' => $this->buatAkunUntuk($this->keuangan, Role::PEGAWAI), 'peran' => 'keuangan', 'status' => 1]);
    }

    protected function tearDown(): void
    {
        service('superglobals')->setFilesArray([]);
        Services::resetSingle('storageAdapter');
        Services::resetSingle('attachmentService');
        Services::resetSingle('notifikasiLayanan');
        $this->clearAuthState();
        parent::tearDown();
    }

    // -------------------------------------------------------------------- Tahap 6 → 9 (tidak terbukti)

    public function testAcD0715TidakTerbuktiLewatTahap6LangsungKeTahap9(): void
    {
        [$id, $terlapor] = $this->keTahap6('tidak_terbukti');

        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['isian' => ['tgl_penyampaian', 'hadir'], 'dokumen' => ['D6.1']], $this->json($res)['errors']['kurang']);

        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['tgl_penyampaian' => '2999-01-01']), 422, null);
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['upaya_tgl_pengajuan' => $this->hariIni()]), 422, null);
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tgl_penyampaian' => $this->hariIni(), 'hadir' => true]));
        $this->assertSame(['ba', $this->hariIni(), true], [$data['isian']['penyampaian']['fase'], $data['isian']['penyampaian']['tgl_penyampaian'], $data['isian']['penyampaian']['hadir']]);
        $this->unggah($id, 'D6.1')->assertStatus(201);

        $kasus = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]))['kasus'];
        $this->assertSame(9, $kasus['tahap']);
        $this->assertSame([1, 2, 3, 4, 5, 6, 9], $this->urutanLog($id), 'AC-D07.15: log tahap 5 → 6 → 9');
        $this->assertSame(0, $this->db->table('dis_blokir')->where('id_kasus', $id)->countAllResults());
        $this->assertSame(0, $this->db->table('dis_eksekusi')->where('id_kasus', $id)->countAllResults());
        $this->assertSame(0, $this->db->table('riwayat_hukdis')->where('nip', $terlapor)->countAllResults());
        $this->assertSame(['selesai', $this->hariIni()], array_values((array) $this->db->table('dis_penyampaian')->select('fase, tgl_diterima')->where('id_kasus', $id)->get()->getRowArray()));
        $this->assertSame(1, $this->jumlahNotif($terlapor), 'N12 ke terlapor');
        $this->assertSame(0, $this->jumlahNotif($this->keuangan), 'tanpa N10');
        $this->assertCount(1, $this->antre, 'push di-enqueue sesudah commit');

        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 9]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['isian' => ['cek_dokumen', 'cek_pemulihan_nama_baik'], 'dokumen' => []], $this->json($res)['errors']['kurang']);
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['cek_dokumen' => true, 'cek_pemulihan_nama_baik' => 1, 'catatan' => 'Catatan uji.']));
        $this->assertTrue($data['isian']['penutupan']['jalur_pemulihan']);
        $this->assertNull($data['isian']['penutupan']['pencocokan']['riwayat']);

        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 9]));
        $this->assertSame('selesai', $data['kasus']['keadaan']);
        $this->assertStringStartsWith('ARS-DIS-', (string) $data['kasus']['nomor_arsip']);
        $this->assertNull($data['kelengkapan']);
        $this->assertNotNull($this->db->table('dis_penutupan')->select('ditutup_at')->where('id_kasus', $id)->get()->getRow('ditutup_at'));
        $this->assertSame(0, $this->db->table('dis_tahap_log')->where('id_kasus', $id)->where('jenis', 'tahap')->where('selesai', null)->countAllResults());
        $this->harapGalat($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 9]), 409, 'tahap_berubah');
    }

    // -------------------------------------------------------------------- Tahap 6 fase masa

    public function testAcD071Dan072Dan073TanggalEfektifBatasUpayaDanMasaUpaya(): void
    {
        [$id, $terlapor] = $this->keTahap6('terbukti');
        $hariIni         = $this->hariIni();
        $libur           = HariKerjaDisiplin::kalenderTambah($hariIni, 2);
        $this->db->table('hari_libur')->insert(['tgl_mulai' => $libur, 'tgl_akhir' => $libur, 'nama_libur' => 'Libur uji', 'status' => 1]);

        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['hadir' => 'ya']), 422, null);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tgl_penyampaian' => $hariIni, 'hadir' => false]));
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]);
        $this->assertSame(['isian' => ['tgl_diterima'], 'dokumen' => ['D6.1']], $this->json($res)['errors']['kurang']);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tgl_diterima' => $hariIni]));
        $this->unggah($id, 'D6.1')->assertStatus(201);

        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]));
        $py   = $data['isian']['penyampaian'];
        $this->assertSame([6, 'masa'], [$data['kasus']['tahap'], $py['fase']], 'fase ba → masa, tahap tetap');
        $this->assertSame($this->tambahHk($hariIni, 14, [$libur]), $py['batas_upaya'], 'AC-D07.2: batas upaya = HK ke-14 (P07), libur dilewati');
        $this->assertSame($this->tambahHk($hariIni, 15, [$libur]), $py['rencana_efektif'], 'AC-D07.1: PNS = HK ke-15');
        $this->assertSame($py['rencana_efektif'], $data['kasus']['batas_tahap']);
        $this->assertSame(['keberatan', false], [$py['jenis_upaya'], $py['masa_upaya_lewat']]);
        $this->assertSame([1, 2, 3, 4, 5, 6], $this->urutanLog($id), 'log Tahap 6 tetap terbuka');
        $this->assertSame(1, $this->jumlahNotif($terlapor), 'N06 ke terlapor');
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['hadir' => true]), 422, null);

        // CR-411 (penyisiran 1 dan 2, K-58): tanpa pengajuan dan masa upaya belum berakhir → peringatan (bukan 422 AC-D07.3);
        // menandai tidak ada upaya untuk jenis yang berhak upaya juga diperbolehkan dengan peringatan yang sama.
        $pesanMasa = sprintf(PenyampaianPenutupan::PESAN_MASA_UPAYA_BERJALAN, 'keberatan', TanggalBisnis::formatIndonesia((string) $py['batas_upaya']));
        $detail    = $this->data($this->kirim('get', "kasus/{$id}"));
        $this->assertSame([], $detail['kelengkapan']['galat']);
        $this->assertSame([['kolom' => 'batas_upaya', 'pesan' => $pesanMasa]], $detail['kelengkapan']['peringatan']);
        $detail = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tanpa_upaya' => true]));
        $this->assertTrue($detail['isian']['penyampaian']['tanpa_upaya']);
        $this->assertSame([['kolom' => 'batas_upaya', 'pesan' => $pesanMasa]], $detail['kelengkapan']['peringatan'], 'masih dalam masa upaya');
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['putusan' => 'memperkuat']), 422, null);

        // Batas upaya digeser ke masa lalu (fixture) → peringatan masa upaya hilang (pengajuan sesudah batas:
        // `testCr409UpayaLewatBatasDanUrutanTanggalPeringatan`).
        $kemarin = (new DateTimeImmutable($hariIni))->modify('-1 day')->format('Y-m-d');
        $lalu    = (new DateTimeImmutable($hariIni))->modify('-40 day')->format('Y-m-d');
        $this->db->table('dis_penyampaian')->where('id_kasus', $id)->update(['tgl_diterima' => $lalu, 'batas_upaya' => $kemarin]);
        $this->assertSame([], $this->data($this->kirim('get', "kasus/{$id}"))['kelengkapan']['peringatan']);

        $rencana = (string) $py['rencana_efektif'];
        $data    = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]));
        $akhir   = HukumanDisiplin::hitungTanggalBerakhir($rencana, 12, null)->tanggal;
        $this->assertSame(7, $data['kasus']['tahap']);
        $this->assertSame([$rencana, $akhir], [$data['isian']['penyampaian']['tgl_efektif'], $data['isian']['penyampaian']['tgl_akhir']], 'efektif = rencana efektif');
        $this->assertSame([['kgb_pangkat', $rencana, $akhir], ['promosi', $rencana, $akhir]], array_map(
            static fn (array $b): array => [$b['jenis'], $b['mulai'], $b['akhir']],
            $data['isian']['penyampaian']['blokir'],
        ), 'FD-14 pemblokiran');
        $this->assertSame(2, $this->jumlahNotif($terlapor), 'N10 ke terlapor');
        $this->assertSame(1, $this->jumlahNotif($this->keuangan), 'N10 ke Biro Keuangan (berdampak keuangan)');

        // Asumsi 7c MAKE-510 (SK E.2.f): N10 memuat dasar pemblokiran, tanggal mulai, jangka waktu/kondisi berakhir, koreksi data.
        $kp  = $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRowArray();
        $n10 = $this->isiNotifTerakhir($terlapor);
        $this->assertStringContainsString('Hukuman disiplin ' . $kp['hk_nama'] . ' (keputusan ' . $kp['nomor'] . ') berlaku '
            . TanggalBisnis::formatIndonesia($rencana) . ' s.d. ' . TanggalBisnis::formatIndonesia($akhir) . '.', $n10);
        $this->assertStringContainsString('Dasar pemblokiran: hukuman tersebut (' . $kp['hk_dasar'] . ').', $n10);
        $this->assertStringContainsString('Layanan diblokir: KGB/kenaikan pangkat, promosi/mutasi sejak ' . TanggalBisnis::formatIndonesia($rencana)
            . ' sampai akhir masa hukuman atau keputusan dibatalkan; dibuka otomatis.', $n10);
        $this->assertStringEndsWith('ajukan koreksi melalui menu Koreksi Data.', $n10);
        $this->assertLessThanOrEqual(500, mb_strlen($n10));
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], $this->urutanLog($id));
        $this->assertSame(['riwayat_disiplin', 'kgb', 'kenaikan_pangkat', 'promosi_mutasi'], array_column($data['isian']['eksekusi']['dampak'], 'layanan'));
    }

    public function testTeksPemblokiranSkE2fTanpaBlokirDanDasarPanjangDipendekkan(): void
    {
        $kp    = ['hk_nama' => 'Teguran tertulis', 'hk_dasar' => 'PP 94/2021 Ps 8 ayat (2) huruf b', 'nomor' => 'KEP-01/UJI/2026'];
        $tanpa = PenyampaianPenutupan::teksPemblokiran($kp, '2026-12-01', null, []);
        $this->assertSame('Hukuman disiplin Teguran tertulis (keputusan KEP-01/UJI/2026) berlaku mulai 1 Desember 2026. Tidak ada pemblokiran layanan. '
            . 'Bila data keliru, ajukan koreksi melalui menu Koreksi Data.', $tanpa);

        $panjang = ['hk_dasar' => str_repeat('Dasar hukum panjang ', 40)] + ['hk_nama' => 'Penurunan jabatan', 'nomor' => 'KEP-02/UJI/2026'];
        $teks    = PenyampaianPenutupan::teksPemblokiran($panjang, '2026-12-01', '2027-11-30', ['promosi/mutasi'], 'Pemulihan selesai: uji. ');
        $this->assertLessThanOrEqual(500, mb_strlen($teks), 'dasar hukum dipendekkan agar muat inbox_msg.isi');
        $this->assertGreaterThan(480, mb_strlen($teks));
        $this->assertStringStartsWith('Pemulihan selesai: uji. Hukuman disiplin Penurunan jabatan (keputusan KEP-02/UJI/2026) berlaku 1 Desember 2026 s.d. 30 November 2027.', $teks);
        $this->assertStringContainsString('…). Layanan diblokir: promosi/mutasi sejak 1 Desember 2026 sampai akhir masa hukuman', $teks);
        $this->assertStringEndsWith('menu Koreksi Data.', $teks);
    }

    public function testAcD071EfektifPppkHariKerjaKe10DanTanpaUpayaDenganPeringatanUntukJenisBerupaya(): void
    {
        [$id] = $this->keTahap6('terbukti', $this->terlapor(6), 'Teguran lisan', 'PPPK');
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tgl_penyampaian' => $this->hariIni(), 'hadir' => 1]));
        $this->unggah($id, 'D6.1')->assertStatus(201);

        $py = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]))['isian']['penyampaian'];
        $this->assertSame(HariKerjaDisiplin::kalenderTambah($this->hariIni(), 10), $py['rencana_efektif'], 'AC-D07.1: PPPK = HK ke-10');
        $this->assertSame($this->hariIni(), $py['tgl_diterima'], 'hadir → diterima = tanggal penyampaian');
        // CR-411 (penyisiran 1): jenis berhak upaya dapat ditandai tanpa upaya sesuai dokumen, dengan peringatan selama masa berjalan.
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tanpa_upaya' => true]));
        $this->assertTrue($data['isian']['penyampaian']['tanpa_upaya']);
        $this->assertSame(['batas_upaya'], array_column($data['kelengkapan']['peringatan'], 'kolom'));
    }

    /**
     * CR-409 (prinsip peringatan, butir G dan I): urutan tanggal Tahap 6 yang janggal dan pengajuan upaya sesudah batas P07
     * dicatat apa adanya dengan `kelengkapan.peringatan`, tidak menahan PATCH maupun selesaikan.
     */
    public function testCr409UpayaLewatBatasDanUrutanTanggalPeringatan(): void
    {
        $hariIni = $this->hariIni();
        $hari    = static fn (int $n): string => (new DateTimeImmutable($hariIni))->modify("{$n} day")->format('Y-m-d');

        // Fase ba: penyampaian sebelum tanggal keputusan; diterima sebelum penyampaian.
        [$id] = $this->keTahap6('terbukti');
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tgl_penyampaian' => $hari(-1), 'hadir' => false, 'tgl_diterima' => $hari(-2)]));
        $this->assertSame([], $data['kelengkapan']['galat']);
        $this->assertSame([
            ['kolom' => 'tgl_penyampaian', 'pesan' => PenyampaianPenutupan::PESAN_URUTAN['tgl_penyampaian']],
            ['kolom' => 'tgl_diterima', 'pesan' => PenyampaianPenutupan::PESAN_URUTAN['tgl_diterima']],
        ], $data['kelengkapan']['peringatan']);
        $this->unggah($id, 'D6.1')->assertStatus(201);
        $this->assertSame('masa', $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]))['isian']['penyampaian']['fase'], 'tidak menahan selesaikan');
        // CR-412 (asumsi 4): fase berita acara diselesaikan dengan peringatan → dicatat di log Tahap 6 yang masih terbuka.
        $log = $this->db->table('dis_tahap_log')->where('id_kasus', $id)->where('tahap', 6)->get()->getRowArray();
        $this->assertNull($log['selesai']);
        $this->assertSame(
            'Fase berita acara: Diselesaikan dengan peringatan: ' . PenyampaianPenutupan::PESAN_URUTAN['tgl_penyampaian'] . ' ' . PenyampaianPenutupan::PESAN_URUTAN['tgl_diterima'],
            $log['catatan'],
        );

        // Fase masa: pengajuan sesudah batas P07; putusan sebelum pengajuan; berlaku sebelum diterima.
        [$id] = $this->keMasa();
        $this->db->table('dis_penyampaian')->where('id_kasus', $id)->update(['tgl_diterima' => $hari(-40), 'batas_upaya' => $hari(-1)]);
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['upaya_tgl_pengajuan' => $hariIni]));
        $this->assertSame(1, $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->countAllResults(), 'dicatat');
        $this->assertSame([[
            'kolom' => 'upaya_tgl_pengajuan',
            'pesan' => 'Pengajuan keberatan tercatat sesudah batas ' . TanggalBisnis::formatIndonesia($hari(-1)) . ' (masa upaya administratif P07); pemutus dapat menetapkan tidak dapat diterima.',
        ]], $data['kelengkapan']['peringatan']);

        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", [
            'putusan' => 'memperkuat', 'nomor_putusan' => 'PUT-UJI/09', 'tgl_putusan' => $hari(-3), 'tgl_berlaku' => $hari(-41),
        ]));
        $this->assertSame([], $data['kelengkapan']['galat']);
        $this->assertSame(['upaya_tgl_pengajuan', 'tgl_putusan', 'tgl_berlaku'], array_column($data['kelengkapan']['peringatan'], 'kolom'));
        $this->assertSame(PenyampaianPenutupan::PESAN_URUTAN['tgl_putusan'], $data['kelengkapan']['peringatan'][1]['pesan']);
        $this->assertSame(PenyampaianPenutupan::PESAN_URUTAN['tgl_berlaku'], $data['kelengkapan']['peringatan'][2]['pesan']);
        $this->unggah($id, 'D6.2')->assertStatus(201);
        $this->unggah($id, 'D6.3')->assertStatus(201);
        $this->assertSame(7, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]))['kasus']['tahap'], 'tidak menahan selesaikan');
        $catatan = (string) $this->db->table('dis_tahap_log')->where('id_kasus', $id)->where('tahap', 6)->get()->getRow()->catatan;
        $this->assertStringStartsWith('Diselesaikan dengan peringatan: Pengajuan keberatan tercatat sesudah batas', $catatan, 'CR-412: log tahap 6');
        $this->assertStringContainsString(PenyampaianPenutupan::PESAN_URUTAN['tgl_berlaku'], $catatan);
    }

    public function testAcD074PutusanMembatalkanKeTahap9TanpaBlokirDanRiwayat(): void
    {
        [$id, $terlapor] = $this->keMasa();
        $hariIni         = $this->hariIni();

        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['putusan' => 'membatalkan']), 422, null);
        // CR-409 (butir I): pengajuan bertanggal sebelum keputusan diterima dicatat dengan peringatan, bukan 422.
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['upaya_tgl_pengajuan' => '2000-01-01']));
        $this->assertSame([['kolom' => 'upaya_tgl_pengajuan', 'pesan' => PenyampaianPenutupan::PESAN_URUTAN['upaya_tgl_pengajuan']]], $data['kelengkapan']['peringatan']);
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['upaya_tgl_pengajuan' => $hariIni, 'upaya_alasan' => 'Alasan keberatan (uji).']));
        $this->assertSame([], $data['kelengkapan']['peringatan'], 'tanggal sesuai → peringatan hilang');
        $upaya = $data['isian']['upaya'];
        $this->assertSame(['keberatan', 'pic', 'Menteri Pariwisata selaku PPK (PP 79/2021 Ps 3 ayat 2)'], [$upaya['jenis'], $upaya['dicatat_peran'], $upaya['pemutus']]);

        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]);
        $this->assertSame(['isian' => ['putusan', 'nomor_putusan', 'tgl_putusan'], 'dokumen' => ['D6.2', 'D6.3']], $this->json($res)['errors']['kurang']);

        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['putusan' => 'diterima']), 422, null);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['putusan' => 'membatalkan', 'nomor_putusan' => 'PUT-UJI/01', 'tgl_putusan' => $hariIni]));
        $this->unggah($id, 'D6.2')->assertStatus(201);
        $this->unggah($id, 'D6.3')->assertStatus(201);

        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]));
        $this->assertSame(9, $data['kasus']['tahap']);
        $this->assertNull($data['isian']['penyampaian']['tgl_efektif']);
        $this->assertSame(0, $this->db->table('dis_blokir')->where('id_kasus', $id)->countAllResults());
        $this->assertSame(0, $this->db->table('riwayat_hukdis')->where('nip', $terlapor)->countAllResults());
        $this->assertSame([1, 2, 3, 4, 5, 6, 9], $this->urutanLog($id));
        $this->assertSame(3, $this->jumlahNotif($terlapor), 'N06 + N09 + N12');
        $this->assertSame(0, $this->jumlahNotif($this->keuangan), 'tanpa N10');
        $this->assertSame(['cek_dokumen', 'cek_pemulihan_nama_baik'], $data['isian']['penutupan']['cek_wajib']);
    }

    public function testAcD075MemperinganDenganPenggantiDanAcD078TanpaDampakKeuanganMelewatiTahap8(): void
    {
        [$id, $terlapor] = $this->keMasa();
        $hariIni         = $this->hariIni();
        $semula          = $this->jenis('PNS', self::PENURUNAN);
        $pengganti       = $this->jenis('PNS', self::PENUNDAAN_PANGKAT);

        $this->data($this->kirim('patch', "kasus/{$id}/isian", [
            'upaya_tgl_pengajuan' => $hariIni,
            'putusan'             => 'memperingan',
            'nomor_putusan'       => 'PUT-UJI/02',
            'tgl_putusan'         => $hariIni,
        ]));
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]);
        $this->assertSame(['isian' => ['id_jenis_hukuman_pengganti', 'tgl_berlaku'], 'dokumen' => ['D6.2', 'D6.3']], $this->json($res)['errors']['kurang']);

        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['id_jenis_hukuman_pengganti' => $this->jenis('PPPK', 'Teguran lisan')]), 422, null);
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['id_jenis_hukuman_pengganti' => $pengganti, 'tgl_berlaku' => $hariIni]));
        $this->assertSame(['id' => $semula, 'nama' => self::PENURUNAN, 'tingkat' => 'sedang', 'dampak_keuangan' => 'Gaji pokok mengikuti pangkat setingkat lebih rendah selama 12 bulan'], $data['isian']['upaya']['hukuman_semula']);
        $this->assertSame([$pengganti, self::PENUNDAAN_PANGKAT, false], [
            $data['isian']['keputusan']['id_jenis_hukuman'],
            $data['isian']['keputusan']['hukuman']['nama'],
            $data['isian']['keputusan']['hukuman']['berdampak_keuangan'],
        ], 'snapshot mengikuti pengganti');

        // Pengganti dikosongkan → jenis semula dipulihkan; dipasang lagi untuk lanjut.
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['id_jenis_hukuman_pengganti' => null]));
        $this->assertSame([$semula, null], [$data['isian']['keputusan']['id_jenis_hukuman'], $data['isian']['upaya']['hukuman_semula']]);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['id_jenis_hukuman_pengganti' => $pengganti]));
        $this->unggah($id, 'D6.2')->assertStatus(201);
        $this->unggah($id, 'D6.3')->assertStatus(201);

        $data  = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]));
        $akhir = HukumanDisiplin::hitungTanggalBerakhir($hariIni, 12, null)->tanggal;
        $this->assertSame([7, $hariIni, $akhir], [$data['kasus']['tahap'], $data['isian']['penyampaian']['tgl_efektif'], $data['isian']['penyampaian']['tgl_akhir']], 'efektif = tanggal berlaku putusan');
        $this->assertCount(2, $data['isian']['penyampaian']['blokir']);
        $this->assertSame(0, $this->jumlahNotif($this->keuangan), 'pengganti tanpa dampak keuangan → tanpa N10 ke Biro Keuangan');
        $this->assertSame(3, $this->jumlahNotif($terlapor), 'N06 + N09 + N10');

        $this->petakan(self::PENUNDAAN_PANGKAT);
        $this->pangkat($terlapor);
        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 7]));
        $this->assertSame(9, $data['kasus']['tahap'], 'AC-D07.8: tanpa dampak keuangan melewati Tahap 8');
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 9], $this->urutanLog($id));
        $this->assertSame(['cek_riwayat', 'cek_keuangan', 'cek_dokumen', 'cek_blokir'], $data['isian']['penutupan']['cek_wajib']);
    }

    // -------------------------------------------------------------------- CR-266

    /**
     * CR-268 (K-48, K-54 butir 2): fase masa tanpa upaya dihitung "Mendekati tenggat" terhadap rencana tanggal efektif
     * (`batas_tahap`); upaya diajukan dan belum diputus (CR-266) tidak dihitung.
     */
    public function testCr268MendekatiTenggatFaseMasa(): void
    {
        [$id] = $this->keMasa();
        $this->db->table('dis_kasus')->where('id_kasus', $id)->update(['batas_tahap' => $this->hariIni()]);

        $this->assertSame(1, $this->data($this->kirim('get', 'tugas'))['kpi']['mendekati_tenggat'], 'tanpa upaya: rencana efektif');

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['upaya_tgl_pengajuan' => $this->hariIni()]));
        $kpi = $this->data($this->kirim('get', 'tugas'))['kpi'];
        $this->assertSame([0, 0], [$kpi['mendekati_tenggat'], $kpi['lewat_tenggat']], 'menunggu putusan: tidak dihitung');
    }

    /**
     * CR-266 butir a (asumsi 6 MAKE-508): upaya sudah diajukan dan putusan belum dicatat → tidak lewat tenggat (KPI Tugas Saya,
     * saringan "lewat", DTO `menunggu_putusan`); putusan dicatat → batas = maks(rencana efektif, hari ini + P08).
     */
    public function testCr266aMenungguPutusanTidakDihitungLewatTenggat(): void
    {
        [$id]    = $this->keMasa();
        $hariIni = $this->hariIni();
        $kemarin = (new DateTimeImmutable($hariIni))->modify('-1 day')->format('Y-m-d');
        $this->db->table('dis_kasus')->where('id_kasus', $id)->update(['batas_tahap' => $kemarin]);

        $this->assertSame(1, $this->data($this->kirim('get', 'tugas'))['kpi']['lewat_tenggat'], 'tanpa upaya: lewat tenggat');
        $this->assertSame([$id], array_column($this->data($this->kirim('get', 'kasus?saring=lewat'))['items'], 'id'));

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['upaya_tgl_pengajuan' => $hariIni]));
        $kasus = $this->data($this->kirim('get', "kasus/{$id}"))['kasus'];
        $this->assertSame([true, 0, null], [$kasus['menunggu_putusan'], $kasus['lewat_hari'], $kasus['sisa_hari_kerja']]);
        $this->assertSame(0, $this->data($this->kirim('get', 'tugas'))['kpi']['lewat_tenggat'], 'menunggu putusan: tidak lewat tenggat');
        $this->assertSame([], $this->data($this->kirim('get', 'kasus?saring=lewat'))['items']);
        $ringkas = $this->data($this->kirim('get', 'kasus?saring=aktif'))['items'];
        $this->assertSame([true, 0], [$ringkas[0]['menunggu_putusan'], $ringkas[0]['lewat_hari']]);

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['putusan' => 'memperkuat', 'nomor_putusan' => 'PUT-UJI/04', 'tgl_putusan' => $hariIni]));
        $kasus   = $this->data($this->kirim('get', "kasus/{$id}"))['kasus'];
        $rencana = (string) $this->db->table('dis_penyampaian')->where('id_kasus', $id)->get()->getRow('rencana_efektif');
        $lanjut  = HariKerjaDisiplin::kalenderTambah($hariIni, (int) $this->db->table('dis_parameter')->where('kode', 'P08')->get()->getRow('nilai'));
        $this->assertSame([false, max($rencana, $lanjut)], [$kasus['menunggu_putusan'], $kasus['batas_tahap']], 'putusan dicatat: tenggat berlanjut');
        $this->assertSame(0, $this->data($this->kirim('get', 'tugas'))['kpi']['lewat_tenggat']);

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['putusan' => null]));
        $kasus = $this->data($this->kirim('get', "kasus/{$id}"))['kasus'];
        $this->assertSame([true, $rencana], [$kasus['menunggu_putusan'], $kasus['batas_tahap']], 'putusan dikosongkan: kembali menunggu');
    }

    /**
     * CR-266 butir b (asumsi 7 MAKE-508, DBV-506): pengganti dikosongkan → keputusan dipulihkan persis dari simpanan semula
     * (termasuk dampak keuangan suntingan PIC), bukan dari master yang sudah berubah.
     */
    public function testCr266bPenggantiDikosongkanDipulihkanDariSimpanan(): void
    {
        [$id]      = $this->keMasa();
        $hariIni   = $this->hariIni();
        $semula    = $this->jenis('PNS', self::PENURUNAN);
        $pengganti = $this->jenis('PNS', self::PENUNDAAN_PANGKAT);
        $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['dampak_keuangan' => 'Dampak suntingan PIC (uji)']);
        $sebelum = $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRowArray();

        $this->data($this->kirim('patch', "kasus/{$id}/isian", [
            'upaya_tgl_pengajuan'        => $hariIni,
            'putusan'                    => 'memperingan',
            'nomor_putusan'              => 'PUT-UJI/05',
            'tgl_putusan'                => $hariIni,
            'id_jenis_hukuman_pengganti' => $pengganti,
        ]));
        $upaya = $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->get()->getRowArray();
        $this->assertSame(['Dampak suntingan PIC (uji)', '12', 'sedang'], [$upaya['dampak_keuangan_semula'], (string) $upaya['hk_semula_masa_bulan'], $upaya['hk_semula_tingkat']]);

        // Pengganti diganti lagi: simpanan semula tetap = hukuman Tahap 5.
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['id_jenis_hukuman_pengganti' => $this->jenis('PNS', 'Teguran tertulis')]));
        $this->assertSame($semula, (int) $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->get()->getRow('id_jenis_hukuman_semula'));

        // Master jenis semula berubah sesudah keputusan; pemulihan tidak boleh mengikutinya.
        $this->db->table('dis_jenis_hukuman')->where('id_jenis_hukuman', $semula)->update(['masa_bulan' => 6, 'dasar' => 'Dasar baru (uji)', 'keterangan_keuangan' => 'Keterangan baru (uji)']);

        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['id_jenis_hukuman_pengganti' => null]));
        $this->assertNull($data['isian']['upaya']['hukuman_semula']);
        $sesudah = $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRowArray();

        foreach (['id_jenis_hukuman', 'dampak_keuangan', ...array_values(PenyampaianPenutupan::SEMULA), 'hk_nama'] as $kolom) {
            $this->assertSame($sebelum[$kolom], $sesudah[$kolom], "{$kolom} dipulihkan persis");
        }

        $upaya = $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->get()->getRowArray();

        foreach (['id_jenis_hukuman_semula', 'hk_semula_nama', ...array_keys(PenyampaianPenutupan::SEMULA)] as $kolom) {
            $this->assertNull($upaya[$kolom], "{$kolom} dikosongkan");
        }
    }

    /**
     * CR-266 butir c (asumsi 11 MAKE-508): D5.1 harus memenuhi batas lampiran riwayat hukdis (5 MB; jpg/jpeg/png/gif/pdf) saat
     * diunggah dan saat Tahap 5 diselesaikan; hasil tidak terbukti (tanpa riwayat hukdis) tidak dibatasi.
     */
    public function testCr266cD51WajibMemenuhiBatasLampiranRiwayat(): void
    {
        $id = $this->keTahap5($this->terlapor());
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['nomor' => 'KEP-UJI/01', 'tanggal' => $this->hariIni(), 'hasil' => 'terbukti', 'id_jenis_hukuman' => $this->jenis('PNS', self::PENURUNAN)]));

        $res = $this->unggahBesar($id, 'D5.1');
        $this->harapGalat($res, 422, null);
        $pesan = (string) ($this->json($res)['errors']['berkas'][0] ?? '');
        $this->assertStringContainsString('maksimal 5 MB', $pesan);
        $this->assertStringContainsString('jpg, jpeg, png, gif, pdf', $pesan);

        $this->unggah($id, 'D5.1')->assertStatus(201);
        $this->db->table('dis_dokumen')->where('id_kasus', $id)->where('kode', 'D5.1')->update(['ukuran' => 6 * 1024 * 1024]);
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 5]);
        $this->harapGalat($res, 422, 'isian_tidak_konsisten');
        $this->assertArrayHasKey('D5.1', $this->json($res)['errors']);
        $this->assertSame(5, $this->data($this->kirim('get', "kasus/{$id}"))['kasus']['tahap']);

        $tidak = $this->keTahap5($this->terlapor());
        $this->data($this->kirim('patch', "kasus/{$tidak}/isian", ['nomor' => 'KEP-UJI/02', 'tanggal' => $this->hariIni(), 'hasil' => 'tidak_terbukti']));
        $this->unggahBesar($tidak, 'D5.1')->assertStatus(201);
        $this->assertSame(6, $this->data($this->kirim('post', "kasus/{$tidak}/selesaikan", ['tahap' => 5]))['kasus']['tahap'], 'tidak terbukti: tanpa batas riwayat');
    }

    // -------------------------------------------------------------------- Tahap 7 → 8 → 9

    public function testAcD076Dan077RiwayatHukdisAtomikLaluTahap8Dan9(): void
    {
        [$id, $terlapor] = $this->keTahap7();
        $berkasAwal      = count($this->storage->berkas);

        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 7]);
        $this->harapGalat($res, 422, 'isian_tidak_konsisten');
        $this->assertArrayHasKey('id_jenis_hukdis', $this->json($res)['errors'], 'K-28: jenis belum dipetakan');

        // AC-D07.7: PNS tanpa golongan → validasi riwayat gagal; tahap tetap 7, tanpa baris/berkas sisa.
        $this->petakan(self::PENURUNAN);
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 7]);
        $this->harapGalat($res, 422, 'riwayat_gagal');
        $this->assertArrayHasKey('id_pangkat', $this->json($res)['errors']);
        $this->assertSame(7, (int) $this->db->table('dis_kasus')->select('tahap')->where('id_kasus', $id)->get()->getRow('tahap'));
        $this->assertSame(0, $this->db->table('riwayat_hukdis')->where('nip', $terlapor)->countAllResults());
        $this->assertSame(0, $this->db->table('document_attachment')->where('NIP', $terlapor)->countAllResults());
        $this->assertCount($berkasAwal, $this->storage->berkas);
        $this->assertNull($this->db->table('dis_eksekusi')->select('id_riwayat_hukdis')->where('id_kasus', $id)->get()->getRow('id_riwayat_hukdis'));

        // AC-D07.6: satu baris riwayat_hukdis status 1 bertaut, snapshot pegawai_hukdis, lampiran SK tersimpan.
        $this->pangkat($terlapor);
        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 7]));
        $this->assertSame(8, $data['kasus']['tahap'], 'berdampak keuangan → Tahap 8');
        $rwy = $this->db->table('riwayat_hukdis')->where('nip', $terlapor)->get()->getResultArray();
        $this->assertCount(1, $rwy);
        $py = $data['isian']['penyampaian'];
        $this->assertSame(
            [1, $py['tgl_efektif'], $py['tgl_akhir'], 'KEP-UJI/01', 13, '1 Tahun', self::JENIS_HUKDIS_SEDANG],
            [(int) $rwy[0]['status'], $rwy[0]['tmtsk'], $rwy[0]['akhir_hukdis'], $rwy[0]['no_sk'], (int) $rwy[0]['id_pangkat'], $rwy[0]['masa_hukuman'], (int) $rwy[0]['id_jenis_hukdis']],
        );
        $this->assertStringStartsWith('Pasal 5 huruf a', (string) $rwy[0]['aturan_dilanggar']);
        $this->assertStringStartsWith(PenyampaianPenutupan::KETERANGAN_RIWAYAT . 'DT-', (string) $rwy[0]['keterangan']);
        $this->assertSame((int) $rwy[0]['id_riwayat_hukdis'], $data['isian']['eksekusi']['id_riwayat_hukdis']);
        $this->assertSame((int) $rwy[0]['id_riwayat_hukdis'], (int) $this->db->table('pegawai_hukdis')->select('id_riwayat_hukdis')->where('nip', $terlapor)->get()->getRow('id_riwayat_hukdis'));
        $this->assertSame(1, $this->db->table('document_attachment')->where('NIP', $terlapor)->where('id_riwayat', 7)->countAllResults());
        $this->assertCount($berkasAwal + 1, $this->storage->berkas);

        // Tahap 8: periode seharusnya dari P09 (AC-D07.9); realisasi sebelum bulan efektif atau terlambat → alasan selisih periode
        // wajib (CR-411, K-58 butir H; sebelum bulan efektif juga peringatan).
        $efektif = (string) $py['tgl_efektif'];
        $this->assertSame(PenyampaianPenutupan::periodeSeharusnya($efektif, 20), $data['isian']['eksekusi']['periode_seharusnya']);
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 8]);
        $this->assertSame(['isian' => ['periode_realisasi', 'nilai_potongan'], 'dokumen' => ['D8.1', 'D8.2']], $this->json($res)['errors']['kurang']);
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['periode_realisasi' => '2027-13']), 422, null);
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['nilai_potongan' => '-5']), 422, null);
        $sebelum = (new DateTimeImmutable($efektif))->modify('first day of -1 month')->format('Y-m');
        // CR-411 (mengganti penolakan CR-270): periode realisasi sebelum bulan efektif disimpan apa adanya dengan peringatan, dan
        // alasan selisih periode (`alasan_terlambat`) menjadi isian wajib.
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['periode_realisasi' => $sebelum, 'nilai_potongan' => '1250000.50']));
        $this->assertSame([$sebelum, '1250000.50'], [$data['isian']['eksekusi']['periode_realisasi'], $data['isian']['eksekusi']['nilai_potongan']]);
        $this->assertSame([], $data['kelengkapan']['galat']);
        $this->assertSame([['kolom' => 'periode_realisasi', 'pesan' => PenyampaianPenutupan::PESAN_REALISASI_SEBELUM_EFEKTIF]], $data['kelengkapan']['peringatan']);
        $this->assertSame(['isian' => ['alasan_terlambat'], 'dokumen' => ['D8.1', 'D8.2']], $data['kelengkapan']['kurang']);
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['periode_realisasi' => substr($efektif, 0, 7)]));
        $this->assertSame([[], ['isian' => [], 'dokumen' => ['D8.1', 'D8.2']]], [$data['kelengkapan']['peringatan'], $data['kelengkapan']['kurang']]);
        $keu = $this->json($this->asNip($this->keuangan)->get(self::URL . "kasus/{$id}"))['data']['keputusan'];
        $this->assertSame(
            [$efektif, $py['tgl_akhir'], ['seharusnya' => $data['isian']['eksekusi']['periode_seharusnya'], 'realisasi' => substr($efektif, 0, 7)]],
            [$keu['tgl_efektif'], $keu['tgl_akhir'], $keu['periode_potongan']],
            'CR-270: tanggal efektif dan periode potongan untuk Biro Keuangan',
        );
        $this->unggah($id, 'D8.1')->assertStatus(201);
        $this->unggah($id, 'D8.2')->assertStatus(201);
        // Sebelum bulan efektif tanpa alasan: selesaikan ditahan sebagai isian kurang (bukan galat konsistensi).
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['periode_realisasi' => $sebelum]));
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 8]);
        $this->assertSame(['isian' => ['alasan_terlambat'], 'dokumen' => []], $this->json($res)['errors']['kurang']);

        $telat = (new DateTimeImmutable($data['isian']['eksekusi']['periode_seharusnya'] . '-01'))->modify('+1 month')->format('Y-m');
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['periode_realisasi' => $telat]));
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 8]);
        $this->assertSame(['isian' => ['alasan_terlambat'], 'dokumen' => []], $this->json($res)['errors']['kurang']);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['alasan_terlambat' => 'Data gaji sudah dikunci (uji).']));
        $this->assertSame(9, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 8]))['kasus']['tahap']);

        // Tahap 9: rekonsiliasi 4 butir + pencocokan otomatis.
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 9]);
        $this->assertSame(['isian' => ['cek_riwayat', 'cek_keuangan', 'cek_dokumen', 'cek_blokir'], 'dokumen' => []], $this->json($res)['errors']['kurang']);
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['cek_riwayat' => 'ya']), 422, null);
        $data  = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['cek_riwayat' => 1, 'cek_keuangan' => 1, 'cek_dokumen' => 1, 'cek_blokir' => 1]));
        $cocok = $data['isian']['penutupan']['pencocokan'];
        $this->assertSame([self::PENURUNAN, (int) $rwy[0]['id_riwayat_hukdis'], $telat, '1250000.50', 2], [
            $cocok['jenis_hukuman'],
            $cocok['riwayat']['id'],
            $cocok['realisasi_keuangan']['periode'],
            $cocok['realisasi_keuangan']['nilai_potongan'],
            count($cocok['blokir']),
        ]);
        // CR-411 (K-58 butir H): selisih periode (terlambat) → "Periksa" di Tahap 9, beserta alasannya.
        $this->assertSame([true, false, 'Data gaji sudah dikunci (uji).'], [
            $cocok['realisasi_keuangan']['selisih'],
            $cocok['realisasi_keuangan']['sebelum_efektif'],
            $cocok['realisasi_keuangan']['alasan_selisih'],
        ]);
        $this->assertSame('selesai', $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 9]))['kasus']['keadaan']);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8, 9], $this->urutanLog($id));
    }

    /**
     * CR-411 (K-58 butir F, DBV-513): "Tetapkan tanggal efektif" terisi hitungan dan dapat diubah PIC sesuai dokumen; berbeda dari
     * hitungan → alasan wajib (422 `tahap_belum_lengkap` tanpa alasan), tercatat di audit (hitungan + ditetapkan). Tanggal akhir,
     * blokir, riwayat hukdis (TMT), dan periode seharusnya mengikuti tanggal yang ditetapkan.
     */
    public function testCr411TanggalEfektifDitetapkanPicBerbedaDariHitunganDenganAlasan(): void
    {
        [$id, $terlapor] = $this->keMasa();
        $kemarin         = (new DateTimeImmutable($this->hariIni()))->modify('-1 day')->format('Y-m-d');
        $this->db->table('dis_penyampaian')->where('id_kasus', $id)->update(['batas_upaya' => $kemarin]);
        $py       = $this->data($this->kirim('get', "kasus/{$id}"))['isian']['penyampaian'];
        $hitungan = (string) $py['rencana_efektif'];
        $this->assertSame([$hitungan, null], [$py['efektif_hitungan'], $py['alasan_tgl_efektif']], 'isian awal = hasil hitungan');
        $pilih = (new DateTimeImmutable($hitungan))->modify('+5 day')->format('Y-m-d');

        $this->harapGalat($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6, 'tgl_efektif' => '2027-02-30']), 422, null);
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6, 'tgl_efektif' => $pilih, 'alasan_tgl_efektif' => str_repeat('a', 501)]);
        $this->harapGalat($res, 422, null);
        $this->assertArrayHasKey('alasan_tgl_efektif', $this->json($res)['errors']);
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6, 'tgl_efektif' => $pilih, 'alasan_tgl_efektif' => '  ']);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['isian' => ['alasan_tgl_efektif'], 'dokumen' => []], $this->json($res)['errors']['kurang']);
        $this->assertSame(6, (int) $this->db->table('dis_kasus')->select('tahap')->where('id_kasus', $id)->get()->getRow('tahap'), 'tidak berubah');

        $alasan = 'Tanggal berlaku sesuai keputusan yang diterima terlapor (uji).';
        $data   = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6, 'tgl_efektif' => $pilih, 'alasan_tgl_efektif' => $alasan]));
        $akhir  = HukumanDisiplin::hitungTanggalBerakhir($pilih, 12, null)->tanggal;
        $this->assertSame([7, $pilih, $alasan, $akhir], [$data['kasus']['tahap'], $data['isian']['penyampaian']['tgl_efektif'], $data['isian']['penyampaian']['alasan_tgl_efektif'], $data['isian']['penyampaian']['tgl_akhir']]);
        $this->assertSame([[$pilih, $akhir], [$pilih, $akhir]], array_map(static fn (array $b): array => [$b['mulai'], $b['akhir']], $data['isian']['penyampaian']['blokir']), 'blokir mengikuti tanggal ditetapkan');
        $audit = $this->db->table('audit_logs')->where('entity', PenyampaianPenutupan::ENTITAS_TGL_EFEKTIF)->where('entity_id', (string) $id)->get()->getResultArray();
        $this->assertCount(1, $audit);
        // MySQL menormalkan urutan kunci JSON → bandingkan tanpa urutan.
        $this->assertEquals([
            'tgl_efektif_hitungan' => $hitungan,
            'tgl_efektif'          => $pilih,
            'alasan_tgl_efektif'   => $alasan,
            'peringatan'           => sprintf(PenyampaianPenutupan::PESAN_EFEKTIF_BERBEDA, TanggalBisnis::formatIndonesia($hitungan)),
        ], json_decode((string) $audit[0]['after_json'], true));
        $this->assertStringContainsString('berlaku ' . TanggalBisnis::formatIndonesia($pilih), $this->isiNotifTerakhir($terlapor), 'N10 memakai tanggal ditetapkan');

        // Riwayat hukdis (TMT) dan periode seharusnya Tahap 8 mengikuti tanggal yang ditetapkan.
        $this->petakan(self::PENURUNAN);
        $this->pangkat($terlapor);
        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 7]));
        $this->assertSame(8, $data['kasus']['tahap']);
        $this->assertSame($pilih, (string) $this->db->table('riwayat_hukdis')->select('tmtsk')->where('nip', $terlapor)->get()->getRow('tmtsk'));
        $this->assertSame(PenyampaianPenutupan::periodeSeharusnya($pilih, 20), $data['isian']['eksekusi']['periode_seharusnya']);

        // Sama dengan hitungan → tanpa alasan (alasan yang dikirim diabaikan).
        [$id2] = $this->keMasa();
        $this->db->table('dis_penyampaian')->where('id_kasus', $id2)->update(['batas_upaya' => $kemarin]);
        $rencana = (string) $this->db->table('dis_penyampaian')->select('rencana_efektif')->where('id_kasus', $id2)->get()->getRow('rencana_efektif');
        $data    = $this->data($this->kirim('post', "kasus/{$id2}/selesaikan", ['tahap' => 6, 'tgl_efektif' => $rencana, 'alasan_tgl_efektif' => 'Tidak perlu.']));
        $this->assertSame([$rencana, null], [$data['isian']['penyampaian']['tgl_efektif'], $data['isian']['penyampaian']['alasan_tgl_efektif']]);
    }

    /** CR-411 (asumsi 1 CR-409 diubah Sahisnu): pemutus pada baris upaya dapat disesuaikan PIC sesuai dokumen. */
    public function testCr411PemutusUpayaDapatDisesuaikanPic(): void
    {
        [$id] = $this->keMasa();
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['upaya_pemutus' => 'Sekretaris Kementerian']), 422, null);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['upaya_tgl_pengajuan' => $this->hariIni()]));
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['upaya_pemutus' => '  ']), 422, null);
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['upaya_pemutus' => str_repeat('x', 256)]), 422, null);
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['upaya_pemutus' => 'Sekretaris Kementerian Pariwisata (sesuai surat keberatan)']));
        $this->assertSame('Sekretaris Kementerian Pariwisata (sesuai surat keberatan)', $data['isian']['upaya']['pemutus']);
        $audit = $this->db->table('audit_logs')->where('entity', 'dis_upaya_administratif')->where('entity_id', (string) $id)->where('event', 'update')->orderBy('id_log', 'DESC')->get()->getRowArray();
        $this->assertIsArray($audit);
        $this->assertSame('Sekretaris Kementerian Pariwisata (sesuai surat keberatan)', json_decode((string) $audit['after_json'], true)['pemutus'] ?? null);
    }

    /** CR-411 (K-58 butir H): selisih periode = sesudah periode seharusnya atau sebelum bulan tanggal efektif. */
    public function testCr411SelisihPeriode(): void
    {
        $this->assertFalse(PenyampaianPenutupan::selisihPeriode(null, '2027-03', '2027-03'));
        $this->assertFalse(PenyampaianPenutupan::selisihPeriode('2027-03', '2027-03', '2027-03'));
        $this->assertFalse(PenyampaianPenutupan::selisihPeriode('2027-03', '2027-04', '2027-03'), 'efektif sesudah tanggal tutup, realisasi bulan efektif');
        $this->assertTrue(PenyampaianPenutupan::selisihPeriode('2027-05', '2027-04', '2027-03'), 'terlambat');
        $this->assertTrue(PenyampaianPenutupan::selisihPeriode('2027-02', '2027-03', '2027-03'), 'sebelum bulan efektif');
    }

    public function testAcD079PeriodeSeharusnyaMengikutiP09(): void
    {
        $this->assertSame('2027-03', PenyampaianPenutupan::periodeSeharusnya('2027-03-20', 20));
        $this->assertSame('2027-04', PenyampaianPenutupan::periodeSeharusnya('2027-03-21', 20));
        $this->assertSame('2028-01', PenyampaianPenutupan::periodeSeharusnya('2027-12-31', 20));
        $this->assertSame('2027-02', PenyampaianPenutupan::periodeSeharusnya('2027-01-31', 20), 'akhir Januari → Februari');
    }

    public function testKeuanganMelihatKasusBerdampakKeuanganSesudahTahap6(): void
    {
        [$id] = $this->keTahap6('terbukti');

        $res = $this->asNip($this->keuangan)->get(self::URL . "kasus/{$id}");
        $res->assertStatus(200);
        $this->assertArrayNotHasKey('isian', $this->json($res)['data']);
        $this->assertSame(['D5.1'], array_values(array_unique(array_column($this->json($res)['data']['dokumen'], 'kode'))));

        // CR-270: ringkasan keputusan Biro Keuangan [P `vDetail`] tanpa data rahasia.
        $data = $this->json($res)['data'];
        $this->assertSame(['kasus', 'keputusan', 'dokumen'], array_keys($data));
        $kp = $data['keputusan'];
        $this->assertSame(['nomor', 'tanggal', 'hukuman', 'dampak_keuangan', 'tgl_efektif', 'tgl_akhir', 'periode_potongan'], array_keys($kp));
        $this->assertSame(['KEP-UJI/01', self::PENURUNAN, 12], [$kp['nomor'], $kp['hukuman']['nama'], $kp['hukuman']['masa_bulan']]);
        $this->assertSame([null, null, ['seharusnya' => null, 'realisasi' => null]], [$kp['tgl_efektif'], $kp['tgl_akhir'], $kp['periode_potongan']], 'fase ba: belum efektif');
        $json = (string) json_encode(['kasus' => $data['kasus'], 'keputusan' => $kp]);

        foreach (['pelanggaran', 'pejabat_penetap', 'pemutus', 'penandatangan', 'diktum', 'uraian', 'pelapor'] as $rahasia) {
            $this->assertStringNotContainsString('"' . $rahasia, $json, "{$rahasia} tidak dikirim ke Biro Keuangan");
        }
    }

    // -------------------------------------------------------------------- Bantuan

    /**
     * Kasus sampai Tahap 6 fase `ba` (Tahap 1–5 lengkap).
     *
     * @return array{0: int, 1: string} [id kasus, NIP terlapor]
     */
    private function keTahap6(string $hasil, ?string $terlapor = null, string $jenis = self::PENURUNAN, string $untuk = 'PNS'): array
    {
        $terlapor ??= $this->terlapor();
        $id = $this->keTahap5($terlapor);
        $in = ['nomor' => 'KEP-UJI/01', 'tanggal' => $this->hariIni(), 'hasil' => $hasil];

        if ($hasil === 'terbukti') {
            $in['id_jenis_hukuman'] = $this->jenis($untuk, $jenis);
        }

        $this->data($this->kirim('patch', "kasus/{$id}/isian", $in));
        $this->unggah($id, 'D5.1')->assertStatus(201);
        $this->assertSame(6, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 5]))['kasus']['tahap']);

        return [$id, $terlapor];
    }

    /**
     * Tahap 6 fase `masa` (terbukti, Penurunan pangkat, hadir hari ini).
     *
     * @return array{0: int, 1: string}
     */
    private function keMasa(): array
    {
        [$id, $terlapor] = $this->keTahap6('terbukti');
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tgl_penyampaian' => $this->hariIni(), 'hadir' => true]));
        $this->unggah($id, 'D6.1')->assertStatus(201);
        $this->assertSame('masa', $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]))['isian']['penyampaian']['fase']);

        return [$id, $terlapor];
    }

    /**
     * Tahap 7 (terbukti, tanpa pengajuan sesudah batas upaya digeser ke masa lalu).
     *
     * @return array{0: int, 1: string}
     */
    private function keTahap7(): array
    {
        [$id, $terlapor] = $this->keMasa();
        $kemarin         = (new DateTimeImmutable($this->hariIni()))->modify('-1 day')->format('Y-m-d');
        $this->db->table('dis_penyampaian')->where('id_kasus', $id)->update(['batas_upaya' => $kemarin]);
        $this->assertSame(7, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]))['kasus']['tahap']);

        return [$id, $terlapor];
    }

    private function keTahap5(string $terlapor): int
    {
        $id = $this->data($this->kirim('post', 'kasus', [
            'sumber'        => 3,
            'nomor_sumber'  => 'ND-UJI-01',
            'tgl_diterima'  => '2026-01-05',
            'pelapor_jenis' => 'anonim',
            'asal_bukti'    => 'Surat tanpa nama (uji)',
            'nip_terlapor'  => $terlapor,
            'uraian'        => 'Uraian dugaan pelanggaran (uji).',
        ]))['kasus']['id'];
        $this->unggahSemua($id, ['D1.2', 'D1.3']);
        $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 1]));
        $this->unggahSemua($id, ['D2.1', 'D2.2']);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['hasil' => 'lanjut', 'kewenangan' => 'tim', 'benturan' => 'tidak']));
        $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]));
        $this->unggahSemua($id, ['D3.1', 'D3.2', 'D3.3', 'D3.4', 'D3.5']);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", [
            'pelaksanaan'     => 'bap',
            'indikasi_pidana' => 'tidak',
            'pola_utama'      => 2,
            'keterkaitan'     => 'kuat',
            'rekomendasi'     => 'terbukti',
            'dampak'          => 'unit',
            'hal_memberatkan' => 'Hal memberatkan (uji).',
            'ketentuan'       => [['peraturan' => self::PP, 'pasal' => '5', 'huruf' => 'a']],
        ]));
        $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 3]));
        $matriks = (int) $this->db->table('dis_matriks_kewenangan')->where('penetap', 'Menteri Pariwisata (PPK)')->get()->getRow('id_matriks');
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['usulan_tingkat' => 'sedang', 'id_matriks' => $matriks]));
        $this->assertSame(5, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 4]))['kasus']['tahap']);

        return $id;
    }

    /** Pemetaan K-28 jenis hukuman Disiplin → master `jenis_hukdis` (fixture). */
    private function petakan(string $nama): void
    {
        $this->db->table('dis_jenis_hukuman')->where('untuk', 'PNS')->where('nama', $nama)->update(['id_jenis_hukdis' => self::JENIS_HUKDIS_SEDANG]);
    }

    /** Snapshot golongan terlapor PNS (`pegawai_kp`, id_pangkat 13 = III/a). */
    private function pangkat(string $nip): void
    {
        $this->db->table('pegawai_kp')->insert([
            'nip'         => $nip,
            'tmtsk'       => '2025-01-01',
            'tgl_sk'      => '2025-01-01',
            'jenis_kp'    => 'Reguler',
            'id_jenis_kp' => 1,
            'id_pangkat'  => 13,
            'gol'         => 'III',
            'ruang'       => 'a',
            'gol_ruang'   => 'III/a',
            'pangkat'     => 'Penata Muda',
        ]);
    }

    /**
     * @return list<int>
     */
    private function urutanLog(int $id): array
    {
        return array_map('intval', array_column($this->db->table('dis_tahap_log')->select('tahap')->where('id_kasus', $id)->where('jenis', 'tahap')
            ->orderBy('id_tahap_log', 'ASC')->get()->getResultArray(), 'tahap'));
    }

    private function isiNotifTerakhir(string $nip): string
    {
        return (string) $this->db->table('inbox_msg m')->select('m.isi')->join('inbox i', 'i.id_inbox = m.id_inbox')->where('i.nip_penerima', $nip)
            ->where('i.modul', 'disiplin')->orderBy('m.id_inbox_msg', 'DESC')->limit(1)->get()->getRow('isi');
    }

    private function jumlahNotif(string $nip): int
    {
        return $this->db->table('inbox_msg m')->join('inbox i', 'i.id_inbox = m.id_inbox')->where('i.nip_penerima', $nip)->where('i.modul', 'disiplin')
            ->countAllResults();
    }

    /**
     * Hari kerja ke-n sesudah `$tgl` (Senin–Jumat, tanpa `$libur`) — pembanding mandiri AC-D07.1/AC-D07.2.
     *
     * @param list<string> $libur
     */
    private function tambahHk(string $tgl, int $n, array $libur): string
    {
        $hari = new DateTimeImmutable($tgl);

        while ($n > 0) {
            $hari = $hari->modify('+1 day');

            if ((int) $hari->format('N') <= 5 && ! in_array($hari->format('Y-m-d'), $libur, true) && ! $this->libur($hari->format('Y-m-d'))) {
                $n--;
            }
        }

        return $hari->format('Y-m-d');
    }

    private function libur(string $tgl): bool
    {
        return $this->db->table('hari_libur')->where('status', 1)->where('tgl_mulai <=', $tgl)->where('tgl_akhir >=', $tgl)->countAllResults() > 0;
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function kirim(string $verb, string $path, ?array $body = null): TestResponse
    {
        $req = $this->asNip($this->pic);

        if ($body !== null) {
            $req = $req->withBodyFormat('json');
        }

        return $req->{$verb}(self::URL . $path, $body ?? []);
    }

    private function unggah(int $id, string $kode): TestResponse
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'dis');
        file_put_contents($path, self::PDF);
        service('superglobals')->setFilesArray(['berkas' => ['name' => 'dokumen.pdf', 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen(self::PDF)]]);

        try {
            return $this->asNip($this->pic)->post(self::URL . "kasus/{$id}/dokumen", ['kode' => $kode, 'nomor' => 'ND-UJI']);
        } finally {
            service('superglobals')->setFilesArray([]);
            @unlink($path);
        }
    }

    /** Unggah PDF sah berukuran 5 MB + 1 KB (di bawah batas modul Disiplin 10 MB, di atas batas lampiran riwayat 5 MB). */
    private function unggahBesar(int $id, string $kode): TestResponse
    {
        $isi  = "%PDF-1.4\n" . str_repeat("% isi pengisi uji\n", (int) ceil((5 * 1024 * 1024 + 1024) / 18)) . "1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $path = (string) tempnam(sys_get_temp_dir(), 'dis');
        file_put_contents($path, $isi);
        service('superglobals')->setFilesArray(['berkas' => ['name' => 'keputusan.pdf', 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($isi)]]);

        try {
            return $this->asNip($this->pic)->post(self::URL . "kasus/{$id}/dokumen", ['kode' => $kode, 'nomor' => 'ND-UJI']);
        } finally {
            service('superglobals')->setFilesArray([]);
            @unlink($path);
        }
    }

    /**
     * @param list<string> $kode
     */
    private function unggahSemua(int $id, array $kode): void
    {
        foreach ($kode as $k) {
            $this->unggah($id, $k)->assertStatus(201);
        }
    }

    private function harapGalat(TestResponse $res, int $status, ?string $kode): void
    {
        $res->assertStatus($status);
        $this->assertSame($kode, $this->json($res)['code'] ?? null, (string) $res->getJSON());
    }

    /**
     * @return array<mixed>
     */
    private function data(TestResponse $res): array
    {
        $this->assertContains($res->response()->getStatusCode(), [200, 201], (string) $res->getJSON());

        return $this->json($res)['data'];
    }

    private function jenis(string $untuk, string $nama): int
    {
        return (int) $this->db->table('dis_jenis_hukuman')->where('untuk', $untuk)->where('nama', $nama)->get()->getRow('id_jenis_hukuman');
    }

    private function terlapor(int $jenis = 1): string
    {
        return $this->buatPegawai(['nama' => 'Terlapor Uji', 'id_jenis_pegawai' => $jenis, 'status' => 1]);
    }

    private function hariIni(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    }
}
