<?php

declare(strict_types=1);

namespace Tests\Kepegawaian;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Lampiran\KolomBerkas;
use App\Libraries\Kepegawaian\Lampiran\LocalStorageAdapter;
use App\Libraries\Kepegawaian\Pegawai\BiodataService;
use App\Libraries\Kepegawaian\Pegawai\KelompokBiodata;
use App\Libraries\Kepegawaian\Pegawai\RiwayatPerubahanBiodata;
use App\Libraries\Kepegawaian\Scope\PegawaiScope;
use App\Models\Kepegawaian\PegawaiHistModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AuthTestTrait;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\LampiranUjiTrait;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * B-03 Biodata dua jalur (MAKE-010) dengan PegawaiScope + penyimpanan berkas NYATA: role 1 langsung ke `pegawai`
 * (CR-228: field yang sedang diajukan ditolak 422), role 2/3/6/7 lewat `flag_update` + satu `pegawai_hist` per
 * pengajuan (`kolom_diajukan`, kunci per field CR-228; `pegawai` tidak berubah), lingkup role 3 (`validateAccess_AP`), hak isian per role ikut form
 * legacy (isian tanpa hak yang berbeda → 422), foto profil + galeri `pegawai_foto`.
 *
 * @internal
 */
final class BiodataTest extends DatabaseTestCase
{
    use \Tests\Support\Kepegawaian\GalatApiTrait;
    use AuthTestTrait;
    use FeatureTestTrait;
    use LampiranUjiTrait;
    use PegawaiFixtureTrait;

    private string $prov      = '';
    private string $kab       = '';
    private int $agama        = 0;
    private int $jenisPegawai = 0;
    private int $jenisStatus  = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Services::injectMock('pegawaiScope', new PegawaiScope());
        Services::injectMock('storageAdapter', new LocalStorageAdapter($this->akarLampiranUji()));
        $this->siapkanMaster();
    }

    protected function tearDown(): void
    {
        $this->bersihkanLampiranUji();
        Services::resetSingle('storageAdapter');
        Services::resetSingle('pegawaiScope');

        parent::tearDown();
    }

    public function testRole1LangsungKePegawaiDanSinkronEmail(): void
    {
        $nip   = $this->pegawaiLengkap();
        $akun  = $this->buatAkunUntuk($nip, Role::PEGAWAI, ['email' => 'lama@contoh.test']);
        $super = $this->auth(Role::SUPER_ADMIN);

        $hasil = $this->service()->ubah($super, $nip, $this->isian(['nama' => 'Nama Baru', 'npwp' => '12.345.678-9', 'email' => 'baru@contoh.test']));

        $this->assertSame('langsung', $hasil['jalur']);
        $row = $this->pegawai($nip);
        $this->assertSame(['Nama Baru', '123456789', 0], [$row['nama'], $row['npwp'], (int) $row['flag_update']]);
        $this->assertSame('Agama Uji', $row['agama']);
        $this->assertSame('baru@contoh.test', $this->db->table('pengguna')->where('id_pengguna', $akun)->get()->getRow()->email);
        $this->assertSame(0, $this->db->table('pegawai_hist')->where('nip', $nip)->countAllResults());
        $this->assertNotSame([], $this->db->table('audit_logs')->where('entity', 'pegawai')->where('entity_id', $nip)->get()->getResultArray());
    }

    /**
     * CR-243 R1 (F-3): jalur langsung Super Admin lewat `BiodataService::ubah` yang sebenarnya — audit `pegawai` membawa
     * penanda `langsung`, NIK dimasker saat tulis (`_dimasker_berubah`), dan Riwayat Perubahan menampilkan `sumber = langsung`
     * dengan NIK hanya tanda.
     */
    public function testCr243JalurLangsungMenandaiAuditDanMemaskerNik(): void
    {
        $nip   = $this->pegawaiLengkap([], ['nik' => '3171010101900001']);
        $super = $this->auth(Role::SUPER_ADMIN);

        $this->service()->ubah($super, $nip, $this->isian(['nama' => 'Nama Langsung', 'nik' => '3171010101900099']));

        $audit = $this->db->table('audit_logs')->where('entity', 'pegawai')->where('entity_id', $nip)->orderBy('id_log', 'DESC')->get()->getRowArray();
        $json  = (string) $audit['before_json'] . (string) $audit['after_json'];
        $this->assertStringNotContainsString('3171010101900001', $json);
        $this->assertStringNotContainsString('3171010101900099', $json);
        $after = json_decode((string) $audit['after_json'], true);
        $this->assertSame('langsung', $after[RiwayatPerubahanBiodata::KUNCI_JALUR]);
        $this->assertContains('nik', $after['_dimasker_berubah']);

        $hasil = (new RiwayatPerubahanBiodata($this->db))->daftar($super, $nip, []);
        $this->assertSame('langsung', $hasil['items'][0]['sumber']);
        $nik = array_values(array_filter($hasil['items'][0]['perubahan'], static fn (array $p): bool => $p['kolom'] === 'nik'));
        $this->assertSame([['kolom' => 'nik', 'label' => $nik[0]['label'], 'lama' => null, 'baru' => null, 'disamarkan' => true]], $nik);
        $this->assertContains('nama', array_column($hasil['items'][0]['perubahan'], 'kolom'));
    }

    public function testRole2PengajuanTidakMengubahPegawaiDanSatuHistPerNip(): void
    {
        [$nip, $auth] = $this->aktor(Role::PEGAWAI);
        $sebelum      = $this->pegawai($nip);

        $hasil = $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-1111', 'email' => 'saya@contoh.test']));

        $this->assertSame('pengajuan', $hasil['jalur']);
        $sesudah = $this->pegawai($nip);
        $this->assertSame(PegawaiHistModel::FLAG_DIAJUKAN, (int) $sesudah['flag_update']);
        $this->assertSame($sebelum['no_hp'], $sesudah['no_hp'], 'pegawai belum berubah');

        $hist = $this->db->table('pegawai_hist')->where('nip', $nip)->get()->getResultArray();
        $this->assertCount(1, $hist);
        $this->assertSame(['08121111', 'saya@contoh.test', 1, null], [$hist[0]['no_hp'], $hist[0]['email'], (int) $hist[0]['flag_update'], $hist[0]['reason_note']]);
        $this->assertSame($sebelum['nama'], $hist[0]['nama'], 'salinan pegawai + perubahan');

        $this->assertContains('no_hp', explode(',', (string) $hist[0]['kolom_diajukan']), 'CR-228: kelompok yang diajukan tercatat');

        // CR-228 (Horii 07-12-2026): field yang sedang ditinjau tidak bisa diajukan lagi — tidak menimpa pengajuan aktif.
        $this->assertGalatApi(422, 'field_sedang_ditinjau', ['no_hp'], fn () => $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-2222'])));
        $hist = $this->db->table('pegawai_hist')->where('nip', $nip)->get()->getResultArray();
        $this->assertCount(1, $hist);
        $this->assertSame('08121111', $hist[0]['no_hp'], 'pengajuan yang sedang ditinjau tidak berubah');
    }

    public function testRole1TidakBolehMengubahLangsungFieldYangSedangDiajukan(): void
    {
        // CR-228 K5 (Horii 07-12-2026; legacy :410-418 menolak pengajuan aktif tanpa alasan): ditolak 422, pengajuan tetap.
        [$nip, $auth] = $this->aktor(Role::PEGAWAI);
        $sebelum      = $this->pegawai($nip);
        $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-1111']));

        $this->assertGalatApi(422, 'field_sedang_diajukan', ['no_hp'], fn () => $this->service()->ubah($this->auth(Role::SUPER_ADMIN), $nip, $this->isian(['no_hp' => '0813-0000'])));

        $hist = $this->db->table('pegawai_hist')->where('nip', $nip)->get()->getRowArray();
        $this->assertSame([PegawaiHistModel::FLAG_DIAJUKAN, null], [(int) $hist['flag_update'], $hist['reason_note']]);
        $this->assertSame([$sebelum['no_hp'], 1], [$this->pegawai($nip)['no_hp'], (int) $this->pegawai($nip)['flag_update']]);
    }

    public function testRoleDanLingkup(): void
    {
        $idSatker = $this->buatSatker();
        $dalam    = $this->pegawaiLengkap(['id_satker' => $idSatker]);
        $luar     = $this->pegawaiLengkap();
        $admin3   = $this->auth(Role::ADMIN_SATKER, $idSatker);

        $this->assertSame('pengajuan', $this->service()->ubah($admin3, $dalam, $this->isian())['jalur']);
        $this->assertForbidden(fn () => $this->service()->ubah($admin3, $luar, $this->isian()));

        [, $pegawai] = $this->aktor(Role::PEGAWAI);
        $this->assertForbidden(fn () => $this->service()->ubah($pegawai, $luar, $this->isian()));

        foreach ([Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PIMPINAN] as $role) {
            $this->assertForbidden(fn () => $this->service()->ubah($this->auth($role), $luar, $this->isian()));
        }

        foreach ([Role::PTT, Role::PPPK] as $role) {
            [$nip, $auth] = $this->aktor($role);
            $this->assertSame('pengajuan', $this->service()->ubah($auth, $nip, $this->isian())['jalur'], "role {$role}");
        }

        $this->expectException(NotFoundException::class);
        $this->service()->ubah($this->auth(Role::SUPER_ADMIN), '999999999999999999', $this->isian());
    }

    public function testIsianTanpaHakBerbedaDitolakSamaDiterima(): void
    {
        [$nip, $auth] = $this->aktor(Role::PEGAWAI);
        $row          = $this->pegawai($nip);

        $jenisLain = (int) $this->master('jenis_pegawai', ['id_jenis_pegawai' => 2, 'jenis_pegawai' => 'PPPK']);

        $this->assertErrors(['nama', 'id_jenis_pegawai', 'status'], fn () => $this->service()->ubah($auth, $nip, $this->isian([
            'nama' => 'Ganti Nama', 'id_jenis_pegawai' => $jenisLain, 'status' => 2,
        ])));

        // Nilai sama (isian readonly yang dikirim apa adanya, form legacy) diterima.
        $hasil = $this->service()->ubah($auth, $nip, $this->isian(['nama' => $row['nama'], 'tgl_lahir' => $row['tgl_lahir'], 'nip' => $nip]));
        $this->assertSame('pengajuan', $hasil['jalur']);

        // Role 3 boleh jenis pegawai, tidak boleh nama.
        $idSatker = $this->buatSatker();
        $dalam    = $this->pegawaiLengkap(['id_satker' => $idSatker]);
        $admin3   = $this->auth(Role::ADMIN_SATKER, $idSatker);
        $this->assertErrors(['nama'], fn () => $this->service()->ubah($admin3, $dalam, $this->isian(['nama' => 'X'])));
        $this->assertSame('pengajuan', $this->service()->ubah($admin3, $dalam, $this->isian(['id_jenis_pegawai' => $jenisLain]))['jalur']);
        $this->assertSame((string) $jenisLain, (string) $this->db->table('pegawai_hist')->where('nip', $dalam)->get()->getRow()->id_jenis_pegawai);
    }

    /** CR-407: pegawai tanpa akun login tidak punya tempat menyimpan email → tidak diwajibkan dan tidak dianggap bentrok. */
    public function testPegawaiTanpaAkunTanpaEmail(): void
    {
        $nip   = $this->pegawaiLengkap();
        $super = $this->auth(Role::SUPER_ADMIN);
        $isian = $this->isian(['no_hp' => '0877']);
        unset($isian['email']);

        $hasil = $this->service()->ubah($super, $nip, $isian);
        $this->assertSame(['langsung', false], [$hasil['jalur'], $hasil['email_skipped']]);
        $this->assertSame('0877', $this->db->table('pegawai')->where('nip', $nip)->get()->getRow()->no_hp);

        $this->buatAkunUntuk($this->pegawaiLengkap(), Role::PEGAWAI, ['email' => 'dipakai@contoh.test']);
        $this->assertFalse($this->service()->ubah($super, $nip, $this->isian(['email' => 'dipakai@contoh.test']))['email_skipped']);
    }

    public function testValidasiLegacyDanV2(): void
    {
        $nip   = $this->pegawaiLengkap();
        $super = $this->auth(Role::SUPER_ADMIN);
        $prov2 = $this->master('provinsi', ['id_provinsi' => '32', 'provinsi' => 'Provinsi Dua']);

        $this->assertErrors(['id_kabupaten_kota_lahir'], fn () => $this->service()->ubah($super, $nip, $this->isian(['id_provinsi_lahir' => $prov2])));
        $berakun = $this->pegawaiLengkap();
        $this->buatAkunUntuk($berakun, Role::PEGAWAI);
        $this->assertErrors(['email'], fn () => $this->service()->ubah($super, $berakun, $this->isian(['email' => 'bukan-email'])));
        $this->assertErrors(['email'], fn () => $this->service()->ubah($super, $berakun, $this->isian(['email' => ''])));
        $this->assertErrors(['npwp', 'jenis_kelamin'], fn () => $this->service()->ubah($super, $nip, $this->isian(['npwp' => '--', 'jenis_kelamin' => 3])));
        $this->assertErrors(['jenis_kerabat_lain'], fn () => $this->service()->ubah($super, $nip, $this->isian(['jenis_kerabat' => 'Kerabat Lain'])));
        $this->assertErrors(['provinsi_lahir_lain'], fn () => $this->service()->ubah($super, $nip, $this->isian(['id_provinsi_lahir' => '99', 'id_kabupaten_kota_lahir' => '9999'])));
        $this->assertErrors(['tgl_lahir'], fn () => $this->service()->ubah($super, $nip, $this->isian(['tgl_lahir' => '2026-02-30'])));
        $this->assertErrors(['nama'], fn () => $this->service()->ubah($super, $nip, $this->isian(['nama' => ['x']])));

        $hasil = $this->service()->ubah($super, $nip, $this->isian([
            'id_provinsi_lahir'         => '99', 'id_kabupaten_kota_lahir' => '9999', 'provinsi_lahir_lain' => 'Luar Negeri',
            'kabupaten_kota_lahir_lain' => 'Kota Luar', 'jenis_kerabat' => 'Kerabat Lain', 'jenis_kerabat_lain' => 'Sepupu',
        ]));
        $row = $this->pegawai($nip);
        $this->assertSame('langsung', $hasil['jalur']);
        $this->assertSame(['Luar Negeri', 'Kota Luar', 'Sepupu', 'LAIN-LAIN'], [$row['provinsi_lahir_lain'], $row['kabupaten_kota_lahir_lain'], $row['jenis_kerabat'], $row['provinsi_lahir']]);
    }

    public function testFotoWajibBilaBelumAdaDanGaleri(): void
    {
        $nip   = $this->pegawaiLengkap(['foto' => null]);
        $super = $this->auth(Role::SUPER_ADMIN);

        $this->assertErrors(['foto'], fn () => $this->service()->ubah($super, $nip, $this->isian()));
        $this->assertErrors(['foto'], fn () => $this->service()->ubah($super, $nip, $this->isian(), $this->berkasPdf('foto.pdf')));

        $this->service()->ubah($super, $nip, $this->isian(), $this->berkasPng());
        $path = (string) $this->pegawai($nip)['foto'];
        $this->assertNotSame('', $path);
        $this->assertSame(1, $this->db->table('pegawai_foto')->where('nip', $nip)->where('foto', $path)->countAllResults());

        $foto = $this->service()->foto($super, $nip);
        $this->assertSame('image/png', $foto['mime']);

        // Pengajuan pegawai: foto masuk pegawai_hist, bukan pegawai.
        [$nip2, $auth2] = $this->aktor(Role::PEGAWAI);
        $this->db->table('pegawai')->where('nip', $nip2)->update(['foto' => $path]);
        $this->service()->ubah($auth2, $nip2, $this->isian(), $this->berkasPng());
        $hist = $this->db->table('pegawai_hist')->where('nip', $nip2)->get()->getRowArray();
        $this->assertNotSame($path, $hist['foto']);
        $this->assertSame($path, $this->pegawai($nip2)['foto']);
    }

    public function testFotoLegacyRemoteAtauTanpaFoto404(): void
    {
        $nip = $this->pegawaiLengkap(['foto' => 'arsip/199001012015011001/umum/foto lama.jpg']);

        $this->expectException(NotFoundException::class);
        $this->service()->foto($this->auth(Role::SUPER_ADMIN), $nip);
    }

    public function testFotoLegacyHasilTarikHanyaGambarRasterYangInline(): void
    {
        // MAKE-069 K-M3 opsi A: path legacy dibaca dari storage v2; isinya tidak lewat ValidasiBerkas (review P-5).
        $folder = $this->akarLampiranUji() . '/arsip/uji';
        is_dir($folder) || mkdir($folder, 0750, true);
        file_put_contents($folder . '/foto lama.jpg', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
        file_put_contents($folder . '/foto svg.jpg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $nip = $this->pegawaiLengkap(['foto' => '/arsip/uji/foto lama.jpg']);
        $this->assertSame('image/png', $this->service()->foto($this->auth(Role::SUPER_ADMIN), $nip)['mime']);

        $this->db->table('pegawai')->where('nip', $nip)->update(['foto' => '/arsip/uji/foto svg.jpg']);
        $this->expectException(NotFoundException::class);
        $this->service()->foto($this->auth(Role::SUPER_ADMIN), $nip);
    }

    #[Group('db-isolasi-penuh')]
    public function testRollbackSesudahFotoDisimpanMengompensasiBerkas(): void
    {
        // Gagal SESUDAH KolomBerkas::simpan() menulis berkas: trigger menolak INSERT pegawai_foto (langkah terakhir jalur
        // langsung). Transaksi di-rollback (pegawai.foto tetap NULL) dan berkas yang sempat ditulis dibuang.
        $nip     = $this->pegawaiLengkap(['foto' => null]);
        $super   = $this->auth(Role::SUPER_ADMIN);
        $trigger = 'trg_uji_make011_pegawai_foto';
        $tabel   = $this->db->escapeIdentifiers($this->db->prefixTable('pegawai_foto'));

        $this->db->query("CREATE TRIGGER {$trigger} BEFORE INSERT ON {$tabel} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'simulasi gagal (test MAKE-011)'");

        try {
            $this->service()->ubah($super, $nip, $this->isian(), $this->berkasPng());
            $this->fail('Ubah biodata seharusnya gagal.');
        } catch (DatabaseException) {
            $this->addToAssertionCount(1);
        } finally {
            $this->db->query("DROP TRIGGER IF EXISTS {$trigger}");
        }

        $this->assertNull($this->pegawai($nip)['foto']);
        $this->assertSame([], $this->berkasDiAkarUji(), 'berkas foto dikompensasi');
    }

    public function testFotoYangSedangDitinjauTidakBisaDiajukanLagi(): void
    {
        // CR-228: tidak ada lagi "pengajuan diganti" — foto pengajuan kedua ditolak, berkas foto pertama tetap.
        [$nip, $auth] = $this->aktor(Role::PEGAWAI);

        $this->service()->ubah($auth, $nip, $this->isian(), $this->berkasPng('foto1.png'));
        $fotoLama = (string) $this->db->table('pegawai_hist')->where('nip', $nip)->get()->getRow()->foto;
        $this->assertContains($fotoLama, $this->berkasDiAkarUji());

        $this->assertGalatApi(422, 'field_sedang_ditinjau', ['foto'], fn () => $this->service()->ubah($auth, $nip, $this->isian(), $this->berkasPng('foto2.png')));

        $this->assertSame($fotoLama, (string) $this->db->table('pegawai_hist')->where('nip', $nip)->get()->getRow()->foto);
        $this->assertSame([$fotoLama], $this->berkasDiAkarUji(), 'berkas foto kedua dikompensasi, foto pertama tetap');
    }

    public function testEmailDipakaiAkunLain(): void
    {
        // A-01 D-6 (MAKE-011): pengajuan → 422 errors.email; jalur langsung → biodata tersimpan, email akun dilewati.
        $this->buatAkunUntuk($this->pegawaiLengkap(), Role::PEGAWAI, ['email' => 'dipakai@contoh.test']);
        [$nip, $auth] = $this->aktor(Role::PEGAWAI);

        $this->assertErrors(['email'], fn () => $this->service()->ubah($auth, $nip, $this->isian(['email' => 'dipakai@contoh.test'])));
        $this->assertSame(0, $this->db->table('pegawai_hist')->where('nip', $nip)->countAllResults());

        $hasil = $this->service()->ubah($this->auth(Role::SUPER_ADMIN), $nip, $this->isian(['email' => 'dipakai@contoh.test', 'no_hp' => '0899']));
        $this->assertTrue($hasil['email_skipped']);
        $this->assertSame('08' . '99', $this->pegawai($nip)['no_hp']);
        $this->assertNotSame('dipakai@contoh.test', (string) $this->db->table('pengguna')->where('nip', $nip)->get()->getRow()->email);
    }

    /**
     * CR-359 (UAT O-03): `pegawai_hist` sudah VARCHAR(50) sejak DBV-020, jadi gelar panjang tidak menghalangi pengajuan.
     */
    public function testGelarPanjangTidakMenghalangiPengajuan(): void
    {
        $gelar = ['glr_awal' => 'Prof. Dr. Ir. H.', 'glr_akhir' => 'S.E., M.M., M.B.A., Ph.D., CPA'];
        $nip   = $this->pegawaiLengkap([], $gelar);
        $auth  = $this->authUntukAkun($this->buatAkunUntuk($nip, Role::PEGAWAI));

        $this->assertSame('pengajuan', $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0899']))['jalur']);
        $this->seeInDatabase('pegawai_hist', ['nip' => $nip] + $gelar);
    }

    public function testEndpointJsonDanMultipart(): void
    {
        [$nip, , $akun] = $this->aktorBaris(Role::PEGAWAI);

        $this->withBodyFormat('json')->put("api/v1/pegawai/{$nip}/biodata", $this->isian())->assertStatus(401);

        $result = $this->asUser($akun)->withBodyFormat('json')->put("api/v1/pegawai/{$nip}/biodata", $this->isian(['no_hp' => '0811']));
        $result->assertStatus(200);
        $this->assertSame('pengajuan', $this->json($result)['data']['jalur']);
        $this->assertArrayNotHasKey('foto', $this->json($result)['data']['pegawai']);

        $lain = $this->pegawaiLengkap();
        $this->asUser($akun)->withBodyFormat('json')->put("api/v1/pegawai/{$lain}/biodata", $this->isian())->assertStatus(403);
        $this->asUser($akun)->withBodyFormat('json')->put("api/v1/pegawai/{$nip}/biodata", $this->isian(['email' => 'x']))->assertStatus(422);

    }

    public function testEndpointMultipartFotoDanUnduh(): void
    {
        [, , $akun]  = $this->aktorBaris(Role::PEGAWAI);
        $lain        = $this->pegawaiLengkap();
        [, , $super] = $this->aktorBaris(Role::SUPER_ADMIN);
        $multipart   = $this->multipart($super, "api/v1/pegawai/{$lain}/biodata", $this->isian(['_method' => 'PUT']), $this->berkasPng());
        $multipart->assertStatus(200);
        $this->assertTrue($this->json($multipart)['data']['pegawai']['ada_foto']);

        $foto = $this->asUser($super)->get("api/v1/pegawai/{$lain}/foto");
        $foto->assertStatus(200);
        $this->assertStringStartsWith('image/png', $foto->response()->getHeaderLine('Content-Type'));
        $this->asUser($akun)->get("api/v1/pegawai/{$lain}/foto")->assertStatus(403);
    }

    // ------------------------------------------------------------------
    // CR-228 (Horii 07-12-2026): kunci pengajuan per field — satu baris `pegawai_hist` per pengajuan + `kolom_diajukan`
    // ------------------------------------------------------------------

    public function testTanpaPerubahanDitolakTanpaMenulisPengajuan(): void
    {
        [$nip, $auth] = $this->aktorSelaras();

        $this->assertGalatApi(422, 'tanpa_perubahan', ['biodata'], fn () => $this->service()->ubah($auth, $nip, $this->isian()));
        $this->assertSame(0, $this->db->table('pegawai_hist')->where('nip', $nip)->countAllResults());
    }

    public function testFieldLainBolehDiajukanSelamaFieldLainDitinjau(): void
    {
        [$nip, $auth, $akun] = $this->aktorSelaras();

        $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-1111']));
        $this->service()->ubah($auth, $nip, $this->isian(['npwp' => '99.999', 'email' => 'baru@contoh.test']));

        $hist = $this->db->table('pegawai_hist')->where('nip', $nip)->orderBy('id_pegawai_hist', 'ASC')->get()->getResultArray();
        $this->assertCount(2, $hist, 'dua pengajuan berjalan bersamaan');
        $this->assertSame(['no_hp', 'npwp,email'], array_column($hist, 'kolom_diajukan'));
        $this->assertSame([PegawaiHistModel::FLAG_DIAJUKAN, PegawaiHistModel::FLAG_DIAJUKAN], array_map('intval', array_column($hist, 'flag_update')));
        $this->assertSame(['55', '11', 1], [$this->pegawai($nip)['no_hp'], $this->pegawai($nip)['npwp'], (int) $this->pegawai($nip)['flag_update']]);

        // Pengajuan campuran (satu field terkunci + satu field bebas) → 422 seluruhnya, tidak ada yang ditulis.
        $e = $this->assertGalatApi(422, 'field_sedang_ditinjau', ['no_hp'], fn () => $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0813', 'nik' => '777'])));
        $this->assertArrayNotHasKey('nik', $e->getErrors() ?? []);
        $this->assertSame(2, $this->db->table('pegawai_hist')->where('nip', $nip)->countAllResults());
        $this->assertSame('22', $this->pegawai($nip)['nik']);

        // Detail pegawai: kelompok terkunci + daftar pengajuan aktif (FE mengunci isian).
        $detail = $this->json($this->asUser($akun)->get("api/v1/pegawai/{$nip}"))['data'];
        $this->assertSame(['npwp', 'no_hp', 'email'], array_values(array_intersect(array_keys(KelompokBiodata::KOLOM), $detail['kolom_terkunci'])));
        $this->assertCount(2, $detail['pengajuan_aktif']);
        $this->assertSame(['No. HP'], $detail['pengajuan_aktif'][0]['label_kolom']);
    }

    public function testSetujuiHanyaMenyalinKelompokPengajuanItu(): void
    {
        [$nip, $auth] = $this->aktorSelaras();
        $super        = $this->auth(Role::SUPER_ADMIN);
        $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-1111']));
        $this->service()->ubah($auth, $nip, $this->isian(['npwp' => '99.999']));
        [$hHp, $hNpwp] = array_map('intval', array_column($this->db->table('pegawai_hist')->where('nip', $nip)->orderBy('id_pegawai_hist', 'ASC')->get()->getResultArray(), 'id_pegawai_hist'));

        // Detail pengajuan hanya memuat kelompoknya.
        $detail = $this->service()->pengajuan($super, $hNpwp);
        $this->assertSame(['npwp'], array_column($detail['perubahan'], 'kolom'));
        $this->assertSame(['npwp'], $detail['pengajuan']['kolom_diajukan']);

        // Setujui NPWP: no_hp tidak ikut tersalin; pengajuan no_hp masih aktif → flag pegawai tetap 1.
        $this->service()->prosesPengajuan($super, $hNpwp, 'setujui', null);
        $this->assertSame(['99999', '55', 1], [$this->pegawai($nip)['npwp'], $this->pegawai($nip)['no_hp'], (int) $this->pegawai($nip)['flag_update']]);

        // Setujui no_hp: NPWP yang sudah disetujui tidak kembali ke nilai snapshot lama pengajuan no_hp.
        $this->service()->prosesPengajuan($super, $hHp, 'setujui', null);
        $this->assertSame(['99999', '08121111'], [$this->pegawai($nip)['npwp'], $this->pegawai($nip)['no_hp']]);
        $this->assertSame(PegawaiHistModel::FLAG_DISETUJUI, (int) $this->pegawai($nip)['flag_update'], 'tidak ada lagi pengajuan aktif');

        // Field yang sudah diputus bisa diajukan lagi.
        $this->service()->ubah($auth, $nip, $this->isian(['npwp' => '99.999', 'no_hp' => '0812-1111', 'nik' => '888']));
        $this->assertSame('nik', $this->db->table('pegawai_hist')->where('nip', $nip)->orderBy('id_pegawai_hist', 'DESC')->get()->getRow()->kolom_diajukan);
    }

    public function testTolakSatuPengajuanTidakMenyentuhPengajuanLain(): void
    {
        [$nip, $auth] = $this->aktorSelaras();
        $super        = $this->auth(Role::SUPER_ADMIN);
        $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-1111']));
        $this->service()->ubah($auth, $nip, $this->isian(['npwp' => '99.999']));
        [$hHp, $hNpwp] = array_map('intval', array_column($this->db->table('pegawai_hist')->where('nip', $nip)->orderBy('id_pegawai_hist', 'ASC')->get()->getResultArray(), 'id_pegawai_hist'));

        $this->service()->prosesPengajuan($super, $hHp, 'tolak', 'Nomor tidak aktif');

        $this->assertSame(PegawaiHistModel::FLAG_DIAJUKAN, (int) $this->db->table('pegawai_hist')->where('id_pegawai_hist', $hNpwp)->get()->getRow()->flag_update);
        $this->assertSame(['55', '11', 1], [$this->pegawai($nip)['no_hp'], $this->pegawai($nip)['npwp'], (int) $this->pegawai($nip)['flag_update']]);

        // no_hp sudah diputus → boleh diajukan lagi walau NPWP masih ditinjau.
        $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-2222']));
        $this->assertSame(3, $this->db->table('pegawai_hist')->where('nip', $nip)->countAllResults());
    }

    public function testVersiPengajuanBerbeda409DanSudahDiproses409(): void
    {
        [$nip, $auth] = $this->aktorSelaras();
        $super        = $this->auth(Role::SUPER_ADMIN);
        $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-1111']));
        $hist = $this->db->table('pegawai_hist')->where('nip', $nip)->get()->getRowArray();

        $this->assertGalatApi(409, 'pengajuan_berubah', [], fn () => $this->service()->prosesPengajuan($super, (int) $hist['id_pegawai_hist'], 'setujui', null, '2000-01-01 00:00:00'));
        $this->assertSame('55', $this->pegawai($nip)['no_hp']);

        $this->service()->prosesPengajuan($super, (int) $hist['id_pegawai_hist'], 'setujui', null, (string) $hist['updated_at']);
        $this->assertSame('08121111', $this->pegawai($nip)['no_hp']);
        $this->assertGalatApi(409, 'pengajuan_sudah_diproses', [], fn () => $this->service()->prosesPengajuan($super, (int) $hist['id_pegawai_hist'], 'tolak', 'x'));
    }

    public function testRole1BolehMengubahFieldLainSelamaPengajuanAktif(): void
    {
        // K5 hanya mengunci field yang diajukan; field lain tetap bisa diubah langsung, pengajuan tetap aktif.
        [$nip, $auth] = $this->aktorSelaras();
        $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-1111']));

        $hasil = $this->service()->ubah($this->auth(Role::SUPER_ADMIN), $nip, $this->isian(['npwp' => '77']));

        $this->assertSame('langsung', $hasil['jalur']);
        $this->assertSame(['77', '55', 1], [$this->pegawai($nip)['npwp'], $this->pegawai($nip)['no_hp'], (int) $this->pegawai($nip)['flag_update']]);
        $this->assertSame(PegawaiHistModel::FLAG_DIAJUKAN, (int) $this->db->table('pegawai_hist')->where('nip', $nip)->get()->getRow()->flag_update);
    }

    public function testPengajuanLamaTanpaKolomDiajukanMengunciSemuaDanDisalinUtuh(): void
    {
        // D-4: tanpa backfill — NULL (pengajuan sebelum CR-228) mengunci semua kelompok; disetujui → salin seperti dulu.
        [$nip, $auth] = $this->aktorSelaras();
        $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-1111']));
        $hist = $this->db->table('pegawai_hist')->where('nip', $nip)->get()->getRowArray();
        $this->db->table('pegawai_hist')->where('id_pegawai_hist', $hist['id_pegawai_hist'])->update(['kolom_diajukan' => null, 'npwp' => '4242']);

        $this->assertGalatApi(422, 'field_sedang_ditinjau', ['npwp'], fn () => $this->service()->ubah($auth, $nip, $this->isian(['npwp' => '1234'])));
        $this->assertGalatApi(422, 'field_sedang_diajukan', ['nik'], fn () => $this->service()->ubah($this->auth(Role::SUPER_ADMIN), $nip, $this->isian(['nik' => '1234'])));

        $this->service()->prosesPengajuan($this->auth(Role::SUPER_ADMIN), (int) $hist['id_pegawai_hist'], 'setujui', null);
        $this->assertSame(['08121111', '4242'], [$this->pegawai($nip)['no_hp'], $this->pegawai($nip)['npwp']]);
    }

    public function testPemilikDanAdminSatkerDiluarLingkupTidakBisaMemprosesPengajuan(): void
    {
        [$nip, $auth] = $this->aktorSelaras();
        $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-1111']));
        $id = (int) $this->db->table('pegawai_hist')->where('nip', $nip)->get()->getRow()->id_pegawai_hist;

        $this->assertForbidden(fn () => $this->service()->prosesPengajuan($this->auth(Role::ADMIN_SATKER, $this->buatSatker()), $id, 'setujui', null));
        $this->assertForbidden(fn () => $this->service()->prosesPengajuan($auth, $id, 'setujui', null));
        $this->assertSame(PegawaiHistModel::FLAG_DIAJUKAN, (int) $this->db->table('pegawai_hist')->where('id_pegawai_hist', $id)->get()->getRow()->flag_update);
    }

    public function testDataTersimpanTidakKanonisTidakDianggapBerubah(): void
    {
        // Review S-1: NPWP berformat, sisa provinsi_lahir_lain (bukan LAIN-LAIN), spasi di ujung → dinormalisasi saat
        // simpan, tetapi bukan perubahan yang diajukan; isian yang tidak dikirim diambil dari data tersimpan.
        $nip = $this->pegawaiLengkap([], [
            'npwp'            => '12.345.678.9-012.000', 'nik' => '22', 'bpjs_kes' => '33', 'no_taspen' => '44', 'no_hp' => '55',
            'no_telp_kerabat' => '66 ', 'jenis_kelamin' => 1, 'provinsi_lahir_lain' => 'sisa lama', 'jenis_kerabat' => ' Orang Tua ',
        ]);
        $auth  = $this->authUntukAkun($this->buatAkunUntuk($nip, Role::PEGAWAI, ['email' => 'pegawai@contoh.test']));
        $isian = array_diff_key($this->isian(), array_flip(['npwp', 'no_telp_kerabat', 'jenis_kerabat']));

        $this->assertGalatApi(422, 'tanpa_perubahan', ['biodata'], fn () => $this->service()->ubah($auth, $nip, $isian));

        $this->service()->ubah($auth, $nip, ['no_hp' => '0812-1111'] + $isian);
        $this->assertSame('no_hp', $this->db->table('pegawai_hist')->where('nip', $nip)->get()->getRow()->kolom_diajukan);

        // Kelompok lain tetap bebas: pegawai mengajukan NIK, Super Admin mengubah No. TASPEN langsung.
        $this->service()->ubah($auth, $nip, ['nik' => '777'] + $isian);
        $this->service()->ubah($this->auth(Role::SUPER_ADMIN), $nip, ['no_taspen' => '999'] + $isian);
        $this->assertSame(['no_hp', 'nik'], array_column($this->db->table('pegawai_hist')->where('nip', $nip)->orderBy('id_pegawai_hist', 'ASC')->get()->getResultArray(), 'kolom_diajukan'));
        $this->assertSame(['999', '55', '22'], [$this->pegawai($nip)['no_taspen'], $this->pegawai($nip)['no_hp'], $this->pegawai($nip)['nik']]);
        $this->assertSame('12345678901200', substr((string) $this->pegawai($nip)['npwp'], 0, 14), 'kolom bebas tetap dinormalisasi jalur langsung');

        // Jalur langsung tidak menulis ulang kolom kelompok yang sedang diajukan (no_hp tetap persis).
        $this->db->table('pegawai')->where('nip', $nip)->update(['no_hp' => '0812 55']);
        $this->db->table('pegawai_hist')->where('nip', $nip)->where('kolom_diajukan', 'no_hp')->update(['no_hp' => '08121111']);
        $this->service()->ubah($this->auth(Role::SUPER_ADMIN), $nip, ['no_taspen' => '888'] + array_diff_key($isian, ['no_hp' => 1]));
        $this->assertSame(['888', '0812 55'], [$this->pegawai($nip)['no_taspen'], $this->pegawai($nip)['no_hp']]);
    }

    public function testPegawaiTanpaFotoYangFotonyaDiajukanTetapBisaMengajukanFieldLain(): void
    {
        // Review integrasi C-1: kewajiban foto (pegawai.foto kosong) tidak berlaku selama kelompok foto sedang ditinjau.
        [$nip, $auth] = $this->aktorSelaras(['foto' => null]);
        $this->assertErrors(['foto'], fn () => $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-1111'])));

        $this->service()->ubah($auth, $nip, $this->isian(), $this->berkasPng('foto1.png'));
        $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-1111']));

        $this->assertSame(['foto', 'no_hp'], array_column($this->db->table('pegawai_hist')->where('nip', $nip)->orderBy('id_pegawai_hist', 'ASC')->get()->getResultArray(), 'kolom_diajukan'));
    }

    public function testIsianWajibKosongPadaKelompokTerkunciTidakMemblokFieldLain(): void
    {
        // Review integrasi C-2: data legacy bpjs_kes kosong (wajib) → pegawai mengajukan BPJS; selama ditinjau, pengajuan
        // field lain yang membawa nilai aktif (kosong/tidak dikirim) tidak gagal "wajib diisi". Isian wajib lain tetap dijaga.
        [$nip, $auth] = $this->aktorSelaras(['bpjs_kes' => null]);
        $this->service()->ubah($auth, $nip, $this->isian());
        $this->assertSame('bpjs_kes', $this->db->table('pegawai_hist')->where('nip', $nip)->get()->getRow()->kolom_diajukan);

        $this->service()->ubah($auth, $nip, array_diff_key($this->isian(['no_hp' => '0812-1111']), ['bpjs_kes' => 1]));
        $this->service()->ubah($auth, $nip, $this->isian(['npwp' => '99', 'bpjs_kes' => '']));
        $this->assertSame(['bpjs_kes', 'no_hp', 'npwp'], array_column($this->db->table('pegawai_hist')->where('nip', $nip)->orderBy('id_pegawai_hist', 'ASC')->get()->getResultArray(), 'kolom_diajukan'));
        $this->assertNull($this->pegawai($nip)['bpjs_kes'], 'pegawai tidak berubah sampai disetujui');

        $this->assertErrors(['nik'], fn () => $this->service()->ubah($auth, $nip, $this->isian(['nik' => '', 'bpjs_kes' => ''])));
    }

    public function testFotoPengajuanHanyaBilaKelompokFotoDiajukan(): void
    {
        // Review R-4: pengajuan tanpa foto membawa salinan foto profil — bukan "foto pengajuan".
        [$nip, $auth] = $this->aktorSelaras();
        $super        = $this->auth(Role::SUPER_ADMIN);
        $this->service()->ubah($auth, $nip, $this->isian(['no_hp' => '0812-1111']));
        $this->service()->ubah($auth, $nip, $this->isian(), $this->berkasPng('foto1.png'));
        [$hHp, $hFoto] = array_map('intval', array_column($this->db->table('pegawai_hist')->where('nip', $nip)->orderBy('id_pegawai_hist', 'ASC')->get()->getResultArray(), 'id_pegawai_hist'));

        $this->assertFalse($this->service()->pengajuan($super, $hHp)['pengajuan']['ada_foto']);
        $this->assertTrue($this->service()->pengajuan($super, $hFoto)['pengajuan']['ada_foto']);
        $this->assertSame(['foto'], $this->service()->pengajuan($super, $hFoto)['pengajuan']['kolom_diajukan']);
        $this->assertNotEmpty($this->service()->fotoPengajuan($super, $hFoto)['isi']);

        try {
            $this->service()->fotoPengajuan($super, $hHp);
            $this->fail('Seharusnya 404');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }
    }

    /**
     * Pegawai role 2 yang biodatanya sama persis dengan {@see self::isian()} (termasuk email akun): pengajuan hanya
     * berisi kelompok yang diubah test.
     *
     * @param array<string, mixed> $override kolom `pegawai` yang berbeda (mis. data legacy kosong)
     *
     * @return array{0: string, 1: AuthContext, 2: array<string, mixed>}
     */
    private function aktorSelaras(array $override = []): array
    {
        $nip = $this->pegawaiLengkap([], array_merge([
            'npwp'            => '11', 'nik' => '22', 'bpjs_kes' => '33', 'no_taspen' => '44', 'no_hp' => '55',
            'no_telp_kerabat' => '66', 'jenis_kelamin' => 1,
        ], $override));
        $id = $this->buatAkunUntuk($nip, Role::PEGAWAI, ['email' => 'pegawai@contoh.test']);

        return [$nip, $this->authUntukAkun($id), (array) $this->db->table('pengguna')->where('id_pengguna', $id)->get()->getRowArray()];
    }

    private function service(): BiodataService
    {
        return new BiodataService(null, null, new KolomBerkas(new LocalStorageAdapter($this->akarLampiranUji()), $this->db));
    }

    private function siapkanMaster(): void
    {
        $this->prov         = $this->master('provinsi', ['id_provinsi' => '31', 'provinsi' => 'Provinsi Uji']);
        $this->kab          = $this->master('kabupaten_kota', ['id_kabupaten_kota' => '3171', 'id_provinsi' => '31', 'kabupaten_kota' => 'Kota Uji']);
        $this->agama        = (int) $this->master('agama', ['id_agama' => 1, 'agama' => 'Agama Uji']);
        $this->jenisPegawai = (int) $this->master('jenis_pegawai', ['id_jenis_pegawai' => 1, 'jenis_pegawai' => 'PNS']);
        $this->jenisStatus  = (int) $this->master('jenis_status', ['id_jenis_status' => 1, 'jenis_status' => 'Aktif Bekerja', 'status_pegawai' => 1]);
    }

    /**
     * @param array<string, mixed> $baris
     */
    private function master(string $tabel, array $baris): string
    {
        $pk = array_key_first($baris);
        $this->db->table($tabel)->insert($baris + ['status' => 1]);

        return (string) $baris[$pk];
    }

    /**
     * Pegawai dengan biodata lengkap (memenuhi kewajiban legacy) + foto; $pmj['id_satker'] untuk lingkup role 3.
     *
     * @param array<string, mixed> $pmj
     */
    private function pegawaiLengkap(array $pmj = [], array $override = []): string
    {
        $override = array_merge(['foto' => 'kolom/2026/10/ada.png'], $override);

        if (array_key_exists('foto', $pmj)) {
            $override['foto'] = $pmj['foto'];
            unset($pmj['foto']);
        }

        return $this->buatPegawai(array_merge([
            'id_provinsi_lahir' => $this->prov, 'id_kabupaten_kota_lahir' => $this->kab, 'id_agama' => $this->agama,
            'id_jenis_pegawai'  => $this->jenisPegawai, 'id_jenis_status' => $this->jenisStatus, 'npwp' => '1', 'nik' => '2',
            'bpjs_kes'          => '3', 'no_taspen' => '4', 'no_hp' => '5', 'jenis_kerabat' => 'Orang Tua', 'no_telp_kerabat' => '6',
            'status_pernikahan' => 1,
        ], $override), $pmj);
    }

    /**
     * @param array<string, mixed> $ubah
     *
     * @return array<string, mixed>
     */
    private function isian(array $ubah = []): array
    {
        return array_merge([
            'id_provinsi_lahir' => $this->prov, 'id_kabupaten_kota_lahir' => $this->kab, 'id_agama' => (string) $this->agama,
            'jenis_kelamin'     => '1', 'npwp' => '11', 'nik' => '22', 'bpjs_kes' => '33', 'no_taspen' => '44', 'no_hp' => '55',
            'jenis_kerabat'     => 'Orang Tua', 'no_telp_kerabat' => '66', 'status_pernikahan' => '1', 'email' => 'pegawai@contoh.test',
        ], $ubah);
    }

    /**
     * @return array{0: string, 1: AuthContext}
     */
    private function aktor(int $role): array
    {
        $nip = $this->pegawaiLengkap();

        return [$nip, $this->authUntukAkun($this->buatAkunUntuk($nip, $role))];
    }

    /**
     * @return array{0: string, 1: int, 2: array<string, mixed>}
     */
    private function aktorBaris(int $role): array
    {
        $nip = $this->pegawaiLengkap();
        $id  = $this->buatAkunUntuk($nip, $role);

        return [$nip, $id, (array) $this->db->table('pengguna')->where('id_pengguna', $id)->get()->getRowArray()];
    }

    private function auth(int $role, ?int $idSatker = null): AuthContext
    {
        $nip = $idSatker === null ? $this->buatPegawai() : $this->buatPegawaiDiSatker($idSatker);

        return $this->authUntukAkun($this->buatAkunUntuk($nip, $role));
    }

    /**
     * @return array<string, mixed>
     */
    private function pegawai(string $nip): array
    {
        return (array) $this->db->table('pegawai')->where('nip', $nip)->get()->getRowArray();
    }

    /**
     * @param array<string, mixed> $akun
     * @param array<string, mixed> $data
     */
    private function multipart(array $akun, string $path, array $data, UploadedFile $foto): TestResponse
    {
        service('superglobals')->setFilesArray(['foto' => [
            'name'     => $foto->getClientName(),
            'type'     => $foto->getClientMimeType(),
            'tmp_name' => $foto->getTempName(),
            'error'    => $foto->getError(),
            'size'     => (int) filesize($foto->getTempName()),
        ]]);

        try {
            // RouteCollection shared menyimpan verb request sebelumnya; tanpa reset, POST + _method=PUT berikutnya di
            // proses test yang sama tidak menemukan route PUT.
            Services::resetSingle('routes');
            Services::resetSingle('router');

            return $this->asUser($akun)->post($path, $data);
        } finally {
            service('superglobals')->setFilesArray([]);
            Services::resetSingle('request');
            Services::resetSingle('routes');
            Services::resetSingle('router');
        }
    }

    private function assertForbidden(callable $panggil): void
    {
        try {
            $panggil();
            $this->fail('Seharusnya 403');
        } catch (ForbiddenException) {
            $this->addToAssertionCount(1);
        }
    }

    /**
     * @param list<string> $kolom
     */
    private function assertErrors(array $kolom, callable $panggil): void
    {
        try {
            $panggil();
            $this->fail('Seharusnya 422: ' . implode(', ', $kolom));
        } catch (ValidationException $e) {
            foreach ($kolom as $k) {
                $this->assertArrayHasKey($k, $e->getErrors(), "errors.{$k}");
            }
        }
    }
}
