<?php

declare(strict_types=1);

namespace Tests\Presensi\Rekap;

use App\Constants\Role;
use App\Exceptions\ValidationException;
use App\Libraries\CacheService;
use App\Libraries\Presensi\Laporan\RekapUangMakanService;
use App\Libraries\Presensi\Slip\TarifUangMakan;
use App\Libraries\Presensi\Slip\UangMakanSlipPresensi;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;
use Tests\Support\Presensi\RekapUjiTrait;
use Tests\Support\Presensi\SlipUjiTrait;
use Tests\Support\Presensi\TukinDataUjiTrait;

/**
 * PRD 5B §7.4.2 AC-D09b.1–.4 (MAKE-042): rekap uang makan = aturan hari slip (F5B-2) — satu test per baris [CATAT] F5B-2
 * (kategori 13 dibayar, TB + penanda melekat, perpanjangan TB, pegawai baru dalam bulan); bentuk `{nip, tgl_absen}` &
 * XLSX `NIP | TGL_ABSEN` tanpa nominal (F5B-20); jumlah baris = `uang_makan_hari` snapshot slip periode M+1; lingkup role
 * 3; varian IL (`jenis_jabatan = 2`). September 2026 (1 Sep = Selasa).
 *
 * @internal
 */
final class RekapUangMakanTest extends DatabaseTestCase
{
    use PegawaiFixtureTrait;
    use RekapUjiTrait;
    use SlipUjiTrait;
    use TukinDataUjiTrait;

    private int $satker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetWebConfig();
        $this->siapkanJenisPegawai();
        $this->satker = $this->buatSatker($this->buatUnit());
    }

    protected function tearDown(): void
    {
        $this->resetWebConfig();
        parent::tearDown();
    }

    public function testKonketKategori13DibayarKategoriLainTidak(): void
    {
        $n = $this->pegawaiRekap($this->satker);
        $this->konketRekap($n, '2026-09-01', 13);
        $this->konketRekap($n, '2026-09-02', 8);
        $this->hadir($n, '2026-09-02');
        $this->hadir($n, '2026-09-03');

        $this->assertSame(['2026-09-01', '2026-09-03'], $this->tanggal($n));
    }

    public function testTbPenandaMelekatSampaiAkhirBulan(): void
    {
        $n = $this->pegawaiRekap($this->satker);
        $this->tbRekap($n, '2025-09-01', '2026-09-02');

        foreach (['2026-09-01', '2026-09-03', '2026-09-28'] as $t) {
            $this->hadir($n, $t);
        }

        $this->assertSame([], $this->tanggal($n), 'potongan 25 → hari setelah TB berakhir tidak dibayar');
    }

    public function testPerpanjanganTbTerbacaDanTbMulaiTengahBulan(): void
    {
        $n  = $this->pegawaiRekap($this->satker);
        $id = $this->tbRekap($n, '2026-09-03', '2026-09-03');
        $this->db->table('riwayat_tb_perpan')->insert(['id_riwayat_tb' => $id, 'tgl_mulai_perpan' => '2026-09-28', 'tgl_akhir_perpan' => '2026-09-28', 'file_sperpan' => 'uji.pdf']);

        foreach (['2026-09-01', '2026-09-03', '2026-09-28', '2026-09-29'] as $t) {
            $this->hadir($n, $t);
        }

        $this->assertSame(['2026-09-01', '2026-09-29'], $this->tanggal($n));
    }

    public function testPegawaiBaruDalamBulanDihitung(): void
    {
        $n = $this->pegawaiRekap($this->satker, ['created_at' => '2026-09-15 08:00:00']);
        $this->hadir($n, '2026-09-16');

        $this->assertSame(['2026-09-16'], $this->tanggal($n), 'legacy :2914 created_at < awal bulan → 0 hari');
    }

    public function testBentukTanpaNominalDanSamaDenganSnapshotSlip(): void
    {
        $this->siapkanSlip();
        $this->aturWebConfig(['uang_makan_gol_3' => '37000']);
        $n = $this->pegawaiRekap($this->satker);
        $this->db->table('riwayat_kp')->insert(['nip' => $n, 'tmtsk' => '2020-01-01', 'gol' => 'III', 'gol_ruang' => 'III/a', 'status' => 1]);

        foreach (['2026-09-01', '2026-09-02', '2026-09-03', '2026-09-08'] as $t) {
            $this->hadir($n, $t);
        }

        $this->konketRekap($n, '2026-09-09', 13);
        $this->cutiRekap($n, '2026-09-08', '2026-09-08');

        $data = $this->serviceUangMakan()->daftar($this->adminRekap(), ['bulan' => '2026-09']);
        $this->assertSame([['nip' => $n, 'tgl_absen' => '2026-09-01'], ['nip' => $n, 'tgl_absen' => '2026-09-02'], ['nip' => $n, 'tgl_absen' => '2026-09-03'], ['nip' => $n, 'tgl_absen' => '2026-09-09']], $this->tanpaNama($data['items']));

        $id     = $this->slip($n, 2026, 10);
        $sumber = new UangMakanSlipPresensi($this->db, new TarifUangMakan($this->db, service('webConfigService')), null, self::jamWib('2026-10-27 09:00:00'));
        $this->slipPegawai('2026-10-27 09:00:00', $sumber)->buka($this->authPegawaiSlip($n), '2026-10', '203.0.113.1');
        $this->seeInDatabase('gaji_pegawai', ['id' => $id, 'uang_makan_hari' => $data['total'], 'uang_makan_periode' => '9-2026']);
        $this->bersihkanSlip();
    }

    public function testLingkupRole3DanUrutanPopulasi(): void
    {
        $lain = $this->buatSatker($this->buatUnit());
        $a    = $this->pegawaiRekap($this->satker);
        $b    = $this->pegawaiRekap($lain);
        $this->hadir($a, '2026-09-01');
        $this->hadir($b, '2026-09-01');
        $this->hadir($b, '2026-09-02');

        $r3 = $this->serviceUangMakan()->daftar($this->adminRekap(Role::ADMIN_SATKER, (string) $this->satker), ['bulan' => '2026-09', 'unit_satker' => '0']);
        $this->assertSame([$a], array_values(array_unique(array_column($r3['items'], 'nip'))));
        $this->assertSame(3, $this->serviceUangMakan()->daftar($this->adminRekap(), ['bulan' => '2026-09'])['total']);

        $hal = $this->serviceUangMakan()->daftar($this->adminRekap(), ['bulan' => '2026-09', 'unit_satker' => 'sat_' . $lain, 'per_page' => '1', 'page' => '2']);
        $this->assertSame([2, [['nip' => $b, 'tgl_absen' => '2026-09-02']]], [$hal['total'], $this->tanpaNama($hal['items'])]);
    }

    public function testVarianIlDanXlsx(): void
    {
        $dh = $this->pegawaiRekap($this->satker, ['nip' => '199001012020121002']);
        $il = $this->buatPegawai(['created_at' => '2020-01-01 00:00:00', 'id_jenis_pegawai' => 2, 'nip' => '199001012020121003'], ['jenis_jabatan' => 2]);
        $this->buatRiwayatMutasiJabatan($il, ['jenis_jabatan' => 2]);
        $this->hadir($dh, '2026-09-01');
        $this->hadir($il, '2026-09-02');

        $ilData = $this->serviceUangMakan()->daftar($this->adminRekap(), ['bulan' => '2026-09', 'jenis_pegawai' => ['99']], true);
        $this->assertSame([['nip' => $il, 'tgl_absen' => '2026-09-02']], $this->tanpaNama($ilData['items']), 'IL: tanpa filter jenis & lingkup');

        $berkas = $this->serviceUangMakan()->xlsx($this->adminRekap(), ['bulan' => '2026-09']);
        $this->assertSame('rekap_uang_makan_0_2026-09.xlsx', $berkas['nama']);
        $this->assertSame([['NIP', 'TGL_ABSEN'], ['199001012020121002', '2026-09-01']], $this->baca($berkas['isi']), 'dua kolom, tanpa nominal');

        $this->assertSame('rekap_uang_makan_il_2026-09.xlsx', $this->serviceUangMakan()->xlsx($this->adminRekap(), ['bulan' => '2026-09'], true)['nama']);
    }

    /** CR-387 (K-28): pegawai Instansi Lain tidak terhitung dua kali; tab Pegawai dan Excel-nya tanpa pegawai IL. */
    public function testPegawaiIlTidakIkutDiTabPegawai(): void
    {
        $dh = $this->pegawaiRekap($this->satker, ['nip' => '199001012020121002']);
        $il = $this->pegawaiRekap($this->satker, ['nip' => '199001012020121003']);
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $il)->update(['jenis_jabatan' => 2]);
        $this->buatRiwayatMutasiJabatan($il, ['jenis_jabatan' => 2]);
        $this->hadir($dh, '2026-09-01');
        $this->hadir($il, '2026-09-02');

        $data = $this->serviceUangMakan()->daftar($this->adminRekap(), ['bulan' => '2026-09']);
        $this->assertSame([1, [['nip' => $dh, 'tgl_absen' => '2026-09-01']]], [$data['total'], $this->tanpaNama($data['items'])]);
        $this->assertSame([['NIP', 'TGL_ABSEN'], [$dh, '2026-09-01']], $this->baca($this->serviceUangMakan()->xlsx($this->adminRekap(), ['bulan' => '2026-09'])['isi']));
        $this->assertSame([$il], array_column($this->serviceUangMakan()->daftar($this->adminRekap(), ['bulan' => '2026-09'], true)['items'], 'nip'));
    }

    /**
     * CR-315: prasaring lingkup di SQL memakai jabatan berlaku per batas bulan — pegawai yang pindah satker SESUDAH bulan
     * itu tetap di satker lama, yang pindah SEBELUM-nya di satker baru — angka identik dengan penilaian PHP; hasil cache
     * dipakai ulang untuk cari/tampilan/halaman dengan angka sama.
     */
    public function testCr315LingkupSqlBerbatasDanCacheIdentik(): void
    {
        $lainUnit    = $this->buatUnit();
        $lain        = $this->buatSatker($lainUnit);
        $tetap       = $this->pegawaiRekap($this->satker, ['nama' => 'Tetap Uji']);
        $pindahNanti = $this->pegawaiRekap($this->satker, ['nama' => 'Pindah Nanti Uji']);
        $pindahDulu  = $this->pegawaiRekap($this->satker, ['nama' => 'Pindah Dulu Uji']);
        $this->buatRiwayatMutasiJabatan($pindahNanti, ['id_satker' => $lain, 'id_unit' => $lainUnit, 'tmtsk' => '2026-10-05']);
        $this->buatRiwayatMutasiJabatan($pindahDulu, ['id_satker' => $lain, 'id_unit' => $lainUnit, 'tmtsk' => '2026-09-02']);

        foreach ([$tetap, $pindahNanti, $pindahDulu] as $n) {
            $this->hadir($n, '2026-09-01');
        }

        $admin      = $this->adminRekap();
        $nip        = fn (array $d): array => array_values(array_unique(array_column($d['items'], 'nip')));
        $tanpaCache = $this->serviceUangMakan();
        $this->assertEqualsCanonicalizing([$tetap, $pindahNanti], $nip($tanpaCache->daftar($admin, ['bulan' => '2026-09', 'unit_satker' => 'sat_' . $this->satker])));
        $this->assertSame([$pindahDulu], $nip($tanpaCache->daftar($admin, ['bulan' => '2026-09', 'unit_satker' => 'sat_' . $lain])));
        $this->assertSame([$pindahDulu], $nip($tanpaCache->daftar($admin, ['bulan' => '2026-09', 'unit_satker' => (string) $lainUnit])));

        // Cache: hasil sama dengan tanpa cache untuk beberapa bentuk permintaan, dan populasi tidak dihitung ulang.
        $cache = new CacheService(service('cache'), 'uji_cr315_');
        $svc   = new RekapUangMakanService($this->db, self::jamRekap('2026-10-27 09:00:00'), null, null, $cache);
        $q     = ['bulan' => '2026-09', 'unit_satker' => 'sat_' . $this->satker];

        foreach ([$q, $q + ['search' => 'tetap'], $q + ['tampilan' => 'pegawai'], $q + ['per_page' => '1', 'page' => '2']] as $bentuk) {
            $this->assertSame($tanpaCache->daftar($admin, $bentuk), $svc->daftar($admin, $bentuk), json_encode($bentuk));
        }

        // Bukti hasil dipakai ulang: data berubah sesudah hasil tersimpan → versi cache tetap (sampai TTL), tanpa cache berubah.
        $this->hadir($tetap, '2026-09-02');
        $this->assertSame(2, $svc->daftar($admin, $q)['total']);
        $this->assertSame(3, $tanpaCache->daftar($admin, $q)['total']);
    }

    /**
     * CR-329: bulan lampau di-cache tanpa tanggal hari ini (hari berganti tetap memakai hasil yang sama) dan dibuang saat presensi
     * manual bulan itu disimpan (sesudah commit); bulan lain tidak ikut dibuang. Angka identik dengan tanpa cache.
     */
    public function testCr329BulanLampauDanPresensiManualMembuang(): void
    {
        config(\Config\Presensi::class)->akunPresensiManual = [4675];
        $a                                                  = $this->pegawaiRekap($this->satker, ['nama' => 'Lampau Satu']);
        $b                                                  = $this->pegawaiRekap($this->satker, ['nama' => 'Lampau Dua']);
        $this->hadir($a, '2026-09-01');
        $this->hadir($a, '2026-08-03');
        $admin = $this->adminRekap();
        $q     = ['bulan' => '2026-09', 'unit_satker' => 'sat_' . $this->satker];
        $qAgs  = ['bulan' => '2026-08', 'unit_satker' => 'sat_' . $this->satker];

        $cache = new CacheService(new \CodeIgniter\Test\Mock\MockCache(), '');
        \Config\Services::injectMock('cacheService', $cache);
        $hari1 = new RekapUangMakanService($this->db, self::jamRekap('2026-10-27 09:00:00'), null, null, $cache);
        $hari2 = new RekapUangMakanService($this->db, self::jamRekap('2026-10-28 09:00:00'), null, null, $cache);

        try {
            $this->assertSame($this->serviceUangMakan()->daftar($admin, $q), $hari1->daftar($admin, $q), 'identik dengan tanpa cache');
            $this->assertSame(1, $hari1->daftar($admin, $qAgs)['total']);

            // Data berubah lewat jalur mentah (tanpa buang) → hari berikutnya tetap memakai cache bulan lampau yang sama.
            $this->hadir($b, '2026-09-02');
            $this->hadir($b, '2026-08-04');
            $this->assertSame(1, $hari2->daftar($admin, $q)['total'], 'kunci bulan lampau tanpa tanggal hari ini');

            // Presensi manual September (sesudah commit) membuang September saja.
            $this->presensiManual('2026-10-28 09:00:00')->tambah($this->authAdminRekap(), ['nip' => $a, 'tgl' => '2026-09-03', 'jam_masuk' => '07:30', 'jam_pulang' => '16:30']);
            $this->assertSame($this->serviceUangMakan()->daftar($admin, $q), $hari2->daftar($admin, $q), 'September dihitung ulang');
            $this->assertSame(3, $hari2->daftar($admin, $q)['total'], 'hari dibayar: a 1+3, b 2');
            $this->assertSame(1, $hari2->daftar($admin, $qAgs)['total'], 'Agustus tidak ikut dibuang');
        } finally {
            config(\Config\Presensi::class)->akunPresensiManual = [4675, 4676];
        }
    }

    /**
     * CR-329 R1: persetujuan cuti/izin (tulis lewat model) dengan rentang bulan lampau membuang cache bulan yang dilalui
     * (rentang melintasi bulan → semua bulannya); bulan lain tetap; perubahan bulan berjalan tidak membuang bulan lampau.
     */
    public function testCr329R1CutiDanIzinBulanLampauMembuang(): void
    {
        $a = $this->pegawaiRekap($this->satker, ['nama' => 'Hook Satu']);
        $this->hadir($a, '2026-07-01');
        $this->hadir($a, '2026-08-03');
        $this->hadir($a, '2026-09-01');
        $admin = $this->adminRekap();
        $q     = fn (string $b): array => ['bulan' => $b, 'unit_satker' => 'sat_' . $this->satker];

        $cache = new CacheService(new \CodeIgniter\Test\Mock\MockCache(), '');
        \Config\Services::injectMock('cacheService', $cache);
        \CodeIgniter\I18n\Time::setTestNow('2026-10-27 09:00:00', 'Asia/Jakarta');
        $svc = new RekapUangMakanService($this->db, self::jamRekap('2026-10-27 09:00:00'), null, null, $cache);

        try {
            foreach (['2026-07', '2026-08', '2026-09'] as $b) {
                $this->assertSame(1, $svc->daftar($admin, $q($b))['total']);
            }

            // Data mentah bertambah di ketiga bulan (tanpa hook) → masih dari cache.
            foreach (['2026-07-02', '2026-08-04', '2026-09-02'] as $t) {
                $this->hadir($a, $t);
            }

            // Cuti Agustus–September disetujui lewat model → kedua bulan dibuang, Juli tetap.
            $this->cutiRekap($a, '2026-08-31', '2026-09-01');
            $idCuti = (int) $this->db->insertID();
            $this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $idCuti)->update(['status' => 0]);
            (new \App\Models\Layanan\RiwayatCutiModel($this->db))->update($idCuti, ['status' => 1]);

            foreach (['2026-08', '2026-09'] as $b) {
                $this->assertSame($this->serviceUangMakan()->daftar($admin, $q($b)), $svc->daftar($admin, $q($b)), "{$b} dihitung ulang");
            }

            $this->assertSame(1, $svc->daftar($admin, $q('2026-07'))['total'], 'Juli tidak ikut dibuang');

            // Izin Juli disetujui (model absen_ijin) → Juli dibuang.
            $this->konketRekap($a, '2026-07-02', 8);
            $idIzin = (int) $this->db->insertID();
            (new \App\Models\Kepegawaian\KonketModel($this->db))->update($idIzin, ['alasan' => 'Disetujui uji']);
            $this->assertSame($this->serviceUangMakan()->daftar($admin, $q('2026-07')), $svc->daftar($admin, $q('2026-07')));
        } finally {
            \CodeIgniter\I18n\Time::setTestNow();
        }
    }

    private function presensiManual(string $wib): \App\Libraries\Presensi\Kehadiran\PresensiManualService
    {
        return new \App\Libraries\Presensi\Kehadiran\PresensiManualService(null, null, static fn (): \DateTimeImmutable => new \DateTimeImmutable($wib, new \DateTimeZone('Asia/Jakarta')));
    }

    private function authAdminRekap(): \App\Libraries\Auth\AuthContext
    {
        $auth = new \App\Libraries\Auth\AuthContext();
        $auth->setClaims(['sub' => '4675', 'role' => Role::SUPER_ADMIN, 'nip' => null, 'id_satker' => null]);

        return $auth;
    }

    /**
     * CR-307: cari nama/NIP menyaring populasi; tampilan per pegawai (jumlah hari, urut nama, paging pegawai) + XLSX; IL ikut.
     */
    public function testCr307CariDanTampilanPerPegawai(): void
    {
        $a = $this->pegawaiRekap($this->satker, ['nama' => 'Zaki Uji']);
        $b = $this->pegawaiRekap($this->satker, ['nama' => 'Ani Uji']);
        $c = $this->pegawaiRekap($this->satker, ['nama' => 'Budi Tanpa Hadir']);
        $this->hadir($a, '2026-09-01');
        $this->hadir($b, '2026-09-01');
        $this->hadir($b, '2026-09-02');

        $svc   = $this->serviceUangMakan();
        $admin = $this->adminRekap();
        $dasar = ['bulan' => '2026-09', 'unit_satker' => 'sat_' . $this->satker];

        // Rincian harian (bawaan) kini membawa nama.
        $harian = $svc->daftar($admin, $dasar + ['search' => 'zaki']);
        $this->assertSame([['nip' => $a, 'nama' => 'Zaki Uji', 'tgl_absen' => '2026-09-01']], $harian['items']);
        $this->assertSame('harian', $harian['tampilan']);
        $this->assertSame(2, $svc->daftar($admin, $dasar + ['search' => $b])['total'], 'cari NIP');

        // Per pegawai: hanya yang ber-hari dibayar, urut nama, jumlah hari tidak berubah.
        $per = $svc->daftar($admin, $dasar + ['tampilan' => 'pegawai']);
        $this->assertSame(2, $per['total']);
        $this->assertSame([[$b, 'Ani Uji', 2], [$a, 'Zaki Uji', 1]], array_map(static fn (array $r): array => [$r['nip'], $r['nama'], $r['jumlah_hari']], $per['items']));
        $this->assertNotContains($c, array_column($per['items'], 'nip'));
        $hal2 = $svc->daftar($admin, $dasar + ['tampilan' => 'pegawai', 'per_page' => '1', 'page' => '2']);
        $this->assertSame([2, [$a]], [$hal2['total'], array_column($hal2['items'], 'nip')]);

        $berkas = $svc->xlsx($admin, $dasar + ['tampilan' => 'pegawai']);
        $isi    = $this->baca($berkas['isi']);
        $this->assertSame(['NIP', 'NAMA', 'SATUAN KERJA', 'JUMLAH HARI'], $isi[0]);
        $this->assertSame([$b, 'Ani Uji', '2'], [$isi[1][0], $isi[1][1], (string) $isi[1][3]]);
        // XLSX harian tetap dua kolom legacy.
        $this->assertSame(['NIP', 'TGL_ABSEN'], $this->baca($svc->xlsx($admin, $dasar)['isi'])[0]);

        foreach ([['tampilan' => 'bulanan'], ['search' => str_repeat('x', 101)]] as $salah) {
            try {
                $svc->daftar($admin, $dasar + $salah);
                $this->fail('harus 422: ' . json_encode($salah));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * CR-307: baris harian kini membawa `nama` (selalu teks tak kosong); asersi bentuk lama dibandingkan tanpa kunci itu.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    private function tanpaNama(array $items): array
    {
        return array_map(function (array $r): array {
            $this->assertIsString($r['nama'] ?? null);
            $this->assertNotSame('', $r['nama']);
            unset($r['nama']);

            return $r;
        }, $items);
    }

    /**
     * @return list<string>
     */
    private function tanggal(string $nip): array
    {
        $data = $this->serviceUangMakan()->daftar($this->adminRekap(), ['bulan' => '2026-09', 'unit_satker' => 'sat_' . $this->satker, 'per_page' => '100']);

        return array_column(array_filter($data['items'], static fn (array $b): bool => $b['nip'] === $nip), 'tgl_absen');
    }

    /**
     * @return list<list<mixed>>
     */
    private function baca(string $isi): array
    {
        $berkas = tempnam(sys_get_temp_dir(), 'rum');
        file_put_contents((string) $berkas, $isi);

        try {
            return IOFactory::load((string) $berkas)->getActiveSheet()->toArray(null, false, false, false);
        } finally {
            @unlink((string) $berkas);
        }
    }
}
