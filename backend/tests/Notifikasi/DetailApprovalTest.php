<?php

declare(strict_types=1);

namespace Tests\Notifikasi;

use App\Constants\Role;
use App\Interfaces\Kepegawaian\AttachmentServiceInterface;
use App\Libraries\Kepegawaian\Riwayat\AturanLampiran;
use App\Libraries\Kepegawaian\Riwayat\Definisi\Pendidikan;
use App\Libraries\Kepegawaian\Scope\PegawaiScope;
use App\Libraries\Notifikasi\Pusat\DetailApproval;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\FakeStorageAdapter;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * CR-241 (P-6, putusan Horii 09-12-2026 K-1..K-10) — `GET notifikasi/approval/{jenis}/{id}` + `/berkas/{kunci}` dan tambahan
 * History Approval: matriks role & lingkup PROSES (fail-closed 404), bentuk datar sejajar CR-242, `*_tampil`, berkas tanpa
 * path + unduh berlingkup proses (K-10, termasuk role 3 Destinasi → pegawai BPO unit ≠ 7 yang endpoint lamanya 403),
 * `aksi.proses` = keanggotaan antrean, `milik_sendiri`, `versi` (CR-228), `tahap` (`rejected`), History K-6/K-7. Data fiktif.
 *
 * @internal
 */
final class DetailApprovalTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    private const BASE = 'api/v1/notifikasi';

    private int $satker1;
    private string $nipA;
    private string $nipB;
    private string $nipBpo;
    private FakeStorageAdapter $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();

        $unit1         = $this->buatUnit(['unit' => 'Unit Satu']);
        $this->satker1 = $this->buatSatker($unit1, ['satker' => 'Satker Satu']);
        $satker2       = $this->buatSatker($this->buatUnit(), ['satker' => 'Satker Dua']);
        // Satker BPO di bawah unit BUKAN 7 → jalur proses Destinasi ya, jalur lihat tidak (T-3).
        $unitLuar = $this->buatUnit(['unit' => 'Unit Luar']);
        $bpo      = $this->buatSatker($unitLuar, ['id_satker' => PegawaiScope::SATKER_BPO[0], 'satker' => 'Satker BPO']);
        $this->buatUnit(['id_unit' => PegawaiScope::UNIT_DESTINASI, 'unit' => 'Unit Destinasi']);
        $this->buatSatker(PegawaiScope::UNIT_DESTINASI, ['satker' => 'Satker Destinasi']);

        $this->nipA   = $this->buatPegawaiDiSatker($this->satker1, ['nama' => 'Andi Uji', 'glr_akhir' => 'S.E.']);
        $this->nipB   = $this->buatPegawaiDiSatker($satker2, ['nama' => 'Budi Uji']);
        $this->nipBpo = $this->buatPegawaiDiSatker($bpo, ['nama' => 'Citra Bpo']);

        $this->storage = new FakeStorageAdapter();
        Services::injectMock('storageAdapter', $this->storage);
        Services::injectMock('attachmentService', $this->lampiranPalsu());
    }

    protected function tearDown(): void
    {
        if ($this->pendengar !== null) {
            \CodeIgniter\Events\Events::removeListener('DBQuery', $this->pendengar);
        }

        $this->clearAuthState();
        Services::reset(true);
        parent::tearDown();
    }

    // 1. Matriks role & lingkup ---------------------------------------------------------------------------------------

    public function testMatriksRoleDanLingkupProsesFailClosed(): void
    {
        $alamat = $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0, 'jenis_alamat' => 1, 'alamat' => 'Jl. Fiktif']);
        $ak     = $this->riwayat('riwayat_ak', $this->nipA, ['status' => 0, 'nilai_ak' => 10, 'updated_at' => '2026-12-01 01:00:00']);
        $kp     = $this->riwayat('riwayat_kp', $this->nipA, ['status' => 0, 'tmtsk' => '2026-04-01', 'gol_ruang' => 'III/b']);
        $karpeg = $this->riwayat('riwayat_karpeg', $this->nipA, ['status' => 0, 'jenis_permohonan' => 'Permohonan Pertama', 'file_1' => 'arsip/a.pdf']);
        $hapus  = $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 10, 'jenis_alamat' => 1, 'alamat' => 'X']);

        foreach ([Role::PEGAWAI, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PTT, Role::PPPK, Role::PIMPINAN] as $role) {
            $this->asUser($this->akun($role))->get(self::BASE . "/approval/alamat/{$alamat}")->assertStatus(403);
        }

        $su = $this->akun(Role::SUPER_ADMIN);

        foreach (["alamat/{$alamat}", "ak/{$ak}", "kp/{$kp}", "karpeg/{$karpeg}"] as $path) {
            $this->asUser($su)->get(self::BASE . "/approval/{$path}")->assertStatus(200);
        }

        foreach (["alamat/{$hapus}", 'alamat/999999', "cuti/{$alamat}", "tidak-ada/{$alamat}", "pendidikan/{$alamat}"] as $path) {
            $this->asUser($su)->get(self::BASE . "/approval/{$path}")->assertStatus(404);
        }

        $satker = $this->adminSatker();
        $this->asUser($satker)->get(self::BASE . "/approval/alamat/{$alamat}")->assertStatus(200);
        $this->asUser($satker)->get(self::BASE . "/approval/kp/{$kp}")->assertStatus(200);
        // Karpeg dan AK proses = role 1 saja → 404 untuk role 3.
        $this->asUser($satker)->get(self::BASE . "/approval/karpeg/{$karpeg}")->assertStatus(404);
        $this->asUser($satker)->get(self::BASE . "/approval/ak/{$ak}")->assertStatus(404);

        // Di luar lingkup proses → 404 (bukan 403).
        $lain = $this->riwayat('riwayat_alamat', $this->nipB, ['status' => 0, 'jenis_alamat' => 1, 'alamat' => 'Lain']);
        $this->asUser($satker)->get(self::BASE . "/approval/alamat/{$lain}")->assertStatus(404);
        $this->asUser($satker)->get(self::BASE . "/approval/alamat/{$lain}/berkas/foto")->assertStatus(404);
    }

    public function testScopeTanpaJalurProsesFailClosed(): void
    {
        $alamat = $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0, 'jenis_alamat' => 1, 'alamat' => 'Jl. Fiktif']);
        $scope  = $this->createMock(\App\Interfaces\Kepegawaian\PegawaiScopeInterface::class);
        $scope->method('bolehProses')->willReturn(true);
        $svc = new DetailApproval(
            $this->db,
            $scope,
            new \App\Libraries\Notifikasi\Pusat\AntreanApproval($this->db, service('riwayatRegistry'), $scope),
            new \App\Libraries\Notifikasi\Pengajuan\PenyajiPengajuan($this->db, service('riwayatRegistry'), $scope, false),
        );

        $this->expectException(\App\Exceptions\NotFoundException::class);
        $svc->detail($this->authUntukAkun((int) $this->akun(Role::SUPER_ADMIN)['id_pengguna']), 'alamat', $alamat);
    }

    // 2. Biodata ------------------------------------------------------------------------------------------------------

    /**
     * CR-381: status pernikahan tampil sebagai teks, bukan kode 1/2.
     */
    public function testBiodataStatusPernikahanTampilSebagaiTeks(): void
    {
        $this->db->table('pegawai')->where('nip', $this->nipA)->update(['status_pernikahan' => 2]);
        $hist = $this->biodata($this->nipA, ['status_pernikahan' => 1, 'kolom_diajukan' => 'status_pernikahan']);
        $d    = $this->detail($this->akun(Role::SUPER_ADMIN), 'biodata', $hist);

        $this->assertSame(['Menikah'], array_column($d['nilai_diajukan'], 'nilai_tampil'));
        $this->assertSame([['Tidak Menikah', 'Menikah']], array_map(static fn (array $p): array => [$p['lama_tampil'], $p['baru_tampil']], $d['perubahan']));
    }

    public function testBiodataMenungguPerubahanTampilDanFinal(): void
    {
        $this->db->table('agama')->ignore(true)->insertBatch([['id_agama' => 1, 'agama' => 'Islam'], ['id_agama' => 2, 'agama' => 'Kristen']]);
        $this->db->table('pegawai')->where('nip', $this->nipA)->update(['id_agama' => 1, 'agama' => 'Islam', 'jenis_kelamin' => 1]);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $this->storage->simpan('foto/hist-a.png', $png);
        $hist = $this->biodata($this->nipA, ['id_agama' => 2, 'agama' => 'Kristen', 'jenis_kelamin' => 1, 'kolom_diajukan' => '["agama","foto"]', 'foto' => 'foto/hist-a.png']);

        $su = $this->akun(Role::SUPER_ADMIN);
        $d  = $this->detail($su, 'biodata', $hist);

        $this->assertSame(["biodata:{$hist}", 'biodata', $hist, 0], [$d['id'], $d['jenis'], $d['id_baris'], $d['status']]);
        $this->assertSame('Andi Uji, S.E.', $d['nama']);
        // CR-361: baris ID master tidak dikirim bila namanya ikut berubah.
        $this->assertContains(['field' => 'agama', 'label' => 'Agama', 'lama' => 'Islam', 'baru' => 'Kristen', 'lama_tampil' => 'Islam', 'baru_tampil' => 'Kristen'], $d['perubahan']);
        $this->assertNotContains('id_agama', array_column($d['perubahan'], 'field'));
        $this->assertSame([['label' => 'Foto', 'nama_berkas' => 'Foto.png', 'format' => 'png', 'url_unduh' => "/notifikasi/approval/biodata/{$hist}/berkas/foto"]], $d['berkas']);
        $this->assertSame("/biodata/pengajuan/{$hist}/process", $d['tautan']['api_proses']);
        $this->assertTrue($d['aksi']['proses']);
        $this->assertNull($d['approver']);

        $res = $this->asUser($su)->get(self::BASE . "/approval/biodata/{$hist}/berkas/foto");
        $res->assertStatus(200);
        $this->assertSame($png, $res->response()->getBody());
        $this->assertSame('image/png', $res->response()->getHeaderLine('Content-Type') === '' ? '' : explode(';', $res->response()->getHeaderLine('Content-Type'))[0]);
        $this->assertStringNotContainsString('hist-a', (string) json_encode($d), 'path foto tidak keluar');

        // Final ditolak: perubahan null, approver bergelar, alasan, tahap rejected.
        $approver = $this->buatAkunUntuk($this->nipA, Role::SUPER_ADMIN);
        $this->db->table('pegawai_hist')->where('id_pegawai_hist', $hist)->update(['flag_update' => 2, 'approved_by' => $approver, 'reason_note' => 'Data kurang', 'notif_date' => '2026-12-05 03:00:00']);
        $d = $this->detail($su, 'biodata', $hist);
        $this->assertNull($d['perubahan']);
        $this->assertSame(['nama' => 'Andi Uji, S.E.'], $d['approver']);
        $this->assertSame('Data kurang', $d['reason_note']);
        $this->assertFalse($d['aksi']['proses']);
        $this->assertSame(['kode' => 'keputusan', 'label' => 'Ditolak oleh Andi Uji, S.E.', 'state' => 'rejected', 'nama_petugas' => 'Andi Uji, S.E.', 'waktu' => '2026-12-05T03:00:00Z'], end($d['tahap']));
    }

    // 3. Riwayat + usulan: nilai_tampil & berkas tanpa path -------------------------------------------------------------

    public function testRiwayatNilaiTampilDanBerkasTanpaPath(): void
    {
        $this->db->table('jenjang_pendidikan')->insert(['jenjang_pendidikan_singkat' => 'S.9', 'jenjang_pendidikan' => 'Strata Uji']);
        $jenjang = (int) $this->db->insertID();
        $pend    = $this->riwayat('riwayat_pendidikan', $this->nipA, ['status' => 0, 'id_jenjang_pendidikan' => $jenjang, 'tgl_lulus' => '2010-08-30', 'institusi_pendidikan' => 'Univ Contoh', 'no_ijazah' => 'IJ-1']);
        $this->db->table('document_attachment')->insert(['NIP' => $this->nipA, 'id_riwayat' => Pendidikan::LAMPIRAN_IJAZAH, 'id_entri' => (string) $pend, 'nama_riwayat' => 'Ijazah', 'display_name' => 'ijazah.pdf', 'path' => 'arsip/rahasia/ijazah.pdf', 'file_ext' => 'pdf', 'file_type' => 'application/pdf']);
        $idLampiran = (int) $this->db->insertID();
        $seminar    = $this->riwayat('riwayat_seminar', $this->nipA, ['status' => 0, 'jenis_seminar' => 2, 'nama_seminar' => 'Kursus Uji']);
        $this->storage->simpan('arsip/rahasia/sk-cpns.pdf', '%PDF-KOLOM');
        $karpeg = $this->riwayat('riwayat_karpeg', $this->nipA, ['status' => 0, 'jenis_permohonan' => 'Permohonan Pertama', 'file_1' => 'arsip/rahasia/sk-cpns.pdf']);

        $su = $this->akun(Role::SUPER_ADMIN);
        $d  = $this->detail($su, 'pendidikan', $pend);
        $this->assertNull($d['perubahan']);
        $this->assertContains(['field' => 'id_jenjang_pendidikan', 'label' => 'Jenjang Pendidikan', 'nilai' => (string) $jenjang, 'nilai_tampil' => 'Strata Uji'], $d['nilai_diajukan']);
        $this->assertSame([['label' => 'Ijazah', 'nama_berkas' => 'ijazah.pdf', 'format' => 'pdf', 'url_unduh' => "/notifikasi/approval/pendidikan/{$pend}/berkas/lampiran-{$idLampiran}"]], $d['berkas']);

        $s = $this->detail($su, 'seminar', $seminar);
        $this->assertContains(['field' => 'jenis_seminar', 'label' => 'Jenis', 'nilai' => '2', 'nilai_tampil' => 'Kursus'], $s['nilai_diajukan']);

        $k = $this->detail($su, 'karpeg', $karpeg);
        $this->assertSame(['label' => 'SK CPNS', 'nama_berkas' => 'SK CPNS.pdf', 'format' => 'pdf', 'url_unduh' => "/notifikasi/approval/karpeg/{$karpeg}/berkas/kolom-file_1"], $k['berkas'][0]);
        $this->assertSame('/karpeg-karis?jenis=karpeg', $k['tautan']['fe_sumber']);

        // CR-256(b): tidak ada path / basename penyimpanan di body (detail CR-241 maupun Detail Pengajuan CR-242).
        foreach ([$d, $s, $k] as $body) {
            $json = (string) json_encode($body);
            $this->assertStringNotContainsString('arsip/', $json);
            $this->assertStringNotContainsString('rahasia', $json);
            $this->assertStringNotContainsString('sk-cpns', $json);
        }

        $res = $this->asUser($su)->get(self::BASE . "/approval/karpeg/{$karpeg}/berkas/kolom-file_1");
        $res->assertStatus(200);
        $this->assertSame('%PDF-KOLOM', $res->response()->getBody());
        $this->assertSame('nosniff', $res->response()->getHeaderLine('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', $res->response()->getHeaderLine('Cache-Control'));
        $this->assertStringStartsWith('attachment;', $res->response()->getHeaderLine('Content-Disposition'));
    }

    public function testPengajuanSayaTanpaPathAtauBasenameBerkas(): void
    {
        $karpeg  = $this->riwayat('riwayat_karpeg', $this->nipA, ['status' => 0, 'jenis_permohonan' => 'Permohonan Pertama', 'file_1' => 'arsip/rahasia/sk-cpns.pdf', 'file_2' => 'arsip/rahasia/sk-pns.pdf']);
        $pemilik = $this->buatAkunUntuk($this->nipA, Role::PEGAWAI);
        $res     = $this->asUser((array) $this->db->table('pengguna')->where('id_pengguna', $pemilik)->get()->getRowArray())->get(self::BASE . "/pengajuan/karpeg/{$karpeg}");
        $res->assertStatus(200);
        $body = (string) $res->getBody();

        foreach (['arsip', 'rahasia', 'sk-cpns', 'sk-pns'] as $jejak) {
            $this->assertStringNotContainsString($jejak, $body);
        }
    }

    // 4. K-10 unduh berlingkup proses ---------------------------------------------------------------------------------

    public function testUnduhLingkupProsesDestinasiKeBpoDanKunciSalah(): void
    {
        $pend = $this->riwayat('riwayat_pendidikan', $this->nipBpo, ['status' => 0, 'tgl_lulus' => '2010-08-30', 'institusi_pendidikan' => 'Univ BPO', 'no_ijazah' => 'IJ-2']);
        $this->db->table('document_attachment')->insert(['NIP' => $this->nipBpo, 'id_riwayat' => Pendidikan::LAMPIRAN_IJAZAH, 'id_entri' => (string) $pend, 'nama_riwayat' => 'Ijazah', 'display_name' => 'ijazah-bpo.pdf', 'path' => 'arsip/bpo.pdf', 'file_ext' => 'pdf', 'file_type' => 'application/pdf']);
        $idLampiran = (int) $this->db->insertID();
        $this->db->table('document_attachment')->insert(['NIP' => $this->nipA, 'id_riwayat' => Pendidikan::LAMPIRAN_IJAZAH, 'id_entri' => (string) $pend, 'nama_riwayat' => 'Ijazah', 'display_name' => 'lain.pdf', 'path' => 'arsip/lain.pdf']);
        $lampiranLain = (int) $this->db->insertID();

        $dst = $this->adminDestinasi();
        $d   = $this->detail($dst, 'pendidikan', $pend);
        $this->assertTrue($d['aksi']['proses']);
        $this->assertNull($d['tautan']['fe_sumber'], 'Destinasi tidak boleh MELIHAT pegawai BPO unit ≠ 7');

        $res = $this->asUser($dst)->get('api/v1' . $d['berkas'][0]['url_unduh']);
        $res->assertStatus(200);
        $this->assertSame('ISI-' . $idLampiran, $res->response()->getBody());

        // Pembanding: endpoint lampiran lama (lingkup lihat) → 403 untuk pemanggil yang sama.
        $this->asUser($dst)->get('api/v1/pegawai/' . $this->nipBpo . "/lampiran/{$idLampiran}/unduh")->assertStatus(403);

        foreach (["lampiran-{$lampiranLain}", 'lampiran-999999', 'kolom-file_1', 'kolom-no_ijazah', 'foto', 'salah', 'kolom-..', 'lampiran-0'] as $kunci) {
            $this->asUser($dst)->get(self::BASE . "/approval/pendidikan/{$pend}/berkas/{$kunci}")->assertStatus(404);
        }
    }

    // 5-7. aksi, milik_sendiri, versi, tahap -------------------------------------------------------------------------

    public function testAksiMilikSendiriVersiDanTahap(): void
    {
        $alamat   = $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 0, 'jenis_alamat' => 1, 'alamat' => 'Jl. Fiktif', 'created_at' => '2026-12-01 01:00:00', 'updated_at' => '2026-12-02 01:00:00']);
        $diproses = $this->riwayat('riwayat_pendidikan', $this->nipA, ['status' => 3, 'tgl_lulus' => '2010-08-30', 'institusi_pendidikan' => 'Diproses', 'no_ijazah' => 'IJ-3']);

        $sendiri = $this->buatAkunUntuk($this->nipA, Role::ADMIN_SATKER);
        $this->db->table('pengguna')->where('id_pengguna', $sendiri)->update(['id_satker' => (string) $this->satker1]);
        $akunSendiri = (array) $this->db->table('pengguna')->where('id_pengguna', $sendiri)->get()->getRowArray();

        $d = $this->detail($akunSendiri, 'alamat', $alamat);
        $this->assertTrue($d['milik_sendiri']);
        $this->assertSame('2026-12-02 01:00:00', $d['versi']);
        $this->assertTrue($d['aksi']['proses']);
        $this->assertSame(['diajukan', 'keputusan'], array_column($d['tahap'], 'kode'));
        $this->assertSame(['done', 'current'], array_column($d['tahap'], 'state'));

        // aksi.proses = keanggotaan antrean: status 3 tidak di antrean role 3.
        $antrean = array_column($this->json($this->asUser($akunSendiri)->get(self::BASE . '/butuh-approval/antrean'))['data']['items'], 'ref');
        $this->assertContains("alamat:{$alamat}", $antrean, 'pembanding: baris Menunggu memang ada di antrean');
        $this->assertNotContains("pendidikan:{$diproses}", array_map(static fn ($i): string => (string) $i, $antrean));
        $this->assertFalse($this->detail($akunSendiri, 'pendidikan', $diproses)['aksi']['proses'], 'status 3 bukan antrean role 3');
        $this->assertFalse($this->detail($this->akun(Role::SUPER_ADMIN), 'alamat', $alamat)['milik_sendiri']);

        // Proses lewat tautan.api_proses: versi usang → 409, versi detail → 200.
        $this->asUser($akunSendiri)->withBodyFormat('json')->post('api/v1' . $d['tautan']['api_proses'], ['aksi' => 'setujui', 'versi' => '2020-01-01 00:00:00'])->assertStatus(409);
        $this->asUser($akunSendiri)->withBodyFormat('json')->post('api/v1' . $d['tautan']['api_proses'], ['aksi' => 'setujui', 'versi' => $d['versi']])->assertStatus(200);

        $final = $this->detail($akunSendiri, 'alamat', $alamat);
        $this->assertFalse($final['aksi']['proses']);
        $this->assertSame(['done', 'done'], array_column($final['tahap'], 'state'));
        $this->assertSame('Disetujui', end($final['tahap'])['label']);
        $this->assertSame(['nama' => 'Andi Uji, S.E.'], $final['approver']);
    }

    // 8. History ------------------------------------------------------------------------------------------------------

    public function testHistoriApproverAlasanTautanDanAlurAdmin(): void
    {
        $approver = $this->buatAkunUntuk($this->nipB, Role::SUPER_ADMIN);
        $bulan    = '2026-11';
        $tanggal  = '2026-11-10 03:00:00';
        $ua       = ['show_ua_biro' => 1, 'show_ua_upt' => 1, 'notif_date' => $tanggal, 'approved_by' => $approver];

        $alamat = $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 2, 'jenis_alamat' => 1, 'alamat' => 'A', 'reason_note' => 'Salah alamat'] + $ua);
        $kp     = $this->riwayat('riwayat_kp', $this->nipA, ['status' => 1, 'tmtsk' => '2026-04-01', 'gol_ruang' => 'III/b'] + $ua);
        $ak     = $this->riwayat('riwayat_ak', $this->nipA, ['status' => 1, 'nilai_ak' => 10, 'updated_at' => $tanggal] + array_diff_key($ua, ['approved_by' => 1]));
        $karpeg = $this->riwayat('riwayat_karpeg', $this->nipA, ['status' => 1, 'jenis_permohonan' => 'Permohonan Pertama', 'file_1' => 'x'] + $ua);
        $hist   = $this->biodata($this->nipA, ['flag_update' => 3] + $ua);

        $items = $this->histori($this->akun(Role::SUPER_ADMIN), $bulan);
        $this->assertSame(['nama' => 'Budi Uji'], $items["alamat:{$alamat}"]['approver']);
        $this->assertSame(['alamat', $alamat, 'Salah alamat'], [$items["alamat:{$alamat}"]['jenis'], $items["alamat:{$alamat}"]['id_baris'], $items["alamat:{$alamat}"]['reason_note']]);
        $this->assertSame("/notifikasi/histori-approval/alamat/{$alamat}", $items["alamat:{$alamat}"]['url_detail_fe']);
        $this->assertSame("/notifikasi/histori-approval/biodata/{$hist}", $items["biodata:{$hist}"]['url_detail_fe']);
        // K-7: alur Admin ikut (role 1: kp + ak).
        $this->assertArrayHasKey("kp:{$kp}", $items);
        $this->assertArrayHasKey("ak:{$ak}", $items);

        // Role 3: kp ikut, ak tidak; Karpeg tampil (data show_ua_upt) tetapi tanpa url_detail_fe (T-5).
        $items3 = $this->histori($this->adminSatker(), $bulan);
        $this->assertArrayHasKey("kp:{$kp}", $items3);
        $this->assertArrayNotHasKey("ak:{$ak}", $items3);
        $this->assertArrayHasKey("karpeg:{$karpeg}", $items3);
        $this->assertNull($items3["karpeg:{$karpeg}"]['url_detail_fe']);
        $this->assertSame("/notifikasi/histori-approval/kp/{$kp}", $items3["kp:{$kp}"]['url_detail_fe']);
    }

    public function testHistoriApproverTanpaNPlusSatu(): void
    {
        $approver = $this->buatAkunUntuk($this->nipB, Role::SUPER_ADMIN);
        $ua       = ['show_ua_biro' => 1, 'notif_date' => '2026-11-10 03:00:00', 'approved_by' => $approver];
        $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 1, 'jenis_alamat' => 1, 'alamat' => 'A'] + $ua);
        $su = $this->akun(Role::SUPER_ADMIN);

        $hitung = function () use ($su): int {
            $mulai = $this->jumlahKueri();
            $this->histori($su, '2026-11');

            return $this->jumlahKueri() - $mulai;
        };

        // Bandingkan jumlah baris dengan kondisi cache aturan lampiran yang sama pada kedua pengukuran.
        service('webConfigService')->batasUnggahMb();
        $satu = $hitung();
        $this->assertGreaterThan(0, $satu, 'penghitung kueri aktif');

        foreach ([$this->nipA, $this->nipBpo, $this->buatPegawaiDiSatker($this->satker1, ['nama' => 'Eko Uji'])] as $i => $nipApprover) {
            // Approver berbeda-beda per baris: tetap satu kueri batch.
            $lain = $this->buatAkunUntuk($nipApprover, Role::SUPER_ADMIN);
            $this->riwayat('riwayat_alamat', $this->nipA, ['status' => 1, 'jenis_alamat' => 1, 'alamat' => "B{$i}", 'approved_by' => $lain] + $ua);
        }

        $this->assertSame($satu, $hitung(), 'jumlah kueri tidak bertambah per item');
    }


    // R1 (review 10-12) ----------------------------------------------------------------------------------------------

    public function testR1GerbangUnduhSamaDenganDetailF1(): void
    {
        // Riwayat status 1 entri langsung (tanpa approved_by/notif_date) dan biodata flag_update 0: detail 404 → unduh 404.
        $this->storage->simpan('arsip/k.pdf', '%PDF');
        $karpeg = $this->riwayat('riwayat_karpeg', $this->nipA, ['status' => 1, 'jenis_permohonan' => 'Permohonan Pertama', 'file_1' => 'arsip/k.pdf']);
        $png    = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
        $this->storage->simpan('foto/nol.png', (string) $png);
        $hist = $this->biodata($this->nipA, ['flag_update' => 0, 'foto' => 'foto/nol.png']);
        $su   = $this->akun(Role::SUPER_ADMIN);

        $this->asUser($su)->get(self::BASE . "/approval/karpeg/{$karpeg}")->assertStatus(404);
        $this->asUser($su)->get(self::BASE . "/approval/karpeg/{$karpeg}/berkas/kolom-file_1")->assertStatus(404);
        $this->asUser($su)->get(self::BASE . "/approval/biodata/{$hist}")->assertStatus(404);
        $this->asUser($su)->get(self::BASE . "/approval/biodata/{$hist}/berkas/foto")->assertStatus(404);
    }

    public function testR1FotoTidakDiajukanDitolakF2(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
        $this->storage->simpan('foto/salinan.png', (string) $png);
        // Pengajuan kelompok no_hp saja; kolom foto berisi salinan foto profil (CR-228 R-4).
        $hist = $this->biodata($this->nipA, ['no_hp' => '0811', 'kolom_diajukan' => 'no_hp', 'foto' => 'foto/salinan.png']);
        $su   = $this->akun(Role::SUPER_ADMIN);

        $this->assertSame([], $this->detail($su, 'biodata', $hist)['berkas']);
        $this->asUser($su)->get(self::BASE . "/approval/biodata/{$hist}/berkas/foto")->assertStatus(404);
    }

    public function testR1PathLegacyTakSahDan404F3(): void
    {
        Services::injectMock('storageAdapter', new class () implements \App\Interfaces\Kepegawaian\StorageAdapterInterface {
            public function simpan(string $path, string $isi): void
            {
            }

            public function hapus(string $path): void
            {
            }

            public function ada(string $path): bool
            {
                throw new \InvalidArgumentException('Path tidak sah.');
            }

            public function baca(string $path): string
            {
                throw new \InvalidArgumentException('Path tidak sah.');
            }
        });
        $karpeg = $this->riwayat('riwayat_karpeg', $this->nipA, ['status' => 0, 'jenis_permohonan' => 'Permohonan Pertama', 'file_1' => '/remote/arsip lama/sk.pdf']);

        $this->asUser($this->akun(Role::SUPER_ADMIN))->get(self::BASE . "/approval/karpeg/{$karpeg}/berkas/kolom-file_1")->assertStatus(404);
    }

    public function testR1FormatDisaringNamaUnduhanSamaDenganNamaBerkasF4F5(): void
    {
        $this->storage->simpan('arsip/scan.KTP Budi Santoso', 'ISI1');
        $this->storage->simpan('arsip/sk-pns.pdf', '%PDF');
        $karpeg = $this->riwayat('riwayat_karpeg', $this->nipA, ['status' => 0, 'jenis_permohonan' => 'Permohonan Pertama', 'file_1' => 'arsip/scan.KTP Budi Santoso', 'file_2' => 'arsip/sk-pns.pdf', 'file_3' => '']);
        $su     = $this->akun(Role::SUPER_ADMIN);
        $d      = $this->detail($su, 'karpeg', $karpeg);
        $berkas = array_column($d['berkas'], null, 'label');

        $this->assertSame(['SK CPNS', null], [$berkas['SK CPNS']['nama_berkas'], $berkas['SK CPNS']['format']], 'ekstensi tak sah → tanpa format');
        $this->assertArrayNotHasKey('SPMT', $berkas, 'kolom kosong tidak dicantumkan');
        $this->assertStringNotContainsString('Budi', (string) json_encode($d));

        $res = $this->asUser($su)->get(self::BASE . "/approval/karpeg/{$karpeg}/berkas/kolom-file_2");
        $res->assertStatus(200);
        $this->assertSame('attachment; filename="SK_PNS.pdf"; filename*=UTF-8\'\'SK%20PNS.pdf', $res->response()->getHeaderLine('Content-Disposition'));
        $this->assertSame('SK PNS.pdf', $berkas['SK PNS']['nama_berkas'], 'nama unduhan = nama_berkas');

        $res = $this->asUser($su)->get(self::BASE . "/approval/karpeg/{$karpeg}/berkas/kolom-file_1");
        $res->assertStatus(200);
        $this->assertStringNotContainsString('Budi', $res->response()->getHeaderLine('Content-Disposition'));
        $this->asUser($su)->get(self::BASE . "/approval/karpeg/{$karpeg}/berkas/kolom-file_3")->assertStatus(404);
    }

    public function testR1LampiranEntriLainSelectDanAlurAdminLain(): void
    {
        $pend = $this->riwayat('riwayat_pendidikan', $this->nipA, ['status' => 0, 'tgl_lulus' => '2010-08-30', 'institusi_pendidikan' => 'Univ', 'no_ijazah' => 'IJ-9']);
        $lain = $this->riwayat('riwayat_pendidikan', $this->nipA, ['status' => 0, 'tgl_lulus' => '2011-08-30', 'institusi_pendidikan' => 'Univ 2', 'no_ijazah' => 'IJ-10']);
        $this->db->table('document_attachment')->insert(['NIP' => $this->nipA, 'id_riwayat' => Pendidikan::LAMPIRAN_IJAZAH, 'id_entri' => (string) $lain, 'nama_riwayat' => 'Ijazah', 'display_name' => 'lain.pdf', 'path' => 'arsip/lain.pdf']);
        $idLain = (int) $this->db->insertID();
        $su     = $this->akun(Role::SUPER_ADMIN);

        // NIP sama, id_entri lain → 404.
        $this->asUser($su)->get(self::BASE . "/approval/pendidikan/{$pend}/berkas/lampiran-{$idLain}")->assertStatus(404);

        // SELECT Karpeg.
        $karpeg = $this->riwayat('riwayat_karpeg', $this->nipA, ['status' => 0, 'jenis_permohonan' => 'Permohonan Pertama']);
        $this->assertContains(['field' => 'jenis_permohonan', 'label' => 'Jenis Permohonan', 'nilai' => 'Permohonan Pertama', 'nilai_tampil' => 'Permohonan Pertama'], $this->detail($su, 'karpeg', $karpeg)['nilai_diajukan']);

        // AK: aksi.proses hanya status 0.
        $ak0 = $this->riwayat('riwayat_ak', $this->nipA, ['status' => 0, 'nilai_ak' => 1, 'updated_at' => '2026-12-01 01:00:00']);
        $ak3 = $this->riwayat('riwayat_ak', $this->nipA, ['status' => 2, 'nilai_ak' => 2, 'updated_at' => '2026-12-01 01:00:00']);
        $this->assertTrue($this->detail($su, 'ak', $ak0)['aksi']['proses']);
        $this->assertFalse($this->detail($su, 'ak', $ak3)['aksi']['proses']);

        // Detail per tabel alur Admin lain (cabang SQL teruji di semua tabel) untuk role 3.
        $satker = $this->adminSatker();
        $jab    = $this->riwayat('riwayat_mutasi_jabatan', $this->nipA, ['status' => 0, 'tmtsk' => '2026-01-01', 'jenis_jabatan' => 1]);
        $kgb    = $this->riwayat('riwayat_kgb', $this->nipA, ['status' => 0, 'tmtsk' => '2026-01-01', 'tgl_sk' => '2025-12-01']);
        $tj     = $this->riwayat('riwayat_tanda_jasa', $this->nipA, ['status' => 0, 'tgl_sertifikat' => '2025-08-17']);

        foreach (['jabatan' => $jab, 'kgb' => $kgb, 'tanda-jasa' => $tj] as $jenis => $id) {
            $this->assertSame("{$jenis}:{$id}", $this->detail($satker, $jenis, $id)['id']);
        }
    }

    // Helper ----------------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $akun
     *
     * @return array<string, mixed>
     */
    private function detail(array $akun, string $jenis, int $id): array
    {
        $res = $this->asUser($akun)->get(self::BASE . "/approval/{$jenis}/{$id}");
        $res->assertStatus(200);

        return $this->json($res)['data'];
    }

    /**
     * @param array<string, mixed> $akun
     *
     * @return array<string, array<string, mixed>> id => item
     */
    private function histori(array $akun, string $bulan): array
    {
        $res = $this->asUser($akun)->get(self::BASE . '/histori-approval', ['bulan' => $bulan]);
        $res->assertStatus(200);
        $items = $this->json($res)['data']['items'];

        return array_column($items, null, 'id');
    }

    private int $kueri = 0;

    /** @var \Closure(): void|null */
    private ?\Closure $pendengar = null;

    private function jumlahKueri(): int
    {
        if ($this->pendengar === null) {
            $this->pendengar = function (): void {
                $this->kueri++;
            };
            \CodeIgniter\Events\Events::on('DBQuery', $this->pendengar);
        }

        return $this->kueri;
    }

    /**
     * @param array<string, mixed> $kolom
     */
    private function riwayat(string $tabel, string $nip, array $kolom): int
    {
        if (in_array($tabel, ['riwayat_karpeg', 'riwayat_kariskarsu'], true)) {
            $kolom += ['file_1' => 'x', 'file_2' => 'x', 'file_3' => 'x', 'file_4' => 'x', 'file_5' => 'x'];
        }

        $this->db->table($tabel)->insert($kolom + ['nip' => $nip]);

        return (int) $this->db->insertID();
    }

    /**
     * @param array<string, mixed> $kolom
     */
    private function biodata(string $nip, array $kolom = []): int
    {
        $nama = (string) $this->db->table('pegawai')->select('nama')->where('nip', $nip)->get()->getRow('nama');
        $this->db->table('pegawai_hist')->insert($kolom + ['nip' => $nip, 'nama' => $nama, 'tgl_lahir' => '1990-01-01', 'flag_update' => 1]);

        return (int) $this->db->insertID();
    }

    /**
     * @return array<string, mixed>
     */
    private function akun(int $role): array
    {
        return $this->buatAkunTanpaNip('cr241.' . $role . '.' . bin2hex(random_bytes(3)), $role);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminSatker(): array
    {
        $unit = (string) $this->db->table('satker')->select('id_unit')->where('id_satker', $this->satker1)->get()->getRow('id_unit');

        return $this->buatAkunTanpaNip('cr241.satker.' . bin2hex(random_bytes(3)), Role::ADMIN_SATKER, ['id_unit' => $unit, 'id_satker' => (string) $this->satker1]);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminDestinasi(): array
    {
        return $this->buatAkunTanpaNip('cr241.dst.' . bin2hex(random_bytes(3)), Role::ADMIN_SATKER, ['id_unit' => (string) PegawaiScope::UNIT_DESTINASI, 'id_satker' => null]);
    }

    private function lampiranPalsu(): AttachmentServiceInterface
    {
        return new class ($this->db) implements AttachmentServiceInterface {
            public function __construct(private readonly \CodeIgniter\Database\BaseConnection $db)
            {
            }

            public function simpan(string $nip, int $idRiwayat, int|string $idEntri, UploadedFile $berkas, AturanLampiran $aturan): array
            {
                return [];
            }

            public function ambil(string $nip, int $idAttachment): array
            {
                $row = (array) $this->db->table('document_attachment')->where('id_attachment', $idAttachment)->where('NIP', $nip)->get()->getRowArray();

                return ['lampiran' => $row, 'isi' => 'ISI-' . $idAttachment];
            }

            public function hapus(string $nip, int $idAttachment): void
            {
            }

            public function daftar(string $nip, int $idRiwayat, int|string $idEntri): array
            {
                return [];
            }
        };
    }
}
