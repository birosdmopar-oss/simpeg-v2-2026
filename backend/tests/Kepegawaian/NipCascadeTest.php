<?php

declare(strict_types=1);

namespace Tests\Kepegawaian;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Libraries\Auth\PasswordExpiry;
use App\Libraries\Kepegawaian\Nip\JenisRujukanNip;
use App\Libraries\Kepegawaian\Nip\KeberadaanV2;
use App\Libraries\Kepegawaian\Nip\RujukanNip;
use App\Libraries\Kepegawaian\Nip\TabelAnakNip;
use App\Libraries\Kepegawaian\NipCascadeService;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Events\Events;
use CodeIgniter\Test\FeatureTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AuthTestTrait;
use Tests\Support\Database\Seeds\AuthSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * B-06 Koreksi NIP + butir cascade B-21 (MAKE-010): satu transaksi ikut `update_nip` legacy (keputusan #10) atas
 * `TabelAnakNip::sampaiFase(NipCascadeService::FASE)` (Fase 5 sejak DBV-023 M2) — data dummy di 20+ tabel riwayat, snapshot,
 * layanan, dan presensi berpindah semua (kecuali `NipCascadeService::TIDAK_DIARAHKAN`, mis. `gaji_pegawai.nip`), rollback penuh bila satu
 * langkah gagal, akun pegawai ikut legacy penuh (username + password = NIP baru, keputusan user 13-10-2026), sesi
 * dicabut, registry cocok dengan skema nyata.
 *
 * @internal
 */
final class NipCascadeTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    private const NIP_BARU = '198801012010011999';

    /**
     * Tabel registry Fase 3 yang belum ada di skema `main`. Sejak MAKE-011 kosong: `user_lokasi_presensi` tidak dibuat di
     * v2 (diganti JSON `dm_user_lokasi_presensi`, entri registry TidakDiimpor). Tabel registry baru yang belum dibuat
     * akan muncul di sini dan menggagalkan test sebagai sinyal.
     */
    private const TERLEWAT = [];

    /**
     * Kolom JSON array NIP (diuji terpisah di testJsonDmUserLokasiPresensi).
     */
    private const KOLOM_JSON = [
        'dm_user_lokasi_presensi.target_peg', 'dm_user_lokasi_presensi.excl_peg',
        'popup.target_peg', 'popup.excl_peg', 'banner.target_peg', 'banner.excl_peg', 'form_digital.target_peg', 'form_digital.excl_peg',
    ];

    /**
     * Kolom daftar NIP berpemisah `***` (diuji terpisah di testDaftarKetuaTimRiwayatCuti, DBV-022 DQ-15).
     */
    private const KOLOM_DAFTAR = ['riwayat_cuti.ketua_tim'];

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

    /**
     * MAKE-060 A5b: log SIMAPI ikut trigger legacy — INSERT pegawai baru (NIP baru), UPDATE riwayat cabang ganti NIP (baris
     * memakai OLD.nip), DELETE pegawai lama (NIP lama).
     */
    public function testLogSimapiIkutTriggerLegacy(): void
    {
        [$lama, $super] = $this->siapkan();
        $idRwy          = $this->buatRiwayatMutasiJabatan($lama, ['status' => 1]);

        (new NipCascadeService())->koreksi($super, $lama, self::NIP_BARU);

        $ch = array_map(
            static fn (array $r): array => [(int) $r['id_simapi_jd'], $r['nip'], (int) $r['action'], $r['id_rwy'] === null ? null : (int) $r['id_rwy']],
            $this->db->table('simapi_ch')->orderBy('id_simapi_ch')->get()->getResultArray(),
        );

        $this->assertSame([[1, self::NIP_BARU, 1, null], [10, $lama, 1, $idRwy], [1, $lama, 2, null]], $ch);
    }

    /**
     * CR-326: koreksi NIP (pegawai, snapshot, dan riwayat lewat builder) membuang keempat cache domain sesudah commit.
     */
    public function testKoreksiNipMembuangKeempatCacheDomain(): void
    {
        [$lama, $super] = $this->siapkan();
        $cache          = new \App\Libraries\CacheService(new \CodeIgniter\Test\Mock\MockCache(), '');
        \Config\Services::injectMock('cacheService', $cache);

        try {
            $this->sisaCacheDomain($cache, true);
            (new NipCascadeService())->koreksi($super, $lama, self::NIP_BARU);
            $this->assertSame([], $this->sisaCacheDomain($cache));
        } finally {
            \Config\Services::resetSingle('cacheService');
        }
    }

    public function testCascadeSeluruhTabelRegistryDalamSatuTransaksi(): void
    {
        [$lama, $super] = $this->siapkan();
        $atasanLain     = $this->buatPegawai();
        $harapan        = $this->isiSemuaTabelAnak($lama, $atasanLain);

        $this->assertGreaterThanOrEqual(20, count($harapan), 'DoD B-06: data dummy di 20+ tabel');

        $hasil = (new NipCascadeService())->koreksi($super, $lama, ' ' . self::NIP_BARU . ' ');

        $this->assertSame([$lama, self::NIP_BARU], [$hasil['nip_lama'], $hasil['nip_baru']]);
        $this->assertSame(self::TERLEWAT, $hasil['dilewati']);
        $this->assertSame(0, $this->db->table('pegawai')->where('nip', $lama)->countAllResults());
        $this->assertSame(1, $this->db->table('pegawai')->where('nip', self::NIP_BARU)->countAllResults());

        foreach ($harapan as $kunci => $jumlah) {
            [$tabel, $kolom] = explode('.', $kunci);
            $this->assertSame(0, $this->db->table($tabel)->where($kolom, $lama)->countAllResults(), "{$kunci} tidak tersisa NIP lama");
            $this->assertSame($jumlah, $this->db->table($tabel)->where($kolom, self::NIP_BARU)->countAllResults(), "{$kunci} pindah ke NIP baru");
            $this->assertSame($jumlah, $hasil['tabel'][$kunci] ?? null, "{$kunci} tercatat di hasil");
        }

        // Baris milik pegawai lain yang menunjuk NIP lama sebagai atasan ikut diarahkan; NIP pemiliknya tetap.
        $this->assertSame(1, $this->db->table('riwayat_lckh')->where('nip', $atasanLain)->where('nip_atasan', self::NIP_BARU)->countAllResults());

        $audit = $this->db->table('audit_logs')->where('entity', 'pegawai')->where('entity_id', self::NIP_BARU)->get()->getRowArray();
        $this->assertIsArray($audit);
        $this->assertSame('update', $audit['event']);
        $this->assertSame(['nip' => $lama], json_decode((string) $audit['before_json'], true));
    }

    public function testRollbackPenuhBilaSatuTabelGagal(): void
    {
        [$lama, $super] = $this->siapkan();
        $harapan        = $this->isiSemuaTabelAnak($lama, $this->buatPegawai());

        // Entri terakhir menunjuk kolom yang tidak ada: semua UPDATE sebelumnya sudah jalan saat langkah ini gagal.
        $rusak    = new RujukanNip('riwayat_kp', 'kolom_tidak_ada', JenisRujukanNip::FkLegacy, '[K] uji', 'fk_uji', false, KeberadaanV2::Ada, 3, 'B-02', 'uji rollback');
        $registry = [...TabelAnakNip::sampaiFase(NipCascadeService::FASE), $rusak];

        try {
            (new NipCascadeService(null, $registry))->koreksi($super, $lama, self::NIP_BARU);
            $this->fail('Koreksi seharusnya gagal.');
        } catch (DatabaseException) {
            // Diharapkan.
        }

        $this->assertSame(1, $this->db->table('pegawai')->where('nip', $lama)->countAllResults());
        $this->assertSame(0, $this->db->table('pegawai')->where('nip', self::NIP_BARU)->countAllResults());

        foreach ($harapan as $kunci => $jumlah) {
            [$tabel, $kolom] = explode('.', $kunci);
            $this->assertSame($jumlah, $this->db->table($tabel)->where($kolom, $lama)->countAllResults(), "{$kunci} kembali ke NIP lama");
            $this->assertSame(0, $this->db->table($tabel)->where($kolom, self::NIP_BARU)->countAllResults(), "{$kunci} tanpa NIP baru");
        }

        $this->assertSame(0, $this->db->table('audit_logs')->where('entity', 'pegawai')->where('entity_id', self::NIP_BARU)->countAllResults());
    }

    public function testAkunIkutLegacyPenuhDanSesiDicabut(): void
    {
        $lama      = $this->buatPegawai();
        $idAkun    = $this->buatAkunUntuk($lama, Role::PEGAWAI);
        [, $super] = $this->siapkan();

        $login = $this->login($lama, AuthSeeder::PASSWORD);
        $login->assertStatus(200);
        $this->assertGreaterThan(0, $this->db->table('token')->where('id_pengguna', $idAkun)->countAllResults());

        $hasil = (new NipCascadeService())->koreksi($super, $lama, self::NIP_BARU);

        $akun = $this->db->table('pengguna')->where('id_pengguna', $idAkun)->get()->getRowArray();
        $this->assertSame([self::NIP_BARU, self::NIP_BARU], [$akun['nip'], $akun['username']]);
        $this->assertNull($akun['password_legacy']);
        $this->assertTrue(password_verify(self::NIP_BARU, (string) $akun['password']));
        $this->assertSame(1, (int) $akun['must_change_password'], 'MAKE-020: password = NIP baru diatur sistem');
        $this->assertIsString($akun['expired_at'], 'MAKE-028: password berubah, umur password diisi (akun aktif)');
        $this->assertEqualsWithDelta(PasswordExpiry::addMonths(time(), 3), strtotime($akun['expired_at']), 10);
        $this->assertSame(0, $this->db->table('token')->where('id_pengguna', $idAkun)->countAllResults());
        $this->assertGreaterThan(0, $hasil['sesi_dicabut']);

        $this->clearAuthState();
        $this->login(self::NIP_BARU, AuthSeeder::PASSWORD)->assertStatus(401);
        $this->clearAuthState();
        $this->login($lama, self::NIP_BARU)->assertStatus(401);
        $this->clearAuthState();
        $this->login(self::NIP_BARU, self::NIP_BARU)->assertStatus(200);
    }

    /**
     * CR-322: pemindaian `LIKE '%nip%'` tidak lagi memakai locking read; `FOR UPDATE` hanya atas baris yang benar-benar memuat NIP
     * lama (dipilih lewat PK). Hasil koreksi sama (lihat test daftar/JSON lain).
     */
    public function testKunciBarisHanyaUntukBarisYangMemuatNipLamaCr322(): void
    {
        [$lama, $super] = $this->siapkan();
        $pemohon        = $this->buatPegawai();
        $lain           = $this->buatPegawai();
        $cuti           = fn (string $ketuaTim): int => $this->sisip('riwayat_cuti', ['nip' => $pemohon, 'id_jenis_cuti' => 1, 'ketua_tim' => $ketuaTim]);
        $a              = $cuti("{$lain}***{$lama}");
        $cuti("{$lama}9***{$lain}"); // LIKE cocok, elemen tidak → tidak dikunci
        $cuti($lain);

        $sql      = [];
        $pencatat = static function ($query) use (&$sql): void {
            $sql[] = (string) $query->getQuery();
        };
        Events::on('DBQuery', $pencatat);

        try {
            (new NipCascadeService())->koreksi($super, $lama, self::NIP_BARU);
        } finally {
            Events::removeListener('DBQuery', $pencatat);
        }

        $kunci = array_values(array_filter($sql, static fn (string $q): bool => str_contains($q, 'FOR UPDATE') && str_contains($q, 'ketua_tim')));
        $this->assertCount(1, $kunci, 'satu locking read untuk kolom ketua_tim');
        $this->assertStringNotContainsString('LIKE', $kunci[0], 'locking read memilih lewat PK, bukan memindai LIKE');
        $this->assertMatchesRegularExpression('/IN \(\s*\'?' . $a . '\'?\s*\)/', $kunci[0], 'hanya baris yang memuat NIP lama yang dikunci');
        $this->assertSame([], array_values(array_filter($sql, static fn (string $q): bool => str_contains($q, 'LIKE') && str_contains($q, 'FOR UPDATE'))), 'tak ada locking read berpola LIKE');
    }

    public function testJsonDmUserLokasiPresensi(): void
    {
        // Keputusan user 13-10-2026 (MAKE-011): NIP di JSON target_peg/excl_peg (+ awalan *_desc) ikut dikoreksi.
        [$lama, $super] = $this->siapkan();
        $lain           = $this->buatPegawai();
        $aturan         = fn (array $isi): int => $this->sisip('dm_user_lokasi_presensi', array_merge(['target_lp' => '["1"]', 'target_lp_desc' => '["Kantor"]', 'status' => 1], $isi));

        $a = $aturan([
            'target_peg'      => json_encode([$lain, $lama]),
            'target_peg_desc' => json_encode(["{$lain} - Pegawai Lain", "{$lama} - Budi"]),
            'excl_peg'        => json_encode([$lama]),
            'excl_peg_desc'   => json_encode(["{$lama} - Budi"]),
        ]);
        $b = $aturan(['target_peg' => json_encode([$lain]), 'target_peg_desc' => json_encode(["{$lain} - Pegawai Lain"])]);
        // NIP lama hanya sebagai bagian NIP lain (awalan sama) tidak boleh ikut berubah.
        $c = $aturan(['target_peg' => json_encode([$lama . '9']), 'target_peg_desc' => json_encode(["{$lama}9 - Mirip"])]);

        $hasil = (new NipCascadeService())->koreksi($super, $lama, self::NIP_BARU);

        $baris = fn (int $id): array => (array) $this->db->table('dm_user_lokasi_presensi')->where('id_dm_user_lokasi_presensi', $id)->get()->getRowArray();
        $this->assertSame([$lain, self::NIP_BARU], json_decode((string) $baris($a)['target_peg'], true));
        $this->assertSame(["{$lain} - Pegawai Lain", self::NIP_BARU . ' - Budi'], json_decode((string) $baris($a)['target_peg_desc'], true));
        $this->assertSame([self::NIP_BARU], json_decode((string) $baris($a)['excl_peg'], true));
        $this->assertSame([self::NIP_BARU . ' - Budi'], json_decode((string) $baris($a)['excl_peg_desc'], true));
        $this->assertSame([$lain], json_decode((string) $baris($b)['target_peg'], true));
        $this->assertSame([$lama . '9'], json_decode((string) $baris($c)['target_peg'], true));
        $this->assertSame(1, $hasil['tabel']['dm_user_lokasi_presensi.target_peg']);
        $this->assertSame(1, $hasil['tabel']['dm_user_lokasi_presensi.excl_peg']);
    }

    public function testJsonTargetKontenFase7TanpaDesc(): void
    {
        // DBV-032: popup/banner/form_digital menyimpan target_peg/excl_peg tanpa pasangan *_desc (Q7-47).
        [$lama, $super] = $this->siapkan();
        $lain           = $this->buatPegawai();
        $popup          = $this->sisip('popup', ['tgl_mulai' => '2020-01-01 00:00:00', 'tgl_akhir' => '2020-01-02 00:00:00', 'target_peg' => json_encode([$lain, $lama]), 'excl_peg' => json_encode([$lama . '9'])]);
        $banner         = $this->sisip('banner', ['tgl_mulai' => '2020-01-01', 'tgl_akhir' => '2020-01-02', 'excl_peg' => json_encode([$lama])]);
        $form           = $this->sisip('form_digital', ['tgl_mulai' => '2020-01-01', 'tgl_akhir' => '2020-01-02', 'form_digital' => '{}', 'target_peg' => json_encode([$lama])]);

        $hasil = (new NipCascadeService())->koreksi($super, $lama, self::NIP_BARU);

        $kolom = fn (string $t, string $pk, int $id, string $k): mixed => json_decode((string) $this->db->table($t)->where($pk, $id)->get()->getRowArray()[$k], true);
        $this->assertSame([$lain, self::NIP_BARU], $kolom('popup', 'id_popup', $popup, 'target_peg'));
        $this->assertSame([$lama . '9'], $kolom('popup', 'id_popup', $popup, 'excl_peg'), 'NIP lama sebagai awalan NIP lain tidak berubah');
        $this->assertSame([self::NIP_BARU], $kolom('banner', 'id_banner', $banner, 'excl_peg'));
        $this->assertSame([self::NIP_BARU], $kolom('form_digital', 'id_form_digital', $form, 'target_peg'));
        $this->assertSame([1, 0, 1, 1], [$hasil['tabel']['popup.target_peg'], $hasil['tabel']['popup.excl_peg'], $hasil['tabel']['banner.excl_peg'], $hasil['tabel']['form_digital.target_peg']]);
    }

    /**
     * DBV-023 / PRD 5A §3.4: `dh_online.nip` (FK RESTRICT) ikut dikoreksi; `gaji_pegawai.nip` (`NonFkSlipGaji` [K]) TIDAK —
     * slip lama tetap ber-NIP lama dan tidak tercatat di hasil; riwayat QR (tanpa kolom NIP) tidak tersentuh.
     */
    public function testPresensiPindahSlipGajiTetapNipLama(): void
    {
        [$lama, $super] = $this->siapkan();
        $this->sisip('dh_online', ['nip' => $lama, 'tgl' => '2026-10-01', 'jam_masuk' => '07:30:00', 'sumber' => 2]);
        $this->sisip('dh_online', ['nip' => $lama, 'tgl' => '2026-10-02', 'jam_pulang' => '16:00:00', 'sumber' => 1]);
        $slip = $this->sisip('gaji_pegawai', ['nip' => $lama, 'bulan' => 9, 'tahun' => 2026, 'qr_token' => str_repeat('a', 64)]);
        $this->sisip('gaji_pegawai_qr_history', ['id_gaji_pegawai' => $slip, 'qr_token' => str_repeat('b', 64)]);

        $hasil = (new NipCascadeService())->koreksi($super, $lama, self::NIP_BARU);

        $this->assertSame(2, $hasil['tabel']['dh_online.nip']);
        $this->assertSame(0, $this->db->table('dh_online')->where('nip', $lama)->countAllResults());
        $this->assertSame(2, $this->db->table('dh_online')->where('nip', self::NIP_BARU)->countAllResults());
        $this->assertArrayNotHasKey('gaji_pegawai.nip', $hasil['tabel']);
        $this->assertSame(1, $this->db->table('gaji_pegawai')->where('nip', $lama)->countAllResults(), 'slip lama tetap ber-NIP lama [K]');
        $this->assertSame(0, $this->db->table('gaji_pegawai')->where('nip', self::NIP_BARU)->countAllResults());
        $this->assertSame(1, $this->db->table('gaji_pegawai_qr_history')->where('id_gaji_pegawai', $slip)->countAllResults());
    }

    /**
     * DBV-022 DQ-15: `riwayat_cuti.ketua_tim` berisi beberapa NIP dipisah `***` — elemen = NIP lama diganti, elemen lain,
     * urutan, dan spasi di sekitar elemen dipertahankan; NIP lama yang hanya bagian NIP lain tidak ikut berubah.
     */
    public function testDaftarKetuaTimRiwayatCuti(): void
    {
        [$lama, $super] = $this->siapkan();
        $pemohon        = $this->buatPegawai();
        $lain           = $this->buatPegawai();
        $cuti           = fn (?string $ketuaTim): int => $this->sisip('riwayat_cuti', ['nip' => $pemohon, 'id_jenis_cuti' => 1, 'ketua_tim' => $ketuaTim]);

        $a = $cuti("{$lain}***{$lama}");
        $b = $cuti(" {$lama} ***{$lain}***{$lama}");
        $c = $cuti("{$lama}9***{$lain}");
        $d = $cuti(null);
        $e = $cuti("***{$lama}******{$lain} ***");

        $hasil = (new NipCascadeService())->koreksi($super, $lama, self::NIP_BARU);

        $isi = fn (int $id): ?string => $this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $id)->get()->getRowArray()['ketua_tim'] ?? null;
        $this->assertSame("{$lain}***" . self::NIP_BARU, $isi($a));
        $this->assertSame(self::NIP_BARU . "***{$lain}***" . self::NIP_BARU, $isi($b), 'elemen ber-spasi diganti utuh; NIP ganda diganti semua, baris dihitung sekali');
        $this->assertSame("{$lama}9***{$lain}", $isi($c), 'NIP lain berawalan sama tidak berubah');
        $this->assertNull($isi($d));
        $this->assertSame('***' . self::NIP_BARU . "******{$lain} ***", $isi($e), 'elemen kosong & spasi elemen lain dipertahankan apa adanya');
        $this->assertSame(3, $hasil['tabel']['riwayat_cuti.ketua_tim']);
        $this->assertSame(NipCascadeService::PEMISAH_DAFTAR_NIP, '***');
    }

    public function testUsernameKustomIkutLegacyDitimpaDanAkunLainTidakBerubah(): void
    {
        // [K] L_employee.php:589-599: username akun pegawai SELALU diganti NIP baru, termasuk username kustom. Bentrok
        // dengan username akun lain dicegah cek keunikan sebelumnya (NIP baru tidak boleh jadi username akun lain).
        $lama        = $this->buatPegawai();
        $idAkun      = $this->buatAkunUntuk($lama, Role::PEGAWAI, ['username' => 'nama.kustom']);
        $lain        = $this->buatPegawai();
        $idLain      = $this->buatAkunUntuk($lain, Role::PEGAWAI);
        $sebelumLain = $this->db->table('pengguna')->where('id_pengguna', $idLain)->get()->getRowArray();
        [, $super]   = $this->siapkan();

        (new NipCascadeService())->koreksi($super, $lama, self::NIP_BARU);

        $akun = $this->db->table('pengguna')->where('id_pengguna', $idAkun)->get()->getRowArray();
        $this->assertSame(self::NIP_BARU, $akun['username']);
        $this->assertSame($sebelumLain, $this->db->table('pengguna')->where('id_pengguna', $idLain)->get()->getRowArray(), 'akun lain tidak berubah');

        $audit = $this->db->table('audit_logs')->where('entity', 'pengguna')->where('entity_id', (string) $idAkun)->get()->getRowArray();
        $this->assertIsArray($audit);
        $this->assertSame(['nip' => $lama, 'username' => 'nama.kustom'], json_decode((string) $audit['before_json'], true));
        $this->assertSame('***', json_decode((string) $audit['after_json'], true)['password']);
        $this->assertNotNull($audit['id_pengguna_actor']);
    }

    public function testRole1Saja(): void
    {
        $lama = $this->buatPegawai();

        foreach ([Role::PEGAWAI, Role::ADMIN_SATKER, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PTT, Role::PPPK, Role::PIMPINAN] as $role) {
            $aktor = $this->buatPegawai();
            $auth  = $this->authUntukAkun($this->buatAkunUntuk($aktor, $role));

            try {
                (new NipCascadeService())->koreksi($auth, $lama, self::NIP_BARU);
                $this->fail("role {$role} seharusnya 403");
            } catch (ForbiddenException) {
                $this->assertSame(1, $this->db->table('pegawai')->where('nip', $lama)->countAllResults());
            }
        }
    }

    public function testValidasiDanKeunikan(): void
    {
        [$lama, $super] = $this->siapkan();
        $lain           = $this->buatPegawai(['nama' => 'Pegawai Lain', 'glr_awal' => 'Dr.']);
        $service        = new NipCascadeService();

        $this->assertField('nip_baru', fn () => $service->koreksi($super, $lama, ''));
        $this->assertField('nip_baru', fn () => $service->koreksi($super, $lama, '12AB'));
        $this->assertField('nip_baru', fn () => $service->koreksi($super, $lama, ['x']));
        $this->assertField('nip_baru', fn () => $service->koreksi($super, $lama, $lama));
        $this->assertField('nip_lama', fn () => $service->koreksi($super, '', self::NIP_BARU));

        try {
            $service->koreksi($super, $lama, $lain);
            $this->fail('NIP terdaftar seharusnya 422');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Dr. Pegawai Lain', $e->getErrors()['nip_baru'][0]);
        }

        // NIP baru sudah dipakai sebagai username akun lain (akun tanpa NIP).
        $this->buatAkunTanpaNip(self::NIP_BARU, Role::ADMIN_VIEW_ESELON1);
        $this->assertField('nip_baru', fn () => $service->koreksi($super, $lama, self::NIP_BARU));

        $this->expectException(NotFoundException::class);
        $service->koreksi($super, '999999999999999999', '199901012020011001');
    }

    /**
     * CR-171 (G4): baris anak yatim yang SUDAH memakai NIP baru bentrok dengan kunci unik tabel itu saat UPDATE NIP lama → baru
     * (PK `faq_rate (id_faq_article, nip)`, `uq_petugas_layanan_jenis_nip`) → 422 errors.nip_baru lewat endpoint (bukan 500),
     * transaksi di-rollback penuh (pegawai lama utuh, NIP baru tidak terdaftar, baris anak tidak berpindah).
     *
     * @return array<string, array{0: string}>
     */
    public static function bentrokUnikProvider(): array
    {
        return ['PK faq_rate' => ['faq_rate'], 'uq petugas_layanan' => ['petugas_layanan']];
    }

    #[DataProvider('bentrokUnikProvider')]
    public function testBentrokUnikTabelAnak422DanRollback(string $tabel): void
    {
        $lama           = $this->buatPegawai();
        [, , $superRow] = $this->aktorBaris(Role::SUPER_ADMIN);
        $kunci          = $tabel === 'faq_rate'
            ? ['id_faq_article' => $this->buatArtikelFaq(), 'rate' => 1]
            : ['id_jenis_layanan' => $this->sisip('jenis_layanan', [])];
        $this->sisip($tabel, $kunci + ['nip' => $lama]);
        $this->sisip($tabel, $kunci + ['nip' => self::NIP_BARU]); // yatim ber-NIP baru (tanpa FK masuk, sisa data lama)

        $res = $this->asUser($superRow)->withBodyFormat('json')->post("api/v1/pegawai/{$lama}/koreksi-nip", ['nip_baru' => self::NIP_BARU]);

        $res->assertStatus(422);
        $this->assertStringContainsString("{$tabel}.nip", $this->json($res)['errors']['nip_baru'][0]);
        $this->assertSame(1, $this->db->table('pegawai')->where('nip', $lama)->countAllResults(), 'pegawai lama utuh');
        $this->assertSame(0, $this->db->table('pegawai')->where('nip', self::NIP_BARU)->countAllResults(), 'NIP baru tidak terdaftar');
        $this->assertSame([1, 1], [
            $this->db->table($tabel)->where('nip', $lama)->countAllResults(),
            $this->db->table($tabel)->where('nip', self::NIP_BARU)->countAllResults(),
        ], 'baris anak tidak berpindah');
    }

    public function testRegistryCocokDenganSkema(): void
    {
        // Setiap FK ke pegawai(nip) di skema tercakup registry Fase 3 (B-21): FK baru tanpa entri registry = test gagal.
        $registry = array_map(static fn (RujukanNip $r): string => strtolower($r->tabel . '.' . $r->kolomDiV2()), TabelAnakNip::sampaiFase(NipCascadeService::FASE));
        $prefix   = $this->db->getPrefix();
        $rows     = $this->db->query(
            'SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = ?',
            [$prefix . 'pegawai', 'nip'],
        )->getResultArray();

        $this->assertNotSame([], $rows);

        foreach ($rows as $row) {
            $kunci = strtolower(substr((string) $row['t'], strlen($prefix)) . '.' . $row['c']);
            $this->assertContains($kunci, $registry, "FK {$kunci} belum ada di TabelAnakNip::sampaiFase(NipCascadeService::FASE)");
        }

        $terlewat = [];

        foreach (TabelAnakNip::sampaiFase(NipCascadeService::FASE) as $r) {
            if (! $this->tabelAda($r->tabel)) {
                $terlewat[] = $r->tabel . '.' . $r->kolomDiV2();
            }
        }

        $this->assertSame(self::TERLEWAT, $terlewat);
        $this->assertTrue($this->db->fieldExists('nip', 'jabatan_koordinasi'));
    }

    public function testEndpointKoreksiNip(): void
    {
        $lama             = $this->buatPegawai();
        [, , $superRow]   = $this->aktorBaris(Role::SUPER_ADMIN);
        [, , $pegawaiRow] = $this->aktorBaris(Role::PEGAWAI);

        $this->withBodyFormat('json')->post("api/v1/pegawai/{$lama}/koreksi-nip", ['nip_baru' => self::NIP_BARU])->assertStatus(401);
        $this->asUser($pegawaiRow)->withBodyFormat('json')->post("api/v1/pegawai/{$lama}/koreksi-nip", ['nip_baru' => self::NIP_BARU])->assertStatus(403);
        $this->asUser($superRow)->withBodyFormat('json')->post("api/v1/pegawai/{$lama}/koreksi-nip", ['nip_baru' => 'abc'])->assertStatus(422);

        $result = $this->asUser($superRow)->withBodyFormat('json')->post("api/v1/pegawai/{$lama}/koreksi-nip", ['nip_baru' => self::NIP_BARU]);

        $result->assertStatus(200);
        $this->assertSame(self::NIP_BARU, $this->json($result)['data']['nip_baru']);
        $this->assertSame(1, $this->db->table('pegawai')->where('nip', self::NIP_BARU)->countAllResults());
    }

    /**
     * Pegawai sasaran + AuthContext Super Admin.
     *
     * @return array{0: string, 1: \App\Libraries\Auth\AuthContext}
     */
    private function siapkan(): array
    {
        $super = $this->buatPegawai();

        return [$this->buatPegawai(), $this->authUntukAkun($this->buatAkunUntuk($super, Role::SUPER_ADMIN))];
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

    /**
     * Satu (atau dua) baris dummy di setiap tabel registry Fase 3 yang ada di skema, menunjuk $nip; mengembalikan
     * `tabel.kolom` => jumlah baris yang harus berpindah. Kolom NOT NULL tanpa default diisi nilai sintetis per tipe;
     * FK lain dibiarkan NULL kecuali yang wajib (disiapkan di sini).
     *
     * @return array<string, int>
     */
    private function isiSemuaTabelAnak(string $nip, string $pegawaiLain): array
    {
        $harapan = [];
        $akun    = $this->buatAkunUntuk($nip, Role::PEGAWAI);
        $this->assertGreaterThan(0, $akun);
        $harapan['pengguna.nip'] = 1;

        // Riwayat induk lebih dulu (snapshot pegawai_cpns/pegawai_alamat merujuknya, NOT NULL).
        $idKp     = $this->sisip('riwayat_kp', ['nip' => $nip]);
        $idAlamat = $this->sisip('riwayat_alamat', ['nip' => $nip]);
        $idKel    = $this->sisip('riwayat_keluarga', ['nip' => $nip]);
        $this->sisip('detail_anak', ['id_riwayat_keluarga' => $idKel]);
        $this->sisip('riwayat_kp', ['nip' => $nip]);

        // Fase 8 (DBV-501): tabel modul Disiplin ber-CHECK domain dan FK wajib (kasus, akun pencatat) disiapkan di sini.
        $kasus = $this->sisip('dis_kasus', [
            'nomor'         => 'DT-2026-0001',
            'tahun'         => 2026,
            'urut'          => 1,
            'tahap_mulai'   => '2026-01-01',
            'nip_terlapor'  => $nip,
            'jenis_asn'     => 'PNS',
            'sumber'        => 1,
            'tgl_diterima'  => '2026-01-01',
            'pelapor_jenis' => 'pegawai',
            'nip_pelapor'   => $nip,
            'uraian'        => 'Uji koreksi NIP',
            'dibuat_oleh'   => $akun,
        ]);
        $this->sisip('dis_blokir', ['id_kasus' => $kasus, 'nip' => $nip, 'jenis' => 'promosi', 'mulai' => '2026-01-01', 'akhir' => '2027-01-01']);
        $this->sisip('dis_koreksi_data', ['nomor' => 'KD-2026-0001', 'nip_pemohon' => $nip, 'diajukan_at' => '2026-01-01 00:00:00']);
        $this->sisip('dis_validasi', ['nip' => $nip, 'jenis_usulan' => 'promosi', 'hasil' => 'memenuhi', 'dicatat_oleh' => $akun, 'created_at' => '2026-01-01 00:00:00']);

        $khusus = [
            'riwayat_kp.nip'               => 2,
            'riwayat_alamat.nip'           => 1,
            'riwayat_keluarga.nip'         => 1,
            'pengguna.nip'                 => 1,
            'pegawai_mutasi_jabatan.nip'   => 1, // dibuat fixture buatPegawai
            'dis_kasus.nip_terlapor'       => 1,
            'dis_kasus.nip_pelapor'        => 1,
            'dis_blokir.nip'               => 1,
            'dis_koreksi_data.nip_pemohon' => 1,
            'dis_validasi.nip'             => 1,
        ];
        $harapan = array_merge($harapan, $khusus);

        $isian = [
            'pegawai_cpns'          => ['id_riwayat_kp' => $idKp],
            'pegawai_alamat'        => ['id_riwayat_alamat' => $idAlamat],
            'pegawai_alamat_kantor' => ['id_riwayat_alamat' => $idAlamat],
            'faq_rate'              => ['id_faq_article' => $this->buatArtikelFaq(), 'rate' => 1],
            'jabatan_koordinasi'    => ['jenis' => 1, 'jabatan' => 'Koordinator Uji'],
            'pegawai_hist'          => ['tgl_lahir' => '1990-01-01'],
            // Fase 4 (DBV-022): `inbox.modul` ber-CHECK domain; tembusan cuti wajib merujuk satu `riwayat_cuti` milik pegawai lain.
            'inbox'                 => ['modul' => 'cuti'],
            'riwayat_cuti_notif_kt' => ['id_riwayat_cuti' => $this->sisip('riwayat_cuti', ['nip' => $pegawaiLain, 'id_jenis_cuti' => 1])],
            // Fase 5A (DBV-023): `chk_dh_online_jam` menolak baris tanpa jam masuk maupun pulang.
            'dh_online' => ['tgl' => '2020-01-01', 'jam_masuk' => '07:30:00'],
            // Fase 6 (DBV-027): baris ber-NIP = token Android (CHECK pemilik); token web ber-`nip` NULL tidak ikut koreksi NIP.
            'firebase_token'     => ['platform' => 2, 'fcm_token' => 'tok-uji', 'token_hash' => hash('sha256', 'tok-uji')],
            'siasn_upload_arsip' => ['rw_name' => 'Rw Jabatan', 'status' => 0],
            // Fase 7 (DBV-032): tabel anak konten/interaksi merujuk induknya (FK); kolom JSON ber-CHECK JSON_VALID.
            'user_popup'          => ['id_popup' => $this->sisip('popup', ['tgl_mulai' => '2020-01-01 00:00:00', 'tgl_akhir' => '2020-01-02 00:00:00'])],
            'user_banner'         => ['id_banner' => $this->sisip('banner', ['tgl_mulai' => '2020-01-01', 'tgl_akhir' => '2020-01-02'])],
            'user_form_digital'   => ['id_form_digital' => $idForm = $this->sisip('form_digital', ['tgl_mulai' => '2020-01-01', 'tgl_akhir' => '2020-01-02', 'form_digital' => '{}'])],
            'filled_form_digital' => ['id_form_digital' => $idForm, 'response' => '{}'],
            'skl'                 => ['jenis_rwy' => 1, 'id_rwy' => 1, 'rate' => 5],
        ];

        foreach (TabelAnakNip::sampaiFase(NipCascadeService::FASE) as $r) {
            $kunci = $r->tabel . '.' . $r->kolomDiV2();

            if (isset($khusus[$kunci]) || ! $this->tabelAda($r->tabel) || isset(NipCascadeService::TIDAK_DIARAHKAN[$r->kunci()]) || in_array($kunci, self::KOLOM_JSON, true) || in_array($kunci, self::KOLOM_DAFTAR, true)) {
                continue;
            }

            if ($kunci === 'riwayat_lckh.nip_atasan') {
                $this->sisip('riwayat_lckh', ['nip' => $pegawaiLain, 'nip_atasan' => $nip]);
                $harapan[$kunci] = 1;

                continue;
            }

            $baris = array_merge($isian[$r->tabel] ?? [], [$r->kolomDiV2() => $nip]);

            if ($r->tabel === 'riwayat_lckh') {
                $baris['nip_atasan'] = $pegawaiLain;
            }

            // Kolom approver `riwayat_cuti`: pemilik baris (`nip` NOT NULL, FK) = pegawai lain.
            if ($r->tabel === 'riwayat_cuti' && $r->kolomDiV2() !== 'nip') {
                $baris['nip'] = $pegawaiLain;
            }

            $this->sisip($r->tabel, $baris);
            $harapan[$kunci] = 1;
        }

        return $harapan;
    }

    /**
     * Tabel ada di skema aktif (information_schema, tanpa cache daftar tabel CI4).
     */
    private function tabelAda(string $tabel): bool
    {
        return $this->db->query(
            'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$this->db->prefixTable($tabel)],
        )->getRowArray() !== null;
    }

    /**
     * @param array<string, mixed> $isi
     */
    private function sisip(string $tabel, array $isi): int
    {
        $prefix = $this->db->getPrefix();
        $kolom  = $this->db->query(
            'SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$prefix . $tabel],
        )->getResultArray();

        $baris = [];

        foreach ($kolom as $k) {
            $nama = (string) $k['COLUMN_NAME'];

            if (array_key_exists($nama, $isi) || $k['IS_NULLABLE'] === 'YES' || $k['COLUMN_DEFAULT'] !== null || str_contains((string) $k['EXTRA'], 'auto_increment')) {
                continue;
            }

            $baris[$nama] = match ((string) $k['DATA_TYPE']) {
                'date'                                                                            => '2020-01-01',
                'datetime', 'timestamp'                                                           => '2020-01-01 00:00:00',
                'year'                                                                            => 2020,
                'int', 'tinyint', 'smallint', 'bigint', 'mediumint', 'decimal', 'double', 'float' => 1,
                default                                                                           => substr('Uji ' . $nama, 0, max(1, (int) ($k['CHARACTER_MAXIMUM_LENGTH'] ?? 10))),
            };
        }

        $this->db->table($tabel)->insert(array_merge($baris, $isi));

        return (int) $this->db->insertID();
    }

    private function buatArtikelFaq(): int
    {
        $topik = $this->sisip('faq_topic', []);
        $sub   = $this->sisip('faq_sub_topic', ['id_faq_topic' => $topik]);

        return $this->sisip('faq_article', ['id_faq_sub_topic' => $sub, 'status' => 1]);
    }

    private function assertField(string $field, callable $panggil): void
    {
        try {
            $panggil();
            $this->fail("Seharusnya 422 errors.{$field}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->getErrors());
        }
    }

    /**
     * @return list<string> domain cache (CR-326) yang kuncinya masih ada sesudah antrean sesudah-commit dijalankan
     */
    private function sisaCacheDomain(\App\Libraries\CacheService $cache, bool $isi = false): array
    {
        $kunci = [
            'statistik' => \App\Libraries\Dashboard\Statistik\StatistikCache::PREFIKS . 'uji',
            'ultah'     => \App\Libraries\Dashboard\Beranda\UlangTahunBeranda::PREFIKS . 'uji',
            'struktur'  => \App\Libraries\Kepegawaian\Struktur\StrukturService::PREFIKS_CACHE . 'uji',
            'dokumen'   => \App\Libraries\Dashboard\Dokumen\DokumenService::PREFIKS_CACHE . 'uji',
        ];

        if ($isi) {
            foreach ($kunci as $k) {
                $cache->set($k, ['x' => 1], 900);
            }

            return array_keys($kunci);
        }

        \App\Libraries\Database\SesudahCommit::jalankanBilaBebas($this->db);

        return array_keys(array_filter($kunci, static fn (string $k): bool => $cache->get($k) !== null));
    }
}
