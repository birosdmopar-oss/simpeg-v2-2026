<?php

declare(strict_types=1);

namespace Tests\Kepegawaian;

use App\Constants\Role;
use App\Exceptions\ApiException;
use App\Exceptions\ValidationException;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Lkh\AtasanLangsung;
use App\Libraries\Kepegawaian\Lkh\LkhService;
use App\Libraries\Kepegawaian\Scope\PegawaiScope;
use Closure;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\RiwayatUjiTrait;

/**
 * B-12b LKH (WS-2 M5 MAKE-013): atasan langsung (getAL), aturan legacy vp()/sp() (rentang 4 hari kerja, unik per
 * tanggal, kegiatan JSON), kunci tukin, verifikasi atasan (setujui/tolak/revisi), PDF TCPDF, hak akses. Hari ini
 * dibekukan Selasa 2026-10-13 WIB (tanggal minimal 2026-10-08).
 *
 * @internal
 */
final class LkhTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use RiwayatUjiTrait;

    private string $nip;
    private string $nipAtasan;
    private AuthContext $pegawai;
    private AuthContext $atasan;
    private int $idSatker;

    protected function setUp(): void
    {
        parent::setUp();

        Time::setTestNow('2026-10-13 10:00:00', 'Asia/Jakarta');
        Services::injectMock('pegawaiScope', new PegawaiScope());

        if ($this->db->table('jenis_status')->where('id_jenis_status', 1)->countAllResults() === 0) {
            $this->db->table('jenis_status')->insert(['id_jenis_status' => 1, 'jenis_status' => 'Aktif Bekerja', 'status_pegawai' => 1]);
        }

        $this->idSatker                   = $this->buatSatker();
        $jabAtasan                        = $this->buatJabatan($this->idSatker)['id_jabatan'];
        [$this->nipAtasan, $this->atasan] = $this->aktor(Role::PEGAWAI, [], $this->idSatker);
        $this->db->table('pegawai')->where('nip', $this->nipAtasan)->update(['id_jenis_status' => 1, 'nama' => 'Atasan Uji']);
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $this->nipAtasan)->update(['id_jabatan' => $jabAtasan]);

        [$this->nip, $this->pegawai] = $this->aktor(Role::PTT, [], $this->idSatker);
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $this->nip)->update(['id_atasan_es_4' => $jabAtasan]);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        Services::reset(true);

        parent::tearDown();
    }

    public function testTambahMengisiAtasanLangsungDanKegiatanJson(): void
    {
        $row = $this->tambah($this->pegawai, '2026-10-12');

        $this->assertSame([$this->nip, 0, $this->nipAtasan, 'Atasan Uji', 2], [$row['nip'], $row['status'], $row['nip_atasan'], $row['nama_atasan'], $row['jumlah']]);
        $this->assertSame('Menyusun laporan', $row['kegiatan'][0]['kegiatan']);
        $this->assertSame('["Menyusun laporan","Rapat"]', $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $row['id'])->get()->getRow()->kegiatan);
        $this->assertSame(['ubah' => true, 'hapus' => true, 'proses' => false], $row['aksi']);

        $opsi = $this->svc()->opsi($this->pegawai);
        $this->assertSame(['2026-10-08', '2026-10-13', $this->nipAtasan], [$opsi['tanggal_minimal'], $opsi['tanggal_maksimal'], $opsi['atasan']['nip']]);
    }

    public function testTambahMengantreLepasTopikBelumLkhBilaDriverFcm(): void
    {
        // F6-12 (Fase 6 MAKE-066) [K `L_lkh.php:430-445`]: LKH dibuat → job `fcm-topik` lepas `pegawai_blm_lkh`.
        $push                                     = config(\Config\Integrations::class)->push;
        config(\Config\Integrations::class)->push = ['driver' => 'fcm', 'projectId' => '', 'credentialsPath' => ''];

        try {
            $this->tambah($this->pegawai, '2026-10-12');
        } finally {
            config(\Config\Integrations::class)->push = $push;
        }

        $job = $this->jobPush('fcm-topik');
        $this->assertSame([['nip' => $this->nip, 'tambah' => [], 'lepas' => ['pegawai_blm_lkh']]], $job);
    }

    public function testPushWebRiwayatLkhIkutLegacyBilaDriverFcm(): void
    {
        // F6-13 (Fase 6 MAKE-066) [K `L_lkh.php:331/542/1067`]: tambah → tipe 1 (atasan), ubah kembali menunggu → tipe 3,
        // proses → tipe 2 (pegawai) dengan aksi legacy.
        $push                                     = config(\Config\Integrations::class)->push;
        config(\Config\Integrations::class)->push = ['driver' => 'fcm', 'projectId' => '', 'credentialsPath' => ''];

        try {
            $a = $this->tambah($this->pegawai, '2026-10-12');
            $this->svc()->proses($this->atasan, $a['id'], 'revisi', 'Rinci output');
            $this->svc()->ubah($this->pegawai, $a['id'], ['kegiatan' => [$this->baris('08:00')]]);
            $this->svc()->proses($this->atasan, $a['id'], 'setujui', null);
        } finally {
            config(\Config\Integrations::class)->push = $push;
        }

        $this->assertSame([
            ['tipe' => 1, 'jenis' => 'lkh', 'id' => $a['id'], 'aksi' => null],
            ['tipe' => 2, 'jenis' => 'lkh', 'id' => $a['id'], 'aksi' => 'Butuh Revisi'],
            ['tipe' => 3, 'jenis' => 'lkh', 'id' => $a['id'], 'aksi' => null],
            ['tipe' => 2, 'jenis' => 'lkh', 'id' => $a['id'], 'aksi' => 'Disetujui'],
        ], $this->jobPush('push-riwayat'));

        // review MAKE-066 P1 [K `L_lkh.php:335-404/579-640/1071-1140`]: kanal Android ikut legacy.
        $tgl  = \App\Libraries\Push\TemplatPushRiwayat::tanggal('2026-10-12');
        $nama = (string) $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $a['id'])->get()->getRowArray()['nama'];
        $andr = $this->jobPush('push-pesan');
        $this->assertSame([
            [[$this->nipAtasan], 'Monitoring LKH', "{$nama} telah mengajukan LKH untuk tanggal {$tgl}", 'Menunggu'],
            [[$this->nip], 'LKH', "LKH anda pada tanggal {$tgl} diubah menjadi \"Revisi\" oleh Atasan Uji", 'Direvisi'],
            [[$this->nipAtasan], 'Monitoring LKH', "{$nama} telah mengubah LKH untuk tanggal {$tgl}", 'Menunggu'],
            [[$this->nip], 'LKH', "LKH anda pada tanggal {$tgl} disetujui oleh Atasan Uji", 'Disetujui'],
        ], array_map(static fn (array $d): array => [$d['nip'], $d['judul'], $d['isi'], json_decode($d['data']['data'], true)['status_str']], $andr));

        $baris = json_decode($andr[0]['data']['data'], true);
        $this->assertArrayNotHasKey('kegiatan', $baris);
        $this->assertSame(['', 'Rapat', (int) $a['id']], [$baris['file_lckh_url'], $baris['detail'][1]['kegiatan'], (int) $baris['id_riwayat_lckh']]);
    }

    public function testPushTipe3HanyaBilaStatusKembaliMenunggu(): void
    {
        // review MAKE-066 P8: role 1 mengubah LKH (status tidak dipaksa 0) → tanpa push tipe 3 / Android "mengubah".
        $push                                     = config(\Config\Integrations::class)->push;
        config(\Config\Integrations::class)->push = ['driver' => 'fcm', 'projectId' => '', 'credentialsPath' => ''];
        $admin                                    = $this->aktor(Role::SUPER_ADMIN)[1];

        try {
            $a = $this->tambah($this->pegawai, '2026-10-12');
            $this->svc()->proses($this->atasan, $a['id'], 'setujui', null);
            $this->svc()->ubah($admin, $a['id'], ['kegiatan' => [$this->baris('08:00')]]);
        } finally {
            config(\Config\Integrations::class)->push = $push;
        }

        $this->assertSame([1, 2], array_column($this->jobPush('push-riwayat'), 'tipe'));
        $this->assertSame(['Monitoring LKH', 'LKH'], array_column($this->jobPush('push-pesan'), 'judul'));
    }

    /**
     * Data job antrean `push` bernama $nama, urut masuk.
     *
     * @return list<array<string, mixed>>
     */
    private function jobPush(string $nama): array
    {
        $hasil = [];

        foreach ($this->db->table('queue_jobs')->where('queue', 'push')->orderBy('id', 'ASC')->get()->getResultArray() as $r) {
            $p = (array) json_decode((string) $r['payload'], true);

            if (($p['job'] ?? null) === $nama) {
                $hasil[] = (array) $p['data'];
            }
        }

        return $hasil;
    }

    public function testStempelCreatedAtDanUpdatedAtBerisiUtc(): void
    {
        // CR-086: sesi DB berzona UTC (App\Database\MySQLi), jadi DEFAULT/ON UPDATE kolom audit berisi UTC.
        $awal = time();
        $row  = $this->tambah($this->pegawai, '2026-10-12');
        $db   = $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $row['id'])->get()->getRowArray();

        $this->assertEqualsWithDelta($awal, strtotime($db['created_at'] . ' UTC'), 30, 'created_at harus UTC: ' . $db['created_at']);

        $this->svc()->ubah($this->pegawai, $row['id'], ['tgl_laporan' => '2026-10-12', 'kegiatan' => [$this->baris('08:00')]]);
        $db2 = $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $row['id'])->get()->getRowArray();
        $this->assertEqualsWithDelta($awal, strtotime($db2['updated_at'] . ' UTC'), 30, 'updated_at harus UTC: ' . $db2['updated_at']);
    }

    public function testValidasiLegacy(): void
    {
        $this->assertErrors(['tgl_laporan'], fn () => $this->tambah($this->pegawai, '2026-10-07'), 'sebelum 4 hari kerja');
        $this->assertErrors(['tgl_laporan'], fn () => $this->tambah($this->pegawai, '2026-10-14'), 'masa depan');
        $this->assertErrors(['kegiatan'], fn () => $this->svc()->tambah($this->pegawai, ['tgl_laporan' => '2026-10-12', 'kegiatan' => []]));
        $this->assertErrors(['kegiatan.0'], fn () => $this->svc()->tambah($this->pegawai, ['tgl_laporan' => '2026-10-12', 'kegiatan' => [['kegiatan' => 'A', 'output' => 'B']]]));
        $this->assertErrors(['kegiatan.0'], fn () => $this->svc()->tambah($this->pegawai, ['tgl_laporan' => '2026-10-12', 'kegiatan' => [$this->baris('25:00')]]));

        // CR-355 (T-09): baris() selesai 10:00.
        $this->assertErrors(['kegiatan.0'], fn () => $this->svc()->tambah($this->pegawai, ['tgl_laporan' => '2026-10-12', 'kegiatan' => [$this->baris('11:00')]]));

        $this->tambah($this->pegawai, '2026-10-12');
        $this->assertErrors(['tgl_laporan'], fn () => $this->tambah($this->pegawai, '2026-10-12'), 'tanggal kembar');

        // Tanpa atasan langsung di snapshot jabatan → 422.
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $this->nip)->update(['id_atasan_es_4' => null]);
        $this->assertErrors(['nip_atasan'], fn () => $this->tambah($this->pegawai, '2026-10-09'));
    }

    /**
     * CR-363: isi yang berubah sesudah diperiksa (perubahan pegawai & keputusan atasan bersamaan) → 422, tidak ditimpa.
     */
    public function testBarisYangBerubahSesudahDiperiksaTidakDitimpa(): void
    {
        $a       = $this->tambah($this->pegawai, '2026-10-12');
        $dilihat = $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $a['id'])->get()->getRowArray();
        $simpan  = new \ReflectionMethod($this->svc(), 'simpanTerkunci');

        $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $a['id'])->update(['status' => 3, 'catatan' => 'Rinci output']);
        $this->assertErrors(['status'], fn () => $simpan->invoke($this->svc(), $this->atasan, $dilihat, ['status' => 1]));
        $this->assertSame('3', (string) $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $a['id'])->get()->getRowArray()['status']);
    }

    public function testVerifikasiAtasanSetujuiTolakRevisi(): void
    {
        $a = $this->tambah($this->pegawai, '2026-10-12');
        $b = $this->tambah($this->pegawai, '2026-10-09');

        $antrean = $this->svc()->verifikasi($this->atasan);
        $this->assertSame([$b['id'], $a['id']], array_column($antrean['items'], 'id'));
        $this->assertTrue($antrean['items'][0]['aksi']['proses']);

        // Bukan atasan → 404; catatan wajib saat revisi/tolak.
        $this->assertStatusApi(404, fn () => $this->svc()->proses($this->pegawai, $a['id'], 'setujui', null));
        $this->assertErrors(['catatan'], fn () => $this->svc()->proses($this->atasan, $a['id'], 'revisi', ''));

        $this->assertSame(3, $this->svc()->proses($this->atasan, $a['id'], 'revisi', 'Rinci output')['status']);
        $this->assertErrors(['status'], fn () => $this->svc()->proses($this->atasan, $a['id'], 'setujui', null));

        // Revisi oleh pegawai → kembali Menunggu.
        $ubah = $this->svc()->ubah($this->pegawai, $a['id'], ['kegiatan' => [$this->baris('08:00')]]);
        $this->assertSame([0, 1], [$ubah['status'], $ubah['jumlah']]);

        $this->assertSame(1, $this->svc()->proses($this->atasan, $a['id'], 'setujui', null)['status']);
        $this->assertSame(2, $this->svc()->proses($this->atasan, $b['id'], 'tolak', 'Tidak sesuai')['status']);

        // Disetujui: pegawai tidak bisa ubah/hapus. CR-384: Ditolak tampil beserta alasannya, hanya baca (juga untuk role 1).
        $this->assertStatusApi(403, fn () => $this->svc()->ubah($this->pegawai, $a['id'], ['kegiatan' => [$this->baris('08:00')]]));
        $this->assertStatusApi(403, fn () => $this->svc()->hapus($this->pegawai, $a['id']));
        $items = array_column($this->svc()->daftar($this->pegawai)['items'], null, 'id');
        $this->assertEqualsCanonicalizing([$a['id'], $b['id']], array_keys($items));
        $this->assertSame([2, 'Tidak sesuai', ['ubah' => false, 'hapus' => false, 'proses' => false]], [$items[$b['id']]['status'], $items[$b['id']]['catatan'], $items[$b['id']]['aksi']]);

        foreach ([$this->pegawai, $this->aktor(Role::SUPER_ADMIN)[1]] as $siapa) {
            $this->assertStatusApi(403, fn () => $this->svc()->ubah($siapa, $b['id'], ['kegiatan' => [$this->baris('08:00')]]));
            $this->assertStatusApi(403, fn () => $this->svc()->hapus($siapa, $b['id']));
        }

        // Pengganti pada tanggal yang sama: yang terbaru dulu, urutannya pasti antar halaman.
        $ganti = $this->tambah($this->pegawai, (string) $items[$b['id']]['tgl_laporan'])['id'];
        $this->svc()->proses($this->atasan, $ganti, 'setujui', null);
        $urut = array_column($this->svc()->daftar($this->pegawai)['items'], 'id');
        $this->assertSame(1, array_search($b['id'], $urut, true) - array_search($ganti, $urut, true));
    }

    /**
     * CR-174: `search` antrean verifikasi dicari sebagai teks biasa; `%`, `_`, dan `!` dari masukan bukan wildcard LIKE.
     */
    public function testPencarianVerifikasiPersenDanGarisBawahBukanWildcard(): void
    {
        $a = $this->tambah($this->pegawai, '2026-10-12');
        $b = $this->tambah($this->pegawai, '2026-10-09');
        $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $a['id'])->update(['nama' => 'Pegawai Uji']);
        $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $b['id'])->update(['nama' => 'Pegawai Lain']);
        $cari = fn (string $kata): array => array_column($this->svc()->verifikasi($this->atasan, ['search' => $kata])['items'], 'id');

        $this->assertSame([$b['id'], $a['id']], $cari('Pegawai'));
        $this->assertSame([], $cari('%'), 'tidak ada nama/NIP yang memuat %');
        $this->assertSame([], $cari('_'), 'tidak ada nama/NIP yang memuat _');
        $this->assertSame([], $cari('P_gawai'));
        $this->assertSame([], $cari('!'));
        $this->assertSame(0, $this->svc()->verifikasi($this->atasan, ['search' => '%'])['meta']['total']);

        // Nama yang memang memuat karakter itu tetap ditemukan.
        $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $b['id'])->update(['nama' => 'Hadir 100% Uji_Coba!']);

        $this->assertSame([$b['id']], $cari('%'));
        $this->assertSame([$b['id']], $cari('100%'));
        $this->assertSame([$b['id']], $cari('_'));
        $this->assertSame([$b['id']], $cari('Coba!'));
        $this->assertSame([$a['id']], $cari('Pegawai Uji'));
    }

    public function testKunciTukinUbahDanHapus(): void
    {
        $this->db->table('riwayat_lckh')->insert([
            'nip'      => $this->nip, 'tgl_laporan' => '2026-09-15', 'nama' => 'x', 'nip_atasan' => $this->nipAtasan, 'nama_atasan' => 'Atasan Uji',
            'kegiatan' => '["a"]', 'output' => '["b"]', 'jumlah_diselesaikan' => '["1"]', 'jam_mulai' => '["08:00"]', 'jam_selesai' => '["09:00"]', 'status' => 0,
        ]);
        $id = (int) $this->db->insertID();

        $this->assertErrors(['tgl_laporan'], fn () => $this->svc()->ubah($this->pegawai, $id, ['kegiatan' => [$this->baris('08:00')]]));
        $this->assertErrors(['tgl_laporan'], fn () => $this->svc()->hapus($this->pegawai, $id));
        $this->assertSame(['ubah' => false, 'hapus' => false], array_intersect_key($this->svc()->detail($this->pegawai, $id)['aksi'], ['ubah' => 1, 'hapus' => 1]));

        // Bulan berjalan: hapus = status 10.
        $baru = $this->tambah($this->pegawai, '2026-10-12');
        $this->svc()->hapus($this->pegawai, $baru['id']);
        $this->assertSame('10', (string) $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $baru['id'])->get()->getRow()->status);
    }

    public function testPdfHanyaDisetujuiDanHakAkses(): void
    {
        $row = $this->tambah($this->pegawai, '2026-10-12');
        // Keputusan user 13-10-2026: PDF hanya untuk LKH Disetujui (legacy regenerate_pdf).
        $this->assertErrors(['status'], fn () => $this->svc()->pdf($this->pegawai, $row['id']));
        $this->svc()->proses($this->atasan, $row['id'], 'setujui', null);

        foreach ([$this->pegawai, $this->atasan, $this->aktor(Role::SUPER_ADMIN)[1], $this->aktor(Role::ADMIN_SATKER, [], $this->idSatker)[1]] as $auth) {
            $pdf = $this->svc()->pdf($auth, $row['id']);
            $this->assertStringStartsWith('%PDF-', $pdf['isi']);
            $this->assertSame("lkh_{$this->nip}_20261012.pdf", $pdf['nama']);
        }

        [, $lain] = $this->aktor(Role::PEGAWAI, [], $this->buatSatker());
        $this->assertStatusApi(404, fn () => $this->svc()->detail($lain, $row['id']));
        $this->assertStatusApi(403, fn () => $this->svc()->daftar($lain, ['nip' => $this->nip]));
        $this->assertStatusApi(403, fn () => $this->svc()->daftar($this->aktor(Role::MENTERI)[1]));
        $this->assertStatusApi(404, fn () => $this->svc()->pdf($this->aktor(Role::ADMIN_SATKER, [], $this->buatSatker())[1], $row['id']));
    }

    public function testHapusDisetujuiHanyaRole1(): void
    {
        $row = $this->tambah($this->pegawai, '2026-10-12');
        $this->svc()->proses($this->atasan, $row['id'], 'setujui', null);
        $role3 = $this->aktor(Role::ADMIN_SATKER, [], $this->idSatker)[1];

        // M2 (legacy Lkh::delete :464-472) + L1: aksi konsisten dengan penegakan server.
        $this->assertSame(['ubah' => true, 'hapus' => false], array_intersect_key($this->svc()->detail($role3, $row['id'])['aksi'], ['ubah' => 1, 'hapus' => 1]));
        $this->assertStatusApi(403, fn () => $this->svc()->hapus($role3, $row['id']));
        $admin = $this->admin();
        $this->assertTrue($this->svc()->detail($admin, $row['id'])['aksi']['hapus']);
        $this->assertSame($row['id'], $this->svc()->hapus($admin, $row['id'])['id']);
    }

    public function testRole1MenimpaAtasanDanUbahMemperbaruiIdentitas(): void
    {
        $lain = $this->buatPegawai(['nama' => 'Atasan Pengganti']);
        $row  = $this->svc()->tambah($this->admin(), ['nip' => $this->nip, 'nip_atasan' => $lain, 'tgl_laporan' => '2026-10-12', 'kegiatan' => [$this->baris('08:00')]]);
        $this->assertSame([$lain, 'Atasan Pengganti'], [$row['nip_atasan'], $row['nama_atasan']]);
        $this->assertErrors(['nip_atasan'], fn () => $this->svc()->tambah($this->admin(), ['nip' => $this->nip, 'nip_atasan' => '000', 'tgl_laporan' => '2026-10-09', 'kegiatan' => [$this->baris('08:00')]]));

        // Pegawai tidak bisa menimpa atasan (diabaikan → atasan otomatis).
        $milik = $this->svc()->tambah($this->pegawai, ['nip_atasan' => $lain, 'tgl_laporan' => '2026-10-09', 'kegiatan' => [$this->baris('08:00')]]);
        $this->assertSame($this->nipAtasan, $milik['nip_atasan']);

        // L5: ubah menulis ulang nama/unit/satker terkini (legacy sp()).
        $this->db->table('pegawai')->where('nip', $this->nip)->update(['nama' => 'Nama Baru']);
        $this->assertSame('Nama Baru', $this->svc()->ubah($this->pegawai, $milik['id'], ['kegiatan' => [$this->baris('09:00')]])['nama']);
    }

    public function testRekapBawahanPerBulan(): void
    {
        // Atasan struktural Es.IV (sub group 4): bawahan = snapshot ber-id_atasan_es_4 = jabatan atasan (legacy list_rekap).
        // ID hard-code legacy: group 1 Struktural, sub group 4 Eselon IV.
        if ($this->db->table('group_jabatan')->where('id_group_jabatan', 1)->countAllResults() === 0) {
            $this->db->table('group_jabatan')->insert(['id_group_jabatan' => 1, 'group_jabatan' => 'Struktural', 'status' => 1]);
        }

        if ($this->db->table('sub_group_jabatan')->where('id_sub_group_jabatan', 4)->countAllResults() === 0) {
            $this->db->table('sub_group_jabatan')->insert(['id_sub_group_jabatan' => 4, 'id_group_jabatan' => 1, 'sub_group_jabatan' => 'Eselon IV', 'need_satker' => 1, 'status' => 1]);
        }
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $this->nipAtasan)->update(['id_group_jabatan' => 1, 'id_sub_group_jabatan' => 4]);
        $a = $this->tambah($this->pegawai, '2026-10-12');
        $this->tambah($this->pegawai, '2026-10-09');
        $this->svc()->proses($this->atasan, $a['id'], 'setujui', null);

        // [V2] + pegawai yang LKH-nya diajukan ke atasan ini (atasan ditimpa role 1).
        [$lain, $authLain] = $this->aktor(Role::PEGAWAI, [], $this->buatSatker());
        $this->svc()->tambah($this->admin(), ['nip' => $lain, 'nip_atasan' => $this->nipAtasan, 'tgl_laporan' => '2026-10-12', 'kegiatan' => [$this->baris('08:00')]]);

        $rekap = $this->svc()->rekap($this->atasan);
        $this->assertSame(['2026-10', '2026-10-01', '2026-10-13'], [$rekap['bulan'], $rekap['ds'], $rekap['de']]);
        $per = array_column($rekap['items'], null, 'nip');
        $this->assertEqualsCanonicalizing([$this->nip, $lain], array_keys($per));
        $this->assertSame([1, 1, 0, 0, 2], [$per[$this->nip]['menunggu'], $per[$this->nip]['disetujui'], $per[$this->nip]['ditolak'], $per[$this->nip]['revisi'], $per[$this->nip]['total']]);
        $this->assertSame(0, $this->svc()->rekap($this->atasan, '2026-09')['items'][0]['total'] ?? 0);

        $daftar = $this->svc()->rekapBawahan($this->atasan, $this->nip);
        $this->assertSame(['2026-10-09', '2026-10-12'], array_column($daftar['items'], 'tgl_laporan'));
        $this->assertSame($this->nip, $daftar['pegawai']['nip']);

        // Bukan bawahan → 403; bulan salah/masa depan → 422; pegawai tanpa bawahan → kosong.
        $this->assertStatusApi(403, fn () => $this->svc()->rekapBawahan($authLain, $this->nip));
        $this->assertErrors(['bulan'], fn () => $this->svc()->rekap($this->atasan, '2026-13'));
        $this->assertErrors(['bulan'], fn () => $this->svc()->rekap($this->atasan, '2026-11'));
        $this->assertSame([], $this->svc()->rekap($this->pegawai)['items']);

        $akun = $this->db->table('pengguna')->where('nip', $this->nipAtasan)->get()->getRowArray();
        $this->asUser($akun)->get('api/v1/lkh/rekap?bulan=2026-10')->assertStatus(200);
        $this->asUser($akun)->get("api/v1/lkh/rekap/{$this->nip}?bulan=2026-10")->assertStatus(200);
    }

    /**
     * CR-184: parameter daftar LKH lewat ListQuery — `lkh` (page raksasa) dan `lkh/verifikasi` (`search[]`/`status[]`/page) → 422
     * per key. Jebakan dijaga: `status` tidak dikirim = Menunggu, `status=` kosong = semua, di luar 0..3 = semua (tanpa 422).
     */
    public function testDaftarVerifikasiParameterListQueryDanJebakanStatus(): void
    {
        $akunAtasan  = $this->db->table('pengguna')->where('nip', $this->nipAtasan)->get()->getRowArray();
        $akunPegawai = $this->db->table('pengguna')->where('nip', $this->nip)->get()->getRowArray();

        $this->assert422ListQuery($this->asUser($akunAtasan)->get('api/v1/lkh/verifikasi?search[]=a'), ['search']);
        $this->assert422ListQuery($this->asUser($akunAtasan)->get('api/v1/lkh/verifikasi?status[]=1'), ['status']);

        foreach (['99999999999999999999', '0', 'abc'] as $page) {
            $this->assert422ListQuery($this->asUser($akunAtasan)->get('api/v1/lkh/verifikasi?page=' . $page), ['page']);
            $this->assert422ListQuery($this->asUser($akunPegawai)->get('api/v1/lkh?page=' . $page), ['page']);
        }

        $menunggu = $this->tambah($this->pegawai, '2026-10-12')['id'];
        $setuju   = $this->tambah($this->pegawai, '2026-10-09')['id'];
        $this->svc()->proses($this->atasan, $setuju, 'setujui', null);
        $antrean = fn (array $filter): array => array_column($this->svc()->verifikasi($this->atasan, $filter)['items'], 'id');

        $this->assertSame([$menunggu], $antrean([]), 'status tidak dikirim = Menunggu');
        $this->assertSame([$setuju, $menunggu], $antrean(['status' => '']), 'status= kosong = semua');
        $this->assertSame([$setuju], $antrean(['status' => '1']));
        $this->assertSame([$setuju, $menunggu], $antrean(['status' => '7']), 'di luar 0..3 = semua (perilaku lama, tanpa 422)');
        $this->assertSame([$setuju], $antrean(['status' => ' 1']), 'nilai dipangkas spasi (ListQuery): " 1" dibaca 1');
        $this->assertSame(20, $this->svc()->verifikasi($this->atasan, ['per_page' => ' '])['meta']['per_page'], 'per_page kosong/spasi = bawaan 20');

        $res = $this->asUser($akunAtasan)->get('api/v1/lkh/verifikasi');
        $res->assertStatus(200);
        $this->assertSame([$menunggu], array_column(json_decode($res->getJSON(), true)['data']['items'], 'id'), 'HTTP tanpa status = Menunggu');
        $res = $this->asUser($akunAtasan)->get('api/v1/lkh/verifikasi?status=');
        $this->assertSame([$setuju, $menunggu], array_column(json_decode($res->getJSON(), true)['data']['items'], 'id'), 'HTTP status= = semua');

        $this->assertSame(100, $this->svc()->daftar($this->pegawai, ['per_page' => '1000'])['meta']['per_page'], 'per_page dijepit 100');
    }


    /**
     * CR-328: predikat status positif (`IN`) setara predikat lama untuk semua nilai domain (0/1/2/3/10) di daftar, verifikasi,
     * rekap, rekap bawahan, dan validasi tanggal ganda; kolom MEDIUMTEXT yang tak ditampilkan tidak ikut dibaca di daftar.
     */
    public function testPredikatStatusPositifParitasSemuaStatusCr328(): void
    {
        $menunggu = $this->tambah($this->pegawai, '2026-10-08')['id'];
        $setuju   = $this->tambah($this->pegawai, '2026-10-09')['id'];
        $ditolak  = $this->tambah($this->pegawai, '2026-10-12')['id'];
        $revisi   = $this->tambah($this->pegawai, '2026-10-13')['id'];
        $this->svc()->proses($this->atasan, $setuju, 'setujui', null);
        $this->svc()->proses($this->atasan, $ditolak, 'tolak', 'Tidak sesuai');
        $this->svc()->proses($this->atasan, $revisi, 'revisi', 'Perbaiki');
        // Status 10 (dihapus) pada tanggal yang sama dengan baris Ditolak (tanggal boleh dipakai ulang).
        $dihapus = $this->tambah($this->pegawai, '2026-10-12')['id'];
        $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $dihapus)->update(['status' => LkhService::DIHAPUS]);

        // Daftar pegawai: Revisi, Menunggu, lalu Disetujui dan Ditolak menurut tanggal turun (CR-384); Dihapus tidak tampil.
        $daftar = $this->svc()->daftar($this->pegawai);
        $this->assertSame([$revisi, $menunggu, $ditolak, $setuju], array_column($daftar['items'], 'id'));
        $this->assertSame(4, $daftar['meta']['total']);
        $this->assertSame(['id', 'nip', 'nama', 'unit', 'satker', 'tgl_laporan', 'nip_atasan', 'nama_atasan', 'status', 'catatan', 'jumlah', 'aksi'], array_keys($daftar['items'][0]));
        $this->assertSame(2, $daftar['items'][0]['jumlah'], 'jumlah kegiatan terisi dari kolom kegiatan (baris kosong tidak dihitung)');

        // Verifikasi atasan: semua kecuali Dihapus; Menunggu saja bila status tidak dikirim.
        $antrean = fn (array $filter): array => array_column($this->svc()->verifikasi($this->atasan, $filter)['items'], 'id');
        $this->assertEqualsCanonicalizing([$menunggu, $setuju, $ditolak, $revisi], $antrean(['status' => '']));
        $this->assertSame([$menunggu], $antrean([]));
        $this->assertSame([$ditolak], $antrean(['status' => '2']));
        $this->assertSame(4, $this->svc()->verifikasi($this->atasan, ['status' => ''])['meta']['total']);

        // Rekap & rekap bawahan: Dihapus tidak dihitung.
        $per = array_column($this->svc()->rekap($this->atasan)['items'], null, 'nip')[$this->nip];
        $this->assertSame([1, 1, 1, 1, 4], [$per['menunggu'], $per['disetujui'], $per['ditolak'], $per['revisi'], $per['total']]);
        $bawahan = $this->svc()->rekapBawahan($this->atasan, $this->nip);
        $this->assertEqualsCanonicalizing([$menunggu, $setuju, $ditolak, $revisi], array_column($bawahan['items'], 'id'));

        // Tanggal ganda: Menunggu/Disetujui/Revisi menolak; Ditolak dan Dihapus boleh dipakai ulang.
        foreach (['2026-10-08', '2026-10-09', '2026-10-13'] as $tgl) {
            $this->assertErrors(['tgl_laporan'], fn () => $this->tambah($this->pegawai, $tgl));
        }
        $this->assertGreaterThan(0, $this->tambah($this->pegawai, '2026-10-12')['id']);
    }

    /**
     * CR-184: 422 dengan `errors` tepat pada key itu (ADR-001).
     *
     * @param list<string> $keys
     */
    private function assert422ListQuery(\CodeIgniter\Test\TestResponse $res, array $keys): void
    {
        $res->assertStatus(422);
        $this->assertSame($keys, array_keys((array) (json_decode($res->getJSON(), true)['errors'] ?? [])), (string) $res->getJSON());
    }

    public function testEndpointPdf(): void
    {
        $row = $this->tambah($this->pegawai, '2026-10-12');
        $this->svc()->proses($this->atasan, $row['id'], 'setujui', null);
        $akun = $this->db->table('pengguna')->where('nip', $this->nip)->get()->getRowArray();

        $res = $this->asUser($akun)->get("api/v1/lkh/{$row['id']}/pdf");
        $res->assertStatus(200);
        $this->assertSame('application/pdf', explode(';', $res->response()->getHeaderLine('Content-Type'))[0]);
        $this->assertStringStartsWith('%PDF-', (string) $res->response()->getBody());
        $this->asUser($akun)->get('api/v1/lkh/verifikasi')->assertStatus(200);
    }

    /**
     * @return array<string, string>
     */
    private function baris(string $jamMulai): array
    {
        return ['kegiatan' => 'Menyusun laporan', 'output' => 'Draf laporan', 'jumlah_diselesaikan' => '1 dokumen', 'jam_mulai' => $jamMulai, 'jam_selesai' => '10:00'];
    }

    /**
     * @return array<string, mixed>
     */
    private function tambah(AuthContext $auth, string $tanggal): array
    {
        return $this->svc()->tambah($auth, ['tgl_laporan' => $tanggal, 'kegiatan' => [
            $this->baris('08:00'),
            ['kegiatan' => 'Rapat', 'output' => 'Notula', 'jumlah_diselesaikan' => '1', 'jam_mulai' => '10:00', 'jam_selesai' => '11:00'],
            ['kegiatan' => '', 'output' => '', 'jumlah_diselesaikan' => '', 'jam_mulai' => '', 'jam_selesai' => ''],
        ]]);
    }

    private function svc(): LkhService
    {
        return new LkhService(null, null, new AtasanLangsung($this->db));
    }

    /**
     * @param list<string> $fields
     */
    private function assertErrors(array $fields, Closure $aksi, string $pesan = ''): void
    {
        try {
            $aksi();
        } catch (ValidationException $e) {
            $this->assertSame($fields, array_keys($e->getErrors() ?? []), $pesan . ' ' . json_encode($e->getErrors()));

            return;
        }

        $this->fail('Diharapkan 422 untuk ' . implode(', ', $fields) . " {$pesan}");
    }

    private function assertStatusApi(int $status, Closure $aksi): void
    {
        try {
            $aksi();
            $this->fail("Diharapkan {$status}");
        } catch (ApiException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }
    /**
     * CR-162 (A-14): respons `tambah` dibentuk dari baris yang dibaca audit sesudah INSERT, tanpa membaca ulang
     * `riwayat_lckh`; isinya wajib sama persis dengan `detail` (baris tersimpan, termasuk kolom bawaan DB).
     */
    public function testTambahTanpaBacaUlangDanSamaDenganDetail(): void
    {
        [$row, $kueri] = $this->rekamKueri(fn (): array => $this->tambah($this->pegawai, '2026-10-12'));

        $this->assertSame($this->svc()->detail($this->pegawai, (int) $row['id']), $row);

        $baca = array_values(array_filter($kueri, static fn (string $q): bool => str_starts_with(ltrim($q), 'SELECT') && str_contains($q, 'riwayat_lckh') && str_contains($q, 'id_riwayat_lckh')));
        $this->assertCount(1, $baca, 'hanya satu baca baris baru (oleh audit)');
    }

    /**
     * CR-162 (A-14): baris yang diteruskan ke push dan respons = baris tersimpan persis (termasuk kolom bawaan DB yang
     * tidak dikirim saat INSERT), jadi isi push sama dengan jalur lama yang membaca ulang dari DB.
     */
    public function testBarisTersimpanModelSamaDenganBarisDiDb(): void
    {
        $model = new \App\Models\Kepegawaian\LkhModel($this->db);
        $this->assertNull($model->barisTersimpan(1), 'belum ada yang dibaca audit');

        $id = (int) $model->withActor($this->pegawai, fn () => $model->insert([
            'nip'      => $this->nip, 'tgl_laporan' => '2026-10-12', 'nama' => 'Pegawai Uji', 'nip_atasan' => $this->nipAtasan, 'nama_atasan' => 'Atasan Uji',
            'kegiatan' => '["A"]', 'output' => '["B"]', 'jumlah_diselesaikan' => '["1"]', 'jam_mulai' => '["08:00"]', 'jam_selesai' => '["09:00"]', 'status' => 0,
        ]));

        $db = $this->db->table('riwayat_lckh')->where('id_riwayat_lckh', $id)->get()->getRowArray();
        $this->assertNotNull($db);
        $this->assertSame($db, $model->barisTersimpan($id));
        $this->assertArrayHasKey('created_at', $db);
        $this->assertNotNull($db['created_at'], 'kolom bawaan DB ikut terbaca');
        $this->assertNull($model->barisTersimpan($id + 1));
    }

    /**
     * @template T
     *
     * @param callable(): T $f
     *
     * @return array{0: T, 1: list<string>}
     */
    private function rekamKueri(callable $f): array
    {
        $kueri  = [];
        $dengar = static function ($q) use (&$kueri): void {
            $kueri[] = (string) $q;
        };
        Events::on('DBQuery', $dengar);

        try {
            return [$f(), $kueri];
        } finally {
            Events::removeListener('DBQuery', $dengar);
        }
    }
}
