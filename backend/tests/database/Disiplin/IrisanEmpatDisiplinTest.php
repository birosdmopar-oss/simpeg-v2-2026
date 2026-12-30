<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Constants\Role;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use DateTimeImmutable;
use DateTimeZone;
use Tests\Support\AuthTestTrait;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;
use ZipArchive;

/**
 * MAKE-510 (irisan 4 BE, PRD §7.9): dashboard operasional/anonim, laporan anonim dan semester, validasi promosi/mutasi, Kasus
 * Berdampak Keuangan, Jejak Audit (AC-D09.1..AC-D09.13). Data kasus disusun langsung di tabel (fixture agregat), bukan lewat alur
 * tahap, supaya setiap aturan hitung dapat diuji terpisah.
 *
 * @internal
 */
final class IrisanEmpatDisiplinTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    private const URL = 'api/v1/disiplin/';

    protected $seed = MasterDataSeeder::class;

    private string $pic;

    private int $akunPic;

    private string $keuangan;

    private string $terlapor;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();

        $this->pic     = $this->buatPegawai(['id_jenis_pegawai' => 1]);
        $this->akunPic = $this->buatAkunUntuk($this->pic, Role::PEGAWAI);
        $this->db->table('dis_petugas')->insert(['id_pengguna' => $this->akunPic, 'peran' => 'pic', 'status' => 1]);
        $this->keuangan = $this->buatPegawai(['id_jenis_pegawai' => 1]);
        $this->db->table('dis_petugas')->insert(['id_pengguna' => $this->buatAkunUntuk($this->keuangan, Role::PEGAWAI), 'peran' => 'keuangan', 'status' => 1]);
        $this->terlapor = $this->buatPegawai(['nama' => 'Terlapor Statistik', 'id_jenis_pegawai' => 1]);
    }

    protected function tearDown(): void
    {
        $this->clearAuthState();
        parent::tearDown();
    }

    // -------------------------------------------------------------------- Dashboard P (AC-D09.1, 2, 9..12)

    public function testDashboardPicOperasionalAngkaAsliPolaTrenUpayaDanSaringanUnit(): void
    {
        $hariIni = $this->hariIni();
        $kemarin = $this->geser($hariIni, -1);

        $k1 = $this->kasus(['tahap' => 3, 'batas_tahap' => $kemarin, 'id_unit' => 10, 'terlapor_unit' => 'Unit Alfa']);
        $this->db->table('dis_verifikasi')->insert(['id_kasus' => $k1, 'pola_perkiraan' => 2]);
        $this->db->table('dis_pemeriksaan')->insert(['id_kasus' => $k1, 'pola_utama' => 0, 'pola_lainnya_uraian' => 'Uraian lain dari pemeriksaan']);
        $k2 = $this->kasus(['tahap' => 2, 'id_unit' => 10, 'terlapor_unit' => 'Unit Alfa']);
        $this->db->table('dis_verifikasi')->insert(['id_kasus' => $k2, 'pola_perkiraan' => 0, 'pola_lainnya_uraian' => 'Uraian dari perkiraan']);
        $k3 = $this->kasus(['tahap' => 6, 'batas_tahap' => $kemarin, 'id_unit' => 20, 'terlapor_unit' => 'Unit Beta']);
        $this->keputusan($k3, 'terbukti', 'sedang');
        $this->upaya($k3, null);
        $k4 = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai']);
        $this->keputusan($k4, 'terbukti', 'berat');
        $this->upaya($k4, 'tidak_diterima');
        $this->db->table('dis_penyampaian')->insert(['id_kasus' => $k4, 'fase' => 'selesai', 'tgl_efektif' => $this->geser($hariIni, -40)]);
        // CR-411: tepat periode = bulan efektif ≤ realisasi ≤ seharusnya, jadi periode fixture mengikuti bulan efektif.
        $bulanK4 = substr($this->geser($hariIni, -40), 0, 7);
        $this->db->table('dis_eksekusi')->insert(['id_kasus' => $k4, 'sdm_selesai_at' => gmdate('Y-m-d H:i:s'), 'periode_seharusnya' => $bulanK4, 'periode_realisasi' => $bulanK4, 'keuangan_selesai_at' => gmdate('Y-m-d H:i:s')]);
        $this->log($k4, 1, $hariIni, 0);
        $this->log($k4, 2, $hariIni, 0);
        $this->log($k4, 3, $hariIni, 1);
        $k5 = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai']);
        $this->keputusan($k5, 'terbukti', 'ringan');
        $this->upaya($k5, 'mencabut');
        $this->kasus(['tahap' => 2, 'keadaan' => 'tidak_dilanjutkan']);
        $k7 = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai']);
        $this->keputusan($k7, 'tidak_terbukti', null);
        $k8 = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai', 'dibatalkan' => 1]);
        $this->keputusan($k8, 'terbukti', 'ringan');
        $this->db->table('dis_koreksi')->insert(['id_kasus' => $k8, 'dasar' => 'Putusan uji', 'hasil' => 'batal', 'dibuat_oleh' => $this->akunPic]);
        $k9 = $this->kasus(['tahap' => 7]);
        $this->keputusan($k9, 'terbukti', 'ringan');
        $this->upaya($k9, 'memperingan');
        $this->db->table('dis_penyampaian')->insert(['id_kasus' => $k9, 'fase' => 'selesai', 'tgl_efektif' => $hariIni]);
        $this->db->table('dis_blokir')->insert(['id_kasus' => $k9, 'nip' => $this->terlapor, 'jenis' => 'promosi', 'mulai' => $hariIni, 'akhir' => $this->geser($hariIni, 300)]);

        $d = $this->data($this->sebagai($this->pic, 'dashboard'));

        $this->assertSame('operasional', $d['jenis']);
        $this->assertSame(['kode' => 'semua', 'label' => 'Semua periode', 'dari' => null, 'sampai' => null], $d['periode'], 'bawaan P = semua');
        $this->assertSame(9, $d['cakupan']);
        $this->assertSame(['teregistrasi' => 9, 'berjalan' => 4, 'selesai' => 4, 'tidak_dilanjutkan' => 1, 'lewat_tenggat' => 1], $d['kpi'], 'menunggu putusan tidak lewat (CR-266)');
        $this->assertSame([0, 1, 1, 0, 0, 1, 1, 0, 0], array_column($d['per_tahap'], 'jumlah'));
        $this->assertSame(['ringan' => 1, 'sedang' => 1, 'berat' => 1, 'sanksi_moral' => 0, 'tidak_terbukti' => 3, 'total' => 6], $d['jenis_keputusan'], 'dicabut/dibatalkan = tidak terbukti');
        $this->assertSame(['diajukan' => 4, 'menguatkan' => 0, 'mengubah' => 1, 'membatalkan' => 1, 'tidak_dapat_diterima' => 1, 'belum_diputus' => 1], $d['upaya_administratif'], 'AC-D09.12');
        $this->assertSame(['tahap_selesai' => 3, 'tepat_waktu' => 2, 'persen' => 67, 'median_hari_kerja' => 0, 'median_dari' => 6], $d['ketepatan_waktu'], 'PIC: angka asli walau penyebut < 5');
        $this->assertSame(['sdm_selesai' => 1, 'sdm_total' => 2, 'blokir_aktif' => 1, 'potongan_tepat' => 1, 'potongan_total' => 1, 'koreksi_pemulihan' => 1], $d['kepatuhan_eksekusi']);

        // AC-D09.10: pola utama Tahap 3, atau perkiraan Tahap 2; pola 0 = "Di luar Tabel 1" + uraian dari sumber yang sama.
        $pola = array_column($d['pola'], 'jumlah', 'kode');
        $this->assertCount(14, $d['pola']);
        $this->assertSame([2, 0], [$pola[0], $pola[2]]);
        $this->assertSame('Di luar Tabel 1', $d['pola'][13]['label']);
        $this->assertSame(['Uraian lain dari pemeriksaan', 'Uraian dari perkiraan'], $d['pola_lainnya_uraian']);

        // AC-D09.11: 6 bulan sampai bulan berjalan; masuk = bulan registrasi, diputus = bulan keputusan.
        $this->assertCount(6, $d['tren']);
        $this->assertSame(['bulan' => substr($hariIni, 0, 7), 'masuk' => 9, 'diputus' => 6], $d['tren'][5]);

        // AC-D09.2: tanpa kartu keadilan/konsistensi dan Pembelajaran Integritas.
        $json = (string) json_encode($d);
        $this->assertStringNotContainsString('keadilan', $json);
        $this->assertStringNotContainsString('konsisten', $json);

        // AC-D09.9: saringan unit (snapshot id_unit) hanya P.
        $this->assertSame([['id' => 10, 'nama' => 'Unit Alfa'], ['id' => 20, 'nama' => 'Unit Beta']], $d['pilihan_unit']);
        $u = $this->data($this->sebagai($this->pic, 'dashboard?unit=20'));
        $this->assertSame([1, ['id' => 20, 'nama' => 'Unit Beta']], [$u['cakupan'], $u['unit']]);
        $this->harapGalat($this->sebagai($this->pic, 'dashboard?unit=abc'), 422, 'unit');
    }

    // -------------------------------------------------------------------- Dashboard G/K anonim (AC-D09.1, AC-D09.8)

    public function testDashboardAnonimUntukPegawaiDanBiroKeuanganSemesterWibDan422(): void
    {
        // 30 Juni 23:59:59 WIB = Semester I; 1 Juli 00:00 WIB = Semester II (AC-D09.8).
        $this->kasus(['created_at' => '2025-06-30 16:59:59']);

        for ($i = 0; $i < 5; $i++) {
            $id = $this->kasus(['created_at' => '2025-06-30 17:00:00', 'tahap' => 9, 'keadaan' => 'selesai']);
            $this->keputusan($id, 'terbukti', 'ringan');
        }

        $this->assertSame(1, $this->data($this->sebagai($this->pic, 'dashboard?periode=semester-1-2025'))['cakupan']);
        $this->assertSame(5, $this->data($this->sebagai($this->pic, 'dashboard?periode=semester-2-2025'))['cakupan']);
        $this->assertSame(6, $this->data($this->sebagai($this->pic, 'dashboard?periode=tahun-2025'))['cakupan']);

        $pegawai = $this->buatPegawai(['id_jenis_pegawai' => 6]);
        $this->buatAkunUntuk($pegawai, Role::PPPK);

        foreach ([$pegawai, $this->keuangan] as $nip) {
            $d = $this->data($this->sebagai($nip, 'dashboard?periode=tahun-2025'));
            $this->assertSame(['jenis', 'periode', 'teregistrasi', 'selesai', 'keputusan_ditetapkan', 'keputusan_per_tingkat'], array_keys($d), 'AC-D09.1: DTO anonim terbatas');
            $this->assertSame(['anonim', '6', '5', '5'], [$d['jenis'], $d['teregistrasi'], $d['selesai'], $d['keputusan_ditetapkan']]);
            $this->assertSame(['ringan' => '5', 'sedang' => '<5', 'berat' => '<5', 'tidak_terbukti' => '<5'], $d['keputusan_per_tingkat'], 'FD-24: 0–4 → "<5"');

            $s1 = $this->data($this->sebagai($nip, 'dashboard?periode=semester-1-2025'));
            $this->assertSame('<5', $s1['teregistrasi']);

            $bawaan = $this->data($this->sebagai($nip, 'dashboard'));
            $this->assertSame('tahun-' . substr($this->hariIni(), 0, 4), $bawaan['periode']['kode'], 'bawaan G/K = tahun berjalan');

            $this->harapGalat($this->sebagai($nip, 'dashboard?periode=semua'), 422, 'periode');
            $this->harapGalat($this->sebagai($nip, 'dashboard?unit=10'), 422, 'unit');
            $this->harapGalat($this->sebagai($nip, 'dashboard?unit='), 422, 'unit');
        }

        $this->harapGalat($this->sebagai($this->pic, 'dashboard?periode=tahun-1999'), 422, 'periode');
        $this->harapGalat($this->sebagai($this->pic, 'dashboard?periode=kuartal-1-2025'), 422, 'periode');
    }

    // -------------------------------------------------------------------- Laporan anonim (SK F.6; AC-D09.4, AC-D09.7)

    public function testLaporanAnonimPratinjauUnduhXlsxPdfTerauditDanHanyaPic(): void
    {
        $tahun = substr($this->hariIni(), 0, 4);

        for ($i = 0; $i < 6; $i++) {
            $this->kasus();
        }

        $lap = $this->data($this->sebagai($this->pic, 'laporan-anonim'));
        $this->assertSame('tahun-' . $tahun, $lap['periode']['kode']);
        $this->assertSame(['teregistrasi', 'selesai', 'keputusan_per_tingkat', 'tepat_waktu', 'median_keputusan', 'upaya_diajukan'], array_column($lap['indikator'], 'kode'));
        $this->assertSame(['6', '<5', '<5 / <5 / <5 / <5', '—', '—', '<5'], array_column($lap['indikator'], 'nilai'));
        $this->assertSame(0, $this->jumlahAudit('dis_laporan_unduh'), 'pratinjau tidak diaudit');

        $xlsx = $this->sebagai($this->pic, 'laporan-anonim?format=xlsx');
        $xlsx->assertStatus(200);
        $this->assertStringContainsString('spreadsheetml', $xlsx->response()->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('attachment', $xlsx->response()->getHeaderLine('Content-Disposition'));
        $sheet = $this->sheetXlsx((string) $xlsx->response()->getBody());
        $this->assertStringContainsString('Kasus teregistrasi', $sheet);
        $this->assertStringNotContainsString('<f>', $sheet, 'AC-D09.4: tidak ada rumus');
        $this->assertStringContainsString('t="inlineStr"', $sheet);

        $pdf = $this->sebagai($this->pic, 'laporan-anonim?format=pdf&periode=semua');
        $pdf->assertStatus(200);
        $this->assertStringStartsWith('%PDF', (string) $pdf->response()->getBody());
        $this->assertSame(2, $this->jumlahAudit('dis_laporan_unduh'), 'AC-D09.7: unduhan diaudit');

        $this->harapGalat($this->sebagai($this->pic, 'laporan-anonim?format=csv'), 422, 'format');
        $this->harapGalat($this->sebagai($this->keuangan, 'laporan-anonim'), 403, null, 'bukan_petugas_aktif');
    }

    // -------------------------------------------------------------------- Asumsi 2, 5, 6 MAKE-510 (keputusan Sahisnu 28-12-2026)

    public function testBerandaDanDashboardAnonimCakupanSamaSemuaJalur(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $id = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai']);
            $this->keputusan($id, 'terbukti', 'ringan');
        }

        $etik = $this->kasus(['jalur' => 'kode_etik', 'tahap' => 9, 'keadaan' => 'selesai']);
        $this->keputusan($etik, 'terbukti', 'ringan');
        $this->kasus(['jalur' => 'kode_etik']);

        $pegawai = $this->buatPegawai(['id_jenis_pegawai' => 1]);
        $this->buatAkunUntuk($pegawai, Role::PEGAWAI);

        $dash    = $this->data($this->sebagai($pegawai, 'dashboard'));
        $beranda = $this->data($this->sebagai($pegawai, 'saya/beranda'))['statistik'];
        $this->assertSame(['6', '5', '5'], [$dash['teregistrasi'], $dash['selesai'], $dash['keputusan_ditetapkan']], 'kode etik ikut dihitung');
        $this->assertSame(
            [$dash['teregistrasi'], $dash['selesai'], $dash['keputusan_ditetapkan']],
            [$beranda['teregistrasi'], $beranda['selesai'], $beranda['keputusan_ditetapkan']],
            'Beranda = dashboard anonim tahun berjalan (asumsi 2)',
        );
        $this->assertSame((int) substr($this->hariIni(), 0, 4), $beranda['tahun']);
    }

    public function testKepatuhanEksekusiSdmHanyaKasusYangWajibTahap7(): void
    {
        $hariIni = $this->hariIni();
        $wajib   = function (array $kolom, string $hasil, ?string $putusan, bool $selesai) use ($hariIni): void {
            $id = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai'] + $kolom);
            $this->keputusan($id, $hasil, $hasil === 'terbukti' ? 'sedang' : null);

            if ($putusan !== null) {
                $this->upaya($id, $putusan);
            }

            $this->db->table('dis_penyampaian')->insert(['id_kasus' => $id, 'fase' => 'selesai', 'tgl_efektif' => $this->geser($hariIni, -20)]);
            $this->db->table('dis_eksekusi')->insert(['id_kasus' => $id, 'sdm_selesai_at' => $selesai ? gmdate('Y-m-d H:i:s') : null]);
        };

        $wajib([], 'terbukti', null, true);
        $wajib([], 'terbukti', 'memperingan', false);
        $wajib([], 'tidak_terbukti', null, true);
        $wajib([], 'terbukti', 'mencabut', true);
        $wajib([], 'terbukti', 'membatalkan', false);
        $wajib(['dibatalkan' => 1], 'terbukti', null, true);

        $k = $this->data($this->sebagai($this->pic, 'dashboard'))['kepatuhan_eksekusi'];
        $this->assertSame([1, 2], [$k['sdm_selesai'], $k['sdm_total']], 'penyebut tanpa tidak terbukti, dicabut/dibatalkan upaya, dan koreksi batal (asumsi 5)');
    }

    public function testLaporanAnonimPersenDanMedianStripBilaKurangDariLima(): void
    {
        $hariIni = $this->hariIni();
        $tambah  = function () use ($hariIni): void {
            $id = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai']);
            $this->keputusan($id, 'terbukti', 'ringan');
            $this->log($id, 2, $hariIni, 0);
        };

        for ($i = 0; $i < 4; $i++) {
            $tambah();
        }

        $nilai = fn (): array => array_column($this->data($this->sebagai($this->pic, 'laporan-anonim'))['indikator'], 'nilai', 'kode');
        $n     = $nilai();
        $this->assertSame(['—', '—'], [$n['tepat_waktu'], $n['median_keputusan']], 'penyebut/jumlah < 5 → "—" (asumsi 6)');

        $pic = $this->data($this->sebagai($this->pic, 'dashboard'))['ketepatan_waktu'];
        $this->assertSame([4, 100, 0, 4], [$pic['tahap_selesai'], $pic['persen'], $pic['median_hari_kerja'], $pic['median_dari']], 'PIC tetap angka asli');

        $tambah();
        $n = $nilai();
        $this->assertSame(['100%', '0 hari kerja'], [$n['tepat_waktu'], $n['median_keputusan']], '≥ 5 → angka tampil');

        $sheet = $this->sheetXlsx((string) $this->sebagai($this->pic, 'laporan-anonim?format=xlsx')->response()->getBody());
        $this->assertStringContainsString('persen dan median yang dihitung dari kurang dari 5 ditampilkan', $sheet);
    }

    // -------------------------------------------------------------------- Laporan semester (AC-D09.3)

    public function testLaporanSemesterMemisahPeriodeMenurutAturanTanggal(): void
    {
        $s1 = $this->kasus(['created_at' => '2025-03-01 03:00:00', 'sumber' => 1, 'itikad_buruk' => 1, 'tahap' => 9, 'keadaan' => 'selesai']);
        $this->keputusan($s1, 'terbukti', 'ringan');
        $this->db->table('dis_penyampaian')->insert(['id_kasus' => $s1, 'fase' => 'selesai', 'tgl_efektif' => '2025-05-10']);
        $this->db->table('dis_eksekusi')->insert(['id_kasus' => $s1, 'sdm_selesai_at' => '2025-05-12 03:00:00']);
        $this->db->table('dis_penutupan')->insert(['id_kasus' => $s1, 'cek_riwayat' => 1, 'cek_keuangan' => 1, 'cek_dokumen' => 1, 'cek_blokir' => 1, 'ditutup_at' => '2025-06-01 03:00:00']);
        $this->log($s1, 1, '2025-03-05', 0);
        $this->log($s1, 2, '2025-08-01', 1);
        $this->kasus(['created_at' => '2025-04-01 03:00:00', 'sumber' => 3]);
        $this->kasus(['created_at' => '2025-09-01 03:00:00', 'sumber' => 3, 'itikad_buruk' => 1]);

        $lap = $this->data($this->sebagai($this->pic, 'laporan-semester?semester=1&tahun=2025'));
        $this->assertSame([1, 2025, '2025-01-01', '2025-06-30'], [$lap['semester'], $lap['tahun'], $lap['dari'], $lap['sampai']]);
        $i = array_column($lap['indikator'], null, 'kode');
        $this->assertCount(11, $lap['indikator']);
        $this->assertSame(['teregistrasi' => 2, 'berjalan' => 1], $i['teregistrasi_berjalan']['data'], 'kasus di luar semester tidak dihitung');
        $this->assertSame([['kode' => 1, 'label' => 'Kanal pelaporan pelanggaran (WBS Kemenpar)', 'jumlah' => 1], ['kode' => 3, 'label' => 'Laporan atasan', 'jumlah' => 1]], $i['laporan_per_sumber']['rincian']);
        $this->assertSame(['tepat' => 1, 'selesai' => 1, 'persen' => 100], $i['ketepatan_waktu']['data'], 'log tahap menurut tanggal selesai');
        $this->assertSame(['selesai' => 1, 'total' => 1], $i['pelaksanaan_sdm']['data'], 'eksekusi menurut tanggal efektif');
        $this->assertSame(['lengkap' => 1, 'selesai' => 1], $i['rekonsiliasi']['data']);
        $this->assertSame(['jumlah' => 1], $i['itikad_buruk']['data']);
        $this->assertNull($i['penugasan_berisiko']['nilai']);
        $this->assertNotNull($i['penugasan_berisiko']['catatan']);

        $s2 = array_column($this->data($this->sebagai($this->pic, 'laporan-semester?semester=2&tahun=2025'))['indikator'], null, 'kode');
        $this->assertSame(['teregistrasi' => 1, 'berjalan' => 1], $s2['teregistrasi_berjalan']['data']);
        $this->assertSame(['tepat' => 0, 'selesai' => 1, 'persen' => 0], $s2['ketepatan_waktu']['data']);

        $berkas = $this->sebagai($this->pic, 'laporan-semester/xlsx?semester=1&tahun=2025');
        $berkas->assertStatus(200);
        $this->assertStringContainsString('Ketepatan waktu penanganan setiap tahap', $this->sheetXlsx((string) $berkas->response()->getBody()));
        $this->assertSame(1, $this->jumlahAudit('dis_laporan_unduh'));
        $this->harapGalat($this->sebagai($this->pic, 'laporan-semester/csv?semester=1&tahun=2025'), 422, 'format');
        $this->harapGalat($this->sebagai($this->pic, 'laporan-semester?semester=3&tahun=2025'), 422, 'semester');
        $this->harapGalat($this->sebagai($this->pic, 'laporan-semester?semester=1&tahun=1999'), 422, 'tahun');
    }

    // -------------------------------------------------------------------- Validasi promosi/mutasi (AC-D09.5)

    public function testValidasiBlokirPromosiAktifDanBerakhirKemarinSertaCatatHasil(): void
    {
        $hariIni = $this->hariIni();
        $aktif   = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai']);
        $this->keputusan($aktif, 'terbukti', 'berat', false, 12);
        $this->db->table('dis_penyampaian')->insert(['id_kasus' => $aktif, 'fase' => 'selesai', 'tgl_efektif' => $this->geser($hariIni, -10), 'tgl_akhir' => $hariIni]);
        $this->db->table('dis_blokir')->insert(['id_kasus' => $aktif, 'nip' => $this->terlapor, 'jenis' => 'promosi', 'mulai' => $this->geser($hariIni, -10), 'akhir' => $hariIni]);

        $lain = $this->buatPegawai(['nama' => 'Pegawai Blokir Berakhir', 'id_jenis_pegawai' => 1]);
        $lalu = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai', 'nip_terlapor' => $lain]);
        $this->keputusan($lalu, 'terbukti', 'berat', false, 12);
        $this->db->table('dis_penyampaian')->insert(['id_kasus' => $lalu, 'fase' => 'selesai', 'tgl_efektif' => $this->geser($hariIni, -30), 'tgl_akhir' => $this->geser($hariIni, -1)]);
        $this->db->table('dis_blokir')->insert(['id_kasus' => $lalu, 'nip' => $lain, 'jenis' => 'promosi', 'mulai' => $this->geser($hariIni, -30), 'akhir' => $this->geser($hariIni, -1)]);

        $v = $this->data($this->sebagai($this->pic, 'validasi?nip=' . $this->terlapor . '&jenis=promosi'));
        $this->assertSame('tidak_dapat_diproses', $v['hasil']);
        $this->assertSame(['diblokir', 'data_belum_tersedia', 'kebijakan_internal'], array_column($v['butir'], 'status'), 'K-13 = C tidak memblokir');
        $this->assertSame([$this->nomor($aktif)], array_column($v['butir'][0]['rincian'], 'nomor_kasus'));
        $this->assertStringContainsString('belum dapat diproses', (string) $v['pemberitahuan']);
        $this->assertSame('tidak_dapat_diproses', $this->data($this->sebagai($this->pic, 'validasi?nip=' . $this->terlapor . '&jenis=mutasi'))['hasil'], 'SK E.2.b: mutasi juga diblokir');

        // Asumsi 7b MAKE-510 (diubah Sahisnu 28-12-2026): penugasan berisiko = peringatan (SK D.2), tetap dapat diproses dengan catatan PIC.
        $pb = $this->data($this->sebagai($this->pic, 'validasi?nip=' . $this->terlapor . '&jenis=penugasan_berisiko'));
        $this->assertSame(['dapat_diproses_dengan_catatan', 'peringatan', 'SK D.2', null], [$pb['hasil'], $pb['butir'][0]['status'], $pb['butir'][0]['dasar'], $pb['pemberitahuan']]);
        $this->assertSame([$this->nomor($aktif)], array_column($pb['butir'][0]['rincian'], 'nomor_kasus'));
        $this->assertCount(1, $pb['peringatan']);
        $this->assertStringContainsString('usulan tetap dapat diproses dengan catatan PIC', $pb['peringatan'][0]);
        $this->assertSame([], $v['peringatan'], 'promosi diblokir: bukan peringatan');

        $ok = $this->data($this->sebagai($this->pic, 'validasi?nip=' . $lain . '&jenis=mutasi'));
        $this->assertSame(['dapat_diproses', 'tidak_ada', null, []], [$ok['hasil'], $ok['butir'][0]['status'], $ok['pemberitahuan'], $ok['peringatan']], 'AC-D09.5: berakhir kemarin');
        $this->assertSame('dapat_diproses', $this->data($this->sebagai($this->pic, 'validasi?nip=' . $lain . '&jenis=penugasan_berisiko'))['hasil']);

        $res = $this->sebagai($this->pic, 'validasi', 'post', ['nip' => $this->terlapor, 'jenis' => 'promosi', 'hasil' => 'memenuhi']);
        $res->assertStatus(201);
        $catat = $this->data($res);
        $this->assertSame(['promosi', 'tidak_memenuhi'], [$catat['jenis'], $catat['hasil']], 'dihitung ulang di server');
        $baris = $this->db->table('dis_validasi')->where('id_validasi', $catat['id'])->get()->getRowArray();
        $this->assertSame([$this->terlapor, 'tidak_memenuhi', $this->akunPic], [$baris['nip'], $baris['hasil'], (int) $baris['dicatat_oleh']]);
        $this->assertSame(1, $this->jumlahAudit('dis_validasi'));

        // DBV-510: hasil penugasan berisiko dapat dicatat; peringatan → `memenuhi` + alasan (asumsi 13 MAKE-510).
        $pb = $this->sebagai($this->pic, 'validasi', 'post', ['nip' => $this->terlapor, 'jenis' => 'penugasan_berisiko']);
        $pb->assertStatus(201);
        $pbData = $this->data($pb);
        $this->assertSame(['penugasan_berisiko', 'memenuhi', 'dapat_diproses_dengan_catatan'], [$pbData['jenis'], $pbData['hasil'], $pbData['validasi']['hasil']]);
        $this->assertStringStartsWith('Peringatan: sedang menjalani hukuman disiplin (', (string) $pbData['alasan'], 'asumsi 13 MAKE-510: awalan "Peringatan: "');
        $this->assertStringContainsString($this->nomor($aktif), (string) $pbData['alasan']);
        $this->assertSame($pbData['alasan'], $this->db->table('dis_validasi')->where('id_validasi', $pbData['id'])->get()->getRow('alasan'));
        $this->assertStringStartsWith('Sedang menjalani', (string) $catat['alasan'], 'promosi diblokir: alasan tanpa awalan peringatan');
        $this->assertSame('penugasan_berisiko', $this->db->table('dis_validasi')->where('id_validasi', $pbData['id'])->get()->getRow('jenis_usulan'));
        $bersih = $this->data($this->sebagai($this->pic, 'validasi', 'post', ['nip' => $lain, 'jenis' => 'penugasan_berisiko']));
        $this->assertSame(['memenuhi', null], [$bersih['hasil'], $bersih['alasan']]);
        $this->assertSame(3, $this->jumlahAudit('dis_validasi'));
        $this->harapGalat($this->sebagai($this->pic, 'validasi?nip=' . $lain . '&jenis=kenaikan'), 422, 'jenis');
        $this->harapGalat($this->sebagai($this->pic, 'validasi?nip=12ab&jenis=promosi'), 422, 'nip');
        $this->harapGalat($this->sebagai($this->pic, 'validasi?nip=999999999999999999&jenis=promosi'), 404, null);
        $this->harapGalat($this->sebagai($this->keuangan, 'validasi?nip=' . $lain . '&jenis=promosi'), 403, null, 'bukan_petugas_aktif');
    }

    /**
     * CR-408 (asumsi 12 MAKE-510 diubah Sahisnu 28-12-2026): peringatan penugasan berisiko untuk setiap hukuman yang masanya sedang
     * berjalan (efektif ≤ hari ini ≤ akhir), tidak bergantung pada blokir promosi; hukuman tanpa masa, masa yang berakhir kemarin, kasus
     * dibatalkan lewat koreksi, dan putusan mencabut tidak memunculkan peringatan; promosi/mutasi tetap hanya blokir promosi (SK E.2.b).
     */
    public function testPenugasanBerisikoPeringatanUntukSetiapHukumanYangMasanyaBerjalan(): void
    {
        $hariIni = $this->hariIni();
        $hukuman = function (string $nip, ?string $tingkat, ?int $masa, string $efektif, ?string $akhir, array $kasus = []): int {
            $id = $this->kasus(array_merge(['tahap' => 9, 'keadaan' => 'selesai', 'nip_terlapor' => $nip], $kasus));
            $this->keputusan($id, 'terbukti', $tingkat, false, $masa);
            $this->db->table('dis_penyampaian')->insert(['id_kasus' => $id, 'fase' => 'selesai', 'tgl_efektif' => $efektif, 'tgl_akhir' => $akhir]);

            return $id;
        };
        $periksa = fn (string $nip, string $jenis): array => $this->data($this->sebagai($this->pic, 'validasi?nip=' . $nip . '&jenis=' . $jenis));

        // Hukuman sedang yang masanya berjalan, hanya blokir KGB/pangkat (tanpa blokir promosi) → peringatan; promosi/mutasi tetap dapat diproses.
        $sedang  = $this->buatPegawai(['nama' => 'Pegawai Hukuman Sedang', 'id_jenis_pegawai' => 1]);
        $kSedang = $hukuman($sedang, 'sedang', 12, $this->geser($hariIni, -5), $this->geser($hariIni, 360));
        $this->db->table('dis_blokir')->insert(['id_kasus' => $kSedang, 'nip' => $sedang, 'jenis' => 'kgb_pangkat', 'mulai' => $this->geser($hariIni, -5), 'akhir' => $this->geser($hariIni, 360)]);
        $pb = $periksa($sedang, 'penugasan_berisiko');
        $this->assertSame(['dapat_diproses_dengan_catatan', 'peringatan', 'SK D.2'], [$pb['hasil'], $pb['butir'][0]['status'], $pb['butir'][0]['dasar']]);
        $this->assertSame([$this->nomor($kSedang)], array_column($pb['butir'][0]['rincian'], 'nomor_kasus'));
        $this->assertSame([$this->geser($hariIni, 360)], array_column($pb['butir'][0]['rincian'], 'akhir'));
        $this->assertCount(1, $pb['peringatan']);
        foreach (['promosi', 'mutasi'] as $jenis) {
            $this->assertSame(['dapat_diproses', 'tidak_ada', []], [$periksa($sedang, $jenis)['hasil'], $periksa($sedang, $jenis)['butir'][0]['status'], $periksa($sedang, $jenis)['peringatan']], $jenis . ': hanya blokir promosi (SK E.2.b)');
        }

        // Hari terakhir masa (akhir = hari ini) masih berjalan; mulai hari ini juga berjalan.
        $batas = $this->buatPegawai(['nama' => 'Pegawai Batas Masa', 'id_jenis_pegawai' => 1]);
        $hukuman($batas, 'sedang', 12, $hariIni, $this->geser($hariIni, 365));
        $this->assertSame('dapat_diproses_dengan_catatan', $periksa($batas, 'penugasan_berisiko')['hasil'], 'efektif = hari ini');

        // Teguran (tanpa masa, tgl_akhir NULL) → tanpa peringatan.
        $teguran = $this->buatPegawai(['nama' => 'Pegawai Teguran', 'id_jenis_pegawai' => 1]);
        $hukuman($teguran, 'ringan', null, $this->geser($hariIni, -3), null);
        $this->assertSame(['dapat_diproses', 'tidak_ada', []], [$periksa($teguran, 'penugasan_berisiko')['hasil'], $periksa($teguran, 'penugasan_berisiko')['butir'][0]['status'], $periksa($teguran, 'penugasan_berisiko')['peringatan']]);

        // Masa berakhir kemarin, efektif besok, kasus dibatalkan lewat koreksi, putusan mencabut → tanpa peringatan.
        $selesai = $this->buatPegawai(['nama' => 'Pegawai Masa Berakhir', 'id_jenis_pegawai' => 1]);
        $hukuman($selesai, 'sedang', 12, $this->geser($hariIni, -366), $this->geser($hariIni, -1));
        $hukuman($selesai, 'sedang', 12, $this->geser($hariIni, 1), $this->geser($hariIni, 366));
        $hukuman($selesai, 'berat', 12, $this->geser($hariIni, -5), $this->geser($hariIni, 360), ['dibatalkan' => 1]);
        $dicabut = $hukuman($selesai, 'berat', 12, $this->geser($hariIni, -5), $this->geser($hariIni, 360));
        $this->upaya($dicabut, 'mencabut');
        $this->assertSame('dapat_diproses', $periksa($selesai, 'penugasan_berisiko')['hasil']);

        // Putusan lain (memperkuat) tetap dihitung.
        $kuat = $this->buatPegawai(['nama' => 'Pegawai Putusan Memperkuat', 'id_jenis_pegawai' => 1]);
        $this->upaya($hukuman($kuat, 'sedang', 12, $this->geser($hariIni, -5), $this->geser($hariIni, 360)), 'memperkuat');
        $this->assertSame('dapat_diproses_dengan_catatan', $periksa($kuat, 'penugasan_berisiko')['hasil']);

        // POST: alasan berawalan "Peringatan: " (asumsi 13 MAKE-510); tanpa peringatan → alasan NULL.
        $catat = $this->data($this->sebagai($this->pic, 'validasi', 'post', ['nip' => $sedang, 'jenis' => 'penugasan_berisiko']));
        $this->assertSame('memenuhi', $catat['hasil']);
        $this->assertSame('Peringatan: sedang menjalani hukuman disiplin (' . $this->nomor($kSedang) . ').', $catat['alasan']);
        $this->assertSame([null, 'memenuhi'], [$this->data($this->sebagai($this->pic, 'validasi', 'post', ['nip' => $teguran, 'jenis' => 'penugasan_berisiko']))['alasan'], 'memenuhi']);
    }

    /**
     * Susulan CR-408 (CR-409, keputusan Sahisnu 28-12-2026; PP 79/2021 Ps 28): hukuman pemberhentian yang sudah ditetapkan tetapi belum
     * final tetap memunculkan peringatan penugasan berisiko; sesudah final tanpa peringatan.
     */
    public function testPenugasanBerisikoPemberhentianBelumFinal(): void
    {
        $hariIni = $this->hariIni();
        $periksa = fn (string $nip): array => $this->data($this->sebagai($this->pic, 'validasi?nip=' . $nip . '&jenis=penugasan_berisiko'));
        $henti   = function (string $nip, array $py, array $kasus = []): int {
            $id = $this->kasus(array_merge(['tahap' => 6, 'nip_terlapor' => $nip], $kasus));
            $this->keputusan($id, 'terbukti', 'berat', false, 0);
            $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['hk_pemberhentian' => 1, 'diputus_at' => gmdate('Y-m-d H:i:s')]);
            $this->db->table('dis_penyampaian')->insert(['id_kasus' => $id] + $py);

            return $id;
        };

        // Belum disampaikan (fase ba) → peringatan, dengan catatan belum final.
        $ba  = $this->buatPegawai(['nama' => 'Pegawai Henti Belum Disampaikan', 'id_jenis_pegawai' => 1]);
        $kBa = $henti($ba, ['fase' => 'ba']);
        $r   = $periksa($ba);
        $this->assertSame(['dapat_diproses_dengan_catatan', 'peringatan'], [$r['hasil'], $r['butir'][0]['status']]);
        $this->assertSame([['nomor_kasus' => $this->nomor($kBa), 'hukuman' => 'Hukuman berat', 'akhir' => null, 'belum_final' => true]], $r['butir'][0]['rincian']);
        $this->assertStringContainsString('belum final', $r['peringatan'][0]);

        // Masih dalam masa upaya tanpa pengajuan → peringatan; masa lewat tanpa pengajuan → final, tanpa peringatan.
        $masa = $this->buatPegawai(['nama' => 'Pegawai Henti Masa Upaya', 'id_jenis_pegawai' => 1]);
        $henti($masa, ['fase' => 'masa', 'tgl_diterima' => $this->geser($hariIni, -3), 'batas_upaya' => $hariIni]);
        $this->assertSame('dapat_diproses_dengan_catatan', $periksa($masa)['hasil'], 'batas upaya = hari ini');
        $lewat = $this->buatPegawai(['nama' => 'Pegawai Henti Masa Lewat', 'id_jenis_pegawai' => 1]);
        $henti($lewat, ['fase' => 'masa', 'tgl_diterima' => $this->geser($hariIni, -30), 'batas_upaya' => $this->geser($hariIni, -1)]);
        $this->assertSame('dapat_diproses', $periksa($lewat)['hasil'], 'masa lewat tanpa pengajuan = final');

        // Banding diajukan dan belum diputus → peringatan; sudah diputus (memperkuat atau membatalkan) → tanpa peringatan.
        $banding = $this->buatPegawai(['nama' => 'Pegawai Henti Banding', 'id_jenis_pegawai' => 1]);
        $this->upaya($henti($banding, ['fase' => 'masa', 'tgl_diterima' => $this->geser($hariIni, -30), 'batas_upaya' => $this->geser($hariIni, -16)]), null);
        $this->assertSame('dapat_diproses_dengan_catatan', $periksa($banding)['hasil'], 'banding belum diputus');
        $diputus = $this->buatPegawai(['nama' => 'Pegawai Henti Banding Diputus', 'id_jenis_pegawai' => 1]);
        $this->upaya($henti($diputus, ['fase' => 'masa', 'tgl_diterima' => $this->geser($hariIni, -30), 'batas_upaya' => $this->geser($hariIni, -16)]), 'memperkuat');
        $this->upaya($henti($diputus, ['fase' => 'masa', 'tgl_diterima' => $this->geser($hariIni, -30), 'batas_upaya' => $this->geser($hariIni, -16)]), 'membatalkan');
        $this->assertSame('dapat_diproses', $periksa($diputus)['hasil'], 'banding diputus = final');

        // Sudah final (tanggal efektif ditetapkan) dan kasus dibatalkan lewat koreksi → tanpa peringatan; promosi/mutasi tidak berubah.
        $final = $this->buatPegawai(['nama' => 'Pegawai Henti Final', 'id_jenis_pegawai' => 1]);
        $henti($final, ['fase' => 'selesai', 'tgl_diterima' => $this->geser($hariIni, -40), 'batas_upaya' => $this->geser($hariIni, -26), 'tgl_efektif' => $this->geser($hariIni, -10)], ['tahap' => 9, 'keadaan' => 'selesai']);
        $henti($final, ['fase' => 'ba'], ['dibatalkan' => 1]);
        $this->assertSame('dapat_diproses', $periksa($final)['hasil']);
        $this->assertSame('dapat_diproses', $this->data($this->sebagai($this->pic, 'validasi?nip=' . $ba . '&jenis=promosi'))['hasil'], 'promosi: hanya blokir promosi');
    }

    // -------------------------------------------------------------------- Kasus Berdampak Keuangan (AC-D09.13)

    public function testKeuanganStatusKpiUrutanDanHanyaBiroKeuangan(): void
    {
        $hariIni = $this->hariIni();
        $bulan   = substr($hariIni, 0, 7);
        $selesai = gmdate('Y-m-d H:i:s');

        $a = $this->kasus(['tahap' => 6]);
        $this->keputusan($a, 'terbukti', 'sedang', true, 6);
        $b = $this->kasus(['tahap' => 8]);
        $this->keputusan($b, 'terbukti', 'sedang', true, 6);
        $this->db->table('dis_penyampaian')->insert(['id_kasus' => $b, 'fase' => 'selesai', 'tgl_efektif' => $hariIni]);
        $this->db->table('dis_eksekusi')->insert(['id_kasus' => $b, 'periode_seharusnya' => $bulan]);
        $c = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai']);
        $this->keputusan($c, 'terbukti', 'sedang', true, 1);
        $this->db->table('dis_penyampaian')->insert(['id_kasus' => $c, 'fase' => 'selesai', 'tgl_efektif' => $hariIni]);
        $this->db->table('dis_eksekusi')->insert(['id_kasus' => $c, 'periode_seharusnya' => $bulan, 'periode_realisasi' => $bulan, 'keuangan_selesai_at' => $selesai]);
        $d = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai']);
        $this->keputusan($d, 'terbukti', 'sedang', true, 3);
        $this->db->table('dis_penyampaian')->insert(['id_kasus' => $d, 'fase' => 'selesai', 'tgl_efektif' => '2024-01-05']);
        $this->db->table('dis_eksekusi')->insert(['id_kasus' => $d, 'periode_seharusnya' => '2024-01', 'periode_realisasi' => '2024-02', 'keuangan_selesai_at' => $selesai]);
        $e = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai']);
        $this->keputusan($e, 'terbukti', 'berat', true, 0);
        $this->db->table('dis_penyampaian')->insert(['id_kasus' => $e, 'fase' => 'selesai', 'tgl_efektif' => '2024-01-05']);
        $f = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai', 'dibatalkan' => 1]);
        $this->keputusan($f, 'terbukti', 'sedang', true, 6);
        $luar1 = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai']);
        $this->keputusan($luar1, 'terbukti', 'ringan', false, 0);
        $luar2 = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai']);
        $this->keputusan($luar2, 'tidak_terbukti', null, true, 0);

        $res = $this->data($this->sebagai($this->keuangan, 'keuangan'));
        $this->assertSame(['perlu_tindak_lanjut' => 1, 'potongan_berjalan' => 1, 'menunggu_tanggal_efektif' => 1, 'tepat_periode' => ['tepat' => 1, 'total' => 2]], $res['kpi']);
        $this->assertSame(6, $res['total']);
        $status = array_column($res['items'], 'status', 'id');
        $this->assertSame(
            ['menunggu_tanggal_efektif', 'perlu_tindak_lanjut', 'potongan_berjalan', 'selesai', 'gaji_dihentikan', 'dibatalkan'],
            [$status[$a], $status[$b], $status[$c], $status[$d], $status[$e], $status[$f]],
        );
        $this->assertSame($b, $res['items'][0]['id'], 'perlu tindak lanjut paling atas');
        $item = array_column($res['items'], null, 'id');
        $this->assertNull($item[$a]['periode']);
        $this->assertSame(['mulai' => '2024-01', 'akhir' => null, 'seterusnya' => true], $item[$e]['periode'], 'tanpa eksekusi: dari tanggal efektif + P09');
        $this->assertSame(['mulai' => '2024-01', 'akhir' => '2024-03', 'seterusnya' => false], $item[$d]['periode']);
        $this->assertSame(['mulai' => $bulan, 'akhir' => $bulan, 'seterusnya' => false], $item[$c]['periode'], 'akhir = bulan berjalan → berjalan');
        $json = (string) json_encode($res);

        foreach (['pelapor', 'uraian', 'pelanggaran', 'pejabat'] as $kunci) {
            $this->assertStringNotContainsString('"' . $kunci, $json, "FD-06: tanpa {$kunci}");
        }

        $this->harapGalat($this->sebagai($this->pic, 'keuangan'), 403, null, 'bukan_petugas_aktif');
    }

    /**
     * CR-410 (butir B): istilah status Biro Keuangan dari atribut jenis — persen tunkin > 0 → potongan; bermasa tanpa persen →
     * penyesuaian; KPI `potongan_berjalan` ("Potongan/penyesuaian berjalan") menghitung keduanya.
     */
    public function testCr410StatusPenyesuaianBerjalanDanKpiGabungan(): void
    {
        $hariIni = $this->hariIni();
        $bulan   = substr($hariIni, 0, 7);
        $buat    = function (bool $persen, int $masa) use ($hariIni, $bulan): int {
            $id = $this->kasus(['tahap' => 9, 'keadaan' => 'selesai']);
            $this->keputusan($id, 'terbukti', 'berat', true, $masa);
            $this->db->table('dis_keputusan')->where('id_kasus', $id)->update(['hk_persen_tunkin' => $persen ? 25 : null]);
            $this->db->table('dis_penyampaian')->insert(['id_kasus' => $id, 'fase' => 'selesai', 'tgl_efektif' => $hariIni]);
            $this->db->table('dis_eksekusi')->insert(['id_kasus' => $id, 'periode_seharusnya' => $bulan]);

            return $id;
        };
        $potong   = $buat(true, 6);
        $sesuai   = $buat(false, 12);
        $berhenti = $buat(false, 0);

        $res    = $this->data($this->sebagai($this->keuangan, 'keuangan'));
        $status = array_column($res['items'], 'status_label', 'id');
        $this->assertSame(['Potongan berjalan', 'Penyesuaian berjalan', 'Gaji dan tunjangan dihentikan'], [$status[$potong], $status[$sesuai], $status[$berhenti]]);
        $this->assertSame(2, $res['kpi']['potongan_berjalan'], 'KPI potongan/penyesuaian berjalan');
    }

    // -------------------------------------------------------------------- Jejak Audit (AC-D09.6)

    public function testJejakAuditHanyaSuperAdminEntitasDisDanRingkas(): void
    {
        $id    = $this->kasus();
        $nomor = $this->nomor($id);
        $this->db->table('audit_logs')->insertBatch([
            ['id_pengguna_actor' => $this->akunPic, 'nip_actor' => $this->pic, 'entity' => 'dis_kasus', 'entity_id' => (string) $id, 'event' => 'update',
                'before_json'    => '{"tahap":1}', 'after_json' => '{"tahap":2,"pelapor_nama":"Nama Rahasia","path":"disiplin/7/rahasia.pdf","uraian":"' . str_repeat('a', 250) . '"}', 'created_at' => gmdate('Y-m-d H:i:s')],
            ['id_pengguna_actor' => $this->akunPic, 'nip_actor' => $this->pic, 'entity' => 'dis_dokumen_unduh', 'entity_id' => '55', 'event' => 'create',
                'before_json'    => null, 'after_json' => '{"id_kasus":' . $id . ',"kode":"D5.1"}', 'created_at' => gmdate('Y-m-d H:i:s')],
            ['id_pengguna_actor' => $this->akunPic, 'nip_actor' => $this->pic, 'entity' => 'pegawai', 'entity_id' => $this->pic, 'event' => 'update',
                'before_json'    => null, 'after_json' => '{"nama":"X"}', 'created_at' => gmdate('Y-m-d H:i:s')],
            ['id_pengguna_actor' => $this->akunPic, 'nip_actor' => $this->pic, 'entity' => 'disposisi', 'entity_id' => '1', 'event' => 'update',
                'before_json'    => null, 'after_json' => '{}', 'created_at' => gmdate('Y-m-d H:i:s')],
        ]);

        $admin = $this->buatPegawai(['id_jenis_pegawai' => 1]);
        $this->buatAkunUntuk($admin, Role::SUPER_ADMIN);

        $semua = $this->data($this->sebagai($admin, 'audit?per_page=100'));
        $this->assertSame([], array_values(array_filter(array_column($semua['items'], 'entitas'), static fn (string $e): bool => ! str_starts_with($e, 'dis_'))), 'hanya entitas dis_%');
        $this->assertContains('dis_kasus', array_column($semua['pilihan_jenis'], 'kode'));

        $kasus = $this->data($this->sebagai($admin, 'audit?jenis=dis_kasus&kasus=' . $nomor));
        $this->assertSame(1, $kasus['total']);
        $sesudah = $kasus['items'][0]['sesudah'];
        $this->assertSame(['tahap' => 2, 'pelapor_nama' => '(disamarkan)'], array_intersect_key($sesudah, array_flip(['tahap', 'pelapor_nama'])));
        $this->assertArrayNotHasKey('path', $sesudah, 'tanpa path berkas');
        $this->assertSame(201, mb_strlen((string) $sesudah['uraian']), 'teks panjang dipotong');
        $this->assertSame(['id' => $this->akunPic, 'nip' => $this->pic], array_intersect_key((array) $kasus['items'][0]['pengguna'], array_flip(['id', 'nip'])));

        $this->assertSame(2, $this->data($this->sebagai($admin, 'audit?kasus=' . $nomor))['total'], 'kasus lewat entity_id atau id_kasus di after');
        $this->harapGalat($this->sebagai($admin, 'audit?jenis=pegawai'), 422, 'jenis');
        $this->harapGalat($this->sebagai($admin, 'audit?dari=2026-12-10&sampai=2026-12-01'), 422, 'sampai');
        $this->harapGalat($this->sebagai($this->pic, 'audit'), 403, null);
    }

    // -------------------------------------------------------------------- Bantuan

    /**
     * Baris `dis_kasus` (fixture agregat). Bawaan: berjalan Tahap 1, terlapor fixture, registrasi sekarang.
     *
     * @param array<string, mixed> $kolom
     */
    private function kasus(array $kolom = []): int
    {
        $this->urut++;
        $this->db->table('dis_kasus')->insert(array_merge([
            'nomor'         => sprintf('DT-2026-%04d', 9000 + $this->urut),
            'tahun'         => 2026,
            'urut'          => 9000 + $this->urut,
            'tahap'         => 1,
            'keadaan'       => 'berjalan',
            'tahap_mulai'   => $this->hariIni(),
            'nip_terlapor'  => $this->terlapor,
            'jenis_asn'     => 'PNS',
            'sumber'        => 3,
            'tgl_diterima'  => '2026-01-05',
            'pelapor_jenis' => 'anonim',
            'uraian'        => 'Uraian fixture statistik.',
            'dibuat_oleh'   => $this->akunPic,
            'created_at'    => gmdate('Y-m-d H:i:s'),
        ], $kolom));

        return (int) $this->db->insertID();
    }

    private function keputusan(int $id, string $hasil, ?string $tingkat, bool $keuangan = false, ?int $masa = null): void
    {
        $this->db->table('dis_keputusan')->insert([
            'id_kasus'              => $id,
            'nomor'                 => 'KEP-UJI/' . $id,
            'tanggal'               => $this->hariIni(),
            'hasil'                 => $hasil,
            'hk_nama'               => $tingkat === null ? null : 'Hukuman ' . $tingkat,
            'hk_tingkat'            => $tingkat,
            'hk_persen_tunkin'      => $keuangan ? 25 : null,
            'hk_masa_bulan'         => $masa,
            'hk_berdampak_keuangan' => $keuangan ? 1 : 0,
            'dampak_keuangan'       => $keuangan ? 'Pemotongan tunjangan kinerja (uji)' : 'Tidak ada',
        ]);
    }

    private function upaya(int $id, ?string $putusan): void
    {
        $this->db->table('dis_upaya_administratif')->insert([
            'id_kasus'      => $id,
            'jenis'         => 'keberatan',
            'tgl_pengajuan' => $this->hariIni(),
            'dicatat_peran' => 'pic',
            'dicatat_oleh'  => $this->akunPic,
            'putusan'       => $putusan,
        ]);
    }

    private function log(int $id, int $tahap, string $selesai, int $lewat): void
    {
        $this->db->table('dis_tahap_log')->insert([
            'id_kasus'   => $id,
            'jenis'      => 'tahap',
            'tahap'      => $tahap,
            'mulai'      => $selesai,
            'selesai'    => $selesai,
            'lewat'      => $lewat,
            'oleh'       => $this->akunPic,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function nomor(int $id): string
    {
        return (string) $this->db->table('dis_kasus')->where('id_kasus', $id)->get()->getRow('nomor');
    }

    private function jumlahAudit(string $entitas): int
    {
        return $this->db->table('audit_logs')->where('entity', $entitas)->countAllResults();
    }

    private function sheetXlsx(string $isi): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xls');
        file_put_contents($path, $isi);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true, 'xlsx = arsip zip');
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($path);

        return $sheet;
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function sebagai(string $nip, string $path, string $verb = 'get', ?array $body = null): TestResponse
    {
        $req = $this->asNip($nip);

        if ($body !== null) {
            $req = $req->withBodyFormat('json');
        }

        return $req->{$verb}(self::URL . $path, $body ?? []);
    }

    private function harapGalat(TestResponse $res, int $status, ?string $field, ?string $kode = null): void
    {
        $res->assertStatus($status);
        $json = $this->json($res);

        if ($field !== null) {
            $this->assertArrayHasKey($field, $json['errors'] ?? [], (string) $res->getJSON());
        }

        if ($kode !== null) {
            $this->assertSame($kode, $json['code'] ?? null, (string) $res->getJSON());
        }
    }

    /**
     * @return array<mixed>
     */
    private function data(TestResponse $res): array
    {
        $this->assertContains($res->response()->getStatusCode(), [200, 201], (string) $res->getJSON());

        return $this->json($res)['data'];
    }

    private function hariIni(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    }

    private function geser(string $tgl, int $hari): string
    {
        return (new DateTimeImmutable($tgl))->modify(($hari >= 0 ? '+' : '') . $hari . ' days')->format('Y-m-d');
    }
}
