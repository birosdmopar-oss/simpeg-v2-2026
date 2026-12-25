<?php

declare(strict_types=1);

namespace Tests\Kepegawaian;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Lampiran\KolomBerkas;
use App\Libraries\Kepegawaian\Lampiran\LocalStorageAdapter;
use App\Libraries\Kepegawaian\Pegawai\BiodataService;
use App\Libraries\Kepegawaian\Pegawai\KelompokBiodata;
use App\Libraries\Kepegawaian\Pegawai\PegawaiService;
use App\Libraries\Kepegawaian\Pegawai\RiwayatPerubahanBiodata;
use App\Libraries\Kepegawaian\Scope\PegawaiScope;
use App\Models\AuditLogModel;
use App\Models\Auth\PenggunaModel;
use App\Models\BaseAuditableModel;
use App\Models\Kepegawaian\PegawaiHistModel;
use App\Models\Kepegawaian\PegawaiModel;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\LampiranUjiTrait;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * CR-243 — Riwayat Perubahan biodata dari `audit_logs` (role 1/3 dalam lingkup), masker identitas pribadi saat tulis
 * audit + penanda `_dimasker_berubah`, penanda jalur approval, dan penanda daftar `ada_pengajuan_biodata`.
 *
 * @internal
 */
final class RiwayatPerubahanBiodataTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use LampiranUjiTrait;
    use PegawaiFixtureTrait;

    private const NIK_LAMA = '3171010101900001';

    private const NIK_BARU = '3171010101900099';

    protected function setUp(): void
    {
        parent::setUp();

        Services::injectMock('pegawaiScope', new PegawaiScope());
        Services::injectMock('storageAdapter', new LocalStorageAdapter($this->akarLampiranUji()));
    }

    protected function tearDown(): void
    {
        $this->bersihkanLampiranUji();
        Services::resetSingle('storageAdapter');
        Services::resetSingle('pegawaiScope');

        parent::tearDown();
    }

    public function testSetiapKelompokBiodataTerklasifikasiDanTakTerdaftarHanyaTanda(): void
    {
        $this->assertSame([], array_values(array_diff(array_keys(KelompokBiodata::KOLOM), array_keys(RiwayatPerubahanBiodata::KELAS))), 'kelompok baru wajib diklasifikasi');

        foreach (['nik', 'npwp', 'bpjs_kes', 'bpjs_ket', 'no_taspen', 'foto'] as $k) {
            $this->assertSame(RiwayatPerubahanBiodata::HANYA_TANDA, RiwayatPerubahanBiodata::KELAS[$k]);
        }

        $this->assertSame([RiwayatPerubahanBiodata::SAMAR, RiwayatPerubahanBiodata::SAMAR], [RiwayatPerubahanBiodata::KELAS['no_hp'], RiwayatPerubahanBiodata::KELAS['no_telp_kerabat']]);

        // Fail-closed: kelompok tiruan yang tidak terdaftar hanya mendapat tanda "diubah".
        $this->assertSame(RiwayatPerubahanBiodata::HANYA_TANDA, RiwayatPerubahanBiodata::kelas('kelompok_tiruan'));
        $this->assertSame(RiwayatPerubahanBiodata::TAMPIL, RiwayatPerubahanBiodata::kelas('nama'));
    }

    public function testAuditBaruMemaskerIdentitasDanMencatatNamaKolomYangBerubah(): void
    {
        $nip   = $this->buatPegawai(['nik' => self::NIK_LAMA, 'npwp' => '111111111111111', 'no_hp' => '081100001111']);
        $super = $this->auth(Role::SUPER_ADMIN);

        $this->ubahLangsung($super, $nip, ['nik' => self::NIK_BARU, 'no_hp' => '081100002222']);
        $log    = $this->auditTerakhir('pegawai', $nip);
        $mentah = (string) $log['before_json'] . (string) $log['after_json'];
        $after  = json_decode((string) $log['after_json'], true);

        $this->assertStringNotContainsString(self::NIK_LAMA, $mentah);
        $this->assertStringNotContainsString(self::NIK_BARU, $mentah);
        $this->assertStringNotContainsString('111111111111111', $mentah, 'NPWP yang tidak berubah juga termasker');
        $this->assertSame(['nik'], $after[BaseAuditableModel::KUNCI_DIMASKER_BERUBAH]);
        $this->assertSame('***', $after['nik']);
        // No. HP tidak dimasker saat tulis (putusan Horii): disamarkan saat tampil.
        $this->assertSame('081100002222', $after['no_hp']);

        // Update yang tidak mengubah kolom termasker → tanpa kunci penanda.
        $this->ubahLangsung($super, $nip, ['keterangan' => 'Catatan uji']);
        $this->assertArrayNotHasKey(BaseAuditableModel::KUNCI_DIMASKER_BERUBAH, json_decode((string) $this->auditTerakhir('pegawai', $nip)['after_json'], true));

        // pegawai_hist: create dan update juga tanpa NIK mentah.
        $hist  = new PegawaiHistModel($this->db);
        $salin = array_intersect_key((array) $this->db->table('pegawai')->where('nip', $nip)->get()->getRowArray(), array_flip($this->db->getFieldNames('pegawai_hist')));
        unset($salin['created_at'], $salin['updated_at']);
        $id = (int) $hist->insert(['nik' => self::NIK_BARU, 'flag_update' => PegawaiHistModel::FLAG_DIAJUKAN] + $salin);
        $hist->update($id, ['nik' => self::NIK_LAMA]);

        foreach ($this->db->table('audit_logs')->where('entity', 'pegawai_hist')->where('entity_id', (string) $id)->get()->getResultArray() as $r) {
            $this->assertStringNotContainsString(self::NIK_LAMA, (string) $r['before_json'] . (string) $r['after_json']);
            $this->assertStringNotContainsString(self::NIK_BARU, (string) $r['before_json'] . (string) $r['after_json']);
        }
    }

    public function testRiwayatMenampilkanSelisihPerKelasTanpaNilaiIdentitasDanMembuangDerau(): void
    {
        $nip   = $this->buatPegawai(['nik' => self::NIK_LAMA, 'no_hp' => '081100001111', 'nama' => 'Nama Lama', 'keterangan' => null]);
        $super = $this->auth(Role::SUPER_ADMIN);

        $this->ubahLangsung($super, $nip, ['nama' => 'Nama Baru', 'nik' => self::NIK_BARU, 'no_hp' => '081100002222']);
        // Derau: hanya flag_update/updated_at (pengajuan), dan simpan tanpa perubahan.
        $this->ubahLangsung($super, $nip, ['flag_update' => 1, 'updated_at' => '2026-12-01 00:00:00']);
        $this->ubahLangsung($super, $nip, ['nama' => 'Nama Baru']);

        $hasil = $this->riwayat($super, $nip);

        $this->assertSame([1, 1, 20, false], [$hasil['total'], $hasil['page'], $hasil['per_page'], $hasil['terpotong']]);
        $item = $hasil['items'][0];
        $this->assertSame(['id', 'waktu', 'sumber', 'id_pengajuan', 'pelaku', 'perubahan'], array_keys($item));
        $this->assertSame(['langsung', null], [$item['sumber'], $item['id_pengajuan']]);
        $this->assertSame(['nama', 'peran'], array_keys($item['pelaku']));
        $this->assertSame('Super Admin', $item['pelaku']['peran']);

        $per = array_column($item['perubahan'], null, 'kolom');
        $this->assertSame(['nama', 'nik', 'no_hp'], array_keys($per));
        $this->assertSame(['Nama', 'Nama Lama', 'Nama Baru', false], [$per['nama']['label'], $per['nama']['lama'], $per['nama']['baru'], $per['nama']['disamarkan']]);
        $this->assertSame([null, null, true], [$per['nik']['lama'], $per['nik']['baru'], $per['nik']['disamarkan']]);
        $this->assertSame(['0811******11', '0811******22', true], [$per['no_hp']['lama'], $per['no_hp']['baru'], $per['no_hp']['disamarkan']]);

        $json = (string) json_encode($hasil);

        foreach ([self::NIK_LAMA, self::NIK_BARU, '081100001111', '081100002222', 'before_json', 'flag_update', 'updated_at', 'nip_actor'] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $json);
        }
    }

    public function testBarisAuditLamaTanpaMaskerTetapHanyaTanda(): void
    {
        $nip = $this->buatPegawai();
        // Bentuk baris audit sebelum CR-243: NIK mentah di kedua sisi, tanpa penanda jalur.
        (new AuditLogModel($this->db))->record('pegawai', $nip, AuditLogModel::EVENT_UPDATE, ['nik' => self::NIK_LAMA, 'npwp' => 'A'], ['nik' => self::NIK_BARU, 'npwp' => 'A'], null, null);

        $hasil = $this->riwayat($this->auth(Role::SUPER_ADMIN), $nip);

        $this->assertSame(1, $hasil['total']);
        $this->assertSame([['kolom' => 'nik', 'label' => 'NIK', 'lama' => null, 'baru' => null, 'disamarkan' => true]], $hasil['items'][0]['perubahan']);
        $this->assertSame(['lain', ['nama' => 'Sistem', 'peran' => null]], [$hasil['items'][0]['sumber'], $hasil['items'][0]['pelaku']]);
        $this->assertStringNotContainsString(self::NIK_LAMA, (string) json_encode($hasil));
    }

    public function testSnapshotParsialStatusHarianDanKoreksiNip(): void
    {
        $lama  = $this->buatPegawai();
        $baru  = $this->buatPegawai();
        $audit = new AuditLogModel($this->db);
        $jenis = [];

        foreach (['Status Uji Satu', 'Status Uji Dua'] as $nama) {
            $this->db->table('jenis_status')->insert(['jenis_status' => $nama]);
            $jenis[] = ['id_jenis_status' => (int) $this->db->insertID(), 'jenis_status' => $nama];
        }

        // Riwayat pada NIP lama, lalu koreksi NIP (entity_id = NIP baru), lalu perubahan status harian (snapshot parsial).
        $audit->record('pegawai', $lama, AuditLogModel::EVENT_UPDATE, ['nama' => 'A', 'agama' => 'X', 'id_agama' => 1], ['nama' => 'B', 'agama' => 'X', 'id_agama' => 1], null, null);
        $audit->record('pegawai', $baru, AuditLogModel::EVENT_UPDATE, ['nip' => $lama], ['nip' => $baru, 'koreksi_nip' => ['tabel' => ['pegawai' => 1], 'dilewati' => [], 'sesi_dicabut' => 0]], null, null);
        $audit->record(
            'pegawai',
            $baru,
            AuditLogModel::EVENT_UPDATE,
            ['id_jenis_status' => (int) $jenis[0]['id_jenis_status']],
            ['id_jenis_status' => (int) $jenis[1]['id_jenis_status'], 'jenis_audit' => 'status_harian', 'alasan' => 'tb_mulai'],
            null,
            null,
        );

        $hasil = $this->riwayat($this->auth(Role::SUPER_ADMIN), $baru);

        $this->assertSame(3, $hasil['total']);
        [$status, $koreksi, $nama] = $hasil['items'];

        // Snapshot parsial: hanya status pegawai yang berubah, teks dari master; kolom lain tidak terbaca "menjadi kosong".
        $this->assertSame([['kolom' => 'status_pegawai', 'label' => 'Status pegawai', 'lama' => (string) $jenis[0]['jenis_status'], 'baru' => (string) $jenis[1]['jenis_status'], 'disamarkan' => false]], $status['perubahan']);
        $this->assertSame('lain', $status['sumber']);

        // Koreksi NIP: satu baris bertanda, tanpa NIP lama/baru.
        $this->assertSame(['koreksi_nip', [['kolom' => 'nip', 'label' => 'NIP', 'lama' => null, 'baru' => null, 'disamarkan' => true]]], [$koreksi['sumber'], $koreksi['perubahan']]);
        $this->assertStringNotContainsString($lama, (string) json_encode($hasil));

        // Riwayat NIP lama ikut tampil (rantai koreksi).
        $this->assertSame(['nama'], array_column($nama['perubahan'], 'kolom'));
    }

    /**
     * CR-243 R1 (F-1): NIP lama dari rantai koreksi hanya dibaca SEBELUM baris koreksi. Bila NIP lama dipakai ulang pegawai
     * lain sesudahnya, riwayat pegawai lain itu tidak ikut tampil.
     */
    public function testNipLamaDipakaiUlangTidakMembocorkanRiwayatPegawaiLain(): void
    {
        $lama  = $this->buatPegawai();
        $baru  = $this->buatPegawai();
        $audit = new AuditLogModel($this->db);

        $audit->record('pegawai', $lama, AuditLogModel::EVENT_UPDATE, ['nama' => 'Milik A'], ['nama' => 'Milik A Baru'], null, null);
        $audit->record('pegawai', $baru, AuditLogModel::EVENT_UPDATE, ['nip' => $lama], ['nip' => $baru, 'koreksi_nip' => ['tabel' => ['pegawai' => 1], 'dilewati' => [], 'sesi_dicabut' => 0]], null, null);
        // Sesudah koreksi, NIP lama dipakai pegawai lain dan biodatanya berubah.
        $audit->record('pegawai', $lama, AuditLogModel::EVENT_UPDATE, ['nama' => 'Orang Lain'], ['nama' => 'Orang Lain Baru'], null, null);

        $hasil = $this->riwayat($this->auth(Role::SUPER_ADMIN), $baru);
        $teks  = (string) json_encode($hasil);

        $this->assertSame(2, $hasil['total']);
        $this->assertStringContainsString('Milik A Baru', $teks);
        $this->assertStringNotContainsString('Orang Lain', $teks);
    }

    /**
     * CR-243 R1 (F-6): paling banyak {@see RiwayatPerubahanBiodata::BATAS_BARIS} baris audit dibaca; lebihnya → `terpotong`.
     */
    public function testBatasBarisAuditMenandaiTerpotong(): void
    {
        $nip   = $this->buatPegawai();
        $audit = new AuditLogModel($this->db);

        for ($i = 0; $i <= RiwayatPerubahanBiodata::BATAS_BARIS; $i++) {
            $audit->record('pegawai', $nip, AuditLogModel::EVENT_UPDATE, ['nama' => "N{$i}"], ['nama' => 'N' . ($i + 1)], null, null);
        }

        $hasil = $this->riwayat($this->auth(Role::SUPER_ADMIN), $nip, ['per_page' => '1']);

        $this->assertTrue($hasil['terpotong']);
        $this->assertSame(RiwayatPerubahanBiodata::BATAS_BARIS, $hasil['total']);
        // Yang dipertahankan adalah yang terbaru.
        $this->assertSame('N' . (RiwayatPerubahanBiodata::BATAS_BARIS + 1), $hasil['items'][0]['perubahan'][0]['baru']);
    }

    /**
     * CR-243 R1 (F-5): `_dimasker_berubah` juga ditulis model lain yang punya `auditMaskedFields` (putusan Horii), hanya
     * nama kolom tanpa nilai; update tanpa kolom termasker yang berubah tidak menulis kunci itu.
     */
    public function testKunciDimaskerBerubahDiPenggunaModel(): void
    {
        $id    = $this->buatAkunUntuk($this->buatPegawai(), Role::PEGAWAI);
        $model = new PenggunaModel($this->db);

        $model->update($id, ['password' => password_hash('rahasia-baru-uji', PASSWORD_BCRYPT)]);
        $after = json_decode((string) $this->auditTerakhir('pengguna', (string) $id)['after_json'], true);
        $this->assertSame(['password'], $after[BaseAuditableModel::KUNCI_DIMASKER_BERUBAH]);
        $this->assertStringNotContainsString('$2y$', (string) json_encode($after));

        $model->update($id, ['name' => 'Nama Akun Baru']);
        $after = json_decode((string) $this->auditTerakhir('pengguna', (string) $id)['after_json'], true);
        $this->assertArrayNotHasKey(BaseAuditableModel::KUNCI_DIMASKER_BERUBAH, $after);
    }

    /**
     * CR-243 R1 (F-7): tanggal lahir dan TMT status tampil berformat Indonesia.
     */
    public function testTanggalTampilFormatIndonesia(): void
    {
        $nip = $this->buatPegawai();
        (new AuditLogModel($this->db))->record('pegawai', $nip, AuditLogModel::EVENT_UPDATE, ['tgl_lahir' => '1990-01-01', 'status' => 1, 'jenis_status' => 'CPNS', 'tmt_status' => '2020-03-01'], ['tgl_lahir' => '1990-02-15', 'status' => 1, 'jenis_status' => 'PNS', 'tmt_status' => '2021-04-01'], null, null);

        $perubahan = array_column($this->riwayat($this->auth(Role::SUPER_ADMIN), $nip)['items'][0]['perubahan'], null, 'kolom');

        $this->assertSame(['1 Januari 1990', '15 Februari 1990'], [$perubahan['tgl_lahir']['lama'], $perubahan['tgl_lahir']['baru']]);
        $this->assertSame('Aktif · PNS · TMT 1 April 2021', $perubahan['status_pegawai']['baru']);
    }

    public function testTempatLahirLainLainMemakaiNamaYangDiketik(): void
    {
        $nip = $this->buatPegawai();
        (new AuditLogModel($this->db))->record(
            'pegawai',
            $nip,
            AuditLogModel::EVENT_UPDATE,
            ['kabupaten_kota_lahir' => 'Kota Bandung', 'kabupaten_kota_lahir_lain' => null, 'provinsi_lahir' => 'Jawa Barat', 'provinsi_lahir_lain' => null],
            ['kabupaten_kota_lahir' => 'LAIN-LAIN', 'kabupaten_kota_lahir_lain' => 'Leiden', 'provinsi_lahir' => 'LAIN-LAIN', 'provinsi_lahir_lain' => 'Belanda'],
            null,
            null,
        );

        $json = (string) json_encode($this->riwayat($this->auth(Role::SUPER_ADMIN), $nip)['items'][0]['perubahan']);

        $this->assertStringContainsString('Leiden', $json);
        $this->assertStringContainsString('Belanda', $json);
        $this->assertStringNotContainsString('LAIN-LAIN', $json);
    }

    public function testApprovalMenandaiSumberDanNomorPengajuan(): void
    {
        $nip   = $this->buatPegawai(['no_hp' => '081100001111']);
        $id    = $this->ajukan($nip, ['no_hp' => '081100002222']);
        $super = $this->auth(Role::SUPER_ADMIN);

        $this->service()->prosesPengajuan($super, $id, 'setujui', null);

        $hasil = $this->riwayat($super, $nip);
        $this->assertSame(1, $hasil['total']);
        $this->assertSame(['approval', $id], [$hasil['items'][0]['sumber'], $hasil['items'][0]['id_pengajuan']]);
        $this->assertSame(['no_hp'], array_column($hasil['items'][0]['perubahan'], 'kolom'));

        // Penolakan tidak mengubah biodata → tidak menambah baris riwayat.
        $tolak = $this->ajukan($nip, ['no_hp' => '081100003333']);
        $this->service()->prosesPengajuan($super, $tolak, 'tolak', 'Tidak sesuai');
        $this->assertSame(1, $this->riwayat($super, $nip)['total']);
    }

    public function testPerubahanEmailAkunTampilSebagaiTandaTanpaNilai(): void
    {
        $nip   = $this->buatPegawai(['nama' => 'Email Uji']);
        $lain  = $this->buatPegawai();
        $super = $this->auth(Role::SUPER_ADMIN);
        $akun  = $this->buatAkunUntuk($nip, Role::PEGAWAI);
        $model = new PenggunaModel($this->db);

        $model->update($akun, ['email' => 'lama@contoh.test']);
        $model->update($akun, ['email' => 'baru@contoh.test', 'status' => '2']);
        $model->update($akun, ['status' => '1']); // kolom akun lain bukan perubahan biodata

        $hasil = $this->riwayat($super, $nip);
        $this->assertSame(2, $hasil['total']);
        $this->assertSame([['kolom' => 'email', 'label' => 'Email', 'lama' => null, 'baru' => null, 'disamarkan' => true]], $hasil['items'][0]['perubahan']);
        $this->assertStringNotContainsString('contoh.test', (string) json_encode($hasil));

        // Akun yang waktu itu dipegang NIP lain tidak ikut terbawa.
        $this->db->table('pengguna')->where('id_pengguna', $akun)->update(['nip' => $lain]);
        $this->assertSame(0, $this->riwayat($super, $lain)['total']);
    }

    /**
     * Email yang diubah sebelum koreksi NIP tetap milik pegawai ini, dan ratusan login (audit akun tanpa perubahan email)
     * tidak menghabiskan batas baris.
     */
    public function testEmailSebelumKoreksiNipDanBanyakLoginTetapTerbaca(): void
    {
        $lama  = $this->buatPegawai();
        $baru  = $this->buatPegawai();
        $akun  = $this->buatAkunUntuk($baru, Role::PEGAWAI);
        $audit = new AuditLogModel($this->db);

        $audit->record('pengguna', $akun, AuditLogModel::EVENT_UPDATE, ['nip' => $lama, 'email' => null], ['nip' => $lama, 'email' => 'a@contoh.test'], null, null);
        $audit->record('pegawai', $baru, AuditLogModel::EVENT_UPDATE, ['nip' => $lama], ['nip' => $baru, 'koreksi_nip' => ['tabel' => ['pegawai' => 1], 'dilewati' => [], 'sesi_dicabut' => 0]], null, null);
        $login = ['entity' => 'pengguna', 'entity_id' => (string) $akun, 'event' => AuditLogModel::EVENT_UPDATE, 'created_at' => '2026-12-25 00:00:00', 'before_json' => json_encode(['nip' => $baru, 'email' => 'a@contoh.test']), 'after_json' => json_encode(['nip' => $baru, 'email' => 'a@contoh.test'])];
        $this->db->table('audit_logs')->insertBatch(array_fill(0, RiwayatPerubahanBiodata::BATAS_BARIS + 5, $login), null, 500);

        $hasil = $this->riwayat($this->auth(Role::SUPER_ADMIN), $baru);

        $this->assertSame([2, false], [$hasil['total'], $hasil['terpotong']]);
        $this->assertSame(['nip', 'email'], array_map(static fn (array $i): string => $i['perubahan'][0]['kolom'], $hasil['items']));
    }

    public function testEmailLewatApprovalMembawaNomorPengajuan(): void
    {
        $nip = $this->buatPegawai();
        $this->buatAkunUntuk($nip, Role::PEGAWAI);
        $super = $this->auth(Role::SUPER_ADMIN);
        $id    = $this->ajukan($nip, ['email' => 'usulan@contoh.test']);

        $this->service()->prosesPengajuan($super, $id, 'setujui', null);

        $hasil = $this->riwayat($super, $nip);
        $this->assertSame(1, $hasil['total']);
        $this->assertSame(['approval', $id], [$hasil['items'][0]['sumber'], $hasil['items'][0]['id_pengajuan']]);
        $this->assertSame(['email'], array_column($hasil['items'][0]['perubahan'], 'kolom'));
    }

    public function testPaginasiSesudahPenyaringanDanValidasi(): void
    {
        $nip   = $this->buatPegawai(['nama' => 'N0']);
        $super = $this->auth(Role::SUPER_ADMIN);

        for ($i = 1; $i <= 5; $i++) {
            $this->ubahLangsung($super, $nip, ['nama' => 'N' . $i]);
            $this->ubahLangsung($super, $nip, ['updated_at' => "2026-12-0{$i} 00:00:00"]); // derau di antara baris
        }

        $h1 = $this->riwayat($super, $nip, ['page' => '1', 'per_page' => '2']);
        $h3 = $this->riwayat($super, $nip, ['page' => '3', 'per_page' => '2']);

        $this->assertSame([5, 2, 1], [$h1['total'], count($h1['items']), count($h3['items'])]);
        $this->assertSame(['N5', 'N4'], array_map(static fn (array $i): ?string => $i['perubahan'][0]['baru'], $h1['items']));
        $this->assertSame('N1', $h3['items'][0]['perubahan'][0]['baru']);

        foreach ([['page' => '0'], ['per_page' => '101'], ['page' => 'x']] as $q) {
            try {
                $this->riwayat($super, $nip, $q);
                $this->fail('Seharusnya 422');
            } catch (\App\Exceptions\ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testHakAksesLayananDanEndpoint(): void
    {
        $idSatker = $this->buatSatker();
        $dalam    = $this->buatPegawaiDiSatker($idSatker);
        $luar     = $this->buatPegawaiDiSatker($this->buatSatker());
        $admin3   = $this->auth(Role::ADMIN_SATKER, $idSatker);

        $this->assertSame(0, $this->riwayat($admin3, $dalam)['total']);
        $this->assertForbidden(fn () => $this->riwayat($admin3, $luar));

        // Role 4/5/8 bisa melihat detail semua pegawai tetapi TIDAK mendapat Riwayat Perubahan; pegawai sendiri juga tidak.
        foreach ([Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PIMPINAN, Role::PEGAWAI, Role::PTT, Role::PPPK] as $role) {
            $this->assertForbidden(fn () => $this->riwayat($this->auth($role), $dalam));
        }

        [$nipSendiri, $authSendiri] = $this->aktor(Role::PEGAWAI);
        $this->assertForbidden(fn () => $this->riwayat($authSendiri, $nipSendiri));

        // Penanda aksi di detail mengikuti aturan yang sama.
        $detail = static fn (AuthContext $a, string $nip): bool => (new PegawaiService())->detail($a, $nip)['aksi']['lihat_riwayat_perubahan'];
        $this->assertTrue($detail($admin3, $dalam));
        $this->assertTrue($detail($this->auth(Role::SUPER_ADMIN), $luar));
        $this->assertFalse($detail($this->auth(Role::ADMIN_VIEW_ESELON1), $dalam));
        $this->assertFalse($detail($authSendiri, $nipSendiri));

        // Endpoint: 401 tanpa token, 403 dari filter rute untuk role selain 1/3, 404 NIP tak dikenal, 422 paginasi.
        [, , $super]   = $this->aktorBaris(Role::SUPER_ADMIN);
        [, , $eselon1] = $this->aktorBaris(Role::ADMIN_VIEW_ESELON1);
        $url           = "api/v1/pegawai/{$dalam}/riwayat-perubahan";

        $this->get($url)->assertStatus(401);
        $this->asUser($eselon1)->get($url)->assertStatus(403);
        $r = $this->asUser($super)->get($url);
        $r->assertStatus(200);
        $this->assertSame(['items', 'total', 'page', 'per_page', 'terpotong'], array_keys($this->json($r)['data']));
        $this->asUser($super)->get('api/v1/pegawai/000000000000000000/riwayat-perubahan')->assertStatus(404);
        $this->asUser($super)->get($url . '?per_page=1000')->assertStatus(422);
    }

    public function testDaftarPegawaiMengirimAdaPengajuanBiodataDariPengajuanNyata(): void
    {
        $menunggu = $this->buatPegawai();
        $this->ajukan($menunggu);
        // Data tidak selaras (impor): flag 1 tanpa pengajuan menunggu → penanda false.
        $palsu = $this->buatPegawai();
        $this->db->table('pegawai')->where('nip', $palsu)->update(['flag_update' => PegawaiHistModel::FLAG_DIAJUKAN]);
        // Pengajuan sudah diproses → false.
        $selesai = $this->buatPegawai();
        $this->ajukan($selesai, [], PegawaiHistModel::FLAG_DISETUJUI);

        $daftar = (new PegawaiService())->daftar($this->auth(Role::SUPER_ADMIN), ['per_page' => '100', 'sort' => 'nip']);
        $peta   = array_column($daftar['items'], 'ada_pengajuan_biodata', 'nip');

        $this->assertSame([true, false, false], [$peta[$menunggu], $peta[$palsu], $peta[$selesai]]);
    }

    // ---------------------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $query
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, terpotong: bool}
     */
    private function riwayat(AuthContext $auth, string $nip, array $query = []): array
    {
        return (new RiwayatPerubahanBiodata($this->db))->daftar($auth, $nip, $query);
    }

    /**
     * Tulis lewat model seperti jalur langsung Super Admin (pelaku + penanda jalur).
     *
     * @param array<string, mixed> $data
     */
    private function ubahLangsung(AuthContext $auth, string $nip, array $data): void
    {
        $model = new PegawaiModel($this->db);
        $model->denganCatatanAudit([RiwayatPerubahanBiodata::KUNCI_JALUR => 'langsung'], static fn () => $model->withActor($auth, static fn () => $model->update($nip, $data)));
    }

    /**
     * @return array<string, mixed>
     */
    private function auditTerakhir(string $entity, string $id): array
    {
        return (array) $this->db->table('audit_logs')->where('entity', $entity)->where('entity_id', $id)->orderBy('id_log', 'DESC')->get()->getRowArray();
    }

    private function service(): BiodataService
    {
        return new BiodataService(null, null, new KolomBerkas(new LocalStorageAdapter($this->akarLampiranUji()), $this->db));
    }

    /**
     * @param array<string, mixed> $ubah
     */
    private function ajukan(string $nip, array $ubah = [], int $flag = PegawaiHistModel::FLAG_DIAJUKAN): int
    {
        $pegawai = (array) $this->db->table('pegawai')->where('nip', $nip)->get()->getRowArray();
        $kolom   = array_flip($this->db->getFieldNames('pegawai_hist'));
        $baris   = array_intersect_key(array_merge($pegawai, $ubah), $kolom);
        unset($baris['id_pegawai_hist'], $baris['created_at'], $baris['updated_at']);
        $baris['flag_update'] = $flag;

        if ($ubah !== []) {
            $baris['kolom_diajukan'] = implode(',', array_keys($ubah));
        }

        $this->db->table('pegawai_hist')->insert($baris);
        $id = (int) $this->db->insertID();

        if ($flag === PegawaiHistModel::FLAG_DIAJUKAN) {
            $this->db->table('pegawai')->where('nip', $nip)->update(['flag_update' => PegawaiHistModel::FLAG_DIAJUKAN]);
        }

        return $id;
    }

    private function auth(int $role, ?int $idSatker = null): AuthContext
    {
        $nip = $idSatker === null ? $this->buatPegawai() : $this->buatPegawaiDiSatker($idSatker);

        return $this->authUntukAkun($this->buatAkunUntuk($nip, $role));
    }

    /**
     * @return array{0: string, 1: AuthContext}
     */
    private function aktor(int $role): array
    {
        $nip = $this->buatPegawai();

        return [$nip, $this->authUntukAkun($this->buatAkunUntuk($nip, $role))];
    }

    /**
     * @return array{0: string, 1: int, 2: array<string, mixed>}
     */
    private function aktorBaris(int $role): array
    {
        $nip = $this->buatPegawai();
        $id  = $this->buatAkunUntuk($nip, $role);

        return [$nip, $id, (array) $this->db->table('pengguna')->where('id_pengguna', $id)->get()->getRowArray()];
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
}
