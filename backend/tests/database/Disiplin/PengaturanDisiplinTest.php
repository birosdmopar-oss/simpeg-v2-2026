<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Constants\Role;
use App\Libraries\Disiplin\HariKerjaDisiplin;
use App\Libraries\Disiplin\JenisHukumanDisiplin;
use App\Libraries\Disiplin\PenomoranDisiplin;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Tests\Support\AuthTestTrait;
use Tests\Support\Database\Seeds\AuthSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * MAKE-503 — fondasi BE modul Disiplin (PRD Disiplin v1.1 §7.2): `GET saya`, akses petugas aktif (AC-D02.1, AC-D02.2), Pengaturan
 * petugas/parameter/jenis hukuman/matriks (AC-D02.4, AC-D02.5, AC-D02.9), referensi, hari kerja dari kalender (AC-D02.3), dan
 * penomoran berurutan. Role per route disapu `KontrakMatriksRoleTest` (AC-D02.10).
 *
 * @internal
 */
final class PengaturanDisiplinTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    private const URL = 'api/v1/disiplin/';

    protected $seed = AuthSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
    }

    protected function tearDown(): void
    {
        $this->clearAuthState();
        parent::tearDown();
    }

    // -------------------------------------------------------------------- saya + akses (AC-D02.1, AC-D02.2)

    public function testSayaMemuatPeranAktifDanFlagMenu(): void
    {
        [$nipPic, $akunPic] = $this->petugas('pic');
        [$nipBiasa]         = $this->pegawaiBerakun();

        $admin = $this->data($this->asRole(Role::SUPER_ADMIN)->get(self::URL . 'saya'));
        $this->assertSame(['peran' => [], 'menu_petugas' => false, 'menu_pegawai' => false, 'menu_pengaturan' => true, 'jumlah_tugas' => 0], $admin);

        $biasa = $this->data($this->asNip($nipBiasa)->get(self::URL . 'saya'));
        $this->assertSame(['peran' => [], 'menu_petugas' => false, 'menu_pegawai' => true, 'menu_pengaturan' => false, 'jumlah_tugas' => 0], $biasa);

        $this->kasus($akunPic, 1);
        $this->db->table('dis_petugas')->insert(['id_pengguna' => $akunPic, 'peran' => 'keuangan', 'status' => 1]);
        $pic = $this->data($this->asNip($nipPic)->get(self::URL . 'saya'));
        $this->assertSame(['keuangan', 'pic'], $pic['peran']);
        $this->assertTrue($pic['menu_petugas']);
        $this->assertSame(1, $pic['jumlah_tugas'], 'kasus berjalan');

        // AC-D02.1: penugasan nonaktif atau akun nonaktif tidak dimuat.
        $this->db->table('dis_petugas')->where('id_pengguna', $akunPic)->where('peran', 'pic')->update(['status' => 2]);
        $this->assertSame(['keuangan'], $this->data($this->asNip($nipPic)->get(self::URL . 'saya'))['peran']);
        $this->assertSame(0, $this->data($this->asNip($nipPic)->get(self::URL . 'saya'))['jumlah_tugas']);
    }

    public function testEndpointPetugasMenolakBukanPetugasAktif(): void
    {
        [$nipPic, $akunPic] = $this->petugas('pic');
        [$nipKeu]           = $this->petugas('keuangan');
        [$nipBiasa]         = $this->pegawaiBerakun();

        // AC-D02.2: role 2 tanpa penugasan → 403 pada endpoint P/K dan Pengaturan baca.
        foreach (['referensi', 'pengaturan/parameter', 'pengaturan/jenis-hukuman', 'pengaturan/matriks', 'pengaturan/kode-alasan', 'pengaturan/jenis-dokumen'] as $path) {
            $this->harapGalat($this->asNip($nipBiasa)->get(self::URL . $path), 403, 'bukan_petugas_aktif', 'Anda bukan petugas aktif modul Disiplin.');
            $this->asNip($nipPic)->get(self::URL . $path)->assertStatus(200);
        }

        // Biro Keuangan: referensi boleh (P, K); Pengaturan baca hanya A dan P.
        $this->asNip($nipKeu)->get(self::URL . 'referensi')->assertStatus(200);
        $this->harapGalat($this->asNip($nipKeu)->get(self::URL . 'pengaturan/parameter'), 403, 'bukan_petugas_aktif', 'Anda bukan petugas aktif modul Disiplin.');

        // Super Admin bukan petugas (FD-29): Pengaturan baca boleh, referensi kasus ditolak filter route.
        $this->asRole(Role::SUPER_ADMIN)->get(self::URL . 'pengaturan/parameter')->assertStatus(200);
        $this->asRole(Role::SUPER_ADMIN)->get(self::URL . 'referensi')->assertStatus(403);

        // AC-D02.1: PIC dinonaktifkan → 403; akun nonaktif juga.
        $this->db->table('dis_petugas')->where('id_pengguna', $akunPic)->update(['status' => 2]);
        $this->harapGalat($this->asNip($nipPic)->get(self::URL . 'referensi'), 403, 'bukan_petugas_aktif', 'Anda bukan petugas aktif modul Disiplin.');
    }

    // -------------------------------------------------------------------- petugas (FD-29, K-19)

    public function testKelolaPetugasKandidatTambahStatusHapus(): void
    {
        [$nip, $akun] = $this->pegawaiBerakun(['nama' => 'Calon Petugas Disiplin']);
        $nipPppk      = $this->buatPegawai(['nama' => 'Calon Petugas PPPK']);
        $akunPppk     = $this->buatAkunUntuk($nipPppk, Role::PPPK);

        // MAKE-510 (K-40 = B): pola pencarian Registrasi, minimal 3 karakter dan maksimal 6 hasil.
        $this->harapGalat($this->kirim('get', 'pengaturan/petugas/kandidat?peran=pic&q=Ca'), 422, null, 'Kata kunci minimal 3 karakter.');
        $this->harapGalat($this->kirim('get', 'pengaturan/petugas/kandidat?peran=hakim&q=Calon'), 422, null, 'Peran tidak valid.');
        $kandidat = $this->data($this->kirim('get', 'pengaturan/petugas/kandidat?peran=pic&q=Calon'))['items'];
        $this->assertSame([$akun], array_column($kandidat, 'id_pengguna'), 'K-19 = A: hanya role 2');
        $this->assertStringStartsWith($nip . ' - Calon Petugas Disiplin', $kandidat[0]['label']);
        $this->assertSame(['id_pengguna', 'label', 'nip', 'nama', 'jabatan', 'unit'], array_keys($kandidat[0]), 'K-40: item pola Registrasi');
        $this->assertSame([$nip, 'Calon Petugas Disiplin'], [$kandidat[0]['nip'], $kandidat[0]['nama']]);

        $this->harapGalat($this->kirim('post', 'pengaturan/petugas', ['id_pengguna' => $akunPppk, 'peran' => 'pic']), 422, null, 'Akun tidak memenuhi syarat petugas.');
        $this->harapGalat($this->kirim('post', 'pengaturan/petugas', ['id_pengguna' => $akun, 'peran' => 'hakim']), 422, null, 'Peran tidak valid.');

        $res = $this->kirim('post', 'pengaturan/petugas', ['id_pengguna' => $akun, 'peran' => 'pic']);
        $res->assertStatus(201);
        $baru = $this->data($res);
        $this->assertSame(['id_pengguna' => $akun, 'peran' => 'pic', 'status' => 1, 'akun_memenuhi_syarat' => true, 'bisa_hapus' => true], array_intersect_key($baru, array_flip(['id_pengguna', 'peran', 'status', 'akun_memenuhi_syarat', 'bisa_hapus'])));

        // CR-407: DTO petugas memuat data pegawai terpisah (bentuk sama dengan item kandidat K-40); `label` tetap dikirim.
        $pmj     = $this->db->table('pegawai_mutasi_jabatan')->select('jabatan, unit')->where('nip', $nip)->get()->getRowArray();
        $pegawai = [
            'nip'     => $nip,
            'nama'    => 'Calon Petugas Disiplin',
            'jabatan' => trim((string) ($pmj['jabatan'] ?? '')) !== '' ? trim((string) $pmj['jabatan']) : null,
            'unit'    => trim((string) ($pmj['unit'] ?? '')) !== '' ? trim((string) $pmj['unit']) : null,
        ];
        $this->assertSame(
            ['id', 'id_pengguna', 'label', 'nip', 'nama', 'jabatan', 'unit', 'peran', 'status', 'akun_memenuhi_syarat', 'bisa_hapus', 'alasan_tidak_bisa_hapus', 'dibuat_pada', 'diubah_pada'],
            array_keys($baru),
        );
        $this->assertSame($pegawai, array_intersect_key($baru, $pegawai));
        $this->assertSame($pegawai, array_intersect_key($kandidat[0], $pegawai), 'sama dengan item kandidat');
        $this->assertSame($kandidat[0]['label'], $baru['label'], 'label lama tetap');
        $this->assertNotNull($pegawai['jabatan'], 'fixture punya jabatan');
        $daftar = $this->data($this->kirim('get', 'pengaturan/petugas?peran=pic'))['items'];
        $this->assertSame($pegawai, array_intersect_key($daftar[0], $pegawai), 'daftar petugas');
        $this->harapGalat($this->kirim('post', 'pengaturan/petugas', ['id_pengguna' => $akun, 'peran' => 'pic']), 422, 'petugas_duplikat', 'Akun ini sudah ditugaskan pada peran tersebut.');
        $this->assertSame([], $this->data($this->kirim('get', 'pengaturan/petugas/kandidat?peran=pic&q=Calon'))['items'], 'sudah ditugaskan');
        $this->kirim('post', 'pengaturan/petugas', ['id_pengguna' => $akun, 'peran' => 'keuangan'])->assertStatus(201);

        $id = $baru['id'];
        $this->assertSame(2, $this->data($this->kirim('patch', "pengaturan/petugas/{$id}/status", ['status' => 2]))['status']);
        $this->kirim('patch', "pengaturan/petugas/{$id}/status", ['status' => 2])->assertStatus(200);
        $this->harapGalat($this->kirim('patch', "pengaturan/petugas/{$id}/status", ['status' => 10]), 422, null, 'Status tidak valid.');
        $this->assertSame(1, $this->data($this->kirim('get', 'pengaturan/petugas?status=2'))['total']);

        // Hapus = status 10; tambah ulang mengaktifkan baris yang sama.
        $this->assertSame(['id' => $id], $this->data($this->kirim('delete', "pengaturan/petugas/{$id}")));
        $this->harapGalat($this->kirim('delete', "pengaturan/petugas/{$id}"), 404, null, 'Data tidak ditemukan.');
        $this->assertSame(['keuangan'], array_column($this->data($this->kirim('get', 'pengaturan/petugas'))['items'], 'peran'));
        $ulang = $this->data($this->kirim('post', 'pengaturan/petugas', ['id_pengguna' => $akun, 'peran' => 'pic']));
        $this->assertSame([$id, 1], [$ulang['id'], $ulang['status']]);

        // AC-D02.9: create 2, update = status 2 → 10 → 1 (PATCH sama tidak menulis).
        $this->assertSame(['create' => 2, 'update' => 3], $this->eventAudit('dis_petugas'));
    }

    public function testPetugasYangPernahMenanganiKasusTidakBisaDihapus(): void
    {
        [, $akun] = $this->petugas('pic');
        $id       = (int) $this->db->table('dis_petugas')->where('id_pengguna', $akun)->get()->getRow('id_petugas');
        $this->kasus($akun, 1);

        $item = $this->data($this->kirim('get', 'pengaturan/petugas'))['items'][0];
        $this->assertSame([false, 'Petugas ini sudah pernah menangani kasus sehingga tidak dapat dihapus. Nonaktifkan petugas ini.'], [$item['bisa_hapus'], $item['alasan_tidak_bisa_hapus']]);
        $this->harapGalat($this->kirim('delete', "pengaturan/petugas/{$id}"), 422, 'petugas_pernah_menangani', 'Petugas ini sudah pernah menangani kasus sehingga tidak dapat dihapus. Nonaktifkan petugas ini.');
        $this->kirim('patch', "pengaturan/petugas/{$id}/status", ['status' => 2])->assertStatus(200);
    }

    // -------------------------------------------------------------------- parameter (FD-18, AC-D02.4)

    public function testParameterNilaiDanBatasP09(): void
    {
        [$nipPic] = $this->petugas('pic');
        $daftar   = $this->data($this->asNip($nipPic)->get(self::URL . 'pengaturan/parameter'));
        $this->assertSame(['P02', 'P03', 'P04', 'P05', 'P07', 'P08', 'P09'], array_column($daftar, 'kode'));
        $this->assertSame([true, true], [$daftar[3]['kebijakan_internal'], $daftar[5]['kebijakan_internal']], 'P05, P08 kebijakan internal');

        $this->harapGalat($this->kirim('put', 'pengaturan/parameter/P09', ['nilai' => 29]), 422, null, 'Nilai harus bilangan bulat 1–28.');
        $this->harapGalat($this->kirim('put', 'pengaturan/parameter/P09', ['nilai' => 0]), 422, null, 'Nilai harus bilangan bulat 1–28.');
        $this->harapGalat($this->kirim('put', 'pengaturan/parameter/P02', ['nilai' => 'tiga']), 422, null, 'Nilai harus bilangan bulat ≥ 1.');
        $this->harapGalat($this->kirim('put', 'pengaturan/parameter/P02', ['nilai' => null]), 422, null, 'Nilai harus bilangan bulat ≥ 1.');
        $this->harapGalat($this->kirim('put', 'pengaturan/parameter/P99', ['nilai' => 3]), 404, null, 'Data tidak ditemukan.');

        $this->assertSame(28, $this->data($this->kirim('put', 'pengaturan/parameter/P09', ['nilai' => '28']))['nilai']);
        $this->kirim('put', 'pengaturan/parameter/P09', ['nilai' => 28])->assertStatus(200);
        $this->assertSame(['update' => 1], $this->eventAudit('dis_parameter'), 'nilai sama tidak menulis');
        $this->asNip($nipPic)->withBodyFormat('json')->put(self::URL . 'pengaturan/parameter/P09', ['nilai' => 5])->assertStatus(403);
    }

    // -------------------------------------------------------------------- jenis hukuman (FD-16, K-5, AC-D02.5)

    public function testJenisHukumanTambahUbahDanKunci(): void
    {
        $isi = [
            'untuk'          => 'PPPK',
            'tingkat'        => 'ringan',
            'nama'           => 'Teguran uji',
            'dasar'          => 'PP uji Ps 1',
            'upaya'          => 'keberatan',
            'masa_bulan'     => 0,
            'blokir_promosi' => true,
            'order'          => 9,
        ];
        $res = $this->kirim('post', 'pengaturan/jenis-hukuman', $isi);
        $res->assertStatus(201);
        $baru = $this->data($res);
        $this->assertSame(['PPPK', true, false, false, []], [$baru['untuk'], $baru['blokir_promosi'], $baru['blokir_kgb_pangkat'], $baru['terkunci'], $baru['kolom_terkunci']]);

        $this->harapGalat($this->kirim('post', 'pengaturan/jenis-hukuman', ['nama' => 'TEGURAN UJI'] + $isi), 422, 'jenis_duplikat', JenisHukumanDisiplin::PESAN_DUPLIKAT);
        $this->harapGalat($this->kirim('post', 'pengaturan/jenis-hukuman', ['tingkat' => 'fatal', 'nama' => 'Lain'] + $isi), 422, null, 'Tingkat hukuman tidak valid.');
        $this->harapGalat($this->kirim('post', 'pengaturan/jenis-hukuman', ['persen_tunkin' => 101, 'nama' => 'Lain'] + $isi), 422, null, 'Persentase tunjangan kinerja harus 1–100.');
        $this->harapGalat($this->kirim('post', 'pengaturan/jenis-hukuman', ['id_jenis_hukdis' => 999999, 'nama' => 'Lain'] + $isi), 422, null, 'Jenis hukdis tidak tersedia.');

        $id   = $baru['id'];
        $ubah = $this->data($this->kirim('put', "pengaturan/jenis-hukuman/{$id}", ['nama' => 'Teguran uji ubah', 'masa_bulan' => 3] + $isi));
        $this->assertSame(['Teguran uji ubah', 3], [$ubah['nama'], $ubah['masa_bulan']]);

        // Dipakai keputusan kasus → kolom kunci ditolak per kolom; kolom bebas tetap boleh.
        $kasus = $this->kasus($this->idAkunRole(Role::SUPER_ADMIN), 1);
        $this->db->table('dis_keputusan')->insert(['id_kasus' => $kasus, 'hasil' => 'terbukti', 'id_jenis_hukuman' => $id, 'hk_nama' => 'Teguran uji ubah']);
        $sekarang = ['nama' => 'Teguran uji ubah', 'masa_bulan' => 3] + $isi;

        $res = $this->kirim('put', "pengaturan/jenis-hukuman/{$id}", ['nama' => 'Nama baru', 'masa_bulan' => 6] + $sekarang);
        $this->harapGalat($res, 422, 'jenis_terkunci', JenisHukumanDisiplin::PESAN_TERKUNCI);
        $this->assertSame(['masa_bulan', 'nama'], $this->kunciErrors($res));
        $this->harapGalat($this->kirim('put', "pengaturan/jenis-hukuman/{$id}", ['blokir_promosi' => false] + $sekarang), 422, 'jenis_terkunci', JenisHukumanDisiplin::PESAN_TERKUNCI);

        $bebas = $this->data($this->kirim('put', "pengaturan/jenis-hukuman/{$id}", ['dasar' => 'PP uji Ps 2', 'order' => 3] + $sekarang));
        $this->assertSame(['PP uji Ps 2', 3, true], [$bebas['dasar'], $bebas['order'], $bebas['terkunci']]);
        $this->assertSame(2, $this->data($this->kirim('patch', "pengaturan/jenis-hukuman/{$id}/status", ['status' => 2]))['status']);

        $daftar = $this->data($this->kirim('get', 'pengaturan/jenis-hukuman?untuk=PPPK&status=2'));
        $this->assertSame([$id], array_column($daftar['items'], 'id'));
        $this->harapGalat($this->kirim('get', 'pengaturan/jenis-hukuman?untuk=ASN'), 422, null, 'Kelompok pegawai tidak valid.');

        // AC-D02.9: create 1, update 3 (ubah, bebas, status).
        $this->assertSame(['create' => 1, 'update' => 3], $this->eventAudit('dis_jenis_hukuman'));
    }

    // -------------------------------------------------------------------- matriks (K-2)

    public function testMatriksTambahUbahHapus(): void
    {
        $isi = ['penetap' => 'Sekretaris Kementerian', 'level' => 'jptm', 'pemutus' => 'Menteri Pariwisata', 'penetapan' => 'contoh'];
        $res = $this->kirim('post', 'pengaturan/matriks', $isi);
        $res->assertStatus(201);
        $baru = $this->data($res);
        $this->assertSame(['JPT Madya', 'Contoh', 1, true], [$baru['level_label'], $baru['penetapan_label'], $baru['status'], $baru['bisa_hapus']]);

        $this->harapGalat($this->kirim('post', 'pengaturan/matriks', $isi), 422, 'matriks_duplikat', 'Pejabat penetap ini sudah ada di matriks.');
        $this->harapGalat($this->kirim('post', 'pengaturan/matriks', ['level' => 'eselon'] + $isi), 422, null, 'Level penetap tidak valid.');

        $id   = $baru['id'];
        $ubah = $this->data($this->kirim('put', "pengaturan/matriks/{$id}", ['penetapan' => 'ditetapkan'] + $isi));
        $this->assertSame('Ditetapkan Biro Hukum', $ubah['penetapan_label']);
        $this->assertCount(2, $this->data($this->kirim('get', 'pengaturan/matriks'))['items'], 'seed PPK + baris baru');

        // Dipakai analisis kasus → tidak bisa dihapus.
        $kasus = $this->kasus($this->idAkunRole(Role::SUPER_ADMIN), 1);
        $this->db->table('dis_analisis')->insert(['id_kasus' => $kasus, 'id_matriks' => $id]);
        $this->harapGalat($this->kirim('delete', "pengaturan/matriks/{$id}"), 422, 'matriks_dipakai', 'Baris matriks ini sudah dipakai kasus sehingga tidak dapat dihapus. Nonaktifkan baris ini.');
        $this->db->table('dis_analisis')->where('id_kasus', $kasus)->delete();
        $this->assertSame(['id' => $id], $this->data($this->kirim('delete', "pengaturan/matriks/{$id}")));
        $this->assertSame(['create' => 1, 'delete' => 1, 'update' => 1], $this->eventAudit('dis_matriks_kewenangan'));
    }

    // -------------------------------------------------------------------- referensi

    public function testReferensiDanDaftarTetap(): void
    {
        [$nipPic] = $this->petugas('pic');
        $ref      = $this->data($this->asNip($nipPic)->get(self::URL . 'referensi'));

        $this->assertCount(7, $ref['sumber']);
        $this->assertCount(14, $ref['pola']);
        $this->assertSame(['atasan', 'tim', 'timapip', 'aph', 'instansi'], array_column($ref['kewenangan'], 'kode'));
        $this->assertSame(['sangat_kuat', 'kuat', 'pendukung', 'tidak_terkait'], array_column($ref['keterkaitan'], 'kode'));
        $this->assertSame(['PNS', 'PPPK', 'KE'], array_keys($ref['jenis_hukuman']));
        $this->assertNotContains(2, array_column($ref['jenis_hukuman']['PNS'], 'status'), 'hanya jenis aktif');
        $this->assertSame(['ppk'], array_column($ref['penetap'], 'level'), 'hanya matriks ditetapkan');
        $this->assertCount(7, $ref['parameter']);

        $this->assertCount(10, $this->data($this->kirim('get', 'pengaturan/kode-alasan')));
        $dokumen = $this->data($this->kirim('get', 'pengaturan/jenis-dokumen'));
        $this->assertCount(24, $dokumen, '23 seed DBV-501 + D6.5 DBV-507');
        $this->assertSame(['kode', 'nama', 'tahap', 'jalur', 'status'], array_keys($dokumen[0]));
    }

    // -------------------------------------------------------------------- hari kerja (AC-D02.3), penomoran (K-9)

    public function testHariKerjaMemakaiLiburBerstatus1Saja(): void
    {
        $this->db->table('hari_libur')->insertBatch([
            ['tgl_mulai' => '2031-03-05', 'tgl_akhir' => '2031-03-06', 'nama_libur' => 'Libur uji aktif', 'status' => 1],
            ['tgl_mulai' => '2031-03-07', 'tgl_akhir' => '2031-03-07', 'nama_libur' => 'Libur uji nonaktif', 'status' => 2],
        ]);

        // 2031-03-04 Selasa: Rabu/Kamis libur aktif, Jumat libur nonaktif tetap hari kerja.
        $this->assertSame('2031-03-07', HariKerjaDisiplin::kalenderTambah('2031-03-04', 1));
        $this->assertSame('2031-03-10', HariKerjaDisiplin::kalenderTambah('2031-03-04', 2));
        $this->assertSame(2, HariKerjaDisiplin::kalenderSelisih('2031-03-04', '2031-03-10'));
    }

    public function testPenomoranUrutPerJenisDanTahun(): void
    {
        $nomor = new PenomoranDisiplin($this->db);

        $this->assertSame([1, 2, 1, 1, 3], [
            $nomor->ambil('kasus', 2031), $nomor->ambil('kasus', 2031), $nomor->ambil('koreksi_data', 2031), $nomor->ambil('kasus', 2032),
            $nomor->ambil('kasus', 2031),
        ]);
    }

    // ------------------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed>|null $body
     */
    private function kirim(string $verb, string $path, ?array $body = null): TestResponse
    {
        $req = $this->asRole(Role::SUPER_ADMIN);

        if ($body !== null) {
            $req = $req->withBodyFormat('json');
        }

        return $req->{$verb}(self::URL . $path, $body ?? []);
    }

    private function harapGalat(TestResponse $res, int $status, ?string $kode, string $pesan): void
    {
        $res->assertStatus($status);
        $body = $this->json($res);
        $this->assertSame($pesan, $body['message'] ?? null, (string) $res->getJSON());
        $this->assertSame($kode, $body['code'] ?? null);
    }

    /**
     * @return list<string>
     */
    private function kunciErrors(TestResponse $res): array
    {
        $kunci = array_keys((array) ($this->json($res)['errors'] ?? []));
        sort($kunci);

        return $kunci;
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
     * Pegawai aktif + akun role 2 aktif.
     *
     * @param array<string, mixed> $pegawai
     *
     * @return array{0: string, 1: int} NIP, id_pengguna
     */
    private function pegawaiBerakun(array $pegawai = []): array
    {
        $nip = $this->buatPegawai($pegawai);

        return [$nip, $this->buatAkunUntuk($nip, Role::PEGAWAI)];
    }

    /**
     * Pegawai berakun + penugasan aktif `$peran`.
     *
     * @return array{0: string, 1: int}
     */
    private function petugas(string $peran): array
    {
        [$nip, $akun] = $this->pegawaiBerakun();
        $this->db->table('dis_petugas')->insert(['id_pengguna' => $akun, 'peran' => $peran, 'status' => 1]);

        return [$nip, $akun];
    }

    private function kasus(int $akun, int $urut): int
    {
        $this->db->table('dis_kasus')->insert([
            'nomor'         => sprintf('DT-2031-%04d', $urut),
            'tahun'         => 2031,
            'urut'          => $urut,
            'tahap_mulai'   => '2031-01-02',
            'nip_terlapor'  => $this->buatPegawai(),
            'jenis_asn'     => 'PNS',
            'sumber'        => 1,
            'tgl_diterima'  => '2031-01-02',
            'pelapor_jenis' => 'anonim',
            'uraian'        => 'Uraian uji',
            'dibuat_oleh'   => $akun,
        ]);

        return (int) $this->db->insertID();
    }

    private function idAkunRole(int $role): int
    {
        return (int) $this->db->table('pengguna')->where('username', AuthSeeder::nipForRole($role))->get()->getRow('id_pengguna');
    }

    /**
     * @return array<string, int> event => jumlah, urut kunci
     */
    private function eventAudit(string $entitas): array
    {
        $e = array_map('intval', array_column($this->db->table('audit_logs')->select('event, COUNT(*) AS n')->where('entity', $entitas)->groupBy('event')->get()->getResultArray(), 'n', 'event'));
        ksort($e);

        return $e;
    }
}
