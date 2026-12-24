<?php

declare(strict_types=1);

namespace Tests\Notifikasi;

use App\Constants\Role;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Notifikasi\Pengajuan\PengajuanSayaService;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\Database\Seeds\AuthSeeder;
use Tests\Support\DatabaseTestCase;

/**
 * CR-242 History Pengajuan pegawai (putusan Horii 09-12-2026 K-1..K-13): pemilik vs bukan, definisi pengajuan (K-2),
 * normalisasi status, filter jenis/status/q, paginasi + pemecah seri, detail (404 bukan milik), biodata, role 6 (K-6).
 *
 * @internal
 */
final class PengajuanSayaTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;

    protected $seed = AuthSeeder::class;

    private const BASE = 'api/v1/notifikasi/pengajuan';

    private string $nip;
    private string $nipLain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        $this->nip     = AuthSeeder::nipForRole(Role::PEGAWAI);
        $this->nipLain = AuthSeeder::nipForRole(Role::PPPK);
        $this->daftarkanPegawai(...array_column(AuthSeeder::accounts(), 'nip'));
    }

    protected function tearDown(): void
    {
        $this->clearAuthState();
        Services::reset(true);
        parent::tearDown();
    }

    public function testRoleNonPegawaiDitolak(): void
    {
        foreach ([Role::SUPER_ADMIN, Role::ADMIN_SATKER, Role::PIMPINAN] as $role) {
            $this->asRole($role)->get(self::BASE)->assertStatus(403);
            $this->asRole($role)->get(self::BASE . '/alamat/1')->assertStatus(403);
        }
    }

    public function testDefinisiPengajuanDanNormalisasiStatus(): void
    {
        $menunggu   = $this->alamat(['status' => 0, 'alamat' => 'Jalan Menunggu', 'updated_at' => '2026-11-05 08:00:00', 'created_at' => '2026-11-01 08:00:00']);
        $disetujui  = $this->alamat(['status' => 1, 'alamat' => 'Jalan Setuju', 'approved_by' => 1, 'notif_date' => '2026-11-03 10:00:00', 'show_notif' => 3, 'created_at' => '2026-11-02 08:00:00']);
        $lewatNotif = $this->alamat(['status' => 1, 'alamat' => 'Diubah role 3', 'notif_date' => '2026-11-04 10:00:00', 'show_notif' => 1, 'created_at' => '2026-11-02 07:00:00']);
        $ditolak    = $this->alamat(['status' => 2, 'alamat' => 'Jalan Tolak', 'reason_note' => 'Berkas kurang', 'created_at' => '2026-10-30 08:00:00']);
        $this->alamat(['status' => 1, 'alamat' => 'Input admin langsung', 'created_at' => '2026-11-06 08:00:00']);
        $this->alamat(['status' => 10, 'alamat' => 'Ditarik', 'created_at' => '2026-11-06 09:00:00']);
        $this->alamat(['status' => 0, 'alamat' => 'Milik orang lain'], $this->nipLain);
        $diproses = $this->seminar(['status' => 3, 'nama_seminar' => 'Seminar Ditinjau', 'created_at' => '2026-10-01 08:00:00', 'updated_at' => '2026-10-02 08:00:00']);

        $data = $this->daftar();
        $ids  = array_column($data['items'], 'id');

        $this->assertSame(["alamat:{$menunggu}", "alamat:{$disetujui}", "alamat:{$lewatNotif}", "alamat:{$ditolak}", "seminar:{$diproses}"], $ids, 'urut tanggal_pengajuan DESC; input admin langsung, status 10, NIP lain tidak tampil');
        $this->assertSame(5, $data['total']);
        $this->assertSame(['menunggu' => 2, 'disetujui' => 2, 'ditolak' => 1], $data['jumlah_per_status']);

        $item = array_column($data['items'], null, 'id');
        $this->assertSame([0, 'Menunggu', '2026-11-05T08:00:00Z', null, null], [$item["alamat:{$menunggu}"]['status'], $item["alamat:{$menunggu}"]['status_label'], $item["alamat:{$menunggu}"]['tanggal_pengajuan'], $item["alamat:{$menunggu}"]['tanggal_diproses'], $item["alamat:{$menunggu}"]['dibaca']]);
        $this->assertSame([1, '2026-11-03T10:00:00Z', true], [$item["alamat:{$disetujui}"]['status'], $item["alamat:{$disetujui}"]['tanggal_diproses'], $item["alamat:{$disetujui}"]['dibaca']]);
        $this->assertFalse($item["alamat:{$lewatNotif}"]['dibaca'], 'show_notif 1 = belum dibaca (K-10)');
        $this->assertSame([2, 'Berkas kurang', 'Jalan Tolak'], [$item["alamat:{$ditolak}"]['status'], $item["alamat:{$ditolak}"]['reason_note'], $item["alamat:{$ditolak}"]['ringkasan']]);
        $this->assertNotNull($item["alamat:{$ditolak}"]['tanggal_diproses'], 'fallback updated_at bila notif_date NULL');
        $this->assertSame([0, 'Menunggu', '2026-10-02T08:00:00Z'], [$item["seminar:{$diproses}"]['status'], $item["seminar:{$diproses}"]['status_label'], $item["seminar:{$diproses}"]['tanggal_pengajuan']], 'status 3 saat flag Diproses nonaktif → Menunggu');
        $this->assertSame(['riwayat', "/notifikasi/pengajuan/alamat/{$menunggu}"], [$item["alamat:{$menunggu}"]['kelompok'], $item["alamat:{$menunggu}"]['url_fe']]);
    }

    public function testFilterJenisStatusCariDanPaginasi(): void
    {
        foreach (range(1, 3) as $i) {
            $this->alamat(['status' => 0, 'alamat' => "Jalan 50%_{$i}", 'updated_at' => '2026-11-01 08:00:00']);
        }

        $this->seminar(['status' => 2, 'nama_seminar' => 'Seminar Kebijakan', 'created_at' => '2026-11-01 08:00:00']);

        $hal1 = $this->daftar('?per_page=2&page=1');
        $hal2 = $this->daftar('?per_page=2&page=2');
        $this->assertSame(4, $hal1['total']);
        $this->assertCount(2, $hal1['items']);
        $this->assertCount(2, $hal2['items']);
        $this->assertSame([], array_intersect(array_column($hal1['items'], 'id'), array_column($hal2['items'], 'id')), 'pemecah seri jenis, id stabil');
        $this->assertSame('alamat', $hal1['items'][0]['jenis'], 'seri waktu sama: jenis ASC');

        $this->assertSame(1, $this->daftar('?jenis=seminar')['total']);
        $this->assertSame(4, $this->daftar('?jenis=riwayat')['total']);
        $this->assertSame(0, $this->daftar('?jenis=karpeg')['total']);
        $this->assertSame(1, $this->daftar('?status=ditolak')['total']);
        $this->assertSame(3, $this->daftar('?status=menunggu')['jumlah_per_status']['menunggu']);
        $this->assertSame(3, $this->daftar('?status=menunggu')['total']);

        $this->assertSame(1, $this->daftar('?q=' . rawurlencode('50%_2'))['total'], 'karakter LIKE di-escape');
        $this->assertSame(0, $this->daftar('?q=' . rawurlencode('%x'))['total']);
        $this->assertSame(1, $this->daftar('?q=kebijakan')['total']);
        $this->assertSame(3, $this->daftar('?q=' . rawurlencode('Alamat'))['total'], 'label jenis ikut dicari');

        foreach (['?jenis=jabatan', '?jenis=tidak-ada', '?status=diproses', '?q=' . str_repeat('a', 101)] as $salah) {
            $this->asRole(Role::PEGAWAI)->get(self::BASE . $salah)->assertStatus(422);
        }
    }

    public function testDetailRiwayatPemilikDanBukanPemilik(): void
    {
        $milik = $this->seminar(['status' => 1, 'nama_seminar' => 'Seminar Milik', 'approved_by' => $this->idPengguna(Role::SUPER_ADMIN), 'notif_date' => '2026-11-02 08:00:00']);
        $lain  = $this->seminar(['status' => 0, 'nama_seminar' => 'Seminar Lain'], $this->nipLain);
        $admin = $this->alamat(['status' => 1, 'alamat' => 'Input admin']);
        $hapus = $this->alamat(['status' => 10, 'alamat' => 'Dihapus']);

        $res = $this->asRole(Role::PEGAWAI)->get(self::BASE . "/seminar/{$milik}");
        $res->assertStatus(200);
        $d = $this->json($res)['data'];
        $this->assertSame("seminar:{$milik}", $d['id']);
        $this->assertNotNull($d['approver']);
        $this->assertNull($d['perubahan']);
        $this->assertContains('Seminar Milik', array_column($d['nilai_diajukan'], 'nilai'));
        $this->assertSame([], $d['berkas']);
        $this->assertStringContainsString('?tab=seminar', $d['url_kelola_data']);

        foreach (["seminar/{$lain}", "alamat/{$admin}", "alamat/{$hapus}", 'seminar/999999', 'jabatan/1', 'tidak-ada/1'] as $path) {
            $this->asRole(Role::PEGAWAI)->get(self::BASE . "/{$path}")->assertStatus(404);
        }

        $this->asRole(Role::PPPK)->get(self::BASE . "/seminar/{$lain}")->assertStatus(200);
    }

    public function testBiodataNormalisasiDanDetail(): void
    {
        $menunggu  = $this->hist(['flag_update' => 1, 'kolom_diajukan' => 'nama', 'nama' => 'Nama Baru', 'created_at' => '2026-11-03 08:00:00']);
        $disetujui = $this->hist(['flag_update' => 3, 'kolom_diajukan' => null, 'notif_date' => '2026-11-02 09:00:00', 'show_notif' => 1, 'created_at' => '2026-11-01 08:00:00']);
        $ditolak   = $this->hist(['flag_update' => 2, 'kolom_diajukan' => 'no_hp', 'no_hp' => '0800', 'reason_note' => 'Tidak valid', 'created_at' => '2026-10-31 08:00:00']);
        $this->hist(['flag_update' => 0, 'created_at' => '2026-11-04 08:00:00']);
        $this->hist(['flag_update' => 1, 'status' => 10, 'created_at' => '2026-11-04 08:00:00']);

        $data = $this->daftar('?jenis=biodata');
        $this->assertSame(["biodata:{$menunggu}", "biodata:{$disetujui}", "biodata:{$ditolak}"], array_column($data['items'], 'id'));
        $this->assertSame([0, 1, 2], array_column($data['items'], 'status'), 'flag_update 1→0, 3→1, 2→2');
        $this->assertSame('Nama', $data['items'][0]['ringkasan']);
        $this->assertSame([false, null], [$data['items'][1]['dibaca'], $data['items'][0]['dibaca']]);

        $d = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE . "/biodata/{$menunggu}"))['data'];
        // CR-241 K-4: `nilai_tampil` / `lama_tampil` / `baru_tampil` aditif.
        $this->assertSame([['field' => 'nama', 'label' => 'Nama', 'nilai' => 'Nama Baru', 'nilai_tampil' => 'Nama Baru']], $d['nilai_diajukan']);
        $this->assertSame([['field' => 'nama', 'label' => 'Nama', 'lama' => 'Pegawai Uji ' . $this->nip, 'baru' => 'Nama Baru', 'lama_tampil' => 'Pegawai Uji ' . $this->nip, 'baru_tampil' => 'Nama Baru']], $d['perubahan'], '"Data saat ini" hanya untuk Menunggu');

        $d = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE . "/biodata/{$ditolak}"))['data'];
        $this->assertNull($d['perubahan'], 'sudah diputus → tanpa perbandingan (P-6)');
        $this->assertSame([['field' => 'no_hp', 'label' => 'No. HP', 'nilai' => '0800', 'nilai_tampil' => '0800']], $d['nilai_diajukan']);
        $this->assertSame('Tidak valid', $d['reason_note']);

        $d = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE . "/biodata/{$disetujui}"))['data'];
        $this->assertGreaterThan(5, count($d['nilai_diajukan']), 'kolom_diajukan NULL = semua kelompok');

        $this->asRole(Role::PPPK)->get(self::BASE . "/biodata/{$menunggu}")->assertStatus(404);
    }

    public function testCariBiodataMenurutIsianYangDiajukan(): void
    {
        $this->hist(['flag_update' => 1, 'kolom_diajukan' => 'no_hp,no_taspen', 'created_at' => '2026-11-03 08:00:00']);
        $this->hist(['flag_update' => 1, 'kolom_diajukan' => 'nama', 'created_at' => '2026-11-02 08:00:00']);

        $this->assertSame(1, $this->daftar('?q=taspen')['total']);
        $this->assertSame(1, $this->daftar('?q=HP')['total']);
        $this->assertSame(2, $this->daftar('?q=biodata')['total'], 'judul tetap dicari');
        // CR-380 (O-64): "per" cocok dengan judul (PERubahan) dan satu nama isian (PERnikahan) → semua pengajuan tampil.
        $this->assertSame(2, $this->daftar('?q=per')['total'], 'judul yang cocok tidak dipersempit nama isian');
        $this->assertSame(0, $this->daftar('?q=agama')['total']);

        // Pengajuan lama (NULL) memuat semua isian.
        $this->hist(['flag_update' => 1, 'kolom_diajukan' => null, 'created_at' => '2026-11-01 08:00:00']);
        $this->assertSame(1, $this->daftar('?q=agama')['total']);
    }

    public function testPttHanyaJenisLegacyUl6(): void
    {
        $nipPtt = AuthSeeder::nipForRole(Role::PTT);
        $this->alamat(['status' => 0, 'alamat' => 'Alamat PTT'], $nipPtt);
        $seminar = $this->seminar(['status' => 0, 'nama_seminar' => 'Seminar PTT'], $nipPtt);

        $data = $this->json($this->asRole(Role::PTT)->get(self::BASE))['data'];
        $this->assertSame(['alamat'], array_column($data['items'], 'jenis'));
        $this->asRole(Role::PTT)->get(self::BASE . '?jenis=seminar')->assertStatus(422);
        $this->asRole(Role::PTT)->get(self::BASE . "/seminar/{$seminar}")->assertStatus(404);
    }

    public function testAkunTanpaNipDaftarKosong(): void
    {
        $auth = $this->createMock(AuthContext::class);
        $auth->method('role')->willReturn(Role::PEGAWAI);
        $auth->method('nip')->willReturn(null);

        $hasil = (new PengajuanSayaService())->daftar($auth, []);
        $this->assertSame([0, []], [$hasil['total'], $hasil['items']]);
    }

    public function testCariApostrofDanBackslash(): void
    {
        $this->alamat(['status' => 0, 'alamat' => "Jalan Ma'ruf"]);
        $this->alamat(['status' => 0, 'alamat' => 'Gang C:\\Lama']);

        $this->assertSame(1, $this->daftar('?q=' . rawurlencode("Ma'ruf"))['total'], 'apostrof tidak di-escape ganda');
        $this->assertSame(1, $this->daftar('?q=' . rawurlencode('C:\\Lama'))['total'], 'backslash literal');
    }

    public function testUsulanKartuLabelJenisKelaminDanBerkas(): void
    {
        $berkas   = ['file_1' => 'arsip/sk-cpns.pdf', 'file_2' => 'arsip/sk-pns.pdf', 'file_3' => 'a.pdf', 'file_4' => 'b.pdf', 'file_5' => 'c.jpg'];
        $menunggu = $this->kartu('riwayat_karpeg', ['status' => 0] + $berkas);
        $setuju   = $this->kartu('riwayat_karpeg', ['status' => 1, 'notif_date' => '2026-11-02 08:00:00'] + $berkas);
        $tolak    = $this->kartu('riwayat_karpeg', ['status' => 2, 'reason_note' => 'Foto buram'] + $berkas);
        $karis    = $this->kartu('riwayat_kariskarsu', ['status' => 0] + $berkas);

        $data = $this->daftar('?jenis=karpeg');
        $this->assertEqualsCanonicalizing([$menunggu, $setuju, $tolak], array_map(static fn (string $id): int => (int) explode(':', $id)[1], array_column($data['items'], 'id')));
        $this->assertSame(['menunggu' => 1, 'disetujui' => 1, 'ditolak' => 1], $data['jumlah_per_status']);
        $this->assertSame(['karpeg'], array_values(array_unique(array_column($data['items'], 'kelompok'))));

        $this->assertSame('Karis', $this->daftar('?jenis=kariskarsu')['items'][0]['label_jenis'], 'jenis kelamin 1 → Karis (K-7)');
        $this->db->table('pegawai')->where('nip', $this->nip)->update(['jenis_kelamin' => 2]);
        $this->assertSame('Karsu', $this->daftar('?jenis=kariskarsu')['items'][0]['label_jenis'], 'jenis kelamin 2 → Karsu (K-7)');

        $d = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE . "/karpeg/{$menunggu}"))['data'];
        $this->assertSame(
            // CR-241 (T-11): nama berkas kolom = label + ekstensi, bukan basename path penyimpanan; `format` aditif.
            ['label' => 'SK CPNS', 'nama_berkas' => 'SK CPNS.pdf', 'format' => 'pdf', 'url_unduh' => '/pegawai/' . rawurlencode($this->nip) . "/riwayat/karpeg/{$menunggu}/berkas/file_1"],
            $d['berkas'][0],
            'label dari Karpeg::BERKAS; url relatif baseURL api/v1',
        );
        $this->assertSame('/karpeg-karis?jenis=karpeg', $d['url_kelola_data']);
        $this->asRole(Role::PEGAWAI)->get(self::BASE . "/kariskarsu/{$karis}")->assertStatus(200);
    }

    public function testStatusNullDikecualikan(): void
    {
        $this->db->table('riwayat_pendidikan')->insert(['nip' => $this->nip, 'tgl_lulus' => '2010-08-01', 'status' => null, 'institusi_pendidikan' => 'Impor Tanpa Status']);
        $nullId = (int) $this->db->insertID();
        $this->db->table('riwayat_pendidikan')->insert(['nip' => $this->nip, 'tgl_lulus' => '2012-08-01', 'status' => 0, 'institusi_pendidikan' => 'Kampus Uji']);

        $data = $this->daftar('?jenis=pendidikan');
        $this->assertSame(['Kampus Uji'], array_column($data['items'], 'ringkasan'));
        $this->asRole(Role::PEGAWAI)->get(self::BASE . "/pendidikan/{$nullId}")->assertStatus(404);
    }

    public function testFlagDiprosesAktifStatusTigaTetapTiga(): void
    {
        $id   = $this->seminar(['status' => 3, 'nama_seminar' => 'Seminar Ditinjau', 'updated_at' => '2026-11-07 08:00:00']);
        $auth = $this->createMock(AuthContext::class);
        $auth->method('role')->willReturn(Role::PEGAWAI);
        $auth->method('nip')->willReturn($this->nip);
        $svc = new PengajuanSayaService(null, null, null, true);

        $hasil = $svc->daftar($auth, ['status' => 'menunggu']);
        $this->assertSame(1, $hasil['total']);
        $this->assertSame(1, $hasil['jumlah_per_status']['menunggu']);
        $this->assertSame([3, 'Diproses', '2026-11-07T08:00:00Z', "seminar:{$id}"], [$hasil['items'][0]['status'], $hasil['items'][0]['status_label'], $hasil['items'][0]['tanggal_pengajuan'], $hasil['items'][0]['id']]);
    }

    public function testPttMelihatBiodataSendiri(): void
    {
        $nipPtt = AuthSeeder::nipForRole(Role::PTT);
        $this->db->table('pegawai_hist')->insert(['nip' => $nipPtt, 'nama' => 'Nama PTT', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'flag_update' => 1, 'kolom_diajukan' => 'nama']);
        $id = (int) $this->db->insertID();

        $data = $this->json($this->asRole(Role::PTT)->get(self::BASE . '?jenis=biodata'))['data'];
        $this->assertSame(["biodata:{$id}"], array_column($data['items'], 'id'));
        $this->asRole(Role::PTT)->get(self::BASE . "/biodata/{$id}")->assertStatus(200);
    }

    public function testPemecahSeriIdTurunDalamSatuJenis(): void
    {
        $a = $this->alamat(['status' => 0, 'alamat' => 'Seri A', 'updated_at' => '2026-11-01 08:00:00']);
        $b = $this->alamat(['status' => 0, 'alamat' => 'Seri B', 'updated_at' => '2026-11-01 08:00:00']);

        $this->assertSame(["alamat:{$b}", "alamat:{$a}"], array_column($this->daftar()['items'], 'id'));
    }

    /**
     * CR-356 (K-16): angka lonceng pegawai = hasil (Disetujui/Ditolak) yang belum dibaca; menunggu dan yang sudah dibaca
     * tidak ikut.
     */
    public function testJumlahBelumDibacaSamaDenganIsiPanel(): void
    {
        $this->alamat(['status' => 0, 'alamat' => 'Menunggu', 'show_notif' => 1]);
        $this->alamat(['status' => 1, 'alamat' => 'Setuju baru', 'show_notif' => 1, 'notif_date' => '2026-11-02 08:00:00']);
        $this->alamat(['status' => 2, 'alamat' => 'Tolak baru', 'show_notif' => 1]);
        $this->alamat(['status' => 1, 'alamat' => 'Sudah dibaca', 'show_notif' => 2, 'notif_date' => '2026-11-02 08:00:00']);

        $belum = count(array_filter($this->daftar()['items'], static fn (array $i): bool => $i['dibaca'] === false));
        $this->assertSame(2, $belum);

        $ringkasan = $this->json($this->asRole(Role::PEGAWAI)->get('api/v1/notifikasi/ringkasan'))['data'];
        $this->assertSame($belum, $ringkasan['pengajuan_belum_dibaca']);
        $this->assertNull($this->json($this->asRole(Role::SUPER_ADMIN)->get('api/v1/notifikasi/ringkasan'))['data']['pengajuan_belum_dibaca'], 'role tanpa panel');
    }

    /**
     * CR-241 K-5 (putusan Horii 09-12-2026): nama approver = `NamaPemroses` (bergelar); akun tanpa nama pegawai → null,
     * cadangan username dihapus.
     */
    public function testApproverNamaBergelarTanpaCadanganUsername(): void
    {
        $admin = $this->idPengguna(Role::SUPER_ADMIN);
        $satu  = $this->alamat(['status' => 1, 'alamat' => 'A', 'approved_by' => $admin, 'notif_date' => '2026-11-02 08:00:00']);
        $d     = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE . "/alamat/{$satu}"))['data'];
        $this->assertSame(['nama' => 'Pegawai Uji ' . AuthSeeder::nipForRole(Role::SUPER_ADMIN)], $d['approver']);

        $pimpinan = $this->idPengguna(Role::PIMPINAN);
        $username = AuthSeeder::nipForRole(Role::PIMPINAN);
        $this->db->table('pegawai')->where('nip', $username)->update(['nama' => '']);
        $this->db->table('pengguna')->where('id_pengguna', $pimpinan)->update(['name' => null]);
        $dua = $this->alamat(['status' => 2, 'alamat' => 'B', 'approved_by' => $pimpinan]);
        $d   = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE . "/alamat/{$dua}"))['data'];
        $this->assertNull($d['approver'], 'nama pegawai kosong → null (username tidak pernah dikirim)');

        // CR-356 (K-14): akun tanpa pegawai (nama pegawai kosong) → nama akun; username tetap tidak dikirim.
        $this->db->table('pengguna')->where('id_pengguna', $pimpinan)->update(['name' => 'Admin Biro']);
        $d = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE . "/alamat/{$dua}"))['data'];
        $this->assertSame(['nama' => 'Admin Biro'], $d['approver']);

        $tiga = $this->alamat(['status' => 2, 'alamat' => 'C', 'approved_by' => 999999]);
        $this->assertNull($this->json($this->asRole(Role::PEGAWAI)->get(self::BASE . "/alamat/{$tiga}"))['data']['approver']);
    }

    /**
     * @param array<string, mixed> $kolom
     */
    private function kartu(string $tabel, array $kolom): int
    {
        $this->db->table($tabel)->insert($kolom + ['nip' => $this->nip]);

        return (int) $this->db->insertID();
    }

    /**
     * @return array<string, mixed>
     */
    private function daftar(string $query = ''): array
    {
        $res = $this->asRole(Role::PEGAWAI)->get(self::BASE . $query);
        $res->assertStatus(200);

        return $this->json($res)['data'];
    }

    /**
     * @param array<string, mixed> $kolom
     */
    private function alamat(array $kolom, ?string $nip = null): int
    {
        $this->db->table('riwayat_alamat')->insert($kolom + ['nip' => $nip ?? $this->nip, 'jenis_alamat' => 1]);

        return (int) $this->db->insertID();
    }

    /**
     * @param array<string, mixed> $kolom
     */
    private function seminar(array $kolom, ?string $nip = null): int
    {
        $this->db->table('riwayat_seminar')->insert($kolom + ['nip' => $nip ?? $this->nip]);

        return (int) $this->db->insertID();
    }

    /**
     * @param array<string, mixed> $kolom
     */
    private function hist(array $kolom): int
    {
        $this->db->table('pegawai_hist')->insert($kolom + ['nip' => $this->nip, 'nama' => 'Pegawai Uji ' . $this->nip, 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1]);

        return (int) $this->db->insertID();
    }

    private function idPengguna(int $role): int
    {
        return (int) $this->db->table('pengguna')->where('username', AuthSeeder::nipForRole($role))->get()->getRow('id_pengguna');
    }
}
