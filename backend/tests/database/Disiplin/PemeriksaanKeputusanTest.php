<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Constants\Role;
use App\Libraries\Disiplin\HariKerjaDisiplin;
use App\Libraries\Disiplin\KasusDisiplin;
use App\Libraries\Disiplin\PemeriksaanKeputusan;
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
 * MAKE-506 — Pemeriksaan–Keputusan BE (PRD Disiplin v1.1 §7.5): AC-D05.1..AC-D05.10 dan DBV-504 lewat endpoint `kasus/{id}/isian`,
 * `kasus/{id}/selesaikan`, `kasus/{id}/dokumen`. Data uji sintetis (NIP fixture, nama "Uji"); tidak ada data kasus nyata.
 *
 * @internal
 */
final class PemeriksaanKeputusanTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    private const URL = 'api/v1/disiplin/';

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private const DOKUMEN_TAHAP_3 = ['D3.1', 'D3.2', 'D3.3', 'D3.4', 'D3.5'];

    private const PP = 'PP 94/2021';

    private const PERMEN = 'Permenparekraf 10/2024';

    protected $seed = MasterDataSeeder::class;

    private FakeStorageAdapter $storage;

    private string $pic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        $this->storage = new FakeStorageAdapter();
        Services::injectMock('storageAdapter', $this->storage);
        $nip       = $this->buatPegawai(['id_jenis_pegawai' => 1]);
        $akun      = $this->buatAkunUntuk($nip, Role::PEGAWAI);
        $this->pic = $nip;
        $this->db->table('dis_petugas')->insert(['id_pengguna' => $akun, 'peran' => 'pic', 'status' => 1]);
    }

    protected function tearDown(): void
    {
        service('superglobals')->setFilesArray([]);
        Services::resetSingle('storageAdapter');
        $this->clearAuthState();
        parent::tearDown();
    }

    // -------------------------------------------------------------------- Tahap 3 Pemeriksaan

    public function testAcD051TerbuktiTanpaKetentuan422(): void
    {
        $id = $this->keTahap3();
        $this->unggahSemua($id, self::DOKUMEN_TAHAP_3);

        $kosong = $this->data($this->kirim('get', "kasus/{$id}"));
        $this->assertContains('indikasi_pidana', $kosong['kelengkapan']['kurang']['isian'], 'K-42: indikasi pidana NULL = belum dijawab');
        $this->assertNull($kosong['isian']['pemeriksaan']['indikasi_pidana']);

        $this->data($this->kirim('patch', "kasus/{$id}/isian", $this->isianTahap3('terbukti')));
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 3]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['isian' => ['ketentuan'], 'dokumen' => []], $this->json($res)['errors']['kurang']);

        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['ketentuan' => [['peraturan' => 'UU Lain', 'pasal' => '1']]]), 422, null);
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['ketentuan' => [
            ['peraturan' => self::PP, 'pasal' => '5', 'huruf' => 'a'],
            ['peraturan' => self::PP, 'pasal' => '5', 'huruf' => 'A'],
        ]]), 422, null);
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['pola_pendukung' => [2, 14]]), 422, null);

        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['ketentuan' => [
            ['peraturan' => self::PP, 'pasal' => '5', 'huruf' => 'a'],
            ['peraturan' => self::PP, 'pasal' => '11', 'ayat' => '2', 'huruf' => 'e'],
            ['peraturan' => self::PP, 'pasal' => '14', 'huruf' => 'a'],
        ]]));
        $this->assertSame(
            'Pasal 5 huruf a, Pasal 11 ayat (2) huruf e dan Pasal 14 huruf a Peraturan Pemerintah Nomor 94 Tahun 2021',
            $data['isian']['pemeriksaan']['diktum_ketentuan'],
        );
        $this->assertSame(['Pasal 5 huruf a', 'Pasal 11 ayat (2) huruf e', 'Pasal 14 huruf a'], array_column($data['isian']['pemeriksaan']['ketentuan'], 'label'));

        $kasus = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 3]))['kasus'];
        $this->assertSame(4, $kasus['tahap']);
        $this->assertSame(3, $this->db->table('dis_ketentuan')->where('id_kasus', $id)->countAllResults());
        $this->assertSame(1, $this->db->table('dis_analisis')->where('id_kasus', $id)->countAllResults());
    }

    /** DBV-504 (K-43 butir 1): ketentuan dengan `angka` → label/diktum "… huruf … angka …"; angka ikut kunci butir ganda. */
    public function testKetentuanDenganAngkaDbv504(): void
    {
        $id = $this->keTahap3();

        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['ketentuan' => [['peraturan' => self::PP, 'pasal' => '4', 'huruf' => 'f', 'angka' => '2.1']]]), 422, null);
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['ketentuan' => [
            ['peraturan' => self::PP, 'pasal' => '4', 'huruf' => 'f', 'angka' => '2'],
            ['peraturan' => self::PP, 'pasal' => '4', 'huruf' => 'F', 'angka' => '2'],
        ]]), 422, null);

        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", $this->isianTahap3('terbukti') + ['ketentuan' => [
            ['peraturan' => self::PP, 'pasal' => '4', 'huruf' => 'f', 'angka' => '1'],
            ['peraturan' => self::PP, 'pasal' => '4', 'huruf' => 'f', 'angka' => '2'],
            ['peraturan' => self::PP, 'pasal' => '5', 'huruf' => 'a', 'angka' => ''],
        ]]))['isian']['pemeriksaan'];

        $this->assertSame(['Pasal 4 huruf f angka 1', 'Pasal 4 huruf f angka 2', 'Pasal 5 huruf a'], array_column($data['ketentuan'], 'label'));
        $this->assertSame(['1', '2', null], array_column($data['ketentuan'], 'angka'), 'angka kosong disimpan NULL');
        $this->assertSame(
            'Pasal 4 huruf f angka 1, Pasal 4 huruf f angka 2 dan Pasal 5 huruf a Peraturan Pemerintah Nomor 94 Tahun 2021',
            $data['diktum_ketentuan'],
        );
        $this->assertSame([null], array_unique(array_column($data['saran_ketentuan'], 'angka')), 'saran Tabel 1 tanpa angka');
        $this->assertSame(['1', '2', null], array_column($this->db->table('dis_ketentuan')->select('angka')->where('id_kasus', $id)->orderBy('urutan', 'ASC')->get()->getResultArray(), 'angka'));
    }

    public function testPolaPendukungSamaDenganPolaUtamaTidakKonsistenDanTidakTerbuktiTanpaKetentuan(): void
    {
        $id = $this->keTahap3();
        $this->unggahSemua($id, self::DOKUMEN_TAHAP_3);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", $this->isianTahap3('tidak_terbukti') + ['pola_pendukung' => ['2', 5, 5]]));
        $this->assertSame([2, 5], $this->data($this->kirim('get', "kasus/{$id}"))['isian']['pemeriksaan']['pola_pendukung']);

        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 3]);
        $this->harapGalat($res, 422, 'isian_tidak_konsisten');
        $this->assertSame(['pola_pendukung'], array_keys($this->json($res)['errors']));

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_pendukung' => [5]]));
        $this->assertSame(4, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 3]))['kasus']['tahap'], 'tidak terbukti tanpa ketentuan');
    }

    public function testAcD052SaranKetentuanPnsDanPppkBerbeda(): void
    {
        $pns  = $this->keTahap3();
        $pppk = $this->keTahap3($this->terlapor(6));

        foreach ([$pns, $pppk] as $id) {
            $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_utama' => 2]));
        }

        $saranPns = $this->data($this->kirim('get', "kasus/{$pns}"))['isian']['pemeriksaan'];
        $this->assertSame([[self::PP, 'Pasal 5 huruf a'], [self::PP, 'Pasal 14 huruf a']], $this->ringkasSaran($saranPns['saran_ketentuan']));
        $this->assertStringContainsString('Pasal 36 PP 94/2021', (string) $saranPns['catatan_tabel']);

        $this->data($this->kirim('patch', "kasus/{$pppk}/isian", ['ketentuan' => [['peraturan' => self::PERMEN, 'pasal' => '4', 'huruf' => 'a']]]));
        $saranPppk = $this->data($this->kirim('get', "kasus/{$pppk}"))['isian']['pemeriksaan'];
        $this->assertSame([[self::PERMEN, 'Pasal 4 huruf a']], $this->ringkasSaran($saranPppk['saran_ketentuan']), 'PPPK: hanya Pasal 5 → Permenparekraf Ps 4');
        $this->assertTrue($saranPppk['saran_ketentuan'][0]['dipilih']);
        $this->assertSame(
            'Pasal 4 huruf a Peraturan Menteri Pariwisata dan Ekonomi Kreatif/Kepala Badan Pariwisata dan Ekonomi Kreatif Nomor 10 Tahun 2024',
            $saranPppk['diktum_ketentuan'],
        );

        $this->data($this->kirim('patch', "kasus/{$pns}/isian", ['pola_utama' => 0]));
        $this->assertSame([], $this->data($this->kirim('get', "kasus/{$pns}"))['isian']['pemeriksaan']['saran_ketentuan'], 'pola 0 = tanpa saran');
    }

    /**
     * K-46 (DBV-505): pola utama "Di luar Tabel 1 (lainnya)" wajib uraian, keterkaitan otomatis `tidak_terkait` (pilihan lain
     * ditolak), tanpa saran Tabel 1; `tidak_terkait` hanya untuk pola 0; pindah pola mengosongkan uraian dan keterkaitan itu.
     */
    public function testPolaLainnyaTahap3(): void
    {
        $id = $this->keTahap3();
        $this->unggahSemua($id, self::DOKUMEN_TAHAP_3);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['ketentuan' => [['peraturan' => self::PP, 'pasal' => '3', 'huruf' => 'f']]] + $this->isianTahap3('terbukti')));

        $res = $this->kirim('patch', "kasus/{$id}/isian", ['keterkaitan' => 'tidak_terkait']);
        $res->assertStatus(422);
        $this->assertSame(['Kategori "Tidak terkait Tabel 1" hanya untuk pola "Di luar Tabel 1 (lainnya)".'], $this->json($res)['errors']['keterkaitan'] ?? null);

        $p = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_utama' => 0]))['isian']['pemeriksaan'];
        $this->assertSame([0, 'tidak_terkait', null, []], [$p['pola_utama'], $p['keterkaitan'], $p['pola_lainnya_uraian'], $p['saran_ketentuan']]);
        $this->assertCount(1, $p['ketentuan'], 'ketentuan manual tetap');

        $res = $this->kirim('patch', "kasus/{$id}/isian", ['keterkaitan' => 'kuat']);
        $res->assertStatus(422);
        $this->assertSame(['Pola "Di luar Tabel 1 (lainnya)" selalu berkategori "Tidak terkait Tabel 1".'], $this->json($res)['errors']['keterkaitan'] ?? null);

        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 3]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['pola_lainnya_uraian'], $this->json($res)['errors']['kurang']['isian']);

        $p = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_lainnya_uraian' => 'Uraian perbuatan uji']))['isian']['pemeriksaan'];
        $this->assertSame('Uraian perbuatan uji', $p['pola_lainnya_uraian']);

        $p = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_utama' => 2]))['isian']['pemeriksaan'];
        $this->assertSame([2, null, null], [$p['pola_utama'], $p['keterkaitan'], $p['pola_lainnya_uraian']], 'pindah pola mengosongkan');

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_utama' => 0, 'keterkaitan' => null, 'pola_lainnya_uraian' => 'Uraian perbuatan uji']));
        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 3]));
        $this->assertSame(4, $data['kasus']['tahap']);
        $this->assertSame(['tidak_terkait', 'Uraian perbuatan uji'], [$data['isian']['pemeriksaan']['keterkaitan'], $data['isian']['pemeriksaan']['pola_lainnya_uraian']]);
    }

    /**
     * CR-269 (K-53 butir 1, prototipe v31): pola utama "Di luar Tabel 1 (lainnya)" tanpa pola pendukung — memilih pola 0
     * mengosongkannya, mengirimnya saat pola 0 ditolak 422, dan baris lama yang masih berisi pola pendukung tertahan saat selesaikan.
     */
    public function testPolaLainnyaTanpaPolaPendukung(): void
    {
        $id    = $this->keTahap3();
        $pesan = ['Pola pendukung tidak berlaku untuk pola "Di luar Tabel 1 (lainnya)".'];
        $this->unggahSemua($id, self::DOKUMEN_TAHAP_3);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", $this->isianTahap3('tidak_terbukti') + ['pola_pendukung' => [3, 5]]));

        $p = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_utama' => 0]))['isian']['pemeriksaan'];
        $this->assertSame([0, []], [$p['pola_utama'], $p['pola_pendukung']], 'pola 0 mengosongkan pola pendukung');
        $this->assertNull($this->db->table('dis_pemeriksaan')->where('id_kasus', $id)->get()->getRowArray()['pola_pendukung']);

        $res = $this->kirim('patch', "kasus/{$id}/isian", ['pola_pendukung' => [4]]);
        $res->assertStatus(422);
        $this->assertSame($pesan, $this->json($res)['errors']['pola_pendukung'] ?? null);

        $res = $this->kirim('patch', "kasus/{$id}/isian", ['pola_utama' => 0, 'pola_pendukung' => [4]]);
        $res->assertStatus(422);
        $this->assertSame($pesan, $this->json($res)['errors']['pola_pendukung'] ?? null);

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_pendukung' => []]));
        $p = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_utama' => 2, 'pola_pendukung' => [4]]))['isian']['pemeriksaan'];
        $this->assertSame([2, [4]], [$p['pola_utama'], $p['pola_pendukung']], 'pola 1..13 tetap boleh berpola pendukung');

        // Baris lama (sebelum CR-269): pola 0 dengan pola pendukung → tertahan saat selesaikan.
        $this->db->table('dis_pemeriksaan')->where('id_kasus', $id)->update(['pola_utama' => 0, 'keterkaitan' => 'tidak_terkait', 'pola_lainnya_uraian' => 'Uraian uji']);
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 3]);
        $this->harapGalat($res, 422, 'isian_tidak_konsisten');
        $this->assertSame(['pola_pendukung'], array_keys($this->json($res)['errors']));

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_utama' => 0]));
        $this->assertSame(4, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 3]))['kasus']['tahap']);
    }

    public function testAcD053TanpaPemeriksaanTidakMewajibkanD33(): void
    {
        $id = $this->keTahap3();
        $this->unggahSemua($id, ['D3.1', 'D3.2', 'D3.4', 'D3.5']);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", $this->isianTahap3('tidak_terbukti')));
        $this->assertSame(['D3.3'], $this->data($this->kirim('get', "kasus/{$id}"))['kelengkapan']['kurang']['dokumen'], 'bap → D3.3 wajib');

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pelaksanaan' => 'tanpa']));
        $this->assertSame(4, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 3]))['kasus']['tahap']);
    }

    /**
     * K-43 (6b) + penyisiran 4 (CR-412): D2.2 dapat diganti selama Tahap 3 dengan alasan versi yang aktif; tanpa alasan/kode tidak
     * dikenal tetap 422; alasan selain K04 → peringatan Tahap 3 (hilang setelah versi K04); sesudah Tahap 3 tetap terkunci.
     */
    public function testSuratTugasDiTahap3SelainK04Peringatan(): void
    {
        $id = $this->keTahap3();
        $this->assertSame([], $this->data($this->kirim('get', "kasus/{$id}"))['kelengkapan']['peringatan'], 'versi 1 dari Tahap 2');
        $this->harapGalat($this->unggah($id, 'D2.2'), 422, null);
        $this->assertArrayHasKey('alasan_versi', $this->json($this->unggah($id, 'D2.2'))['errors']);
        $this->harapGalat($this->unggah($id, 'D2.2', ['alasan_versi' => 'K99']), 422, null);

        $this->unggah($id, 'D2.2', ['alasan_versi' => 'K02'])->assertStatus(201);
        $this->assertSame(
            [['kolom' => 'D2.2', 'pesan' => KasusDisiplin::PESAN_SURAT_TUGAS]],
            $this->data($this->kirim('get', "kasus/{$id}"))['kelengkapan']['peringatan'],
        );
        $this->unggah($id, 'D2.2', ['alasan_versi' => 'K04'])->assertStatus(201);
        $this->assertSame(3, $this->db->table('dis_dokumen')->where('id_kasus', $id)->where('kode', 'D2.2')->countAllResults());
        $this->assertSame([], $this->data($this->kirim('get', "kasus/{$id}"))['kelengkapan']['peringatan'], 'versi aktif K04');

        $this->keTahap4($id);
        $this->harapGalat($this->unggah($id, 'D2.2', ['alasan_versi' => 'K04']), 422, null);
    }

    // -------------------------------------------------------------------- Tahap 4 Analisis

    public function testAcD054Tahap4DapatDiselesaikanTanpaD41DanTanpaCatatan(): void
    {
        $id = $this->keTahap3();
        $this->keTahap4($id);

        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 4]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['isian' => ['usulan_tingkat', 'id_matriks'], 'dokumen' => []], $this->json($res)['errors']['kurang']);
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['usulan_tingkat' => 'teguran']), 422, null);

        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['usulan_tingkat' => 'tidak_terbukti', 'id_matriks' => $this->matriksPpk()]));
        $this->assertSame(['tidak_terbukti', 'Menteri Pariwisata (PPK)', true], [
            $data['isian']['analisis']['usulan_tingkat'],
            $data['isian']['analisis']['pejabat']['penetap'],
            $data['isian']['analisis']['pejabat']['sah'],
        ]);
        $this->assertNotNull($data['isian']['pemeriksaan'], 'ringkasan Tahap 3 tetap dikirim (hanya baca)');

        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 4]));
        $this->assertSame(5, $data['kasus']['tahap']);
        $this->assertSame(['Menteri Pariwisata (PPK)', 'Menteri Pariwisata selaku PPK (PP 79/2021 Ps 3 ayat 2)'], [
            $data['isian']['keputusan']['pejabat_penetap'],
            $data['isian']['keputusan']['pemutus_keberatan'],
        ]);
        $this->assertSame('ppk', $this->db->table('dis_keputusan')->select('level_penetap')->where('id_kasus', $id)->get()->getRow('level_penetap'), 'DBV-509: snapshot level penetap saat Tahap 5 dimulai');
        $this->assertSame(0, $this->db->table('dis_dokumen')->where('id_kasus', $id)->where('kode', 'D4.1')->countAllResults());
    }

    public function testAcD055PejabatDiLuarMatriksAktif422(): void
    {
        $contoh   = $this->matriks('Pejabat Contoh Uji', 'contoh', 1);
        $nonaktif = $this->matriks('Pejabat Nonaktif Uji', 'ditetapkan', 2);
        $sah      = $this->matriks('Pejabat Sah Uji', 'ditetapkan', 1);

        $id = $this->keTahap3();
        $this->keTahap4($id);

        foreach ([$contoh, $nonaktif, 999999, 'abc'] as $idMatriks) {
            $res = $this->kirim('patch', "kasus/{$id}/isian", ['id_matriks' => $idMatriks]);
            $this->harapGalat($res, 422, null);
            $this->assertSame(['id_matriks'], array_keys($this->json($res)['errors']), (string) $idMatriks);
        }

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['usulan_tingkat' => 'ringan', 'id_matriks' => $sah]));
        $this->db->table('dis_matriks_kewenangan')->where('id_matriks', $sah)->update(['status' => 2]);

        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 4]);
        $this->harapGalat($res, 422, 'isian_tidak_konsisten');
        $this->assertSame(['id_matriks'], array_keys($this->json($res)['errors']));
    }

    // -------------------------------------------------------------------- Tahap 5 Keputusan

    public function testAcD056JenisHukumanPppkUntukTerlaporPns422(): void
    {
        $id = $this->keTahap5();

        foreach ([$this->jenis('PPPK', 'Teguran tertulis'), $this->jenis('PNS', 'Pemotongan tunjangan kinerja 25% selama 6 bulan')] as $idJenis) {
            $res = $this->kirim('patch', "kasus/{$id}/isian", ['id_jenis_hukuman' => $idJenis]);
            $this->harapGalat($res, 422, null);
            $this->assertSame(['id_jenis_hukuman'], array_keys($this->json($res)['errors']), 'PPPK untuk PNS / kelompok ditunda nonaktif (K-11)');
        }

        $this->data($this->kirim('patch', "kasus/{$id}/isian", $this->isianTahap5() + ['id_jenis_hukuman' => $this->jenis('PNS', 'Teguran tertulis')]));
        $this->db->table('dis_jenis_hukuman')->where('id_jenis_hukuman', $this->jenis('PNS', 'Teguran tertulis'))->update(['status' => 2]);
        $this->unggah($id, 'D5.1');

        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 5]);
        $this->harapGalat($res, 422, 'isian_tidak_konsisten');
        $this->assertSame(['id_jenis_hukuman'], array_keys($this->json($res)['errors']));
    }

    public function testAcD057SnapshotTidakBerubahWalauMasterJenisDiubah(): void
    {
        $id     = $this->keTahap5();
        $idJ    = $this->jenis('PNS', 'Penurunan pangkat setingkat lebih rendah selama 1 tahun');
        $tahap5 = $this->data($this->kirim('get', "kasus/{$id}"));
        $this->assertStringStartsWith('Pasal 5 huruf a', (string) $tahap5['isian']['keputusan']['pelanggaran'], 'pelanggaran terisi awal dari diktum Tahap 3');

        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 5]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['isian' => ['nomor', 'tanggal', 'hasil'], 'dokumen' => ['D5.1']], $this->json($res)['errors']['kurang']);

        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['tanggal' => '2999-01-01']), 422, null);
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", $this->isianTahap5() + ['id_jenis_hukuman' => $idJ]));
        $this->assertSame('Gaji pokok mengikuti pangkat setingkat lebih rendah selama 12 bulan', $data['isian']['keputusan']['dampak_keuangan'], 'dampak keuangan terisi dari jenis');
        $this->unggah($id, 'D5.1');

        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 5]));
        $this->assertSame(6, $data['kasus']['tahap']);
        $this->assertSame('ba', $this->db->table('dis_penyampaian')->where('id_kasus', $id)->get()->getRow('fase'));

        $this->db->table('dis_jenis_hukuman')->where('id_jenis_hukuman', $idJ)->update(['nama' => 'Nama Diubah Uji', 'dasar' => 'Dasar Diubah Uji', 'masa_bulan' => 6, 'berdampak_keuangan' => 0]);
        $hukuman = $this->data($this->kirim('get', "kasus/{$id}"))['isian']['keputusan']['hukuman'];
        $this->assertSame(['Penurunan pangkat setingkat lebih rendah selama 1 tahun', 'PNS', 'sedang', 12, true, 'keberatan'], [
            $hukuman['nama'],
            $hukuman['untuk'],
            $hukuman['tingkat'],
            $hukuman['masa_bulan'],
            $hukuman['berdampak_keuangan'],
            $hukuman['upaya'],
        ]);

        // MAKE-508: Tahap 6 tersedia; fase `ba` tanpa isian → belum lengkap.
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 6]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['isian' => ['tgl_penyampaian', 'hadir'], 'dokumen' => ['D6.1']], $this->json($res)['errors']['kurang']);
    }

    /**
     * CR-410 (butir E, [P v31 t=5]): isian per kasus "Berdampak keuangan? Ya/Tidak" — terisi awal dari jenis, dapat diubah PIC
     * (tercatat di audit), teks dampak wajib bila Ya; pilihan PIC masuk snapshot `hk_berdampak_keuangan` saat Tahap 5 selesai.
     */
    public function testCr410BerdampakKeuanganPerKasusTahap5(): void
    {
        // Jenis berdampak (Penurunan pangkat) → Ya + teks dari jenis; PIC ubah ke Tidak → teks "Tidak ada", tercatat di audit.
        $id   = $this->keTahap5();
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", $this->isianTahap5() + ['id_jenis_hukuman' => $this->jenis('PNS', 'Penurunan pangkat setingkat lebih rendah selama 1 tahun')]));
        $this->assertSame(['ya', 'Gaji pokok mengikuti pangkat setingkat lebih rendah selama 12 bulan'], [$data['isian']['keputusan']['berdampak_keuangan'], $data['isian']['keputusan']['dampak_keuangan']]);
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['berdampak_keuangan' => 'mungkin']), 422, null);

        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['berdampak_keuangan' => 'tidak']));
        $this->assertSame(['tidak', 'Tidak ada'], [$data['isian']['keputusan']['berdampak_keuangan'], $data['isian']['keputusan']['dampak_keuangan']]);
        $audit = $this->db->table('audit_logs')->where('entity', 'dis_keputusan')->where('entity_id', (string) $id)->orderBy('id_log', 'DESC')->get()->getRowArray();
        $this->assertIsArray($audit);
        $this->assertSame(0, (int) (json_decode((string) $audit['after_json'], true)['hk_berdampak_keuangan'] ?? -1), 'perubahan PIC tercatat di audit');

        // Ya lagi → teks dampak dari jenis kembali; selesaikan dengan Tidak → snapshot mengikuti pilihan PIC, bukan jenis.
        $data = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['berdampak_keuangan' => 'ya']));
        $this->assertSame('Gaji pokok mengikuti pangkat setingkat lebih rendah selama 12 bulan', $data['isian']['keputusan']['dampak_keuangan']);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['berdampak_keuangan' => false]));
        $this->unggah($id, 'D5.1');
        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 5]));
        $this->assertSame(6, $data['kasus']['tahap']);
        $this->assertFalse($data['isian']['keputusan']['hukuman']['berdampak_keuangan'], 'snapshot = pilihan PIC');
        $this->assertSame(0, (int) $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRow('hk_berdampak_keuangan'));

        // Jenis tanpa dampak (Teguran tertulis) + PIC pilih Ya → teks dampak wajib (kurang), lalu diisi → snapshot berdampak.
        $teguran = $this->keTahap5();
        $data    = $this->data($this->kirim('patch', "kasus/{$teguran}/isian", $this->isianTahap5() + ['id_jenis_hukuman' => $this->jenis('PNS', 'Teguran tertulis')]));
        $this->assertSame(['tidak', 'Tidak ada'], [$data['isian']['keputusan']['berdampak_keuangan'], $data['isian']['keputusan']['dampak_keuangan']]);
        $data = $this->data($this->kirim('patch', "kasus/{$teguran}/isian", ['berdampak_keuangan' => 'ya']));
        $this->assertNull($data['isian']['keputusan']['dampak_keuangan'], 'jenis tanpa uraian dampak → kosong, wajib diisi');
        $this->assertContains('dampak_keuangan', $data['kelengkapan']['kurang']['isian']);
        $data = $this->data($this->kirim('patch', "kasus/{$teguran}/isian", ['dampak_keuangan' => 'Tunjangan kinerja disesuaikan (uji)']));
        $this->assertNotContains('dampak_keuangan', $data['kelengkapan']['kurang']['isian']);
        $this->unggah($teguran, 'D5.1');
        $data = $this->data($this->kirim('post', "kasus/{$teguran}/selesaikan", ['tahap' => 5]));
        $this->assertTrue($data['isian']['keputusan']['hukuman']['berdampak_keuangan']);

        // Belum dijawab (dikosongkan) → kurang `berdampak_keuangan`.
        $kosong = $this->keTahap5();
        $this->data($this->kirim('patch', "kasus/{$kosong}/isian", $this->isianTahap5() + ['id_jenis_hukuman' => $this->jenis('PNS', 'Teguran tertulis')]));
        $data = $this->data($this->kirim('patch', "kasus/{$kosong}/isian", ['berdampak_keuangan' => null]));
        $this->assertContains('berdampak_keuangan', $data['kelengkapan']['kurang']['isian']);
    }

    public function testAcD058TenggatTahap5DihitungDariP02(): void
    {
        $this->db->table('dis_parameter')->where('kode', 'P02')->update(['nilai' => 7]);
        $id = $this->keTahap5();

        $kasus = $this->data($this->kirim('get', "kasus/{$id}"))['kasus'];
        $this->assertSame(HariKerjaDisiplin::kalenderTambah($this->hariIni(), 7), $kasus['batas_tahap'], 'Tahap 5 = P02');
        $this->assertIsInt($kasus['sisa_hari_kerja']);

        $log = $this->db->table('dis_tahap_log')->where('id_kasus', $id)->where('jenis', 'tahap')->orderBy('id_tahap_log', 'ASC')->get()->getResultArray();
        $this->assertSame(['10', '10', '7'], array_map(static fn (array $r): string => (string) $r['batas_hari'], array_slice($log, 2)), 'Tahap 3, 4 = P08; Tahap 5 = P02');
        $this->assertNotNull($log[3]['selesai'], 'Tahap 4 ditutup');
        $this->assertNull($log[4]['selesai'], 'Tahap 5 terbuka');
    }

    /**
     * DBV-504 (K-43 butir 6a): penandatangan sebenarnya Tahap 5 (Plt/Plh) opsional; bila salah satu diisi pasangannya wajib;
     * snapshot pejabat penetap tetap.
     */
    public function testPenandatanganSebenarnyaTahap5Dbv504(): void
    {
        $id      = $this->keTahap5();
        $penetap = $this->data($this->kirim('get', "kasus/{$id}"))['isian']['keputusan']['pejabat_penetap'];

        $res = $this->kirim('patch', "kasus/{$id}/isian", ['penandatangan_sebagai' => 'pj', 'penandatangan' => str_repeat('a', 151)]);
        $this->harapGalat($res, 422, null);
        $this->assertEqualsCanonicalizing(['penandatangan', 'penandatangan_sebagai'], array_keys($this->json($res)['errors']));

        $this->data($this->kirim('patch', "kasus/{$id}/isian", $this->isianTahap5() + ['id_jenis_hukuman' => $this->jenis('PNS', 'Teguran lisan'), 'penandatangan_sebagai' => 'plt']));
        $this->unggah($id, 'D5.1');
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 5]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['isian' => ['penandatangan'], 'dokumen' => []], $this->json($res)['errors']['kurang']);

        $keputusan = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['penandatangan' => 'Pejabat Pelaksana Tugas Uji']))['isian']['keputusan'];
        $this->assertSame(['Pejabat Pelaksana Tugas Uji', 'plt', $penetap], [$keputusan['penandatangan'], $keputusan['penandatangan_sebagai'], $keputusan['pejabat_penetap']]);

        $this->assertSame(6, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 5]))['kasus']['tahap']);
        $this->assertSame(['Pejabat Pelaksana Tugas Uji', 'plt'], array_values($this->db->table('dis_keputusan')->select('penandatangan, penandatangan_sebagai')->where('id_kasus', $id)->get()->getRowArray()));
    }

    /**
     * K-44 (diputuskan Sahisnu 28-12-2026, CR-409; semula CR-265 AC-D05.11): Plt/Plh + hukuman sedang/berat bukan lagi 422, tetapi
     * peringatan `kelengkapan.peringatan` di kolom `penandatangan_sebagai` (SE Kepala BKN Nomor 1/SE/I/2021) yang tidak menahan
     * selesaikan. Ringan, tidak terbukti, atau tanpa penandatangan sebenarnya → tanpa peringatan.
     */
    public function testAcD0511PltPlhSedangBeratPeringatanTidakMenahan(): void
    {
        $plt = ['penandatangan' => 'Pejabat Pelaksana Tugas Uji', 'penandatangan_sebagai' => 'plt'];
        $plh = ['penandatangan' => 'Pejabat Pelaksana Harian Uji', 'penandatangan_sebagai' => 'plh'];

        $kasus = function (array $isian): array {
            $id = $this->keTahap5();
            $this->unggah($id, 'D5.1');

            return [$id, $this->data($this->kirim('patch', "kasus/{$id}/isian", $isian))];
        };

        [$ringan, $d] = $kasus($this->isianTahap5() + $plt + ['id_jenis_hukuman' => $this->jenis('PNS', 'Teguran lisan')]);
        $this->assertSame([], $d['kelengkapan']['peringatan'], 'plt + terbukti + ringan: tanpa peringatan');
        $this->assertSame(6, $this->data($this->kirim('post', "kasus/{$ringan}/selesaikan", ['tahap' => 5]))['kasus']['tahap'], 'plt + terbukti + ringan');
        $this->assertNull($this->db->table('dis_tahap_log')->where('id_kasus', $ringan)->where('tahap', 5)->get()->getRow()->catatan, 'tanpa peringatan → tanpa catatan');

        foreach ([
            'plh + terbukti + sedang' => $plh + ['id_jenis_hukuman' => $this->jenis('PNS', 'Penundaan kenaikan gaji berkala selama 1 tahun')],
            'plt + terbukti + berat'  => $plt + ['id_jenis_hukuman' => $this->jenis('PNS', 'Penurunan jabatan setingkat lebih rendah selama 12 bulan')],
        ] as $kasusUji => $isian) {
            [$id, $d] = $kasus($this->isianTahap5() + $isian);
            $this->assertSame(
                [['kolom' => 'penandatangan_sebagai', 'pesan' => PemeriksaanKeputusan::PESAN_PLT]],
                $d['kelengkapan']['peringatan'],
                $kasusUji,
            );
            $this->assertSame([], $d['kelengkapan']['galat'], "{$kasusUji}: bukan galat");
            $this->assertSame(
                'Menurut SE Kepala BKN Nomor 1/SE/I/2021, Plt/Plh hanya berwenang menjatuhkan hukuman disiplin tingkat ringan.',
                PemeriksaanKeputusan::PESAN_PLT,
            );
            $this->assertSame(6, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 5]))['kasus']['tahap'], "{$kasusUji}: tetap dapat diselesaikan");

            // CR-412 (asumsi 4 CR-409): peringatan aktif saat diselesaikan tercatat di log tahap + entri audit "Penyelesaian tahap".
            $log = $this->db->table('dis_tahap_log')->where('id_kasus', $id)->where('jenis', 'tahap')->where('tahap', 5)->get()->getRowArray();
            $this->assertSame('Diselesaikan dengan peringatan: ' . PemeriksaanKeputusan::PESAN_PLT, $log['catatan'], $kasusUji);
            $audit = $this->db->table('audit_logs')->where('entity', 'dis_tahap_log')->where('entity_id', (string) $log['id_tahap_log'])
                ->orderBy('id_log', 'DESC')->get()->getRowArray();
            $this->assertStringContainsString(PemeriksaanKeputusan::PESAN_PLT, (string) json_decode((string) $audit['after_json'], true)['catatan'], $kasusUji);
            $this->assertSame(
                ['Diselesaikan dengan peringatan: ' . PemeriksaanKeputusan::PESAN_PLT],
                array_column(array_filter($this->data($this->kirim('get', "kasus/{$id}/riwayat"))['tahap'], static fn (array $r): bool => $r['tahap'] === 5), 'catatan'),
                "{$kasusUji}: tab Riwayat",
            );
        }

        [$tidak, $d] = $kasus(['nomor' => 'KEP-UJI/02', 'tanggal' => $this->hariIni(), 'hasil' => 'tidak_terbukti'] + $plt);
        $this->assertSame([], $d['kelengkapan']['peringatan'], 'plt + tidak terbukti');
        $this->assertSame(6, $this->data($this->kirim('post', "kasus/{$tidak}/selesaikan", ['tahap' => 5]))['kasus']['tahap'], 'plt + tidak terbukti');

        [$tanpa, $d] = $kasus($this->isianTahap5() + ['id_jenis_hukuman' => $this->jenis('PNS', 'Penurunan jabatan setingkat lebih rendah selama 12 bulan')]);
        $this->assertSame([], $d['kelengkapan']['peringatan'], 'tanpa penandatangan + berat');

        // CR-412 (K-58 butir J, DBV-512): pejabat definitif lain → tanpa peringatan SE BKN, tersimpan, tetap berpasangan.
        $definitif = ['penandatangan' => 'Pejabat Definitif Lain Uji', 'penandatangan_sebagai' => 'definitif'];
        [$def, $d] = $kasus($this->isianTahap5() + $definitif + ['id_jenis_hukuman' => $this->jenis('PNS', 'Penurunan jabatan setingkat lebih rendah selama 12 bulan')]);
        $this->assertSame([], $d['kelengkapan']['peringatan'], 'definitif + berat: tanpa peringatan');
        $this->assertSame('definitif', $d['isian']['keputusan']['penandatangan_sebagai']);
        $this->assertSame(6, $this->data($this->kirim('post', "kasus/{$def}/selesaikan", ['tahap' => 5]))['kasus']['tahap'], 'definitif + berat');
        $this->assertSame('definitif', $this->db->table('dis_keputusan')->where('id_kasus', $def)->get()->getRow()->penandatangan_sebagai);
        $this->assertSame(6, $this->data($this->kirim('post', "kasus/{$tanpa}/selesaikan", ['tahap' => 5]))['kasus']['tahap'], 'tanpa penandatangan + berat');
    }

    public function testAcD059ItikadBurukTahap5HanyaTidakTerbuktiDenganPelaporTeridentifikasi(): void
    {
        $tidak = array_merge($this->isianTahap5(), ['hasil' => 'tidak_terbukti', 'itikad_buruk' => 1]);

        $anonim = $this->keTahap5();
        $this->unggah($anonim, 'D5.1');
        $this->data($this->kirim('patch', "kasus/{$anonim}/isian", $tidak + ['itikad_buruk_catatan' => 'Dasar penilaian (uji).']));
        $res = $this->kirim('post', "kasus/{$anonim}/selesaikan", ['tahap' => 5]);
        $this->harapGalat($res, 422, 'isian_tidak_konsisten');
        $this->assertSame(['itikad_buruk'], array_keys($this->json($res)['errors']));

        $manual = $this->keTahap5($this->terlapor(), [
            'pelapor_jenis'  => 'manual',
            'pelapor_nama'   => 'Pelapor Uji',
            'pelapor_kontak' => 'kontak-uji',
            'asal_bukti'     => null,
        ]);
        $this->unggah($manual, 'D5.1');
        $this->data($this->kirim('patch', "kasus/{$manual}/isian", $this->isianTahap5() + ['itikad_buruk' => 1, 'id_jenis_hukuman' => $this->jenis('PNS', 'Teguran lisan')]));
        $res = $this->kirim('post', "kasus/{$manual}/selesaikan", ['tahap' => 5]);
        $this->harapGalat($res, 422, 'isian_tidak_konsisten');
        $this->assertSame(['itikad_buruk'], array_keys($this->json($res)['errors']), 'hasil terbukti → ditolak');

        $this->data($this->kirim('patch', "kasus/{$manual}/isian", ['hasil' => 'tidak_terbukti']));
        $res = $this->kirim('post', "kasus/{$manual}/selesaikan", ['tahap' => 5]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['itikad_buruk_catatan'], $this->json($res)['errors']['kurang']['isian']);

        $this->data($this->kirim('patch', "kasus/{$manual}/isian", ['itikad_buruk_catatan' => 'Laporan berulang tanpa dasar (uji).']));
        $data = $this->data($this->kirim('post', "kasus/{$manual}/selesaikan", ['tahap' => 5]));
        $this->assertSame([6, true], [$data['kasus']['tahap'], $data['kasus']['itikad_buruk']]);
        $this->assertSame([null, null, null, null], [
            $data['isian']['keputusan']['id_jenis_hukuman'],
            $data['isian']['keputusan']['hukuman'],
            $data['isian']['keputusan']['pelanggaran'],
            $data['isian']['keputusan']['dampak_keuangan'],
        ], 'tidak terbukti: isian hukuman dikosongkan');
        $this->assertNotNull($data['isian']['keputusan']['diputus_pada']);
    }

    public function testSelesaikanTahap3DenganTahapBerbeda409(): void
    {
        $id = $this->keTahap3();
        $this->harapGalat($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]), 409, 'tahap_berubah');
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['tahap' => 4, 'pelaksanaan' => 'bap']), 409, 'tahap_berubah');
    }

    // -------------------------------------------------------------------- Bantuan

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

    /**
     * @param array<string, string> $field
     */
    private function unggah(int $id, string $kode, array $field = []): TestResponse
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'dis');
        file_put_contents($path, self::PDF);
        service('superglobals')->setFilesArray(['berkas' => ['name' => 'dokumen.pdf', 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen(self::PDF)]]);

        try {
            return $this->asNip($this->pic)->post(self::URL . "kasus/{$id}/dokumen", array_merge(['kode' => $kode, 'nomor' => 'ND-UJI'], $field));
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

    /**
     * @param list<array<string, mixed>> $saran
     *
     * @return list<array{0: mixed, 1: mixed}>
     */
    private function ringkasSaran(array $saran): array
    {
        return array_map(static fn (array $s): array => [$s['peraturan'], $s['label']], $saran);
    }

    /**
     * @return array<string, mixed>
     */
    private function isianTahap3(string $rekomendasi): array
    {
        return [
            'pelaksanaan'     => 'bap',
            'indikasi_pidana' => 'tidak',
            'pola_utama'      => 2,
            'keterkaitan'     => 'kuat',
            'rekomendasi'     => $rekomendasi,
            'dampak'          => 'unit',
            'hal_memberatkan' => 'Hal memberatkan (uji).',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function isianTahap5(): array
    {
        return ['nomor' => 'KEP-UJI/01', 'tanggal' => $this->hariIni(), 'hasil' => 'terbukti'];
    }

    /**
     * Kasus sampai Tahap 3 (Tahap 1–2 lengkap, verifikasi `lanjut`).
     *
     * @param array<string, mixed> $registrasi kolom registrasi tambahan/pengganti
     */
    private function keTahap3(?string $nipTerlapor = null, array $registrasi = []): int
    {
        $in = array_merge([
            'sumber'        => 3,
            'nomor_sumber'  => 'ND-UJI-01',
            'tgl_diterima'  => '2026-01-05',
            'pelapor_jenis' => 'anonim',
            'asal_bukti'    => 'Surat tanpa nama (uji)',
            'nip_terlapor'  => $nipTerlapor ?? $this->terlapor(),
            'uraian'        => 'Uraian dugaan pelanggaran (uji).',
        ], $registrasi);
        $id = $this->data($this->kirim('post', 'kasus', $in))['kasus']['id'];
        $this->unggahSemua($id, ['D1.2', 'D1.3']);
        $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 1]));
        $this->unggahSemua($id, ['D2.1', 'D2.2']);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['hasil' => 'lanjut', 'kewenangan' => 'tim', 'benturan' => 'tidak']));
        $this->assertSame(3, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]))['kasus']['tahap']);

        return $id;
    }

    /** Tahap 3 lengkap (terbukti, ketentuan PP 94/2021 Ps 5 a) → Tahap 4. */
    private function keTahap4(int $id): void
    {
        $this->unggahSemua($id, self::DOKUMEN_TAHAP_3);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", $this->isianTahap3('terbukti') + ['ketentuan' => [['peraturan' => self::PP, 'pasal' => '5', 'huruf' => 'a']]]));
        $this->assertSame(4, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 3]))['kasus']['tahap']);
    }

    /**
     * @param array<string, mixed> $registrasi
     */
    private function keTahap5(?string $nipTerlapor = null, array $registrasi = []): int
    {
        $id = $this->keTahap3($nipTerlapor, $registrasi);
        $this->keTahap4($id);
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['usulan_tingkat' => 'sedang', 'id_matriks' => $this->matriksPpk()]));
        $this->assertSame(5, $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 4]))['kasus']['tahap']);

        return $id;
    }

    private function matriksPpk(): int
    {
        return (int) $this->db->table('dis_matriks_kewenangan')->where('penetap', 'Menteri Pariwisata (PPK)')->get()->getRow('id_matriks');
    }

    private function matriks(string $penetap, string $penetapan, int $status): int
    {
        $this->db->table('dis_matriks_kewenangan')->insert([
            'penetap'   => $penetap,
            'level'     => 'jptm',
            'pemutus'   => 'Pemutus keberatan (uji)',
            'penetapan' => $penetapan,
            'status'    => $status,
        ]);

        return (int) $this->db->insertID();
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
