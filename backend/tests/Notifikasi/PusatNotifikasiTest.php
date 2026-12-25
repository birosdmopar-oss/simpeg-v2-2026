<?php

declare(strict_types=1);

namespace Tests\Notifikasi;

use App\Constants\Role;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\Database\Seeds\AuthSeeder;
use Tests\Support\DatabaseTestCase;

/**
 * F-08 Pusat Notifikasi (MAKE-085, PRD Fase 7 v2.0 §5.9): ringkasan lonceng, daftar gabungan S1 (`inbox` v2) + S2
 * (`show_notif`), tandai dibaca (Q7-31), hapus (S2 saja, Q7-33), role ikut legacy (Q7-29), butuh approval, histori,
 * dan regresi BP8-1 (alur pusat notifikasi tidak menyentuh `disiplin_ticket*`).
 *
 * @internal
 */
final class PusatNotifikasiTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;

    protected $seed = AuthSeeder::class;

    private const BASE = 'api/v1/notifikasi';

    private string $nipPegawai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        $this->nipPegawai = AuthSeeder::nipForRole(Role::PEGAWAI);
        $this->daftarkanPegawai(...array_column(AuthSeeder::accounts(), 'nip'));
    }

    protected function tearDown(): void
    {
        $this->clearAuthState();
        Services::reset(true);
        parent::tearDown();
    }

    /**
     * CR-113 (CI #711): cache daftar tabel CI4 yang basi — seperti sesudah migrasi awal di proses ber-DB baru, ketika tabel
     * dari `CREATE TABLE` SQL mentah tidak pernah masuk cache — tidak boleh menyembunyikan sumber riwayat (S2) dan histori (S4).
     */
    public function testCacheDaftarTabelBasiTidakMenyembunyikanSumberRiwayat(): void
    {
        $idAlamat = $this->riwayatAlamat($this->nipPegawai, ['status' => 1, 'show_notif' => 1, 'show_ua_biro' => 1, 'notif_date' => Time::now('Asia/Jakarta')->format('Y-m') . '-01 03:00:00']);
        $this->notifLayanan($this->nipPegawai, '2026-11-01 08:00:00');

        $basi = static function (): void {
            $db                           = Database::connect();
            $db->dataCache['table_names'] = [$db->prefixTable('migrations')];
        };

        $basi();
        $daftar = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE))['data'];
        $this->assertContains("alamat:{$idAlamat}", array_column($daftar['items'], 'id'), 'S2 tetap terbaca walau cache tabel basi');

        $basi();
        $histori = $this->json($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/histori-approval'))['data'];
        $this->assertContains("alamat:{$idAlamat}", array_column($histori['items'], 'id'), 'S4 tetap terbaca walau cache tabel basi');
    }

    public function testRingkasanBerlakuUntukSemuaRoleDenganSumberTiketTanpaTiket(): void
    {
        foreach ([Role::SUPER_ADMIN, Role::PEGAWAI, Role::ADMIN_SATKER, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PTT, Role::PPPK, Role::PIMPINAN] as $role) {
            $res = $this->asRole($role)->get(self::BASE . '/ringkasan');
            $res->assertStatus(200);
            $this->assertSame('private, no-store', $res->response()->getHeaderLine('Cache-Control'), 'CR-147: tepat satu nilai');

            $data = $this->json($res)['data'];
            $this->assertSame(['notifikasi_belum_dibaca', 'butuh_approval', 'akses_approval', 'berita_belum_dibaca', 'tiket_belum_dibaca', 'pengajuan_belum_dibaca', 'diperbarui_at'], array_keys($data), "role {$role}");
            // CR-240 K-5: role 1/3 selalu; role 2 tanpa bawahan LKH / petugas layanan aktif = false; role lain false.
            $this->assertSame(in_array($role, [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true), $data['akses_approval'], "akses_approval role {$role}");
            $this->assertSame(0, $data['notifikasi_belum_dibaca']);
            $this->assertSame(0, $data['butuh_approval']);
            $this->assertSame(0, $data['berita_belum_dibaca'], 'sumber berita F-07 (SumberBerita): tanpa berita terbit = 0');
            $this->assertSame(0, $data['tiket_belum_dibaca'], 'RingkasanTiket (MAKE-071): tanpa tiket = 0 untuk role 1–8 (role 8 selalu 0)');
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $data['diperbarui_at']);
        }
    }

    /**
     * AC-E06.9 (PRD Fase 8 v1.3 §6.2): `tiket_belum_dibaca` = `total` ringkasan Halo Simpeg — pemilik, petugas, dan petugas yang
     * juga pemilik tanpa hitung ganda; role 8 = 0; notifikasi `inbox` tidak ikut dihitung (§7.8 (5)).
     */
    public function testTiketBelumDibacaPemilikPetugasDanPetugasPemilik(): void
    {
        $akun = fn (int $role): int => (int) $this->db->table('pengguna')->where('username', AuthSeeder::nipForRole($role))->get()->getRow('id_pengguna');
        $this->db->table('question_category')->insert(['question_category' => 'Kategori Lonceng', 'status' => 1]);
        $kat = (int) $this->db->insertID();

        foreach ([Role::SUPER_ADMIN, Role::PTT] as $role) {
            $this->db->table('support_officer')->insert(['id_user' => $akun($role), 'email' => "petugas{$role}@contoh.test", 'status' => 1]);
            $this->db->table('officer_category')->insert(['id_support_officer' => (int) $this->db->insertID(), 'id_question_category' => $kat]);
        }

        foreach ([Role::PEGAWAI, Role::PTT] as $role) {
            $this->db->table('disiplin_ticket')->insert([
                'id_question_category' => $kat, 'subject' => 'Uji lonceng', 'sender' => $akun($role), 'sender_name' => 'Uji', 'nip' => '-',
                'status'               => 0, 'is_read' => 2, 'is_read_off' => 2,
            ]);
        }

        // Role 8: tiket miliknya belum dibaca + ia tercatat petugas kategori lain yang ber-tiket belum dibaca → tetap 0.
        $this->db->table('question_category')->insert(['question_category' => 'Kategori Role 8', 'status' => 1]);
        $kat8 = (int) $this->db->insertID();
        $this->db->table('support_officer')->insert(['id_user' => $akun(Role::PIMPINAN), 'email' => 'pimpinan@contoh.test', 'status' => 1]);
        $this->db->table('officer_category')->insert(['id_support_officer' => (int) $this->db->insertID(), 'id_question_category' => $kat8]);
        $this->db->table('disiplin_ticket')->insert(['id_question_category' => $kat8, 'subject' => 'Milik role 8', 'sender' => $akun(Role::PIMPINAN), 'sender_name' => 'Uji', 'nip' => '-', 'status' => 0, 'is_read' => 2, 'is_read_off' => 1]);
        $this->db->table('disiplin_ticket')->insert(['id_question_category' => $kat8, 'subject' => 'Untuk role 8', 'sender' => $akun(Role::PPPK), 'sender_name' => 'Uji', 'nip' => '-', 'status' => 0, 'is_read' => 1, 'is_read_off' => 2]);

        $this->notifLayanan($this->nipPegawai, '2026-11-01 08:00:00');

        // Pemilik: 1 (sisi pemilik). Petugas role 1: 2 (sisi petugas). Petugas-pemilik role 6: 1 miliknya + 1 milik pegawai; tiket
        // miliknya tidak dihitung lagi di sisi petugas. Role 8 dan role tanpa tiket: 0.
        $this->assertSame([1, 2, 2, 0, 0], [
            $this->ringkasan(Role::PEGAWAI)['tiket_belum_dibaca'],
            $this->ringkasan(Role::SUPER_ADMIN)['tiket_belum_dibaca'],
            $this->ringkasan(Role::PTT)['tiket_belum_dibaca'],
            $this->ringkasan(Role::PIMPINAN)['tiket_belum_dibaca'],
            $this->ringkasan(Role::PPPK)['tiket_belum_dibaca'],
        ]);
        $this->assertSame(1, $this->ringkasan(Role::PEGAWAI)['notifikasi_belum_dibaca'], 'notifikasi inbox tetap terpisah dari tiket');
    }

    public function testDaftarGabunganLayananDanRiwayatTerbaruDulu(): void
    {
        $idInbox  = $this->notifLayanan($this->nipPegawai, '2026-11-01 08:00:00');
        $idAlamat = $this->riwayatAlamat($this->nipPegawai, ['status' => 1, 'show_notif' => 1, 'notif_date' => '2026-11-02 09:00:00']);
        $this->riwayatAlamat($this->nipPegawai, ['status' => 0, 'show_notif' => 0]);
        $this->riwayatAlamat($this->nipPegawai, ['status' => 2, 'show_notif' => 2, 'notif_date' => '2026-11-03 09:00:00']);
        $this->riwayatAlamat(AuthSeeder::nipForRole(Role::PPPK), ['status' => 1, 'show_notif' => 1, 'notif_date' => '2026-11-04 09:00:00']);

        $this->assertSame(2, $this->ringkasan(Role::PEGAWAI)['notifikasi_belum_dibaca']);

        $data = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE))['data'];
        $this->assertSame(2, $data['total']);
        $this->assertSame(2, $data['belum_dibaca']);
        $this->assertSame(["alamat:{$idAlamat}", "layanan:{$idInbox}"], array_column($data['items'], 'id'), 'terbaru dulu; dihapus (2), belum diproses (0), dan milik orang lain tidak tampil');

        [$alamat, $layanan] = $data['items'];
        $this->assertSame('Disetujui', $alamat['status_label']);
        $this->assertSame("/pegawai/{$this->nipPegawai}?tab=alamat", $alamat['url_fe']);
        $this->assertTrue($alamat['dapat_dihapus']);
        $this->assertFalse($alamat['dibaca']);
        $this->assertSame('2026-11-02T09:00:00Z', $alamat['waktu']);
        $this->assertSame('Keputusan', $layanan['status_label']);
        $this->assertSame('Alasan uji', $layanan['reason_note']);
        $this->assertSame('/layanan/cuti/7', $layanan['url_fe']);
        $this->assertFalse($layanan['dapat_dihapus'], 'Q7-33: notifikasi layanan tanpa hapus');

        $hal2 = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE, ['per_page' => 1, 'page' => 2]))['data'];
        $this->assertSame(["layanan:{$idInbox}"], array_column($hal2['items'], 'id'));
    }

    public function testTandaiDibacaHanyaMilikSendiri(): void
    {
        $idInbox  = $this->notifLayanan($this->nipPegawai, '2026-11-01 08:00:00');
        $idAlamat = $this->riwayatAlamat($this->nipPegawai, ['status' => 1, 'show_notif' => 1, 'notif_date' => '2026-11-02 09:00:00']);
        $lain     = $this->riwayatAlamat(AuthSeeder::nipForRole(Role::PPPK), ['status' => 1, 'show_notif' => 1, 'notif_date' => '2026-11-02 09:00:00']);

        $res = $this->asRole(Role::PEGAWAI)->withBodyFormat('json')->post(self::BASE . '/baca', ['ids' => ["alamat:{$idAlamat}", "layanan:{$idInbox}", "alamat:{$lain}"]]);
        $res->assertStatus(200);
        $this->assertSame(2, $this->json($res)['data']['diubah']);

        $this->assertSame(3, (int) $this->db->table('riwayat_alamat')->where('id_riwayat_alamat', $idAlamat)->get()->getRow()->show_notif);
        $this->assertSame(1, (int) $this->db->table('riwayat_alamat')->where('id_riwayat_alamat', $lain)->get()->getRow()->show_notif, 'milik orang lain tidak berubah');
        $inbox = $this->db->table('inbox')->where('id_inbox', $idInbox)->get()->getRow();
        $this->assertSame(1, (int) $inbox->is_read);
        $this->assertNotNull($inbox->read_at);
        $this->assertSame(0, $this->ringkasan(Role::PEGAWAI)['notifikasi_belum_dibaca']);

        $data = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE))['data'];
        $this->assertSame(2, $data['total'], 'yang sudah dibaca tetap di daftar (show_notif 3)');
        $this->assertSame([true, true], array_column($data['items'], 'dibaca'));
        $this->assertSame([], $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE, ['status' => 'belum']))['data']['items']);
    }

    /**
     * CR-384: alasan LKH ditolak (`riwayat_lckh.catatan`) ikut tampil seperti alasan sumber lain; catatan revisi lama pada LKH yang
     * sudah disetujui atau kembali menunggu tidak ditampilkan.
     */
    public function testNotifikasiLkhMemuatAlasan(): void
    {
        foreach ([[2, 'Output belum sesuai', '2026-10-07 01:00:00'], [3, 'Rinci output', '2026-10-06 01:00:00'], [1, 'Catatan revisi lama', '2026-10-05 01:00:00'], [0, 'Catatan revisi lama', '2026-10-04 01:00:00']] as [$status, $catatan, $waktu]) {
            $this->db->table('riwayat_lckh')->insert([
                'nip'         => $this->nipPegawai, 'nama' => 'Pegawai Uji', 'tgl_laporan' => '2026-10-05', 'nip_atasan' => AuthSeeder::nipForRole(Role::SUPER_ADMIN),
                'nama_atasan' => 'Atasan Uji', 'kegiatan' => 'Uji', 'output' => 'Uji', 'status' => $status, 'catatan' => $catatan, 'show_notif' => 1, 'updated_at' => $waktu,
            ]);
        }

        $items = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE))['data']['items'];
        $this->assertSame([['Ditolak', 'Output belum sesuai'], ['Revisi', 'Rinci output'], ['Disetujui', null], ['Menunggu', null]], array_map(static fn (array $i): array => [$i['status_label'], $i['reason_note']], $items));
    }

    /**
     * CR-383: membaca atau menghapus notifikasi tidak mengubah waktu keputusan LKH (`updated_at`).
     */
    public function testBacaDanHapusTidakMengubahWaktuKeputusan(): void
    {
        $this->db->table('riwayat_lckh')->insert([
            'nip'         => $this->nipPegawai, 'nama' => 'Pegawai Uji', 'tgl_laporan' => '2026-10-05', 'nip_atasan' => AuthSeeder::nipForRole(Role::SUPER_ADMIN),
            'nama_atasan' => 'Atasan Uji', 'kegiatan' => 'Uji', 'output' => 'Uji', 'status' => 1, 'show_notif' => 1, 'updated_at' => '2026-10-05 01:00:00',
        ]);
        $id    = (int) $this->db->insertID();
        $baris = fn (): array => array_map('strval', $this->db->table('riwayat_lckh')->select('show_notif, updated_at')->where('id_riwayat_lckh', $id)->get()->getRowArray());

        $this->asRole(Role::PEGAWAI)->withBodyFormat('json')->post(self::BASE . '/baca', ['ids' => ["lkh:{$id}"]])->assertStatus(200);
        $this->assertSame(['show_notif' => '3', 'updated_at' => '2026-10-05 01:00:00'], $baris());
        $this->asRole(Role::PEGAWAI)->delete(self::BASE . "/lkh/{$id}")->assertStatus(200);
        $this->assertSame(['show_notif' => '2', 'updated_at' => '2026-10-05 01:00:00'], $baris());
    }

    public function testTandaiSemuaDanValidasiId(): void
    {
        $this->notifLayanan($this->nipPegawai, '2026-11-01 08:00:00');
        $this->riwayatAlamat($this->nipPegawai, ['status' => 2, 'show_notif' => 1, 'notif_date' => '2026-11-02 09:00:00', 'reason_note' => 'Kurang berkas']);

        $this->assertSame(2, $this->json($this->asRole(Role::PEGAWAI)->withBodyFormat('json')->post(self::BASE . '/baca', ['semua' => true]))['data']['diubah']);

        $this->asRole(Role::PEGAWAI)->withBodyFormat('json')->post(self::BASE . '/baca', ['ids' => ['salah']])->assertStatus(422);
        $this->asRole(Role::PEGAWAI)->withBodyFormat('json')->post(self::BASE . '/baca', [])->assertStatus(422);
        $this->asRole(Role::PEGAWAI)->get(self::BASE, ['status' => 'x'])->assertStatus(422);
    }

    public function testHapusHanyaRiwayatDanMilikSendiri(): void
    {
        $idInbox  = $this->notifLayanan($this->nipPegawai, '2026-11-01 08:00:00');
        $idAlamat = $this->riwayatAlamat($this->nipPegawai, ['status' => 1, 'show_notif' => 3, 'notif_date' => '2026-11-02 09:00:00']);
        $lain     = $this->riwayatAlamat(AuthSeeder::nipForRole(Role::PPPK), ['status' => 1, 'show_notif' => 1, 'notif_date' => '2026-11-02 09:00:00']);

        $this->asRole(Role::PEGAWAI)->delete(self::BASE . "/alamat/{$idAlamat}")->assertStatus(200);
        $this->assertSame(2, (int) $this->db->table('riwayat_alamat')->where('id_riwayat_alamat', $idAlamat)->get()->getRow()->show_notif);
        $this->assertSame(["layanan:{$idInbox}"], array_column($this->json($this->asRole(Role::PEGAWAI)->get(self::BASE))['data']['items'], 'id'));

        $this->asRole(Role::PEGAWAI)->delete(self::BASE . "/layanan/{$idInbox}")->assertStatus(404);
        $this->asRole(Role::PEGAWAI)->delete(self::BASE . "/alamat/{$lain}")->assertStatus(404);
        $this->asRole(Role::PEGAWAI)->delete(self::BASE . '/tidak-ada/1')->assertStatus(404);
        $this->assertSame(1, (int) $this->db->table('riwayat_alamat')->where('id_riwayat_alamat', $lain)->get()->getRow()->show_notif);
    }

    public function testRoleIkutLegacy(): void
    {
        foreach ([Role::SUPER_ADMIN, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PIMPINAN] as $role) {
            $this->asRole($role)->get(self::BASE)->assertStatus(403);
            $this->asRole($role)->withBodyFormat('json')->post(self::BASE . '/baca', ['semua' => true])->assertStatus(403);
        }

        foreach ([Role::PEGAWAI, Role::ADMIN_SATKER, Role::PTT, Role::PPPK] as $role) {
            $this->asRole($role)->get(self::BASE)->assertStatus(200);
        }

        foreach ([Role::ADMIN_SATKER, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PIMPINAN] as $role) {
            $this->asRole($role)->delete(self::BASE . '/alamat/1')->assertStatus(403);
        }

        foreach ([Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PTT, Role::PPPK, Role::PIMPINAN] as $role) {
            $this->asRole($role)->get(self::BASE . '/butuh-approval')->assertStatus(403);
            $this->asRole($role)->get(self::BASE . '/histori-approval')->assertStatus(403);
        }
    }

    public function testTanpaLoginDitolak(): void
    {
        $this->get(self::BASE . '/ringkasan')->assertStatus(401);
        $this->get(self::BASE)->assertStatus(401);
    }

    public function testButuhApprovalSuperAdmin(): void
    {
        $menunggu = $this->riwayatAlamat($this->nipPegawai, ['status' => 0, 'updated_at' => '2026-11-05 10:00:00']);
        $kedua    = $this->riwayatAlamat($this->nipPegawai, ['status' => 0, 'updated_at' => '2026-11-06 10:00:00']);
        $this->riwayatAlamat($this->nipPegawai, ['status' => 1]);
        $this->riwayatAlamat($this->nipPegawai, ['status' => 10]);
        $this->konket($this->nipPegawai, 'W');
        $this->konket($this->nipPegawai, 'V');

        $data = $this->json($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/butuh-approval'))['data'];

        $grup = array_column($data['grup'], 'jumlah', 'kode');
        // CR-240: riwayat/usulan/biodata = satu grup `antrean` (badge dari hitungan UNION).
        $this->assertSame(2, $grup['antrean']);
        $this->assertSame('/notifikasi/butuh-approval', array_column($data['grup'], 'url_fe', 'kode')['antrean']);
        $this->assertSame(1, $grup['konket']);
        $this->assertSame($data['total'], array_sum($grup));
        $this->assertSame(["alamat:{$kedua}", "alamat:{$menunggu}"], array_column($data['riwayat']['items'], 'id'));
        $this->assertSame("/pegawai/{$this->nipPegawai}?tab=alamat", $data['riwayat']['items'][0]['url_fe']);
        $this->assertSame($this->nipPegawai, $data['riwayat']['items'][0]['nip']);
        $this->assertSame($data['total'], $this->ringkasan(Role::SUPER_ADMIN)['butuh_approval']);

        // Pegawai tanpa antrean atasan/PIC → 0, riwayat lintas pegawai tidak berlaku.
        $pegawai = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE . '/butuh-approval'))['data'];
        $this->assertSame(0, $pegawai['total']);
        $this->assertNull($pegawai['riwayat']);
    }

    public function testButuhApprovalAtasanLkhLewatServiceModul(): void
    {
        $bawahan = AuthSeeder::nipForRole(Role::PPPK);

        foreach ([0, 0, 1] as $status) {
            $this->db->table('riwayat_lckh')->insert([
                'nip'         => $bawahan, 'tgl_laporan' => '2026-11-03', 'nama' => 'Bawahan Uji', 'nip_atasan' => $this->nipPegawai,
                'nama_atasan' => 'Atasan Uji', 'kegiatan' => 'Uji', 'output' => 'Uji', 'status' => $status,
            ]);
        }

        $data = $this->json($this->asRole(Role::PEGAWAI)->get(self::BASE . '/butuh-approval'))['data'];
        $this->assertSame([['kode' => 'lkh', 'label' => 'Verifikasi LKH', 'jumlah' => 2, 'url_fe' => '/lkh/verifikasi?tab=verifikasi']], $data['grup']);
        $this->assertSame(2, $this->ringkasan(Role::PEGAWAI)['butuh_approval']);

        // CR-311: penghitung badge LKH = total antrean verifikasi tanpa filter.
        $atasan = new \App\Libraries\Auth\AuthContext();
        $atasan->setClaims(['sub' => 1, 'role' => Role::PEGAWAI, 'nip' => $this->nipPegawai]);
        $this->assertSame(2, service('lkhService')->jumlahVerifikasiMenunggu($atasan));
        $this->assertSame(2, service('lkhService')->verifikasi($atasan)['meta']['total']);
    }

    public function testHistoriApprovalBulanDanKolomUa(): void
    {
        $bulan = Time::now('Asia/Jakarta')->format('Y-m');
        $waktu = $bulan . '-01 03:00:00';
        $biro  = $this->riwayatAlamat($this->nipPegawai, ['status' => 1, 'show_ua_biro' => 1, 'notif_date' => $waktu]);
        $this->riwayatAlamat($this->nipPegawai, ['status' => 2, 'show_ua_upt' => 1, 'notif_date' => $waktu]);
        $this->riwayatAlamat($this->nipPegawai, ['status' => 1, 'show_ua_biro' => 1, 'notif_date' => '2020-01-01 03:00:00']);

        $data = $this->json($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/histori-approval'))['data'];
        $this->assertSame($bulan, $data['bulan']);
        $this->assertCount(12, $data['pilihan_bulan']);
        $this->assertSame(1, $data['total']);
        $this->assertSame(["alamat:{$biro}"], array_column($data['items'], 'id'));
        $this->assertSame('Disetujui', $data['items'][0]['status_label']);

        $this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/histori-approval', ['bulan' => '2020-01'])->assertStatus(422);
    }

    /**
     * CR-380 (O-59): banyak keputusan pada detik yang sama tetap terurut sama di setiap halaman (id 9 dan 10 tidak tertukar).
     */
    public function testHistoriApprovalWaktuSamaTidakBerulangAntarHalaman(): void
    {
        $waktu = Time::now('Asia/Jakarta')->format('Y-m') . '-01 03:00:00';

        foreach (range(95, 106) as $id) {
            $this->riwayatAlamat($this->nipPegawai, ['id_riwayat_alamat' => $id, 'status' => 1, 'show_ua_biro' => 1, 'notif_date' => $waktu]);
        }

        $ids = [];

        foreach ([1, 2, 3] as $hal) {
            $data = $this->json($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/histori-approval', ['page' => $hal, 'per_page' => 5]))['data'];
            array_push($ids, ...array_column($data['items'], 'id_baris'));
        }

        $this->assertSame(range(106, 95), $ids);
    }

    /**
     * CR-296: saringan histori — kategori jenis (+ jumlah & opsi), status, rentang tanggal (menggantikan bulan), validasi.
     */
    public function testHistoriApprovalSaringanCr296(): void
    {
        $bulan  = Time::now('Asia/Jakarta')->format('Y-m');
        $waktu  = $bulan . '-01 03:00:00';
        $setuju = $this->riwayatAlamat($this->nipPegawai, ['status' => 1, 'show_ua_biro' => 1, 'notif_date' => $waktu]);
        $tolak  = $this->riwayatAlamat($this->nipPegawai, ['status' => 2, 'show_ua_biro' => 1, 'notif_date' => $waktu]);
        $lampau = $this->riwayatAlamat($this->nipPegawai, ['status' => 1, 'show_ua_biro' => 1, 'notif_date' => '2020-01-15 03:00:00']);
        $url    = self::BASE . '/histori-approval';

        $semua = $this->json($this->asRole(Role::SUPER_ADMIN)->get($url))['data'];
        $this->assertSame(2, $semua['jumlah_per_jenis']['alamat']);
        $this->assertContains('alamat', array_column($semua['opsi_jenis'], 'kode'));
        $this->assertIsArray($semua['opsi_lingkup']);

        $ditolak = $this->json($this->asRole(Role::SUPER_ADMIN)->get($url, ['status' => 'Ditolak']))['data'];
        $this->assertSame(["alamat:{$tolak}"], array_column($ditolak['items'], 'id'));
        $this->assertSame(1, $ditolak['jumlah_per_jenis']['alamat']);

        $perJenis = $this->json($this->asRole(Role::SUPER_ADMIN)->get($url, ['jenis' => 'alamat']))['data'];
        $this->assertSame(2, $perJenis['total']);
        $this->assertSame(['alamat'], array_values(array_unique(array_column($perJenis['items'], 'jenis'))));

        // Rentang tanggal menggantikan bulan.
        $rentang = $this->json($this->asRole(Role::SUPER_ADMIN)->get($url, ['tgl_mulai' => '2020-01-01', 'tgl_akhir' => '2020-01-31']))['data'];
        $this->assertSame(["alamat:{$lampau}"], array_column($rentang['items'], 'id'));
        $this->assertNotContains("alamat:{$setuju}", array_column($rentang['items'], 'id'));

        $this->asRole(Role::SUPER_ADMIN)->get($url, ['jenis' => 'tidak-ada'])->assertStatus(422);
        $this->asRole(Role::SUPER_ADMIN)->get($url, ['status' => 'Menunggu'])->assertStatus(422);
        $this->asRole(Role::SUPER_ADMIN)->get($url, ['tgl_mulai' => '2020-02-01', 'tgl_akhir' => '2020-01-01'])->assertStatus(422);
        $this->asRole(Role::SUPER_ADMIN)->get($url, ['tgl_mulai' => '2020-01-01', 'tgl_akhir' => '2021-06-01'])->assertStatus(422);
        $this->asRole(Role::SUPER_ADMIN)->get($url, ['tgl_mulai' => '2020-13-01', 'tgl_akhir' => '2020-12-31'])->assertStatus(422);
        $this->asRole(Role::SUPER_ADMIN)->get($url, ['unit' => '1', 'satker' => '1'])->assertStatus(422);
        $this->asRole(Role::SUPER_ADMIN)->get($url, ['satker' => '999999'])->assertStatus(403);
        // Role 2 tidak punya saringan unit/satker.
        $this->asRole(Role::PEGAWAI)->get($url, ['satker' => '1'])->assertStatus(422);
    }

    /**
     * CR-296 lanjutan (putusan Horii b): histori cuti role 2 berlabel keputusan pemanggil — AL `status_al`, PyB
     * `status_pyb` (didahulukan bila sudah memutus); 4 = "Ditangguhkan" (Usulan) — dan ikut saringan Status.
     */
    public function testHistoriCutiBerlabelKeputusanPemanggilDanIkutSaringanStatus(): void
    {
        $pemohon = AuthSeeder::nipForRole(Role::ADMIN_SATKER);
        $waktu   = Time::now('UTC')->format('Y-m-d H:i:s');
        $cuti    = function (array $lebih) use ($pemohon, $waktu): int {
            $this->db->table('riwayat_cuti')->insert($lebih + [
                'nip'        => $pemohon, 'status' => 1, 'id_jenis_cuti' => 1, 'nama_jenis_cuti' => 'Cuti Tahunan',
                'tgl_mulai'  => '2026-12-21', 'tgl_akhir' => '2026-12-21', 'lama_cuti' => 1, 'nama_atasan_langsung' => 'Atasan Uji',
                'updated_at' => $waktu,
            ]);

            return (int) $this->db->insertID();
        };
        $al   = $cuti(['nip_atasan_langsung' => $this->nipPegawai, 'status_al' => 1, 'nip_yang_menyetujui' => $pemohon, 'status_pyb' => 2]);
        $pyb  = $cuti(['nip_atasan_langsung' => $pemohon, 'status_al' => 1, 'nip_yang_menyetujui' => $this->nipPegawai, 'status_pyb' => 2]);
        $tund = $cuti(['nip_atasan_langsung' => $this->nipPegawai, 'status_al' => 4, 'nip_yang_menyetujui' => '', 'status_pyb' => 0]);
        $url  = self::BASE . '/histori-approval';

        $semua = array_column($this->json($this->asRole(Role::PEGAWAI)->get($url, ['jenis' => 'cuti']))['data']['items'], 'status_label', 'id');
        $this->assertSame(['Disetujui', 'Ditolak', 'Ditangguhkan'], [$semua["cuti:{$al}"], $semua["cuti:{$pyb}"], $semua["cuti:{$tund}"]]);

        $setuju = $this->json($this->asRole(Role::PEGAWAI)->get($url, ['status' => 'Disetujui']))['data'];
        $this->assertSame(["cuti:{$al}"], array_column(array_filter($setuju['items'], static fn (array $i): bool => $i['jenis'] === 'cuti'), 'id'));
        $this->assertSame(1, $setuju['jumlah_per_jenis']['cuti']);

        $tolak = $this->json($this->asRole(Role::PEGAWAI)->get($url, ['status' => 'Ditolak', 'jenis' => 'cuti']))['data'];
        $this->assertSame(["cuti:{$pyb}"], array_column($tolak['items'], 'id'), 'PyB: status_pyb, bukan status_al');

        $this->assertSame(0, $this->json($this->asRole(Role::PEGAWAI)->get($url, ['status' => 'Revisi', 'jenis' => 'cuti']))['data']['total']);

        $tangguh = $this->asRole(Role::PEGAWAI)->get($url, ['status' => 'Ditangguhkan']);
        $tangguh->assertStatus(200);
        $this->assertSame(["cuti:{$tund}"], array_column($this->json($tangguh)['data']['items'], 'id'), 'CR-390: Ditangguhkan bisa disaring');
    }

    /** CR-391 (P-B): histori cuti dan LKH role 2 memuat penyetuju dan alasan tahap yang ditampilkan. */
    public function testHistoriCutiDanLkhMemuatPenyetujuDanAlasan(): void
    {
        $pemohon = AuthSeeder::nipForRole(Role::ADMIN_SATKER);
        $saya    = $this->nipPegawai;
        $waktu   = Time::now('UTC')->format('Y-m-d H:i:s');
        $akun    = (int) $this->db->table('pengguna')->select('id_pengguna')->where('nip', $saya)->get()->getRow()->id_pengguna;
        $cuti    = function (array $lebih) use ($pemohon, $waktu): string {
            $this->db->table('riwayat_cuti')->insert($lebih + [
                'nip'       => $pemohon, 'status' => 2, 'id_jenis_cuti' => 1, 'nama_jenis_cuti' => 'Cuti Tahunan', 'tgl_mulai' => '2026-12-21', 'tgl_akhir' => '2026-12-21',
                'lama_cuti' => 1, 'nama_atasan_langsung' => 'Atasan Uji, S.E.', 'nama_yang_menyetujui' => 'Pejabat Uji, M.M.', 'updated_at' => $waktu,
            ]);

            return 'cuti:' . $this->db->insertID();
        };
        $lkh = function (int $status, string $catatan) use ($pemohon, $saya, $akun, $waktu): string {
            $this->db->table('riwayat_lckh')->insert([
                'nip'        => $pemohon, 'nama' => 'Pemohon Uji', 'tgl_laporan' => '2026-12-01', 'kegiatan' => '-', 'output' => '-', 'jumlah_diselesaikan' => '-', 'jam_mulai' => '-', 'jam_selesai' => '-', 'nip_atasan' => $saya, 'nama_atasan' => 'Atasan Uji', 'status' => $status, 'catatan' => $catatan, 'approved_by' => $akun,
                'updated_at' => $waktu, 'show_history_atasan' => 1,
            ]);

            return 'lkh:' . $this->db->insertID();
        };
        $al     = $cuti(['nip_atasan_langsung' => $saya, 'status_al' => 1, 'nip_yang_menyetujui' => $pemohon, 'status_pyb' => 2, 'reason_note_pyb' => 'Alasan PyB', 'reason_note' => 'Alasan PyB']);
        $pyb    = $cuti(['nip_atasan_langsung' => $pemohon, 'status_al' => 1, 'nip_yang_menyetujui' => $saya, 'status_pyb' => 2, 'reason_note_pyb' => 'Jadwal bentrok', 'reason_note' => 'Jadwal bentrok']);
        $lama   = $cuti(['nip_atasan_langsung' => $saya, 'status_al' => 2, 'nip_yang_menyetujui' => $pemohon, 'status_pyb' => 0, 'reason_note' => 'Alasan data lama']);
        $revisi = $lkh(3, 'Lengkapi output');
        $setuju = $lkh(1, 'Catatan revisi lama');

        $items = array_column($this->json($this->asRole(Role::PEGAWAI)->get(self::BASE . '/histori-approval'))['data']['items'], null, 'id');
        $isi   = static fn (string $id): array => [$items[$id]['approver']['nama'] ?? null, $items[$id]['reason_note']];
        $this->assertSame(['Atasan Uji, S.E.', null], $isi($al), 'keputusan AL, bukan alasan PyB');
        $this->assertSame(['Pejabat Uji, M.M.', 'Jadwal bentrok'], $isi($pyb));
        $this->assertSame(['Atasan Uji, S.E.', 'Alasan data lama'], $isi($lama));
        $this->assertSame('Lengkapi output', $items[$revisi]['reason_note']);
        $this->assertNotEmpty($items[$revisi]['approver']['nama']);
        $this->assertNull($items[$setuju]['reason_note']);
        $this->assertArrayNotHasKey('_approved_by', $items[$revisi]);
    }

    public function testAlurPusatNotifikasiTidakMenyentuhTicketing(): void
    {
        $idAlamat = $this->riwayatAlamat($this->nipPegawai, ['status' => 1, 'show_notif' => 1, 'notif_date' => '2026-11-02 09:00:00']);
        $this->notifLayanan($this->nipPegawai, '2026-11-01 08:00:00');

        $this->asRole(Role::PEGAWAI)->get(self::BASE)->assertStatus(200);
        $this->asRole(Role::PEGAWAI)->withBodyFormat('json')->post(self::BASE . '/baca', ['semua' => true])->assertStatus(200);
        $this->asRole(Role::PEGAWAI)->delete(self::BASE . "/alamat/{$idAlamat}")->assertStatus(200);
        $this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/butuh-approval')->assertStatus(200);
        $this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/histori-approval')->assertStatus(200);

        $this->assertSame(0, $this->db->table('disiplin_ticket')->countAllResults());
        $this->assertSame(0, $this->db->table('disiplin_ticket_msg')->countAllResults());
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasan(int $role): array
    {
        return $this->json($this->asRole($role)->get(self::BASE . '/ringkasan'))['data'];
    }

    private function notifLayanan(string $nip, string $waktu): int
    {
        $this->db->table('inbox')->insert([
            'nip_penerima' => $nip, 'modul' => 'cuti', 'id_rwy' => 7, 'judul' => 'Pengajuan cuti', 'url' => '/layanan/cuti/7',
            'is_read'      => 0, 'created_at' => $waktu,
        ]);
        $id = (int) $this->db->insertID();
        $this->db->table('inbox_msg')->insert(['id_inbox' => $id, 'tipe' => 1, 'status_sumber' => 0, 'isi' => 'Diajukan', 'push_status' => 1, 'created_at' => $waktu]);
        $this->db->table('inbox_msg')->insert(['id_inbox' => $id, 'tipe' => 2, 'status_sumber' => 2, 'isi' => 'Cuti ditolak', 'reason_note' => 'Alasan uji', 'push_status' => 1, 'created_at' => $waktu]);

        return $id;
    }

    /**
     * @param array<string, mixed> $kolom
     */
    private function riwayatAlamat(string $nip, array $kolom): int
    {
        $this->db->table('riwayat_alamat')->insert($kolom + ['nip' => $nip]);

        return (int) $this->db->insertID();
    }

    private function konket(string $nip, string $status): int
    {
        $this->db->table('absen_ijin')->insert([
            'nip' => $nip, 'date_start' => '2026-11-03 07:30:00', 'date_end' => '2026-11-03 16:00:00', 'kategori' => 1, 'alasan' => 'Uji', 'status' => $status,
        ]);

        return (int) $this->db->insertID();
    }
}
