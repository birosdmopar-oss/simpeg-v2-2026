<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Constants\Role;
use App\Libraries\Disiplin\HariKerjaDisiplin;
use App\Libraries\Disiplin\RegistrasiKasus;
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
 * MAKE-504 — Registrasi & Verifikasi BE (PRD Disiplin v1.1 §7.3): AC-D03.1..AC-D03.11 lewat endpoint `tugas`, `kasus*`.
 * Data uji sintetis (NIP fixture, nama "Uji"); tidak ada data kasus nyata.
 *
 * @internal
 */
final class KasusDisiplinTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    private const URL = 'api/v1/disiplin/';

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private const TGL = '2026-01-05';

    protected $seed = MasterDataSeeder::class;

    private FakeStorageAdapter $storage;

    private string $pic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        $this->storage = new FakeStorageAdapter();
        Services::injectMock('storageAdapter', $this->storage);
        [$this->pic] = $this->petugas('pic');
    }

    protected function tearDown(): void
    {
        service('superglobals')->setFilesArray([]);
        Services::resetSingle('storageAdapter');
        $this->clearAuthState();
        parent::tearDown();
    }

    // -------------------------------------------------------------------- Tahap 1 Registrasi

    public function testAcD031RegistrasiTanpaIsianWajib422PerKolom(): void
    {
        $res = $this->kirim('post', 'kasus', []);
        $res->assertStatus(422);
        $this->assertSame(['nip_terlapor', 'pelapor_jenis', 'sumber', 'tgl_diterima', 'uraian'], $this->kunciErrors($res));

        $terlapor = $this->terlapor();
        $galat    = [
            'asal_bukti'   => [['pelapor_jenis' => 'anonim', 'asal_bukti' => ''], 'Asal-usul bukti wajib diisi untuk pelapor anonim.'],
            'tgl_diterima' => [['tgl_diterima' => '2999-01-01'], 'Tanggal informasi diterima tidak boleh melewati hari ini.'],
            'uraian'       => [['uraian' => str_repeat('u', 2001)], 'Uraian maksimal 2.000 karakter.'],
            'sumber'       => [['sumber' => 8], 'Sumber informasi tidak valid.'],
            'pelapor_nama' => [['pelapor_jenis' => 'manual'], 'Nama pelapor wajib diisi.'],
            'nip_pelapor'  => [['pelapor_jenis' => 'pegawai', 'nip_pelapor' => $terlapor], 'Pelapor tidak boleh sama dengan terlapor.'],
        ];

        foreach ($galat as $field => [$ubah, $pesan]) {
            $res = $this->kirim('post', 'kasus', array_merge($this->isianRegistrasi($terlapor), $ubah));
            $res->assertStatus(422);
            $this->assertSame([$pesan], $this->json($res)['errors'][$field] ?? null, $field);
        }

        $this->assertSame(0, $this->db->table('dis_kasus')->countAllResults());
    }

    /** AC-D03.2; CR-412 (K-58 butir K): pegawai tidak aktif (status 2) diterima dengan peringatan, yang dihapus (10) ditolak. */
    public function testAcD032TerlaporBukanPnsPppkAtauDihapusDitolak(): void
    {
        foreach (['PTT' => $this->terlapor(2), 'dihapus' => $this->terlapor(1, 10), 'tanpa jenis' => $this->buatPegawai()] as $kasus => $nip) {
            $res = $this->kirim('post', 'kasus', $this->isianRegistrasi($nip));
            $res->assertStatus(422);
            $this->assertSame([RegistrasiKasus::PESAN_TERLAPOR], $this->json($res)['errors']['nip_terlapor'] ?? null, $kasus);
        }

        $data = $this->data($this->kirim('post', 'kasus', $this->isianRegistrasi($this->terlapor(1, 2))));
        $this->assertSame([['kolom' => 'nip_terlapor', 'pesan' => RegistrasiKasus::PESAN_TERLAPOR_TIDAK_AKTIF]], $data['kelengkapan']['peringatan']);
        $this->assertFalse($data['pemeriksaan_otomatis']['terlapor_terdaftar'], 'status saat ini tetap dilaporkan');
        // Peringatan hanya di Tahap 1 dan dihitung dari status saat ini.
        $this->db->table('pegawai')->where('nip', $data['kasus']['terlapor']['nip'])->update(['status' => 1]);
        $this->assertSame([], $this->data($this->kirim('get', "kasus/{$data['kasus']['id']}"))['kelengkapan']['peringatan']);
    }

    public function testAcD033NomorKasusTerbentukDiTahap1DenganSnapshotDanPeringatan(): void
    {
        $nip = $this->terlapor(6);
        $res = $this->kirim('post', 'kasus', $this->isianRegistrasi($nip));
        $res->assertStatus(201);
        $kasus = $this->data($res)['kasus'];
        $tahun = substr($this->hariIni(), 0, 4);

        $this->assertMatchesRegularExpression("/^DT-{$tahun}-\\d{4}\\z/", $kasus['nomor']);
        $this->assertSame([1, 'berjalan', 'disiplin', 'normal'], [$kasus['tahap'], $kasus['keadaan'], $kasus['jalur'], $kasus['mode']]);
        $this->assertSame($this->hariIni(), $kasus['tahap_mulai']);
        $this->assertSame(HariKerjaDisiplin::kalenderTambah($this->hariIni(), 10), $kasus['batas_tahap'], 'P08 = 10 HK');
        $this->assertSame(['PPPK', 'pusat', 'Terlapor Uji'], [$kasus['terlapor']['jenis_asn'], $kasus['terlapor']['penempatan'], $kasus['terlapor']['nama']]);
        $this->assertNotNull($kasus['terlapor']['jabatan']);
        $this->assertSame(['isian' => [], 'dokumen' => ['D1.2', 'D1.3']], $this->data($res)['kelengkapan']['kurang']);

        $log = $this->db->table('dis_tahap_log')->where('id_kasus', $kasus['id'])->get()->getResultArray();
        $this->assertCount(1, $log);
        $this->assertSame(['tahap', '1', null, '10'], [$log[0]['jenis'], (string) $log[0]['tahap'], $log[0]['selesai'], (string) $log[0]['batas_hari']]);

        // Kasus aktif lain atas terlapor yang sama = peringatan, bukan penghalang.
        $kedua = $this->data($this->kirim('post', 'kasus', $this->isianRegistrasi($nip)));
        $this->assertSame([['id' => $kasus['id'], 'nomor' => $kasus['nomor'], 'tahap' => 1]], $kedua['pemeriksaan_otomatis']['kasus_aktif_lain']);
        $this->assertTrue($kedua['pemeriksaan_otomatis']['terlapor_terdaftar']);
        $this->assertSame((int) substr($kasus['nomor'], -4) + 1, (int) substr($kedua['kasus']['nomor'], -4));
    }

    /** K-30: atasan langsung tidak jatuh ke terlapor yang memegang jabatan eselon itu sendiri (mis. Kasubbag). */
    public function testAtasanLangsungMelewatiJabatanTerlaporSendiri(): void
    {
        $kasubbag = $this->buatJabatan()['id_jabatan'];
        $kabag    = $this->buatJabatan()['id_jabatan'];
        $this->buatPegawai(['nama' => 'Kabag Uji', 'id_jenis_pegawai' => 1], ['id_jabatan' => $kabag]);
        $nip = $this->buatPegawai(['nama' => 'Kasubbag Uji', 'id_jenis_pegawai' => 1], [
            'id_jabatan'     => $kasubbag,
            'id_atasan_es_1' => null,
            'id_atasan_es_2' => null,
            'id_atasan_es_3' => $kabag,
            'id_atasan_es_4' => $kasubbag,
            'atasan_es_3'    => 'Kepala Bagian Uji',
            'atasan_es_4'    => 'Kepala Subbagian Uji',
        ]);

        $kasus = $this->data($this->kirim('post', 'kasus', $this->isianRegistrasi($nip)))['kasus'];
        $this->assertSame('Kabag Uji', $kasus['terlapor']['nama_atasan']);

        // Jabatan eselon di atasnya kosong (tidak dipegang pegawai aktif) → nama jabatannya, tetap bukan jabatan terlapor.
        $this->db->table('pegawai_mutasi_jabatan')->where('id_jabatan', $kabag)->where('nip !=', $nip)->update(['id_jabatan' => $this->buatJabatan()['id_jabatan']]);
        $kasus = $this->data($this->kirim('post', 'kasus', $this->isianRegistrasi($nip)))['kasus'];
        $this->assertSame('Kepala Bagian Uji', $kasus['terlapor']['nama_atasan']);
    }

    /** K-34 (CR-228): pangkat terlapor dari riwayat KP Disetujui terakhir, bukan pengajuan berstatus Menunggu. */
    public function testPangkatTerlaporDariRiwayatDisetujuiBukanPengajuanMenunggu(): void
    {
        $nip = $this->terlapor(1);
        $this->db->table('riwayat_kp')->insert(['nip' => $nip, 'tmtsk' => '2018-04-01', 'id_jenis_kp' => 3, 'id_pangkat' => 13, 'status' => 1]);
        $this->db->table('pegawai_kp')->insert([
            'nip'           => $nip,
            'id_riwayat_kp' => (int) $this->db->insertID(),
            'tmtsk'         => '2018-04-01',
            'tgl_sk'        => '2018-04-01',
            'jenis_kp'      => 'Reguler',
            'id_jenis_kp'   => 3,
            'id_pangkat'    => 13,
            'gol'           => 'III',
            'ruang'         => 'a',
            'gol_ruang'     => 'III/a',
            'pangkat'       => 'Penata Muda',
        ]);
        // Pengajuan KP yang masih Menunggu (status 0) tidak boleh dipakai.
        $this->db->table('riwayat_kp')->insert(['nip' => $nip, 'tmtsk' => '2022-04-01', 'id_jenis_kp' => 3, 'id_pangkat' => 14, 'status' => 0]);

        $kasus = $this->data($this->kirim('post', 'kasus', $this->isianRegistrasi($nip)))['kasus'];
        $this->assertSame('Penata Muda (III/a)', $kasus['terlapor']['pangkat_gol']);
    }

    public function testIsianTahap1DapatDiubahDanTerlaporBaruDisnapshot(): void
    {
        $id   = $this->registrasi();
        $baru = $this->terlapor(1, 1, 'Terlapor Pengganti Uji');
        $res  = $this->kirim('patch', "kasus/{$id}/isian", ['tahap' => 1, 'uraian' => 'Uraian diperbarui', 'nip_terlapor' => $baru]);
        $data = $this->data($res)['kasus'];
        $this->assertSame(['Uraian diperbarui', $baru, 'Terlapor Pengganti Uji', 'PNS'], [$data['uraian'], $data['terlapor']['nip'], $data['terlapor']['nama'], $data['terlapor']['jenis_asn']]);

        $res = $this->kirim('patch', "kasus/{$id}/isian", ['uraian' => '']);
        $this->assertSame(['Uraian wajib diisi.'], $this->json($res)['errors']['uraian'] ?? null);
    }

    public function testAcD034SelesaikanTahap1TanpaDokumenWajib(): void
    {
        $id  = $this->registrasi();
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 1]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['isian' => [], 'dokumen' => ['D1.2', 'D1.3']], $this->json($res)['errors']['kurang']);

        $this->unggah($id, 'D1.2');
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 1]);
        $this->assertSame(['isian' => [], 'dokumen' => ['D1.3']], $this->json($res)['errors']['kurang']);

        $this->unggah($id, 'D1.3');
        $kasus = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 1]));
        $this->assertSame(2, $kasus['kasus']['tahap']);
        $this->assertNull($kasus['isian']['verifikasi']['benturan'], 'K-29: benturan belum dijawab, tanpa nilai bawaan');
        $this->assertSame(['isian' => ['hasil', 'kewenangan', 'benturan'], 'dokumen' => ['D2.1']], $kasus['kelengkapan']['kurang']);

        $log = $this->db->table('dis_tahap_log')->where('id_kasus', $id)->orderBy('id_tahap_log')->get()->getResultArray();
        $this->assertSame([[1, $this->hariIni(), 0], [2, null, null]], array_map(static fn (array $r): array => [(int) $r['tahap'], $r['selesai'], $r['hari_kerja'] === null ? null : (int) $r['hari_kerja']], $log));
    }

    // -------------------------------------------------------------------- Tahap 2 Verifikasi

    public function testAcD035KonsistensiTahap2YangSalahDitolak(): void
    {
        $id = $this->keTahap2();
        $this->unggah($id, 'D2.1');
        $this->unggah($id, 'D2.3');

        $tidakKonsisten = [
            'kewenangan'     => ['hasil' => 'lanjut', 'kewenangan' => 'instansi'],
            'hasil'          => ['hasil' => 'alihkan', 'kewenangan' => 'tim', 'kode_alasan' => 'A01', 'tujuan_pengalihan' => 'Instansi Uji'],
            'kode_alasan'    => ['hasil' => 'hentikan', 'kewenangan' => 'tim', 'kode_alasan' => 'A01'],
            'id_kasus_induk' => ['hasil' => 'gabung', 'kewenangan' => 'tim', 'kode_alasan' => 'G01', 'id_kasus_induk' => $this->kasusSelesai()],
            'itikad_buruk'   => ['hasil' => 'lanjut', 'kewenangan' => 'tim', 'itikad_buruk' => 1],
        ];

        foreach ($tidakKonsisten as $field => $isian) {
            $this->kosongkanIsian($id);
            $this->data($this->kirim('patch', "kasus/{$id}/isian", $isian));
            $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]);
            $this->harapGalat($res, 422, 'isian_tidak_konsisten');
            $this->assertArrayHasKey($field, $this->json($res)['errors'], $field);
        }

        $kurang = [
            'tujuan_pengalihan' => ['hasil' => 'alihkan', 'kewenangan' => 'instansi', 'kode_alasan' => 'A01'],
            'kode_alasan'       => ['hasil' => 'hentikan', 'kewenangan' => 'tim'],
            'id_kasus_induk'    => ['hasil' => 'gabung', 'kewenangan' => 'tim', 'kode_alasan' => 'G01'],
            'benturan_pihak'    => ['hasil' => 'hentikan', 'kewenangan' => 'tim', 'kode_alasan' => 'H01', 'benturan' => 'ada'],
            'benturan'          => ['hasil' => 'hentikan', 'kewenangan' => 'tim', 'kode_alasan' => 'H01', 'benturan' => null],
        ];

        foreach ($kurang as $field => $isian) {
            $this->kosongkanIsian($id);
            $this->data($this->kirim('patch', "kasus/{$id}/isian", $isian));
            $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]);
            $this->harapGalat($res, 422, 'tahap_belum_lengkap');
            $this->assertContains($field, $this->json($res)['errors']['kurang']['isian'], $field);
        }

        // Format ditolak saat simpan isian.
        $format = [
            'jalur'          => [['jalur' => 'kode_etik'], 'Jalur Kode Etik belum tersedia (menunggu arahan pimpinan).'],
            'hasil'          => [['hasil' => 'tunda'], 'Hasil verifikasi tidak valid.'],
            'id_kasus_induk' => [['id_kasus_induk' => $id], 'Kasus induk harus kasus aktif lain.'],
            'kode_alasan'    => [['kode_alasan' => 'K02'], 'Kode alasan tidak tersedia.'],
            'pola_perkiraan' => [['pola_perkiraan' => 14], 'Pola perbuatan tidak valid.'],
        ];

        foreach ($format as $field => [$isian, $pesan]) {
            $res = $this->kirim('patch', "kasus/{$id}/isian", $isian);
            $res->assertStatus(422);
            $this->assertSame([$pesan], $this->json($res)['errors'][$field] ?? null, $field);
        }

        $this->assertSame(2, $this->data($this->kirim('get', "kasus/{$id}"))['kasus']['tahap']);
    }

    public function testAcD036DokumenWajibMengikutiHasil(): void
    {
        $id = $this->keTahap2();
        $this->unggah($id, 'D2.1');

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['hasil' => 'lanjut', 'kewenangan' => 'tim', 'pola_perkiraan' => 2, 'benturan' => 'tidak']));
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['isian' => [], 'dokumen' => ['D2.2']], $this->json($res)['errors']['kurang']);

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['hasil' => 'hentikan', 'kode_alasan' => 'H01']));
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]);
        $this->assertSame(['isian' => [], 'dokumen' => ['D2.3']], $this->json($res)['errors']['kurang']);
    }

    /**
     * K-31: penanda itikad buruk di Tahap 2 hanya untuk hasil hentikan; pelapor manual bernama boleh, anonim tidak. K-43: "Bukti
     * dan dasar penilaian" wajib, sama dengan Tahap 5.
     */
    public function testItikadBurukHentikanUntukPelaporManualBukanAnonim(): void
    {
        $isian = ['hasil' => 'hentikan', 'kewenangan' => 'tim', 'kode_alasan' => 'H01', 'benturan' => 'tidak', 'itikad_buruk' => 1];

        $anonim = $this->keTahap2();
        $this->unggah($anonim, 'D2.1');
        $this->unggah($anonim, 'D2.3');
        $this->data($this->kirim('patch', "kasus/{$anonim}/isian", $isian));
        $res = $this->kirim('post', "kasus/{$anonim}/selesaikan", ['tahap' => 2]);
        $this->harapGalat($res, 422, 'isian_tidak_konsisten');
        $this->assertArrayHasKey('itikad_buruk', $this->json($res)['errors']);

        $manual = $this->keTahap2(array_merge($this->isianRegistrasi($this->terlapor()), [
            'pelapor_jenis'  => 'manual',
            'pelapor_nama'   => 'Pelapor Uji',
            'pelapor_kontak' => 'kontak-uji',
            'asal_bukti'     => null,
        ]));
        $this->unggah($manual, 'D2.1');
        $this->unggah($manual, 'D2.3');
        $this->data($this->kirim('patch', "kasus/{$manual}/isian", $isian));
        $res = $this->kirim('post', "kasus/{$manual}/selesaikan", ['tahap' => 2]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['isian' => ['itikad_buruk_catatan'], 'dokumen' => []], $this->json($res)['errors']['kurang'], 'K-43: dasar penilaian wajib');

        $this->data($this->kirim('patch', "kasus/{$manual}/isian", ['itikad_buruk_catatan' => 'Laporan berulang tanpa dasar (uji).']));
        $kasus = $this->data($this->kirim('post', "kasus/{$manual}/selesaikan", ['tahap' => 2]))['kasus'];
        $this->assertSame('tidak_dilanjutkan', $kasus['keadaan']);
        $this->assertSame('1', (string) $this->db->table('dis_kasus')->select('itikad_buruk')->where('id_kasus', $manual)->get()->getRow()->itikad_buruk);
    }

    /**
     * K-46 (DBV-505): perkiraan pola "Di luar Tabel 1 (lainnya)" wajib uraian perbuatan ≤ 200 karakter; uraian hanya untuk pola 0;
     * ganti pola mengosongkan uraian.
     */
    public function testPolaLainnyaTahap2WajibUraian(): void
    {
        $id = $this->keTahap2();
        $this->unggah($id, 'D2.1');
        $this->unggah($id, 'D2.2');

        $ref = $this->data($this->kirim('get', 'referensi'));
        $this->assertSame('Di luar Tabel 1 (lainnya)', array_column($ref['pola'], 'label', 'kode')[0]);

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['hasil' => 'lanjut', 'kewenangan' => 'tim', 'pola_perkiraan' => 0, 'benturan' => 'tidak']));
        $res = $this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]);
        $this->harapGalat($res, 422, 'tahap_belum_lengkap');
        $this->assertSame(['isian' => ['pola_lainnya_uraian'], 'dokumen' => []], $this->json($res)['errors']['kurang']);

        $res = $this->kirim('patch', "kasus/{$id}/isian", ['pola_lainnya_uraian' => str_repeat('a', 201)]);
        $res->assertStatus(422);
        $this->assertSame(['Uraian perbuatan maksimal 200 karakter.'], $this->json($res)['errors']['pola_lainnya_uraian'] ?? null);

        $res = $this->kirim('patch', "kasus/{$id}/isian", ['pola_perkiraan' => 3, 'pola_lainnya_uraian' => 'Uraian uji']);
        $res->assertStatus(422);
        $this->assertSame(['Uraian perbuatan hanya diisi untuk pola "Di luar Tabel 1 (lainnya)".'], $this->json($res)['errors']['pola_lainnya_uraian'] ?? null);

        $uraian = '  Memakai kendaraan dinas untuk keperluan pribadi (uji).  ';
        $v      = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_lainnya_uraian' => $uraian]))['isian']['verifikasi'];
        $this->assertSame([0, trim($uraian)], [$v['pola_perkiraan'], $v['pola_lainnya_uraian']], 'dirapikan');

        $v = $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_perkiraan' => 4]))['isian']['verifikasi'];
        $this->assertSame([4, null], [$v['pola_perkiraan'], $v['pola_lainnya_uraian']], 'ganti pola mengosongkan uraian');

        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['pola_perkiraan' => 0, 'pola_lainnya_uraian' => str_repeat('é', 200)]));
        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]));
        $this->assertSame(3, $data['kasus']['tahap']);
        $this->assertSame(str_repeat('é', 200), $data['isian']['verifikasi']['pola_lainnya_uraian'], '200 karakter multibyte');
    }

    public function testLanjutMembawaKasusKeTahap3(): void
    {
        $id = $this->keTahap2();
        $this->unggah($id, 'D2.1');
        $this->unggah($id, 'D2.2');
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['hasil' => 'lanjut', 'kewenangan' => 'atasan', 'kode_alasan' => 'H01', 'benturan' => 'tidak']));

        $data = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]));
        $this->assertSame([3, 'berjalan', null], [$data['kasus']['tahap'], $data['kasus']['keadaan'], $data['kasus']['nomor_arsip']]);
        $this->assertNull($data['isian']['verifikasi']['kode_alasan'], 'kode alasan tidak berlaku untuk lanjut');
        $this->assertSame(1, $this->db->table('dis_pemeriksaan')->where('id_kasus', $id)->countAllResults());
        $this->assertNotNull($data['isian']['pemeriksaan'], 'isian Tahap 3 tersedia (MAKE-506)');
    }

    public function testAcD037HasilSelainLanjutMenjadiTidakDilanjutkanDenganNomorArsip(): void
    {
        $induk = $this->registrasi();
        $id    = $this->keTahap2();
        $this->unggah($id, 'D2.1');
        $this->unggah($id, 'D2.3');
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['hasil' => 'gabung', 'kewenangan' => 'tim', 'kode_alasan' => 'G01', 'id_kasus_induk' => $induk, 'benturan' => 'tidak']));

        $data  = $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]));
        $kasus = $data['kasus'];
        $this->assertSame(['tidak_dilanjutkan', 2, null], [$kasus['keadaan'], $kasus['tahap'], $kasus['batas_tahap']]);
        $this->assertSame('ARS-DIS-' . substr($kasus['nomor'], 3), $kasus['nomor_arsip']);
        $this->assertSame($induk, $kasus['kasus_induk']['id']);
        $this->assertNull($data['kelengkapan']);
        $this->assertSame([$id], array_column($this->data($this->kirim('get', "kasus/{$induk}"))['kasus']['kasus_tergabung'], 'id'));
        $this->assertSame(1, $this->db->table('dis_tahap_log')->where('id_kasus', $id)->where('jenis', 'tidak_lanjut')->where('catatan', 'gabung: G01')->countAllResults());

        // Kasus tidak dilanjutkan tidak menerima dokumen baru.
        $this->harapGalat($this->unggah($id, 'D2.1', ['alasan_versi' => 'K02']), 422, 'kasus_tidak_berjalan');
    }

    public function testAcD038BukaKembali(): void
    {
        $id = $this->keTahap2();
        $this->harapGalat($this->kirim('post', "kasus/{$id}/buka-kembali", ['alasan' => 'Uji']), 422, 'bukan_tidak_dilanjutkan');

        $this->unggah($id, 'D2.1');
        $this->unggah($id, 'D2.3');
        $this->data($this->kirim('patch', "kasus/{$id}/isian", ['hasil' => 'hentikan', 'kewenangan' => 'tim', 'kode_alasan' => 'H01', 'benturan' => 'tidak']));
        $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]));
        $dokumenSebelum = $this->db->table('dis_dokumen')->where('id_kasus', $id)->countAllResults();

        $res = $this->kirim('post', "kasus/{$id}/buka-kembali", ['alasan' => '']);
        $this->assertSame(['Alasan buka kembali wajib diisi.'], $this->json($res)['errors']['alasan'] ?? null);

        $data = $this->data($this->kirim('post', "kasus/{$id}/buka-kembali", ['alasan' => 'Bukti baru diterima (uji)']));
        $this->assertSame([2, 'berjalan', null, 'disiplin'], [$data['kasus']['tahap'], $data['kasus']['keadaan'], $data['kasus']['nomor_arsip'], $data['kasus']['jalur']]);
        $this->assertSame([null, null, null], [$data['isian']['verifikasi']['hasil'], $data['isian']['verifikasi']['kewenangan'], $data['isian']['verifikasi']['kode_alasan']]);
        $this->assertSame($dokumenSebelum, $this->db->table('dis_dokumen')->where('id_kasus', $id)->countAllResults(), 'versi dokumen lama utuh');
        $this->assertSame(['D1.2', 'D1.3', 'D2.1', 'D2.3'], array_column($data['dokumen'], 'kode'));
        $this->assertNull($data['isian']['verifikasi']['benturan'], 'K-29: pernyataan benturan ikut dikosongkan');
        $this->assertSame(['isian' => ['hasil', 'kewenangan', 'benturan'], 'dokumen' => []], $data['kelengkapan']['kurang'], 'D2.1 lama tetap terhitung');
        $this->assertSame(1, $this->db->table('dis_tahap_log')->where('id_kasus', $id)->where('jenis', 'buka_kembali')->where('catatan', 'Bukti baru diterima (uji)')->countAllResults());
    }

    public function testAcD039SelesaikanDenganTahapBerbeda409(): void
    {
        $id = $this->registrasi();
        $this->harapGalat($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 2]), 409, 'tahap_berubah');
        $this->harapGalat($this->kirim('patch', "kasus/{$id}/isian", ['tahap' => 2, 'uraian' => 'x']), 409, 'tahap_berubah');
        $this->assertSame(['Tahap tidak valid.'], $this->json($this->kirim('post', "kasus/{$id}/selesaikan", []))['errors']['tahap'] ?? null);
    }

    // -------------------------------------------------------------------- Biro Keuangan dan pelapor

    public function testAcD0310BiroKeuanganTidakMelihatTahap1Sampai5DanDtoTerbatas(): void
    {
        [$nipKeu] = $this->petugas('keuangan');
        $awal     = $this->registrasi();
        $this->unggah($awal, 'D1.2');

        $this->harapGalat($this->asNip($nipKeu)->get(self::URL . "kasus/{$awal}"), 404, null);
        $this->harapGalat($this->asNip($nipKeu)->get(self::URL . 'tugas'), 403, 'bukan_petugas_aktif');
        $this->assertSame([], $this->data($this->asNip($nipKeu)->get(self::URL . 'kasus'))['items']);

        $id = $this->registrasi();
        $this->unggah($id, 'D1.2');
        $this->db->table('dis_kasus')->where('id_kasus', $id)->update(['tahap' => 6]);
        $this->db->table('dis_keputusan')->insert(['id_kasus' => $id, 'hk_berdampak_keuangan' => 1]);

        $data = $this->data($this->asNip($nipKeu)->get(self::URL . "kasus/{$id}"));
        $this->assertSame(['dokumen', 'kasus', 'keputusan'], $this->kunci($data), 'CR-270: + ringkasan keputusan Biro Keuangan');
        $this->assertSame(['dampak_keuangan', 'hukuman', 'nomor', 'periode_potongan', 'tanggal', 'tgl_akhir', 'tgl_efektif'], $this->kunci($data['keputusan']));
        $this->assertSame(['dibatalkan', 'id', 'keadaan', 'mode', 'nomor', 'nomor_arsip', 'tahap', 'terlapor'], $this->kunci($data['kasus']));
        $this->assertSame([], $data['dokumen'], 'dokumen tahap 1–4 tidak dikirim');
        $this->assertSame([$id], array_column($this->data($this->asNip($nipKeu)->get(self::URL . 'kasus'))['items'], 'id'));

        $idDok = (int) $this->db->table('dis_dokumen')->where('id_kasus', $id)->get()->getRow('id_dokumen');
        $this->harapGalat($this->asNip($nipKeu)->get(self::URL . "kasus/{$id}/dokumen/{$idDok}/berkas"), 404, null);
        $this->harapGalat($this->asNip($nipKeu)->get(self::URL . "kasus/{$id}/pelapor"), 403, 'bukan_petugas_aktif');
    }

    public function testAcD0311PelaporTanpaNipDanIdentitasHanyaLewatEndpointBeraudit(): void
    {
        $nip    = $this->terlapor();
        $nipLap = $this->buatPegawai(['nama' => 'Pelapor Pegawai Uji']);
        $manual = $this->data($this->kirim('post', 'kasus', array_merge($this->isianRegistrasi($nip), [
            'pelapor_jenis'  => 'manual',
            'nip_pelapor'    => $nipLap,
            'pelapor_nama'   => 'Pelapor Rahasia Uji',
            'pelapor_kontak' => '0800-uji',
        ])))['kasus']['id'];
        $anonim = $this->data($this->kirim('post', 'kasus', array_merge($this->isianRegistrasi($nip), [
            'pelapor_jenis' => 'anonim',
            'nip_pelapor'   => $nipLap,
            'pelapor_nama'  => 'Pelapor Rahasia Uji',
        ])))['kasus']['id'];
        $pegawai = $this->data($this->kirim('post', 'kasus', array_merge($this->isianRegistrasi($nip), ['pelapor_jenis' => 'pegawai', 'nip_pelapor' => $nipLap])))['kasus']['id'];

        $rows = array_column($this->db->table('dis_kasus')->select('id_kasus, nip_pelapor, pelapor_nama, pelapor_kontak')->get()->getResultArray(), null, 'id_kasus');
        $this->assertSame([null, 'Pelapor Rahasia Uji', '0800-uji'], [$rows[$manual]['nip_pelapor'], $rows[$manual]['pelapor_nama'], $rows[$manual]['pelapor_kontak']]);
        $this->assertSame([null, null, null], [$rows[$anonim]['nip_pelapor'], $rows[$anonim]['pelapor_nama'], $rows[$anonim]['pelapor_kontak']]);
        $this->assertSame([$nipLap, null], [$rows[$pegawai]['nip_pelapor'], $rows[$pegawai]['pelapor_nama']]);

        foreach (['saya', "kasus/{$manual}", 'kasus', 'tugas', "kasus/{$pegawai}"] as $path) {
            $json = (string) $this->kirim('get', $path)->getJSON();
            $this->assertStringNotContainsString('Pelapor Rahasia Uji', $json, $path);
            $this->assertStringNotContainsString('Pelapor Pegawai Uji', $json, $path);
            $this->assertStringNotContainsString('0800-uji', $json, $path);
        }

        $this->assertStringNotContainsString('Pelapor Rahasia Uji', (string) $this->db->table('audit_logs')->select('after_json')->where('entity', 'dis_kasus')->where('entity_id', $manual)->get()->getRow('after_json'));
        $this->assertSame(['jenis' => 'manual', 'nip' => null, 'nama' => 'Pelapor Rahasia Uji', 'kontak' => '0800-uji'], $this->data($this->kirim('get', "kasus/{$manual}/pelapor")));
        $this->assertSame('Pelapor Pegawai Uji', $this->data($this->kirim('get', "kasus/{$pegawai}/pelapor"))['nama']);
        $this->assertSame(2, $this->db->table('audit_logs')->where('entity', 'dis_kasus_pelapor')->countAllResults(), 'setiap pembukaan identitas dicatat');
    }

    // -------------------------------------------------------------------- dokumen, daftar, tugas, riwayat, akses

    public function testUnggahDanUnduhDokumen(): void
    {
        $id = $this->registrasi();
        $this->harapGalat($this->unggah($id, 'D3.1'), 422, null);
        $dok = $this->data($this->unggah($id, 'D1.2'));
        $this->assertSame(['D1.2', 1], [$dok['kode'], $dok['versi']]);
        $this->assertArrayNotHasKey('path', $dok);

        Services::resetSingle('response');
        $res = $this->asNip($this->pic)->get(self::URL . "kasus/{$id}/dokumen/{$dok['id']}/berkas");
        $res->assertStatus(200);
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment; filename="dokumen.pdf"', $res->response()->getHeaderLine('Content-Disposition'));
        $this->assertSame('private, no-store', $res->response()->getHeaderLine('Cache-Control'));
        $this->assertSame(self::PDF, $res->response()->getBody());
        $this->assertSame(1, $this->db->table('audit_logs')->where('entity', 'dis_dokumen_unduh')->where('entity_id', $dok['id'])->countAllResults());

        $lain = $this->registrasi();
        $this->harapGalat($this->kirim('get', "kasus/{$lain}/dokumen/{$dok['id']}/berkas"), 404, null);
    }

    /**
     * CR-268 (K-48, AC-D03.12): KPI "Mendekati tenggat" = kasus berjalan dengan sisa 0..2 hari kerja; lewat, sisa 3 HK, dan kasus
     * tidak berjalan tidak dihitung. Tanggal tak berhari kerja sesudah hari kerja ke-2 tetap bersisa 2 HK.
     */
    public function testCr268KpiMendekatiTenggat(): void
    {
        $hariIni    = $this->hariIni();
        $hk2        = HariKerjaDisiplin::kalenderTambah($hariIni, 2);
        $hk3        = HariKerjaDisiplin::kalenderTambah($hariIni, 3);
        $kemarin    = (new DateTimeImmutable($hariIni))->modify('-1 day')->format('Y-m-d');
        $sebelumHk3 = (new DateTimeImmutable($hk3))->modify('-1 day')->format('Y-m-d');
        $batas      = [
            'hari_ini' => $hariIni,
            'hk2'      => $hk2,
            'hk3'      => $hk3,
            'lewat'    => $kemarin,
            'selesai'  => $hariIni,
        ];
        $id = [];

        foreach ($batas as $kunci => $tgl) {
            $id[$kunci] = $this->registrasi();
            $this->db->table('dis_kasus')->where('id_kasus', $id[$kunci])->update(['batas_tahap' => $tgl]);
        }

        $this->db->table('dis_kasus')->where('id_kasus', $id['selesai'])->update(['keadaan' => 'selesai']);

        $tugas = $this->data($this->kirim('get', 'tugas'));
        $this->assertSame(2, $tugas['kpi']['mendekati_tenggat'], 'sisa 0 dan 2 HK dihitung; 3 HK, lewat, selesai tidak');
        $this->assertSame(1, $tugas['kpi']['lewat_tenggat']);
        $sisa = array_column($tugas['items'], 'sisa_hari_kerja', 'id');
        $this->assertSame([0, 2, 3], [$sisa[$id['hari_ini']], $sisa[$id['hk2']], $sisa[$id['hk3']]], 'sama dengan sisa_hari_kerja');

        if ($sebelumHk3 > $hk2) {
            // Libur/akhir pekan sesudah hari kerja ke-2: masih bersisa 2 HK.
            $this->db->table('dis_kasus')->where('id_kasus', $id['hk3'])->update(['batas_tahap' => $sebelumHk3]);
            $this->assertSame(3, $this->data($this->kirim('get', 'tugas'))['kpi']['mendekati_tenggat']);
        }
    }

    public function testDaftarTugasDanRiwayat(): void
    {
        $a = $this->registrasi();
        $b = $this->registrasi();
        $this->db->table('dis_kasus')->where('id_kasus', $a)->update(['batas_tahap' => '2026-01-05']);

        $tugas = $this->data($this->kirim('get', 'tugas'));
        $this->assertSame(['perlu_ditindak' => 2, 'lewat_tenggat' => 1, 'mendekati_tenggat' => 0, 'koreksi_data' => 0], $tugas['kpi']);
        $this->assertSame([$a, $b], array_column($tugas['items'], 'id'), 'urut tenggat');
        $this->assertGreaterThan(0, $tugas['items'][0]['lewat_hari']);
        $this->assertNull($tugas['items'][0]['sisa_hari_kerja'], 'lewat tenggat: tanpa sisa');
        $this->assertSame(0, $tugas['items'][1]['lewat_hari']);
        $this->assertSame(10, $tugas['items'][1]['sisa_hari_kerja'], 'CR-262: sisa = P08 hari kerja sejak hari ini');
        $this->assertSame(10, $this->data($this->kirim('get', "kasus/{$b}"))['kasus']['sisa_hari_kerja']);
        $this->assertSame(2, $this->data($this->kirim('get', 'saya'))['jumlah_tugas'], 'badge = KPI');

        $this->assertSame([$a], array_column($this->data($this->kirim('get', 'kasus?saring=lewat'))['items'], 'id'));
        $this->assertSame([$b, $a], array_column($this->data($this->kirim('get', 'kasus?tahap=1'))['items'], 'id'));
        $nomor = $this->data($this->kirim('get', "kasus/{$b}"))['kasus']['nomor'];
        $this->assertSame([$b], array_column($this->data($this->kirim('get', 'kasus?q=' . $nomor))['items'], 'id'));
        $this->assertSame([], $this->data($this->kirim('get', 'kasus?saring=tidak'))['items']);
        $this->harapGalat($this->kirim('get', 'kasus?saring=x'), 422, null);

        $this->unggah($b, 'D1.2');
        $riwayat = $this->data($this->kirim('get', "kasus/{$b}/riwayat"));
        $this->assertSame([['tahap', 1]], array_map(static fn (array $r): array => [$r['jenis'], $r['tahap']], $riwayat['tahap']));
        $this->assertSame(['D1.2'], array_column($riwayat['dokumen'], 'kode'));
    }

    public function testEndpointKasusMenolakBukanPetugas(): void
    {
        $id  = $this->registrasi();
        $nip = $this->buatPegawai();
        $this->buatAkunUntuk($nip, Role::PEGAWAI);

        foreach (['tugas', 'kasus', "kasus/{$id}", "kasus/{$id}/riwayat", "kasus/{$id}/pelapor"] as $path) {
            $this->harapGalat($this->asNip($nip)->get(self::URL . $path), 403, 'bukan_petugas_aktif');
        }

        $this->harapGalat($this->asNip($nip)->withBodyFormat('json')->post(self::URL . 'kasus', $this->isianRegistrasi($this->terlapor())), 403, 'bukan_petugas_aktif');
        $this->asRole(Role::SUPER_ADMIN)->get(self::URL . 'kasus')->assertStatus(403);
        $this->harapGalat($this->kirim('get', 'kasus/999999'), 404, null);
    }

    // ------------------------------------------------------------------------------------------------------------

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
     * Unggah berkas PDF lewat endpoint multipart.
     *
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

    private function harapGalat(TestResponse $res, int $status, ?string $kode): void
    {
        $res->assertStatus($status);
        $this->assertSame($kode, $this->json($res)['code'] ?? null, (string) $res->getJSON());
    }

    /**
     * @return list<string>
     */
    private function kunciErrors(TestResponse $res): array
    {
        return $this->kunci((array) ($this->json($res)['errors'] ?? []));
    }

    /**
     * @param array<mixed> $a
     *
     * @return list<string>
     */
    private function kunci(array $a): array
    {
        $k = array_map('strval', array_keys($a));
        sort($k);

        return $k;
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
     * @return array<string, mixed>
     */
    private function isianRegistrasi(string $nipTerlapor): array
    {
        return [
            'sumber'        => 3,
            'nomor_sumber'  => 'ND-UJI-01',
            'tgl_diterima'  => self::TGL,
            'pelapor_jenis' => 'anonim',
            'asal_bukti'    => 'Surat tanpa nama (uji)',
            'nip_terlapor'  => $nipTerlapor,
            'uraian'        => 'Uraian dugaan pelanggaran (uji).',
        ];
    }

    private function registrasi(): int
    {
        return $this->data($this->kirim('post', 'kasus', $this->isianRegistrasi($this->terlapor())))['kasus']['id'];
    }

    /**
     * @param array<string, mixed>|null $isianRegistrasi
     */
    private function keTahap2(?array $isianRegistrasi = null): int
    {
        $id = $isianRegistrasi === null ? $this->registrasi() : $this->data($this->kirim('post', 'kasus', $isianRegistrasi))['kasus']['id'];
        $this->unggah($id, 'D1.2');
        $this->unggah($id, 'D1.3');
        $this->data($this->kirim('post', "kasus/{$id}/selesaikan", ['tahap' => 1]));

        return $id;
    }

    private function kosongkanIsian(int $id): void
    {
        $this->data($this->kirim('patch', "kasus/{$id}/isian", [
            'hasil'             => null,
            'kewenangan'        => null,
            'kode_alasan'       => null,
            'tujuan_pengalihan' => null,
            'id_kasus_induk'    => null,
            'benturan'          => 'tidak',
            'itikad_buruk'      => 0,
        ]));
    }

    /** Kasus lain yang sudah tidak berjalan (calon induk tidak sah). */
    private function kasusSelesai(): int
    {
        $id = $this->registrasi();
        $this->db->table('dis_kasus')->where('id_kasus', $id)->update(['keadaan' => 'selesai']);

        return $id;
    }

    private function terlapor(int $jenis = 1, int $status = 1, string $nama = 'Terlapor Uji'): string
    {
        return $this->buatPegawai(['nama' => $nama, 'id_jenis_pegawai' => $jenis, 'status' => $status]);
    }

    /**
     * @return array{0: string, 1: int} NIP, id_pengguna
     */
    private function petugas(string $peran): array
    {
        $nip  = $this->buatPegawai(['id_jenis_pegawai' => 1]);
        $akun = $this->buatAkunUntuk($nip, Role::PEGAWAI);
        $this->db->table('dis_petugas')->insert(['id_pengguna' => $akun, 'peran' => $peran, 'status' => 1]);

        return [$nip, $akun];
    }

    private function hariIni(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    }
}
