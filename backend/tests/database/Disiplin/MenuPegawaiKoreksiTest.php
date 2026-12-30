<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Commands\DisiplinHarian;
use App\Constants\Role;
use App\Libraries\Disiplin\DokumenKasus;
use App\Libraries\Disiplin\HarianDisiplin;
use App\Libraries\Disiplin\KoreksiKasus;
use App\Libraries\Integrasi\AkunSistemIntegrasi;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\Layanan\NotifikasiService;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\StreamFilterTrait;
use CodeIgniter\Test\TestResponse;
use Config\Disiplin;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use ReflectionProperty;
use Tests\Support\AuthTestTrait;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\FakeStorageAdapter;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * MAKE-516 — sisa BE irisan 3 + Beranda (PRD Disiplin v1.11 K-55, K-56; kontrak beku README bagian MAKE-516): `saya/keputusan`
 * (+ `dilihat`, unduh, pengajuan upaya oleh terlapor + N08), `saya/beranda`, Koreksi Data (+ N03, N12, tolak dengan alasan),
 * koreksi/pemulihan FD-21 (mulai, batal sebelum DK.1, `ubah`/`tanggal`, `batal` dengan/tanpa realisasi keuangan), job
 * `disiplin:harian` (+ N11). AC-D07.10–AC-D07.13, AC-D08.5–AC-D08.7. Data uji sintetis (NIP fixture, nama "Uji").
 *
 * @internal
 */
final class MenuPegawaiKoreksiTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;
    use StreamFilterTrait;

    private const URL = 'api/v1/disiplin/';

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private const PP = 'PP 94/2021';

    private const PENURUNAN = 'Penurunan pangkat setingkat lebih rendah selama 1 tahun';

    private const TEGURAN = 'Teguran tertulis';

    /** `jenis_hukdis` MasterDataSeeder: id 2 Teguran Tertulis (tingkat Ringan). */
    private const JENIS_HUKDIS_TEGURAN = 2;

    /** Isi PDF DK.1 yang dapat dibedakan dari D5.1 (lampiran SK riwayat sesudah koreksi, keputusan 8). */
    private const PDF_DK1 = "%PDF-1.4\n% DK.1 koreksi uji\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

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
        config(Disiplin::class)->wbsUrl = self::wbsBawaan();
        Services::resetSingle('storageAdapter');
        Services::resetSingle('attachmentService');
        Services::resetSingle('notifikasiLayanan');
        $this->clearAuthState();
        parent::tearDown();
    }

    // -------------------------------------------------------------------- Keputusan Saya (AC-D07.12)

    public function testKeputusanSayaHanyaMilikSendiriSesudahFaseMasaDanTanpaDataRahasia(): void
    {
        [$id, $terlapor] = $this->keTahap6('terbukti');
        $this->buatAkunUntuk($terlapor, Role::PEGAWAI);

        $this->assertSame([], $this->data($this->sebagai($terlapor, 'get', 'saya/keputusan'))['items'], 'fase ba belum tampil');
        $this->keMasaDari($id);

        $data = $this->data($this->sebagai($terlapor, 'get', 'saya/keputusan'));
        $this->assertSame(1, $data['total']);
        $item = $data['items'][0];
        $this->assertSame([$id, 'masa_upaya', 'Hukuman disiplin sedang', true], [$item['id'], $item['status'], $item['judul'], $item['upaya']['bisa_dicatat']]);
        $this->assertSame('Menteri Pariwisata (PPK)', $item['keputusan']['pejabat_penetap'], 'keputusan 5: jabatan pejabat penetap');
        $this->assertSame('Menteri Pariwisata selaku PPK (PP 79/2021 Ps 3 ayat 2)', $item['upaya']['pemutus'], 'keputusan 5: pemutus keberatan');
        $this->assertSame(['D5.1', 'D6.1'], array_column($item['dokumen'], 'kode'));
        $this->assertSame(['disampaikan', 'diterima', 'upaya', 'efektif'], array_column($item['kemajuan'], 'langkah'));

        // CR-270: level pejabat penetap (aturan tembusan v31) dan P07; satu keputusan lewat `GET saya/keputusan/{id}`.
        $this->assertSame(['ppk', 14], [$item['keputusan']['level_penetap'], $item['upaya']['lama_hari_kerja']]);
        $this->assertSame($item, $this->data($this->sebagai($terlapor, 'get', "saya/keputusan/{$id}")));
        $this->db->table('dis_parameter')->where('kode', 'P07')->update(['nilai' => 10]);
        $this->assertSame(10, $this->data($this->sebagai($terlapor, 'get', "saya/keputusan/{$id}"))['upaya']['lama_hari_kerja'], 'P07 dari parameter');
        // CR-405 (DBV-509): level pejabat penetap = snapshot Tahap 5; perubahan baris matriks sesudahnya tidak mengubah keputusan lama.
        $this->assertSame('ppk', $this->db->table('dis_keputusan')->select('level_penetap')->where('id_kasus', $id)->get()->getRow('level_penetap'));
        $idMatriks = (int) $this->db->table('dis_analisis')->select('id_matriks')->where('id_kasus', $id)->get()->getRow('id_matriks');
        $this->db->table('dis_matriks_kewenangan')->where('id_matriks', $idMatriks)->update(['level' => 'jptm']);
        $this->assertSame('ppk', $this->data($this->sebagai($terlapor, 'get', "saya/keputusan/{$id}"))['keputusan']['level_penetap'], 'snapshot, bukan matriks hidup');
        $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['level_penetap' => 'jptp']);
        $this->assertSame('jptp', $this->data($this->sebagai($terlapor, 'get', "saya/keputusan/{$id}"))['keputusan']['level_penetap'], 'dibaca dari kolom snapshot');

        $json = (string) json_encode($item);

        foreach (['pelapor', 'uraian', 'asal_bukti', 'pelanggaran', 'penandatangan', 'diktum', 'itikad', 'id_riwayat_hukdis'] as $rahasia) {
            $this->assertStringNotContainsString('"' . $rahasia, $json, "{$rahasia} tidak dikirim");
        }

        $lain = $this->buatPegawai(['id_jenis_pegawai' => 1]);
        $this->buatAkunUntuk($lain, Role::PEGAWAI);
        $this->assertSame([], $this->data($this->sebagai($lain, 'get', 'saya/keputusan'))['items']);
        $this->sebagai($lain, 'post', "saya/keputusan/{$id}/dilihat")->assertStatus(404);
        $this->sebagai($lain, 'get', "saya/keputusan/{$id}")->assertStatus(404);
        $this->asNip($this->bukanPegawai())->get(self::URL . "saya/keputusan/{$id}")->assertStatus(403);
        $this->asNip($this->bukanPegawai())->get(self::URL . 'saya/keputusan')->assertStatus(403);

        $pertama = $this->data($this->sebagai($terlapor, 'post', "saya/keputusan/{$id}/dilihat"))['dilihat_pada'];
        $this->assertNotNull($pertama);
        $this->assertSame($pertama, $this->data($this->sebagai($terlapor, 'post', "saya/keputusan/{$id}/dilihat"))['dilihat_pada'], 'idempoten');

        $d51 = $item['dokumen'][0]['id'];
        $this->sebagai($terlapor, 'get', "saya/keputusan/{$id}/dokumen/{$d51}/berkas")->assertStatus(200);
        $d11 = (int) $this->db->table('dis_dokumen')->where('id_kasus', $id)->where('kode', 'D1.2')->get()->getRow('id_dokumen');
        $this->sebagai($terlapor, 'get', "saya/keputusan/{$id}/dokumen/{$d11}/berkas")->assertStatus(404);
        $this->sebagai($lain, 'get', "saya/keputusan/{$id}/dokumen/{$d51}/berkas")->assertStatus(404);
    }

    public function testPengajuanUpayaOlehTerlaporDanN08(): void
    {
        [$id, $terlapor] = $this->keTahap6('terbukti');
        $this->buatAkunUntuk($terlapor, Role::PEGAWAI);
        $this->keMasaDari($id);
        $hariIni = $this->hariIni();

        $res = $this->ajukanUpaya($terlapor, $id, ['tgl_pengajuan' => $hariIni], false, false);
        $res->assertStatus(422);
        $this->assertSame(['tgl_pengajuan' => false, 'salinan_surat' => true, 'tanda_terima' => true, 'pernyataan' => true], [
            'tgl_pengajuan' => isset($this->json($res)['errors']['tgl_pengajuan']),
            'salinan_surat' => isset($this->json($res)['errors']['salinan_surat']),
            'tanda_terima'  => isset($this->json($res)['errors']['tanda_terima']),
            'pernyataan'    => isset($this->json($res)['errors']['pernyataan']),
        ]);
        $this->assertSame(0, $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->countAllResults());

        $res  = $this->ajukanUpaya($terlapor, $id, ['tgl_pengajuan' => $hariIni, 'alasan' => 'Alasan keberatan (uji).', 'pernyataan' => '1'], true, true);
        $item = $this->data($res);
        $res->assertStatus(201);
        $this->assertSame(['menunggu_putusan', 'terlapor', false], [$item['status'], $item['upaya']['pengajuan']['dicatat_peran'], $item['upaya']['bisa_dicatat']]);
        $this->assertSame([['D6.2', 'terlapor'], ['D6.5', 'terlapor']], array_map(
            static fn (array $d): array => [$d['kode'], $d['diunggah_peran']],
            $this->db->table('dis_dokumen')->select('kode, diunggah_peran')->where('id_kasus', $id)->whereIn('kode', ['D6.2', 'D6.5'])->orderBy('kode', 'ASC')->get()->getResultArray(),
        ));
        $this->assertSame(1, $this->jumlahNotif($this->pic, 1), 'N08 tipe 1 ke PIC');
        $this->assertNotSame([], $this->antre, 'push di-enqueue sesudah commit');
        $kasus = $this->data($this->kirim('get', "kasus/{$id}"))['kasus'];
        $this->assertTrue($kasus['menunggu_putusan'], 'CR-266: menunggu putusan');

        $this->harapGalat($this->ajukanUpaya($terlapor, $id, ['tgl_pengajuan' => $hariIni, 'pernyataan' => 'true'], true, true), 409, 'upaya_sudah_dicatat');

        // CR-409 (butir G): masa upaya lewat → tetap dapat dicatat terlapor, dengan peringatan (bukan 422 masa_upaya_berakhir).
        [$lewat, $terlapor2] = $this->keTahap6('terbukti');
        $this->buatAkunUntuk($terlapor2, Role::PEGAWAI);
        $this->keMasaDari($lewat);
        $kemarin = (new DateTimeImmutable($hariIni))->modify('-1 day')->format('Y-m-d');
        $this->db->table('dis_penyampaian')->where('id_kasus', $lewat)->update(['tgl_diterima' => '2026-01-05', 'batas_upaya' => $kemarin]);
        $sebelum = $this->data($this->sebagai($terlapor2, 'get', "saya/keputusan/{$lewat}"))['upaya'];
        $this->assertSame([true, true, null], [$sebelum['masa_lewat'], $sebelum['bisa_dicatat'], $sebelum['alasan_tidak_bisa']], 'lewat batas tetap dapat dicatat');

        $res = $this->ajukanUpaya($terlapor2, $lewat, ['tgl_pengajuan' => $hariIni, 'pernyataan' => '1'], true, true);
        $res->assertStatus(201);
        $this->assertSame([[
            'kolom' => 'tgl_pengajuan',
            'pesan' => 'Pengajuan keberatan tercatat sesudah batas ' . TanggalBisnis::formatIndonesia($kemarin) . ' (masa upaya administratif P07); pemutus dapat menetapkan tidak dapat diterima.',
        ]], $this->data($res)['peringatan']);
        $this->assertSame(1, $this->db->table('dis_upaya_administratif')->where('id_kasus', $lewat)->countAllResults());

        // PIC melihat peringatan yang sama di kelengkapan Tahap 6 (kolom isian PIC).
        $this->assertSame(
            ['upaya_tgl_pengajuan'],
            array_column($this->data($this->kirim('get', "kasus/{$lewat}"))['kelengkapan']['peringatan'], 'kolom'),
        );
    }

    /**
     * Review MAKE-513 (Sahisnu 29-12-2026, R8 checklist QA): terlapor yang mengajukan upaya administratif atas jenis hukuman TANPA hak
     * upaya tetap ditolak 422 `upaya_tidak_tersedia` (penyisiran 3 K-58: tetap untuk terlapor; PIC dapat mencatat dengan peringatan,
     * CR-409); tidak ada baris upaya maupun dokumen D6.2/D6.5 yang tersimpan, dan tidak ada N08 ke PIC.
     */
    public function testTerlaporDitolakAjukanUpayaAtasJenisTanpaHakUpaya(): void
    {
        [$id, $terlapor] = $this->keTahap6('terbukti');
        $this->buatAkunUntuk($terlapor, Role::PEGAWAI);
        $this->keMasaDari($id);
        // Jenis tanpa hak upaya (mis. sanksi moral Kode Etik `belum_ditetapkan`): snapshot keputusan tidak berupaya keberatan/banding.
        $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['hk_upaya' => 'belum_ditetapkan']);
        $notifSebelum = $this->jumlahNotif($this->pic, 1);

        $this->harapGalat(
            $this->ajukanUpaya($terlapor, $id, ['tgl_pengajuan' => $this->hariIni(), 'alasan' => 'Alasan (uji).', 'pernyataan' => '1'], true, true),
            422,
            'upaya_tidak_tersedia',
        );
        $this->assertSame(0, $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->countAllResults(), 'tanpa baris upaya');
        $this->assertSame(0, $this->db->table('dis_dokumen')->where('id_kasus', $id)->whereIn('kode', ['D6.2', 'D6.5'])->countAllResults(), 'tanpa dokumen D6.2/D6.5');
        $this->assertSame($notifSebelum, $this->jumlahNotif($this->pic, 1), 'tanpa N08');
    }

    // -------------------------------------------------------------------- Beranda (AC-D08.5–AC-D08.7)

    public function testBerandaJumlahMilikSendiriStatistikSamarDanWbs(): void
    {
        [$id, $terlapor] = $this->keTahap6('terbukti');
        $this->buatAkunUntuk($terlapor, Role::PEGAWAI);
        $this->keMasaDari($id);

        // Nilai bawaan = kanal WBS Kemenpar (review MAKE-509, 28-12-2026); dibaca dari deklarasi agar env tidak memengaruhi uji.
        $this->assertSame('https://wbs.kemenpar.go.id/', self::wbsBawaan());
        config(Disiplin::class)->wbsUrl = self::wbsBawaan();
        $this->assertSame('https://wbs.kemenpar.go.id/', $this->data($this->sebagai($terlapor, 'get', 'saya/beranda'))['wbs_url']);

        // Dikosongkan (mis. env `disiplin.wbsUrl` = '') → null, tombol nonaktif.
        config(Disiplin::class)->wbsUrl = '';

        $data = $this->data($this->sebagai($terlapor, 'get', 'saya/beranda'));
        $this->assertSame(['keputusan', 'koreksi_data_diproses', 'statistik', 'wbs_url'], array_keys($data), 'AC-D08.5: tanpa nomor/nama/unit');
        $this->assertSame([1, 0, null], [$data['keputusan'], $data['koreksi_data_diproses'], $data['wbs_url']]);
        $this->assertSame(['<5', '<5', '<5'], [$data['statistik']['teregistrasi'], $data['statistik']['selesai'], $data['statistik']['keputusan_ditetapkan']], 'AC-D08.6');

        config(Disiplin::class)->wbsUrl = 'http://wbs.contoh.test/lapor';
        $this->assertNull($this->data($this->sebagai($terlapor, 'get', 'saya/beranda'))['wbs_url'], 'AC-D08.7: hanya https');
        config(Disiplin::class)->wbsUrl = 'https://wbs.contoh.test/lapor';
        $this->assertSame('https://wbs.contoh.test/lapor', $this->data($this->sebagai($terlapor, 'get', 'saya/beranda'))['wbs_url']);
    }

    // -------------------------------------------------------------------- Koreksi Data (N03, N12, keputusan 10)

    public function testKoreksiDataAjukanTolakDenganAlasanDanSelesai(): void
    {
        [$id, $terlapor] = $this->keTahap7();
        $this->buatAkunUntuk($terlapor, Role::PEGAWAI);

        $saya = $this->data($this->sebagai($terlapor, 'get', 'saya/koreksi-data'));
        $this->assertSame([$id], array_column($saya['kasus_tersedia'], 'id'));

        $res = $this->ajukanKoreksiData($terlapor, ['id_kasus' => 999999, 'data' => 'lain'], false);
        $res->assertStatus(422);
        $this->assertSame(['id_kasus', 'data', 'tercatat', 'seharusnya', 'penjelasan', 'bukti'], array_keys($this->json($res)['errors']));

        $isi  = ['id_kasus' => (string) $id, 'data' => 'tanggal_masa', 'tercatat' => '2026-01-01', 'seharusnya' => '2026-02-01', 'penjelasan' => 'Tanggal mulai keliru (uji).'];
        $item = $this->data($this->ajukanKoreksiData($terlapor, $isi, true));
        $this->assertMatchesRegularExpression('/^KD-\d{4}-0001$/', $item['nomor']);
        $this->assertSame(['diajukan', 'Tanggal masa hukuman'], [$item['status'], $item['data_label']]);
        $this->assertSame(1, $this->jumlahNotif($this->pic, 1), 'N03 tipe 1 ke PIC');
        $this->assertSame(1, $this->data($this->kirim('get', 'tugas'))['kpi']['koreksi_data']);

        $daftar = $this->data($this->kirim('get', 'koreksi-data'));
        $this->assertSame([$item['id']], array_column($daftar['items'], 'id'));
        $this->assertSame($terlapor, $daftar['items'][0]['pemohon']['nip']);
        $this->assertNotNull($daftar['items'][0]['batas']);
        $this->harapGalat($this->kirim('get', 'koreksi-data?status=x'), 422, null);
        $this->asNip($this->pic)->get(self::URL . "koreksi-data/{$item['id']}/bukti")->assertStatus(200);
        $this->asNip($this->keuangan)->get(self::URL . 'koreksi-data')->assertStatus(403);

        $res = $this->kirim('post', "koreksi-data/{$item['id']}/selesai", ['hasil' => 'ditolak']);
        $res->assertStatus(422);
        $this->assertSame('Alasan penolakan wajib diisi.', $this->json($res)['errors']['tanggapan'][0] ?? null);

        $hasil = $this->data($this->kirim('post', "koreksi-data/{$item['id']}/selesai", ['hasil' => 'ditolak', 'tanggapan' => 'Tanggal sudah sesuai keputusan (uji).']));
        $this->assertSame(['ditolak', 'Tanggal sudah sesuai keputusan (uji).'], [$hasil['status'], $hasil['tanggapan']]);
        $this->assertSame(1, $this->jumlahNotif($terlapor, 2, 'ditolak'), 'N12 ke pemohon');
        $this->assertGreaterThan(0, $this->db->table('audit_logs')->where('entity', 'dis_koreksi_data')->where('entity_id', (string) $item['id'])->countAllResults());
        $this->harapGalat($this->kirim('post', "koreksi-data/{$item['id']}/selesai", ['tanggapan' => 'Lagi.']), 409, 'koreksi_data_sudah_diproses');
        $this->assertSame('ditolak', $this->data($this->sebagai($terlapor, 'get', 'saya/koreksi-data'))['items'][0]['status']);
    }

    // -------------------------------------------------------------------- Koreksi/pemulihan FD-21 (keputusan 12–14)

    public function testMulaiDanBatalkanKoreksiSebelumDk1(): void
    {
        [$id]        = $this->keTahap7();
        $batasSemula = (string) $this->db->table('dis_kasus')->select('batas_tahap')->where('id_kasus', $id)->get()->getRow('batas_tahap');

        $this->harapGalat($this->kirim('post', "kasus/{$id}/koreksi", ['dasar' => 'Lain', 'hasil' => 'batal']), 422, null);
        $data = $this->data($this->kirim('post', "kasus/{$id}/koreksi", ['dasar' => KoreksiKasus::DASAR[3], 'hasil' => 'batal']));
        $this->assertSame(['koreksi', 'berjalan'], [$data['kasus']['mode'], $data['kasus']['keadaan']]);
        $this->assertSame('batal', $data['isian']['koreksi']['hasil']);
        $this->assertTrue($data['isian']['koreksi']['bisa_dibatalkan']);
        $this->assertSame(['isian' => ['cek_riwayat', 'cek_blokir', 'cek_keuangan'], 'dokumen' => ['DK.1', 'DK.2']], $data['kelengkapan']['kurang']);
        $this->harapGalat($this->kirim('post', "kasus/{$id}/koreksi", ['dasar' => KoreksiKasus::DASAR[3], 'hasil' => 'batal']), 409, 'koreksi_berjalan');
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['periode_realisasi' => '2027-01']), 422, null);
        $this->assertSame(1, $this->db->table('dis_tahap_log')->where('id_kasus', $id)->where('jenis', 'koreksi')->where('selesai', null)->countAllResults());

        $this->harapGalat($this->kirim('post', "kasus/{$id}/koreksi/batal", []), 422, null);
        $data = $this->data($this->kirim('post', "kasus/{$id}/koreksi/batal", ['alasan' => 'Salah membuka koreksi (uji).']));
        $this->assertSame(['normal', 'berjalan', $batasSemula, 7], [$data['kasus']['mode'], $data['kasus']['keadaan'], $data['kasus']['batas_tahap'], $data['kasus']['tahap']], 'kembali ke keadaan semula');
        $this->assertNull($data['isian']['koreksi']);
        $this->assertNotNull($data['isian']['koreksi_riwayat'][0]['dibatalkan_pada']);
        $this->assertSame(0, $this->db->table('dis_tahap_log')->where('id_kasus', $id)->where('jenis', 'koreksi')->where('selesai', null)->countAllResults());
        $this->assertGreaterThan(0, $this->db->table('audit_logs')->where('entity', KoreksiKasus::ENTITAS_BATAL)->countAllResults());

        // Sesudah DK.1 diunggah, koreksi tidak dapat dibatalkan.
        $this->data($this->kirim('post', "kasus/{$id}/koreksi", ['dasar' => KoreksiKasus::DASAR[2], 'hasil' => 'batal']));
        $this->unggah($id, 'DK.1', ['nomor' => 'DK-UJI/01', 'tanggal' => $this->hariIni()])->assertStatus(201);
        $this->harapGalat($this->kirim('post', "kasus/{$id}/koreksi/batal", ['alasan' => 'Uji.']), 409, 'koreksi_dk1_diunggah');
    }

    public function testKoreksiBatalTanpaRealisasiKeuanganLangsungDitutup(): void
    {
        [$id, $terlapor] = $this->keTahap7();
        $this->selesaikanTahap7($id, $terlapor);
        $this->assertSame(8, $this->tahap($id));
        $this->db->table('dis_tahap_log')->where('id_kasus', $id)->where('tahap', 8)->delete();
        $this->db->table('dis_kasus')->where('id_kasus', $id)->update(['tahap' => 7]);

        $this->jalankanKoreksi($id, ['dasar' => KoreksiKasus::DASAR[2], 'hasil' => 'batal']);
        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 7]));
        $this->assertSame(['selesai', 9, true, 'normal'], [$data['kasus']['keadaan'], $data['kasus']['tahap'], $data['kasus']['dibatalkan'], $data['kasus']['mode']], 'AC-D07.11');
        $this->assertSame(10, (int) $this->db->table('riwayat_hukdis')->where('nip', $terlapor)->get()->getRow('status'), 'riwayat dihapus lunak');
        $this->assertGreaterThan(0, $this->db->table('audit_logs')->where('entity', KoreksiKasus::ENTITAS_RIWAYAT)->where('event', 'delete')->countAllResults(), 'salinan lengkap riwayat di audit');
        $this->assertSame(0, $this->db->table('dis_blokir')->where('id_kasus', $id)->where('dibuka_at', null)->countAllResults());
        $this->assertSame(['dibatalkan'], array_values(array_unique(array_column($this->db->table('dis_blokir')->select('alasan_buka')->where('id_kasus', $id)->get()->getResultArray(), 'alasan_buka'))));

        $this->buatAkunUntuk($terlapor, Role::PEGAWAI);
        $this->assertSame('dibatalkan_koreksi', $this->data($this->sebagai($terlapor, 'get', 'saya/keputusan'))['items'][0]['status']);
    }

    public function testKoreksiBatalSesudahTahap8KeTahap9PengembalianPotongan(): void
    {
        [$id, $terlapor] = $this->keTahap7();
        $this->selesaikanTahap7($id, $terlapor);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['periode_realisasi' => $this->periodeSeharusnya($id), 'nilai_potongan' => '500000']));
        $this->unggahSemua($id, ['D8.1', 'D8.2']);
        $this->assertSame(9, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 8]))['kasus']['tahap']);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['cek_riwayat' => 1, 'cek_keuangan' => 1, 'cek_dokumen' => 1, 'cek_blokir' => 1]));
        $this->assertSame('selesai', $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 9]))['kasus']['keadaan']);

        $this->jalankanKoreksi($id, ['dasar' => KoreksiKasus::DASAR[1], 'hasil' => 'batal']);
        $sebelum = $this->jumlahNotif($this->keuangan, 4);
        $data    = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 9]));
        $this->assertSame(['berjalan', 9, true], [$data['kasus']['keadaan'], $data['kasus']['tahap'], $data['kasus']['dibatalkan']], 'keputusan 14: Tahap 9 jalur pemulihan');
        $this->assertTrue($data['isian']['penutupan']['jalur_pemulihan']);
        $this->assertSame(['cek_dokumen', 'cek_pemulihan_nama_baik', 'cek_keuangan'], $data['isian']['penutupan']['cek_wajib']);
        $this->assertSame(['cek_keuangan' => 'Pengembalian potongan oleh Biro Keuangan (atau konfirmasi tidak ada potongan)'], $data['isian']['penutupan']['cek_label'], 'asumsi 1');
        $this->assertSame($sebelum + 1, $this->jumlahNotif($this->keuangan, 4), 'N12 ke Biro Keuangan');

        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 9]);
        $this->assertSame(['isian' => ['cek_dokumen', 'cek_pemulihan_nama_baik', 'cek_keuangan'], 'dokumen' => []], $this->json($res)['errors']['kurang']);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['cek_dokumen' => 1, 'cek_pemulihan_nama_baik' => 1, 'cek_keuangan' => 1]));
        $this->assertSame('selesai', $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 9]))['kasus']['keadaan']);
    }

    public function testKoreksiTanggalMemperbaruiRiwayatDenganSkDk1LaluTahap7TanpaRiwayatBaru(): void
    {
        [$id, $terlapor] = $this->keTahap7();
        $this->selesaikanTahap7($id, $terlapor);
        $efektif = (string) $this->db->table('dis_penyampaian')->select('tgl_efektif')->where('id_kasus', $id)->get()->getRow('tgl_efektif');
        $benar   = (new DateTimeImmutable($efektif))->modify('-3 day')->format('Y-m-d');
        $rwy     = $this->db->table('riwayat_hukdis')->where('nip', $terlapor)->get()->getRowArray();

        $this->data($this->kirim('post', "kasus/{$id}/koreksi", ['dasar' => KoreksiKasus::DASAR[0], 'hasil' => 'tanggal']));
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tgl_mulai_benar' => $efektif, 'cek_riwayat' => 1, 'cek_blokir' => 1, 'cek_keuangan' => 1]));
        $this->unggah($id, 'DK.1', [])->assertStatus(201);
        $this->unggah($id, 'DK.2', [])->assertStatus(201);
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 8]);
        $this->harapGalat($res, 422, 'isian_tidak_konsisten');
        $this->assertSame(['tgl_mulai_benar', 'DK.1'], array_keys($this->json($res)['errors']), 'tanggal sama dan DK.1 tanpa nomor/tanggal');

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tgl_mulai_benar' => $benar]));
        $this->unggah($id, 'DK.1', ['nomor' => 'DK-UJI/02', 'tanggal' => $this->hariIni(), 'alasan_versi' => 'K02'])->assertStatus(201);
        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 8]));
        $this->assertSame([7, 'normal', $benar], [$data['kasus']['tahap'], $data['kasus']['mode'], $data['isian']['penyampaian']['tgl_efektif']]);

        $baru = $this->db->table('riwayat_hukdis')->where('id_riwayat_hukdis', (int) $rwy['id_riwayat_hukdis'])->get()->getRowArray();
        $this->assertSame([$benar, 'DK-UJI/02', $this->hariIni(), 1], [$baru['tmtsk'], $baru['no_sk'], $baru['tgl_sk'], (int) $baru['status']], 'keputusan 13: SK = DK.1');
        $audit = $this->db->table('audit_logs')->where('entity', KoreksiKasus::ENTITAS_RIWAYAT)->where('event', 'update')->get()->getRowArray();
        $this->assertIsArray($audit);
        $semula = json_decode((string) $audit['before_json'], true);
        $this->assertIsArray($semula);
        $this->assertSame([$rwy['no_sk'], $rwy['tgl_sk'], $rwy['tmtsk'], $rwy['masa_hukuman'], $rwy['akhir_hukdis']], [
            $semula['no_sk'] ?? null, $semula['tgl_sk'] ?? null, $semula['tmtsk'] ?? null, $semula['masa_hukuman'] ?? null, $semula['akhir_hukdis'] ?? null,
        ], 'nilai semula lengkap di audit');

        $this->assertSame(8, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 7]))['kasus']['tahap']);
        $this->assertSame(1, $this->db->table('riwayat_hukdis')->where('nip', $terlapor)->countAllResults(), 'Tahap 7 tidak menulis riwayat baru');
    }

    public function testKoreksiUbahHukumanPenggantiBlokirDanRiwayatDenganSkDanLampiranDk1(): void
    {
        [$id, $terlapor] = $this->keTahap7();
        $this->selesaikanTahap7($id, $terlapor);
        $rwy     = $this->db->table('riwayat_hukdis')->where('nip', $terlapor)->get()->getRowArray();
        $idRwy   = (int) $rwy['id_riwayat_hukdis'];
        $lama    = $this->lampiranSk($terlapor, $idRwy);
        $teguran = $this->jenis('PNS', self::TEGURAN);
        $this->assertCount(1, $lama, 'lampiran SK awal = salinan D5.1');
        $this->assertSame(2, $this->db->table('dis_blokir')->where('id_kasus', $id)->where('dibuka_at', null)->countAllResults(), 'blokir hukuman semula aktif');
        $this->db->table('dis_jenis_hukuman')->where('untuk', 'PNS')->where('nama', self::TEGURAN)->update(['id_jenis_hukdis' => self::JENIS_HUKDIS_TEGURAN]);

        $this->data($this->kirim('post', "kasus/{$id}/koreksi", ['dasar' => KoreksiKasus::DASAR[0], 'hasil' => 'ubah']));
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['id_jenis_hukuman_pengganti' => $teguran, 'cek_riwayat' => 1, 'cek_blokir' => 1, 'cek_keuangan' => 1]));
        $this->unggah($id, 'DK.1', ['nomor' => 'DK-UJI/03', 'tanggal' => $this->hariIni()], self::PDF_DK1, 'dk1-uji.pdf')->assertStatus(201);
        $this->unggah($id, 'DK.2', [])->assertStatus(201);
        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 8]));
        $this->assertSame([7, 'normal'], [$data['kasus']['tahap'], $data['kasus']['mode']]);

        // Hukuman pengganti: snapshot keputusan mengikuti master jenis pengganti.
        $kp = $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRowArray();
        $this->assertSame([$teguran, self::TEGURAN, 'ringan', 0, 0, 0], [
            (int) $kp['id_jenis_hukuman'], $kp['hk_nama'], $kp['hk_tingkat'], (int) $kp['hk_blokir_kgb_pangkat'], (int) $kp['hk_blokir_promosi'], (int) $kp['hk_berdampak_keuangan'],
        ]);
        // Blokir dihitung ulang: teguran tanpa blokir → kedua blokir dibuka dengan alasan koreksi.
        $this->assertSame(0, $this->db->table('dis_blokir')->where('id_kasus', $id)->where('dibuka_at', null)->countAllResults());
        $this->assertSame(['koreksi'], array_values(array_unique(array_column($this->db->table('dis_blokir')->select('alasan_buka')->where('id_kasus', $id)->get()->getResultArray(), 'alasan_buka'))));

        // Riwayat diperbarui: jenis pengganti, nomor/tanggal SK = DK.1, lampiran SK = berkas DK.1 (keputusan 8).
        $baru = $this->db->table('riwayat_hukdis')->where('id_riwayat_hukdis', $idRwy)->get()->getRowArray();
        $this->assertSame([self::JENIS_HUKDIS_TEGURAN, 1, 'DK-UJI/03', $this->hariIni(), 1], [(int) $baru['id_jenis_hukdis'], (int) $baru['id_tingkat_hukdis'], $baru['no_sk'], $baru['tgl_sk'], (int) $baru['status']]);
        $sesudah = $this->lampiranSk($terlapor, $idRwy);
        $this->assertCount(1, $sesudah, 'lampiran SK lama diganti');
        $this->assertSame('dk1-uji.pdf', $sesudah[0]['display_name']);
        $this->assertSame(self::PDF_DK1, $this->storage->baca((string) $sesudah[0]['path']), 'isi lampiran = berkas DK.1');
        $this->assertSame(1, $this->db->table('riwayat_hukdis')->where('nip', $terlapor)->countAllResults());

        // Nilai lama riwayat lengkap di audit, termasuk lampiran SK semula.
        $audit = $this->db->table('audit_logs')->where('entity', KoreksiKasus::ENTITAS_RIWAYAT)->where('event', 'update')->get()->getRowArray();
        $this->assertIsArray($audit);
        $semula = json_decode((string) $audit['before_json'], true);
        $this->assertIsArray($semula);
        $this->assertSame(
            [$rwy['no_sk'], $rwy['tgl_sk'], (int) $rwy['id_jenis_hukdis'], (int) $rwy['id_tingkat_hukdis'], $rwy['masa_hukuman'], $rwy['tmtsk'], $rwy['akhir_hukdis']],
            [$semula['no_sk'] ?? null, $semula['tgl_sk'] ?? null, (int) ($semula['id_jenis_hukdis'] ?? 0), (int) ($semula['id_tingkat_hukdis'] ?? 0), $semula['masa_hukuman'] ?? null, $semula['tmtsk'] ?? null, $semula['akhir_hukdis'] ?? null],
            'nilai semula lengkap di audit',
        );
        $this->assertSame([$lama[0]['display_name']], array_column($semula['lampiran_sk'] ?? [], 'display_name'), 'lampiran SK semula di audit');

        // Tahap 7 sesudah koreksi tidak menulis riwayat baru; teguran tanpa dampak keuangan → langsung Tahap 9.
        $this->assertSame(9, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 7]))['kasus']['tahap']);
        $this->assertSame(1, $this->db->table('riwayat_hukdis')->where('nip', $terlapor)->countAllResults());
    }

    public function testKoreksiSebelumRiwayatDitulisTahap7MemakaiSkDanLampiranDk1(): void
    {
        [$id, $terlapor] = $this->keTahap7();
        $efektif         = (string) $this->db->table('dis_penyampaian')->select('tgl_efektif')->where('id_kasus', $id)->get()->getRow('tgl_efektif');
        $benar           = (new DateTimeImmutable($efektif))->modify('-2 day')->format('Y-m-d');

        $this->data($this->kirim('post', "kasus/{$id}/koreksi", ['dasar' => KoreksiKasus::DASAR[0], 'hasil' => 'tanggal']));
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tgl_mulai_benar' => $benar, 'cek_riwayat' => 1, 'cek_blokir' => 1, 'cek_keuangan' => 1]));
        $this->unggah($id, 'DK.1', ['nomor' => 'DK-UJI/04', 'tanggal' => $this->hariIni()], self::PDF_DK1, 'dk1-uji.pdf')->assertStatus(201);
        $this->unggah($id, 'DK.2', [])->assertStatus(201);
        $this->assertSame(7, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 7]))['kasus']['tahap']);
        $this->assertSame(0, $this->db->table('riwayat_hukdis')->where('nip', $terlapor)->countAllResults(), 'riwayat belum ditulis');

        $this->selesaikanTahap7($id, $terlapor);
        $rwy = $this->db->table('riwayat_hukdis')->where('nip', $terlapor)->get()->getRowArray();
        $this->assertSame(['DK-UJI/04', $this->hariIni(), $benar], [$rwy['no_sk'], $rwy['tgl_sk'], $rwy['tmtsk']], 'asumsi 8: SK = DK.1');
        $lampiran = $this->lampiranSk($terlapor, (int) $rwy['id_riwayat_hukdis']);
        $this->assertSame(['dk1-uji.pdf'], array_column($lampiran, 'display_name'), 'keputusan 8: lampiran SK = DK.1');
        $this->assertSame(self::PDF_DK1, $this->storage->baca((string) $lampiran[0]['path']));
    }

    public function testDk1DiLuarBatasLampiranRiwayatDitolakSaatUnggahDanSaatSelesai(): void
    {
        [$id, $terlapor] = $this->keTahap7();
        $this->selesaikanTahap7($id, $terlapor);
        $aturan = DokumenKasus::aturanLampiranRiwayat();
        $besar  = self::PDF . str_repeat('%', $aturan['batas_mb'] * 1024 * 1024 + 1);

        $this->data($this->kirim('post', "kasus/{$id}/koreksi", ['dasar' => KoreksiKasus::DASAR[0], 'hasil' => 'tanggal']));
        $res = $this->unggah($id, 'DK.1', ['nomor' => 'DK-UJI/05', 'tanggal' => $this->hariIni()], $besar, 'dk1-besar.pdf');
        $res->assertStatus(422);
        $pesan = (string) ($this->json($res)['errors']['berkas'][0] ?? '');
        $this->assertStringContainsString('Keputusan koreksi (DK.1)', $pesan, (string) $res->getJSON());
        $this->assertStringContainsString('maksimal ' . $aturan['batas_mb'] . ' MB', $pesan);
        $this->assertSame(0, $this->db->table('dis_dokumen')->where('id_kasus', $id)->where('kode', 'DK.1')->countAllResults());

        // DK.1 yang tersimpan di luar batas (mis. batas riwayat diperketat sesudah unggah) menahan penyelesaian koreksi.
        $efektif = (string) $this->db->table('dis_penyampaian')->select('tgl_efektif')->where('id_kasus', $id)->get()->getRow('tgl_efektif');
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tgl_mulai_benar' => (new DateTimeImmutable($efektif))->modify('-1 day')->format('Y-m-d'), 'cek_riwayat' => 1, 'cek_blokir' => 1, 'cek_keuangan' => 1]));
        $this->unggah($id, 'DK.1', ['nomor' => 'DK-UJI/05', 'tanggal' => $this->hariIni()])->assertStatus(201);
        $this->unggah($id, 'DK.2', [])->assertStatus(201);
        $this->db->table('dis_dokumen')->where('id_kasus', $id)->where('kode', 'DK.1')->update(['ukuran' => $aturan['batas_mb'] * 1024 * 1024 + 1]);
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 8]);
        $this->harapGalat($res, 422, 'isian_tidak_konsisten');
        $galat = $this->json($res)['errors']['DK.1'] ?? '';
        $this->assertStringContainsString('Keputusan koreksi (DK.1)', is_array($galat) ? (string) ($galat[0] ?? '') : (string) $galat);
        $this->assertSame('koreksi', (string) $this->db->table('dis_kasus')->select('mode')->where('id_kasus', $id)->get()->getRow('mode'));

        // Koreksi `batal` tidak melampirkan DK.1 ke riwayat: batas lampiran riwayat tidak berlaku [I].
        [$id2, $terlapor2] = $this->keTahap7();
        $this->selesaikanTahap7($id2, $terlapor2);
        $this->data($this->kirim('post', "kasus/{$id2}/koreksi", ['dasar' => KoreksiKasus::DASAR[0], 'hasil' => 'batal']));
        $this->unggah($id2, 'DK.1', ['nomor' => 'DK-UJI/06', 'tanggal' => $this->hariIni()], $besar, 'dk1-besar.pdf')->assertStatus(201);
    }

    // -------------------------------------------------------------------- Job harian (AC-D07.10)

    public function testJobHarianMembukaBlokirBerakhirSekaliDenganN11(): void
    {
        [$id, $terlapor] = $this->keTahap7();
        (new AkunSistemIntegrasi($this->db))->siapkan();
        $pelaku  = (new AkunSistemIntegrasi($this->db))->id();
        $hariIni = $this->hariIni();
        $this->db->table('dis_blokir')->where('id_kasus', $id)->update(['akhir' => $hariIni]);
        $this->db->table('dis_penyampaian')->where('id_kasus', $id)->update(['tgl_akhir' => $hariIni]);
        $svc = new HarianDisiplin($this->db);
        // Job CLI tanpa akun login: pelaku aksi bukan PIC, jadi tembusan N11 ke PIC tidak dikecualikan.
        Services::resetSingle('authContext');

        $kering = $svc->jalankan($hariIni, true, null);
        $this->assertSame([2, 2, 1], [$kering['diperiksa'], $kering['dibuka'], $kering['kasus']]);
        $this->assertSame(2, $this->db->table('dis_blokir')->where('id_kasus', $id)->where('dibuka_at', null)->countAllResults(), 'dry-run tidak menulis');

        $sebelum = $this->jumlahNotif($terlapor, 3);
        $keu     = $this->jumlahNotif($this->keuangan, 4);
        $hasil   = $svc->jalankan($hariIni, false, $pelaku);
        $this->assertSame([2, 1, 0, 1], [$hasil['dibuka'], $hasil['kasus'], $hasil['gagal'], $hasil['keuangan']]);
        $this->assertSame($keu + 1, $this->jumlahNotif($this->keuangan, 4), 'CR-410/CR-411: N11 ke Biro Keuangan (berdampak keuangan)');
        $this->assertSame(['masa_berakhir'], array_values(array_unique(array_column($this->db->table('dis_blokir')->select('alasan_buka')->where('id_kasus', $id)->get()->getResultArray(), 'alasan_buka'))));
        $this->assertSame($sebelum + 1, $this->jumlahNotif($terlapor, 3), 'N11 sekali ke terlapor');
        $this->assertSame(1, $this->jumlahNotif($this->pic, 4), 'N11 tembusan ke PIC');

        $lagi = $svc->jalankan($hariIni, false, $pelaku);
        $this->assertSame([0, 0, 0], [$lagi['diperiksa'], $lagi['dibuka'], $lagi['kasus']], 'idempoten');
        $this->assertSame($sebelum + 1, $this->jumlahNotif($terlapor, 3));
        $this->assertSame($keu + 1, $this->jumlahNotif($this->keuangan, 4), 'tanpa N11 ganda ke Biro Keuangan');
    }

    /**
     * CR-411 (asumsi 8 CR-410 diubah Sahisnu): N11 ke Biro Keuangan saat masa hukuman berakhir (`tgl_akhir` tercapai) untuk kasus
     * berdampak keuangan, terlepas dari ada/tidaknya blokir; sekali per kasus, aman dijalankan ulang.
     */
    public function testCr411N11BiroKeuanganSaatMasaBerakhirTanpaBlokirSekaliPerKasus(): void
    {
        [$id, $terlapor] = $this->keTahap7();
        (new AkunSistemIntegrasi($this->db))->siapkan();
        $pelaku  = (new AkunSistemIntegrasi($this->db))->id();
        $hariIni = $this->hariIni();
        $besok   = (new DateTimeImmutable($hariIni))->modify('+1 day')->format('Y-m-d');
        $this->db->table('dis_blokir')->where('id_kasus', $id)->delete();
        $this->db->table('dis_penyampaian')->where('id_kasus', $id)->update(['tgl_akhir' => $besok]);
        Services::resetSingle('authContext');
        $svc = new HarianDisiplin($this->db);
        $keu = $this->jumlahNotif($this->keuangan, 4);
        $n11 = $this->jumlahNotif($terlapor, 3);

        $this->assertSame(0, $svc->jalankan($hariIni, false, $pelaku)['keuangan'], 'masa belum berakhir');
        $this->db->table('dis_penyampaian')->where('id_kasus', $id)->update(['tgl_akhir' => $hariIni]);

        $kering = $svc->jalankan($hariIni, true, null);
        $this->assertSame([0, 1], [$kering['dibuka'], $kering['keuangan']]);
        $this->assertSame($keu, $this->jumlahNotif($this->keuangan, 4), 'dry-run tanpa N11');

        $hasil = $svc->jalankan($hariIni, false, $pelaku);
        $this->assertSame([0, 0, 1, 0], [$hasil['dibuka'], $hasil['kasus'], $hasil['keuangan'], $hasil['gagal']]);
        $this->assertSame($keu + 1, $this->jumlahNotif($this->keuangan, 4), 'N11 ke Biro Keuangan tanpa blokir');
        $this->assertSame($n11, $this->jumlahNotif($terlapor, 3), 'tanpa blokir yang dibuka: N11 terlapor tidak berubah');
        $this->assertSame(1, $this->db->table('audit_logs')->where('entity', HarianDisiplin::ENTITAS_N11_KEUANGAN)->where('entity_id', (string) $id)->countAllResults());

        $this->assertSame(0, $svc->jalankan($hariIni, false, $pelaku)['keuangan'], 'jalan ulang');
        $this->assertSame($keu + 1, $this->jumlahNotif($this->keuangan, 4), 'tanpa N11 ganda');

        // Tidak berdampak keuangan → tidak dikirim.
        [$id2] = $this->keTahap7();
        $this->db->table('dis_keputusan')->where('id_kasus', $id2)->update(['hk_berdampak_keuangan' => 0]);
        $this->db->table('dis_penyampaian')->where('id_kasus', $id2)->update(['tgl_akhir' => $hariIni]);
        $this->db->table('dis_blokir')->where('id_kasus', $id2)->delete();
        $this->assertSame(0, $svc->jalankan($hariIni, false, $pelaku)['keuangan']);
    }

    public function testCommandDisiplinHarianDryRunJalanNyataDanJalanUlangTanpaN11Ganda(): void
    {
        [$id, $terlapor] = $this->keTahap7();
        (new AkunSistemIntegrasi($this->db))->siapkan();
        $hariIni = $this->hariIni();
        $this->db->table('dis_blokir')->where('id_kasus', $id)->update(['akhir' => $hariIni]);
        Services::resetSingle('authContext');
        $n11 = $this->jumlahNotif($terlapor, 3);

        // --tanggal tidak sah, masa depan, dan lampau tanpa --dry-run ditolak tanpa menulis apa pun.
        $besok   = (new DateTimeImmutable($hariIni))->modify('+1 day')->format('Y-m-d');
        $kemarin = (new DateTimeImmutable($hariIni))->modify('-1 day')->format('Y-m-d');
        $this->assertSame(EXIT_USER_INPUT, $this->jalankanHarian(['tanggal' => '2026-13-45'])[0], 'format tidak sah');
        $this->assertSame(EXIT_USER_INPUT, $this->jalankanHarian(['tanggal' => $besok])[0], 'masa depan');
        $this->assertSame(EXIT_USER_INPUT, $this->jalankanHarian(['tanggal' => $kemarin])[0], 'lampau tanpa --dry-run');
        $this->assertSame(EXIT_USER_INPUT, $this->jalankanHarian(['tanggal' => null])[0], '--tanggal tanpa nilai');

        // --dry-run: hanya jumlah, tanpa menulis dan tanpa N11.
        [$kode, $keluaran] = $this->jalankanHarian(['dry-run' => null]);
        $this->assertSame(EXIT_SUCCESS, $kode);
        $this->assertStringContainsString('[dry-run]', $keluaran);
        $this->assertStringContainsString('akan dibuka 2 pada 1 kasus', $keluaran);
        $this->assertSame(2, $this->db->table('dis_blokir')->where('id_kasus', $id)->where('dibuka_at', null)->countAllResults(), 'dry-run tidak menulis');
        $this->assertSame($n11, $this->jumlahNotif($terlapor, 3), 'dry-run tanpa N11');

        // Jalan nyata: blokir dibuka, N11 sekali, keluaran tanpa NIP.
        [$kode, $keluaran] = $this->jalankanHarian([]);
        $this->assertSame(EXIT_SUCCESS, $kode);
        $this->assertStringContainsString('dibuka 2 pada 1 kasus, gagal 0 kasus', $keluaran);
        $this->assertStringNotContainsString($terlapor, $keluaran);
        $this->assertSame(0, $this->db->table('dis_blokir')->where('id_kasus', $id)->where('dibuka_at', null)->countAllResults());
        $this->assertSame($n11 + 1, $this->jumlahNotif($terlapor, 3), 'N11 sekali');

        // Jalan ulang: idempoten, tanpa N11 ganda.
        [$kode, $keluaran] = $this->jalankanHarian([]);
        $this->assertSame(EXIT_SUCCESS, $kode);
        $this->assertStringContainsString('dibuka 0 pada 0 kasus', $keluaran);
        $this->assertSame($n11 + 1, $this->jumlahNotif($terlapor, 3), 'tanpa N11 ganda');
    }

    // -------------------------------------------------------------------- Bantuan

    /**
     * @param array<int|string, string|null> $params
     *
     * @return array{0: int, 1: string}
     */
    private function jalankanHarian(array $params): array
    {
        $this->resetStreamFilterBuffer();
        $kode = (new DisiplinHarian(Services::logger(), Services::commands()))->run($params);

        return [$kode, $this->getStreamFilterBuffer()];
    }

    /**
     * Lampiran SK (kode 7) baris riwayat hukdis, termasuk path internal (hanya untuk test).
     *
     * @return list<array<string, mixed>>
     */
    private function lampiranSk(string $nip, int $idRiwayat): array
    {
        return $this->db->table('document_attachment')->where('NIP', $nip)->where('id_riwayat', 7)->where('id_entri', (string) $idRiwayat)
            ->orderBy('id_attachment', 'ASC')->get()->getResultArray();
    }

    /**
     * @param array<string, mixed> $in
     */
    private function jalankanKoreksi(int $id, array $in): void
    {
        $this->data($this->kirim('post', "kasus/{$id}/koreksi", $in));
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['cek_riwayat' => 1, 'cek_blokir' => 1, 'cek_keuangan' => 1]));
        $this->unggah($id, 'DK.1', ['nomor' => 'DK-UJI/01', 'tanggal' => $this->hariIni()])->assertStatus(201);
        $this->unggah($id, 'DK.2', [])->assertStatus(201);
    }

    private function selesaikanTahap7(int $id, string $terlapor): void
    {
        $this->petakan(self::PENURUNAN);
        $this->pangkat($terlapor);
        $this->assertSame(8, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 7]))['kasus']['tahap']);
    }

    private function periodeSeharusnya(int $id): string
    {
        return (string) $this->db->table('dis_eksekusi')->select('periode_seharusnya')->where('id_kasus', $id)->get()->getRow('periode_seharusnya');
    }

    private function tahap(int $id): int
    {
        return (int) $this->db->table('dis_kasus')->select('tahap')->where('id_kasus', $id)->get()->getRow('tahap');
    }

    /**
     * @param array<string, mixed> $in
     */
    private function ajukanUpaya(string $nip, int $id, array $in, bool $salinan, bool $tandaTerima): TestResponse
    {
        $files = [];
        $paths = [];

        foreach (['salinan_surat' => $salinan, 'tanda_terima' => $tandaTerima] as $kolom => $ada) {
            if (! $ada) {
                continue;
            }

            $path = (string) tempnam(sys_get_temp_dir(), 'dis');
            file_put_contents($path, self::PDF);
            $paths[]       = $path;
            $files[$kolom] = ['name' => $kolom . '.pdf', 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen(self::PDF)];
        }

        service('superglobals')->setFilesArray($files);

        try {
            return $this->asNip($nip)->post(self::URL . "saya/keputusan/{$id}/upaya-administratif", $in);
        } finally {
            service('superglobals')->setFilesArray([]);

            foreach ($paths as $p) {
                @unlink($p);
            }
        }
    }

    /**
     * @param array<string, mixed> $in
     */
    private function ajukanKoreksiData(string $nip, array $in, bool $bukti): TestResponse
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'dis');
        file_put_contents($path, self::PDF);
        service('superglobals')->setFilesArray($bukti ? ['bukti' => ['name' => 'bukti.pdf', 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen(self::PDF)]] : []);

        try {
            return $this->asNip($nip)->post(self::URL . 'saya/koreksi-data', $in);
        } finally {
            service('superglobals')->setFilesArray([]);
            @unlink($path);
        }
    }

    /** Akun role 1 (Super Admin) ber-NIP: bukan menu pegawai. */
    private function bukanPegawai(): string
    {
        $nip = $this->buatPegawai(['id_jenis_pegawai' => 1]);
        $this->buatAkunUntuk($nip, Role::SUPER_ADMIN);

        return $nip;
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function sebagai(string $nip, string $verb, string $path, ?array $body = null): TestResponse
    {
        $req = $this->asNip($nip);

        if ($body !== null) {
            $req = $req->withBodyFormat('json');
        }

        return $req->{$verb}(self::URL . $path, $body ?? []);
    }

    /**
     * Kasus sampai Tahap 6 fase `ba` (Tahap 1–5 lengkap).
     *
     * @return array{0: int, 1: string} [id kasus, NIP terlapor]
     */
    private function keTahap6(string $hasil): array
    {
        $terlapor = $this->buatPegawai(['nama' => 'Terlapor Uji', 'id_jenis_pegawai' => 1, 'status' => 1]);
        $id       = $this->keTahap5($terlapor);
        $in       = ['nomor' => 'KEP-UJI/01', 'tanggal' => $this->hariIni(), 'hasil' => $hasil];

        if ($hasil === 'terbukti') {
            $in['id_jenis_hukuman'] = $this->jenis('PNS', self::PENURUNAN);
        }

        $this->data($this->kirim('patch', "kasus/{$id}/isian", $in));
        $this->unggah($id, 'D5.1')->assertStatus(201);
        $this->assertSame(6, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 5]))['kasus']['tahap']);

        return [$id, $terlapor];
    }

    private function keMasaDari(int $id): void
    {
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['tgl_penyampaian' => $this->hariIni(), 'hadir' => true]));
        $this->unggah($id, 'D6.1')->assertStatus(201);
        $this->assertSame('masa', $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]))['isian']['penyampaian']['fase']);
    }

    /**
     * Tahap 7 (terbukti, tanpa pengajuan sesudah batas upaya digeser ke masa lalu).
     *
     * @return array{0: int, 1: string}
     */
    private function keTahap7(): array
    {
        [$id, $terlapor] = $this->keTahap6('terbukti');
        $this->keMasaDari($id);
        $kemarin = (new DateTimeImmutable($this->hariIni()))->modify('-1 day')->format('Y-m-d');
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

    private function jumlahNotif(string $nip, ?int $tipe = null, ?string $isiMemuat = null): int
    {
        $b = $this->db->table('inbox_msg m')->join('inbox i', 'i.id_inbox = m.id_inbox')->where('i.nip_penerima', $nip)->where('i.modul', 'disiplin');

        if ($tipe !== null) {
            $b->where('m.tipe', $tipe);
        }

        if ($isiMemuat !== null) {
            $b->like('m.isi', $isiMemuat);
        }

        return $b->countAllResults();
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function kirim(string $verb, string $path, ?array $body = null): TestResponse
    {
        return $this->sebagai($this->pic, $verb, $path, $body);
    }

    /**
     * @param array<string, mixed>|null $isi
     */
    private function unggah(int $id, string $kode, ?array $isi = null, ?string $konten = null, string $nama = 'dokumen.pdf'): TestResponse
    {
        $konten ??= self::PDF;
        $path = (string) tempnam(sys_get_temp_dir(), 'dis');
        file_put_contents($path, $konten);
        service('superglobals')->setFilesArray(['berkas' => ['name' => $nama, 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($konten)]]);

        try {
            return $this->asNip($this->pic)->post(self::URL . "kasus/{$id}/dokumen", ['kode' => $kode] + ($isi ?? ['nomor' => 'ND-UJI']));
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

    private function hariIni(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    }

    /** Nilai bawaan `Config\Disiplin::$wbsUrl` menurut deklarasi kelas (tanpa pengaruh env). */
    private static function wbsBawaan(): string
    {
        return (string) (new ReflectionProperty(Disiplin::class, 'wbsUrl'))->getDefaultValue();
    }
}
