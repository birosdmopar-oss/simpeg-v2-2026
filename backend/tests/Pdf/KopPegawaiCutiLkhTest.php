<?php

declare(strict_types=1);

namespace Tests\Pdf;

use App\Constants\Role;
use App\Exceptions\NotFoundException;
use App\Interfaces\PdfRendererInterface;
use App\Libraries\Kepegawaian\Lkh\AtasanLangsung;
use App\Libraries\Kepegawaian\Lkh\LkhService;
use App\Libraries\Kepegawaian\Pegawai\DrhPegawai;
use App\Libraries\Layanan\Cuti\SuratCutiService;
use App\Libraries\MasterData\WebConfigService;
use App\Libraries\Pdf\DokumenPdf;
use App\Libraries\Pdf\KopDokumen;
use App\Libraries\Pdf\KopResmi;
use App\Libraries\Pdf\Pdf;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Presensi;
use Tests\Support\AuthTestTrait;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Layanan\EsignUjiTrait;

/**
 * CR-210 (putusan Horii 02-12-2026: Surat Cuti C-c, LKH L-1) — satu fungsi kop per pegawai {@see KopDokumen::htmlPegawai()}
 * aturan legacy `MY_PDF_HEADER_UNIT`, dipakai DRH, LKH (berkas `file_lckh`), dan PDF cetak langsung Surat Cuti:
 *
 * - baris 2 unit, unit 6/7 → satker; alamat unit (∉ {6, 7}) / satker (unit 6) bila terisi → `web_config`;
 * - logo satker unit 6: DRH & cetak cuti hanya bila alamat satker terisi; LKH cukup bila logo terisi;
 * - path logo sah tetapi berkasnya tidak ada → logo kanan biasa (catatan 1 review CR-207);
 * - cetak cuti: acuan `riwayat_mutasi_jabatan` saat `tgl_mulai`, hak akses = lihat detail, tidak disimpan, berkas resmi/TTE
 *   tetap kop kementerian, jumlah halaman sama dengan berkas resmi.
 *
 * Data sintetis; logo uji = salinan logo bawaan repo di akar aset v2 (dibersihkan di tearDown).
 *
 * @internal
 */
final class KopPegawaiCutiLkhTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use EsignUjiTrait;
    use FeatureTestTrait;

    protected $seed = MasterDataSeeder::class;

    private const ALAMAT_WC = 'Jalan Kementerian Uji Nomor 1';

    private string $dirAset;

    private string $logoSatker;

    /** @var array<string, int> */
    private array $satker = [];

    protected function setUp(): void
    {
        parent::setUp();

        $akar          = config(Presensi::class)->akarAset;
        $sub           = 'uji_cr210_' . bin2hex(random_bytes(4));
        $this->dirAset = $akar . $sub;
        mkdir($this->dirAset, 0o750, true);
        copy(KopResmi::logoBawaan(KopResmi::BERKAS_LOGO_KIRI), $this->dirAset . '/logo-satker.png');
        $this->logoSatker = $sub . '/logo-satker.png';

        foreach ([1 => 'Unit Biasa Uji', 6 => 'Unit UPT Uji', 7 => 'Unit Lain Uji'] as $id => $nama) {
            $this->db->table('unit')->where('id_unit', $id)->countAllResults() === 0
                ? $this->db->table('unit')->insert(['id_unit' => $id, 'unit' => $nama, 'status' => 1])
                : $this->db->table('unit')->where('id_unit', $id)->update(['unit' => $nama]);
            $this->db->table('unit')->where('id_unit', $id)->update(['alamat_pdf_header' => "Jalan Unit {$id} Uji"]);
        }

        $satker = [
            'biasa'          => [1, 'Jalan Satker Biasa', $this->logoSatker],
            'u6_lengkap'     => [6, 'Jalan Satker Enam', $this->logoSatker],
            'u6_tanpaAlamat' => [6, '', $this->logoSatker],
            'u6_tanpaLogo'   => [6, 'Jalan Satker Enam Polos', null],
            'u7'             => [7, 'Jalan Satker Tujuh', $this->logoSatker],
        ];

        foreach ($satker as $kunci => [$idUnit, $alamat, $logo]) {
            $this->db->table('satker')->insert(['id_unit' => $idUnit, 'satker' => "Satker {$kunci} Uji", 'status' => 1, 'alamat_pdf_header' => $alamat, 'logo_uns' => $logo]);
            $this->satker[$kunci] = (int) $this->db->insertID();
        }

        $this->db->table('web_config')->whereIn('config_name', ['pdf_header_nama_kementerian', 'pdf_header_alamat_kementerian', 'pdf_header_nama_unit'])->delete();
        $this->db->table('web_config')->insertBatch([
            ['config_name' => 'pdf_header_nama_kementerian', 'config_value' => 'Kementerian Uji'],
            ['config_name' => 'pdf_header_alamat_kementerian', 'config_value' => self::ALAMAT_WC],
            ['config_name' => 'pdf_header_nama_unit', 'config_value' => 'Sekretariat Uji'],
        ]);
        service('cacheService')->invalidate(WebConfigService::CACHE_KEY);
    }

    protected function tearDown(): void
    {
        @unlink($this->dirAset . '/logo-satker.png');
        @rmdir($this->dirAset);
        Pdf::reset();
        service('cacheService')->invalidate(WebConfigService::CACHE_KEY);

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{0: string, 1: bool, 2: string, 3: string, 4: bool}>
     */
    public static function kasusKop(): iterable
    {
        // [satker, logoWajibAlamat, baris 2, alamat, logo satker]
        yield 'unit biasa: unit + alamat unit' => ['biasa', true, 'UNIT BIASA UJI', 'Jalan Unit 1 Uji', false];
        yield 'unit 6 lengkap, syarat alamat' => ['u6_lengkap', true, 'SATKER U6_LENGKAP UJI', 'Jalan Satker Enam', true];
        yield 'unit 6 lengkap, tanpa syarat' => ['u6_lengkap', false, 'SATKER U6_LENGKAP UJI', 'Jalan Satker Enam', true];
        yield 'unit 6 tanpa alamat, syarat alamat → logo biasa' => ['u6_tanpaAlamat', true, 'SATKER U6_TANPAALAMAT UJI', self::ALAMAT_WC, false];
        yield 'unit 6 tanpa alamat, tanpa syarat (LKH) → logo satker' => ['u6_tanpaAlamat', false, 'SATKER U6_TANPAALAMAT UJI', self::ALAMAT_WC, true];
        yield 'unit 6 tanpa logo' => ['u6_tanpaLogo', false, 'SATKER U6_TANPALOGO UJI', 'Jalan Satker Enam Polos', false];
        yield 'unit 7: satker + alamat web_config, tanpa logo satker' => ['u7', false, 'SATKER U7 UJI', self::ALAMAT_WC, false];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('kasusKop')]
    public function testHtmlPegawaiAturanLegacy(string $kunci, bool $wajibAlamat, string $baris2, string $alamat, bool $logoSatker): void
    {
        $idUnit = (int) $this->db->table('satker')->where('id_satker', $this->satker[$kunci])->get()->getRow('id_unit');
        $kop    = KopDokumen::htmlPegawai($idUnit, $this->satker[$kunci], 'Unit Biasa Uji', "Satker {$kunci} Uji", $wajibAlamat, $this->db);

        $this->assertStringContainsString('<span style="font-size:11pt;"><b>' . $baris2 . '</b></span>', $kop);
        $this->assertStringContainsString('<span style="font-size:9pt;">' . $alamat . '</span>', $kop);
        $this->assertSame($logoSatker ? 2 : 1, substr_count($kop, $this->b64(KopResmi::BERKAS_LOGO_KIRI)), 'logo satker = salinan logo kiri');
        $this->assertSame($logoSatker ? 0 : 1, substr_count($kop, $this->b64(KopResmi::BERKAS_LOGO_KANAN)));
    }

    public function testAlamatUnitKosongJatuhKeWebConfigDanTanpaJabatanTanpaBaris2(): void
    {
        $this->db->table('unit')->where('id_unit', 1)->update(['alamat_pdf_header' => '  ']);
        $this->assertStringContainsString(self::ALAMAT_WC, KopDokumen::htmlPegawai(1, $this->satker['biasa'], 'Unit Biasa Uji', null, false, $this->db), 'bug `??` alamat \'\' LKH (CR-210)');

        $tanpa = KopDokumen::htmlPegawai(null, null, null, null, true, $this->db);
        $this->assertStringNotContainsString('font-size:11pt', $tanpa, 'tanpa jabatan → baris 2 dihilangkan');
        $this->assertStringContainsString(self::ALAMAT_WC, $tanpa);
    }

    /** Catatan 1 review CR-207: path logo SAH (lolos regex) tetapi berkasnya tidak ada → logo kanan biasa. */
    public function testPathLogoSahTetapiBerkasTidakAdaJatuhKeLogoKananBiasa(): void
    {
        $sah = dirname($this->logoSatker) . '/tidak-ada.png';
        $this->assertNull(\App\Libraries\Presensi\Slip\KopSlip::resolveAset(config(Presensi::class)->akarAset, $sah));
        $this->db->table('satker')->where('id_satker', $this->satker['u6_lengkap'])->update(['logo_uns' => $sah]);

        foreach ([true, false] as $wajibAlamat) {
            $kop = KopDokumen::htmlPegawai(6, $this->satker['u6_lengkap'], null, 'Satker', $wajibAlamat, $this->db);
            $this->assertSame(1, substr_count($kop, $this->b64(KopResmi::BERKAS_LOGO_KANAN)));
            $this->assertStringContainsString('Jalan Satker Enam', $kop, 'alamat satker tetap dipakai');
        }
    }

    public function testDrhMemakaiFungsiBersamaDenganSyaratAlamat(): void
    {
        $nip  = $this->buatPegawaiDiSatker($this->satker['u6_tanpaAlamat']);
        $kop  = $this->kopDrh($nip);
        $sama = KopDokumen::htmlPegawai(6, $this->satker['u6_tanpaAlamat'], null, 'Satker u6_tanpaAlamat Uji', true, $this->db);

        $this->assertSame($sama, $kop);
        $this->assertSame(1, substr_count($kop, $this->b64(KopResmi::BERKAS_LOGO_KANAN)), 'DRH: alamat satker kosong → logo biasa');
    }

    public function testLkhIkutBerkasLegacyLogoTanpaSyaratAlamatDariBarisLkh(): void
    {
        $nip = $this->buatPegawaiDiSatker($this->satker['biasa']);
        // Baris LKH menyimpan unit/satker SAAT LKH dibuat (unit 6, satker tanpa alamat) — beda dengan jabatan sekarang.
        $this->db->table('riwayat_lckh')->insert([
            'nip'        => $nip, 'tgl_laporan' => '2026-10-12', 'nama' => 'Pegawai Uji', 'nama_atasan' => 'Atasan Uji', 'kegiatan' => '[]', 'output' => '[]',
            'status'     => 1, 'id_unit' => 6, 'id_satker' => $this->satker['u6_tanpaAlamat'], 'unit' => 'Unit UPT Uji', 'satker' => 'Satker LKH Uji',
            'created_at' => '2026-10-12 03:00:00',
        ]);
        $id = (int) $this->db->insertID();

        $renderer = $this->penangkap();
        Pdf::pakai($renderer);
        (new LkhService(null, null, new AtasanLangsung($this->db)))->pdf($this->admin(), $id);

        $this->assertStringContainsString('<b>SATKER LKH UJI</b>', $renderer->kop, 'baris 2 dari baris LKH (unit 6 → satker)');
        $this->assertStringContainsString(self::ALAMAT_WC, $renderer->kop);
        $this->assertSame(2, substr_count($renderer->kop, $this->b64(KopResmi::BERKAS_LOGO_KIRI)), 'logo satker tanpa syarat alamat');
    }

    public function testCetakCutiAcuanJabatanSaatTglMulaiTidakDisimpanDanBerkasResmiTetap(): void
    {
        ['id' => $id, 'a' => $a] = $this->cutiFinal();
        $nip                     = $a['pemohon']['nip'];
        // Jabatan sebelum cuti mulai (unit 6 lengkap) dan sesudahnya (unit 7) — acuan = yang berlaku saat tgl_mulai.
        $this->buatRiwayatMutasiJabatan($nip, ['tmtsk' => '2026-01-01', 'id_unit' => 6, 'id_satker' => $this->satker['u6_lengkap'], 'unit' => 'Unit UPT Uji', 'satker' => 'Satker Cuti Uji']);
        $this->buatRiwayatMutasiJabatan($nip, ['tmtsk' => '2026-12-01', 'id_unit' => 7, 'id_satker' => $this->satker['u7'], 'unit' => 'Unit Lain Uji', 'satker' => 'Satker Sesudah Uji']);
        $this->buatRiwayatMutasiJabatan($nip, ['tmtsk' => '2026-02-01', 'status' => 2, 'id_unit' => 7, 'satker' => 'Satker Ditolak Uji']);
        $lampiranSebelum = $this->db->table('document_attachment')->countAllResults();

        $renderer = $this->penangkap();
        Pdf::pakai($renderer);
        $hasil = $this->cutiService()->cetak($a['pemohon']['auth'], $id);

        $this->assertSame('%PDF-uji', $hasil['isi']);
        $this->assertSame("surat_cuti_{$nip}_04112026_06112026.pdf", $hasil['nama']);
        $this->assertStringContainsString('<b>SATKER CUTI UJI</b>', $renderer->kop);
        $this->assertStringContainsString('Jalan Satker Enam', $renderer->kop);
        $this->assertSame(2, substr_count($renderer->kop, $this->b64(KopResmi::BERKAS_LOGO_KIRI)), 'logo satker unit 6 beralamat');
        $this->assertSame('SIMPEG v2 Kemenpar', $renderer->kaki, 'K-2 Horii (CR-211)');
        $this->assertSame('SIMPEG v2 Kemenpar', SuratCutiService::KAKI_CETAK);
        $this->assertStringNotContainsString('sah setelah ditandatangani secara elektronik', $renderer->html, 'blok TTE/QR berkas resmi tidak ada');
        $this->assertStringContainsString('FORMULIR PERMINTAAN DAN PEMBERIAN CUTI', $renderer->html);
        $this->assertSame($lampiranSebelum, $this->db->table('document_attachment')->countAllResults(), 'tidak disimpan');
        $this->assertSame([], $this->lampiranUji->daftar($nip, 44, $id), 'tidak masuk lampiran');

        // Berkas resmi (yang di-TTE) tetap kop kementerian.
        (new SuratCutiService($this->db, $this->lampiranUji))->render($this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $id)->get()->getRowArray());
        $this->assertStringContainsString('<b>SEKRETARIAT UJI</b>', $renderer->kop);
        $this->assertStringNotContainsString('SATKER CUTI UJI', $renderer->kop);
        $this->assertStringContainsString('sah setelah ditandatangani secara elektronik', $renderer->html);
        $this->assertSame('', $renderer->kaki, 'berkas resmi/TTE tanpa kaki (CR-211 tidak mengubahnya)');
    }

    public function testCetakCutiHakAksesSamaDenganDetailTanpaSyaratStatus(): void
    {
        ['id' => $id, 'a' => $a] = $this->cutiFinal(0);
        Pdf::pakai($this->penangkap());

        foreach ([$a['pemohon']['auth'], $a['al']['auth'], $a['pyb']['auth'], $this->admin()] as $auth) {
            $this->assertSame('%PDF-uji', $this->cutiService()->cetak($auth, $id)['isi'], 'status pengajuan pun boleh (legacy)');
        }

        $lain = $this->buatPemohon(2);
        $this->expectException(NotFoundException::class);
        $this->cutiService()->cetak($lain['auth'], $id);
    }

    /** CR-211 (review CR-210 no. 3): role 3 di dalam / di luar lingkup dan ketua tim. */
    public function testCetakCutiRole3LingkupDanKetuaTim(): void
    {
        ['id' => $id, 'a' => $a] = $this->cutiFinal();
        Pdf::pakai($this->penangkap());
        $satker = (int) $this->db->table('pegawai_mutasi_jabatan')->where('nip', $a['pemohon']['nip'])->get()->getRow('id_satker');
        $dalam  = $this->authUntukAkun($this->buatAkunUntuk($this->buatPegawaiDiSatker($satker), Role::ADMIN_SATKER));
        $luar   = $this->authUntukAkun($this->buatAkunUntuk($this->buatPegawaiDiSatker($this->buatSatker()), Role::ADMIN_SATKER));

        $this->assertSame('%PDF-uji', $this->cutiService()->cetak($dalam, $id)['isi'], 'role 3 dalam lingkup');

        $kt = $this->buatPemohon(2);
        $this->db->table('riwayat_cuti_notif_kt')->insert(['id_riwayat_cuti' => $id, 'nip_kt' => $kt['nip'], 'status' => 0]);
        $this->assertSame('%PDF-uji', $this->cutiService()->cetak($kt['auth'], $id)['isi'], 'ketua tim');

        $this->expectException(NotFoundException::class);
        $this->cutiService()->cetak($luar, $id);
    }

    /** CR-211 (review CR-210 no. 3): hanya jabatan utama (`jenis_jabatan` 1); `tmtsk` sama → baris terbaru (id terbesar). */
    public function testCetakCutiFilterJenisJabatanDanTieBreakTmtsk(): void
    {
        ['id' => $id, 'a' => $a] = $this->cutiFinal();
        $nip                     = $a['pemohon']['nip'];
        $this->buatRiwayatMutasiJabatan($nip, ['tmtsk' => '2026-03-01', 'id_unit' => 6, 'id_satker' => $this->satker['u6_lengkap'], 'unit' => 'Unit UPT Uji', 'satker' => 'Satker Lama Uji']);
        $this->buatRiwayatMutasiJabatan($nip, ['tmtsk' => '2026-03-01', 'id_unit' => 6, 'id_satker' => $this->satker['u6_lengkap'], 'unit' => 'Unit UPT Uji', 'satker' => 'Satker Terbaru Uji']);
        // Jabatan tambahan (bukan nomenklatur utama) sesudahnya tetapi sebelum tgl_mulai → diabaikan.
        $this->buatRiwayatMutasiJabatan($nip, ['tmtsk' => '2026-06-01', 'jenis_jabatan' => 2, 'id_unit' => 7, 'id_satker' => $this->satker['u7'], 'unit' => 'Unit Lain Uji', 'satker' => 'Satker Tambahan Uji']);

        $renderer = $this->penangkap();
        Pdf::pakai($renderer);
        $this->cutiService()->cetak($a['pemohon']['auth'], $id);

        $this->assertStringContainsString('<b>SATKER TERBARU UJI</b>', $renderer->kop);
        $this->assertStringNotContainsString('SATKER LAMA UJI', $renderer->kop);
        $this->assertStringNotContainsString('SATKER TAMBAHAN UJI', $renderer->kop);
    }

    public function testCetakCutiJumlahHalamanSamaDenganBerkasResmi(): void
    {
        $this->cutiService();
        ['id' => $id, 'a' => $a] = $this->cutiFinal();
        $this->buatRiwayatMutasiJabatan($a['pemohon']['nip'], ['tmtsk' => '2026-01-01', 'id_unit' => 6, 'id_satker' => $this->satker['u6_lengkap'], 'unit' => 'Unit UPT Uji', 'satker' => 'Satker Cuti Uji']);
        $cuti  = $this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $id)->get()->getRowArray();
        $surat = new SuratCutiService($this->db, $this->lampiranUji);
        $hal   = static fn (string $pdf): int => (int) preg_match_all('/\/Type\s*\/Page\b(?!s)/', $pdf);

        $this->assertSame($hal($surat->render($cuti)), $hal($surat->renderCetak($cuti)));
    }

    /** Kontrak API untuk FE (CR-211): `GET api/v1/cuti/{id}/cetak` → 200 PDF `inline`, tidak berhak → 404. */
    public function testEndpointCetakInlinePdfDanTidakBerhak404(): void
    {
        ['id' => $id, 'a' => $a] = $this->cutiFinal();
        $akun                    = $this->db->table('pengguna')->where('id_pengguna', $a['pemohon']['id_pengguna'])->get()->getRowArray();

        $res = $this->asUser($akun)->get("api/v1/cuti/{$id}/cetak");
        $res->assertStatus(200);
        $this->assertSame('application/pdf', explode(';', $res->response()->getHeaderLine('Content-Type'))[0]);
        $nama = 'surat_cuti_' . $a['pemohon']['nip'] . '_04112026_06112026.pdf';
        $this->assertSame('inline; filename="' . $nama . '"; filename*=UTF-8\'\'' . $nama, $res->response()->getHeaderLine('Content-Disposition'), 'disanitasi seperti unduhBerkas (CR-211)');
        $this->assertStringContainsString('no-store', $res->response()->getHeaderLine('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', (string) $res->response()->getBody());

        $lain     = $this->buatPemohon(2);
        $akunLain = $this->db->table('pengguna')->where('id_pengguna', $lain['id_pengguna'])->get()->getRowArray();
        $this->asUser($akunLain)->get("api/v1/cuti/{$id}/cetak")->assertStatus(404);
        $this->asUser($akun)->get('api/v1/cuti/999999/cetak')->assertStatus(404);
    }

    private function admin(): \App\Libraries\Auth\AuthContext
    {
        $nip = $this->buatPegawai();

        return $this->authUntukAkun($this->buatAkunUntuk($nip, Role::SUPER_ADMIN));
    }

    private function kopDrh(string $nip): string
    {
        $renderer = $this->penangkap();
        Pdf::pakai($renderer);
        (new DrhPegawai())->pdf($this->admin(), $nip);

        return $renderer->kop;
    }

    private function b64(string $berkas): string
    {
        return base64_encode((string) file_get_contents(KopResmi::logoBawaan($berkas)));
    }

    /**
     * @return PdfRendererInterface&object{html: string, kop: string, kaki: string}
     */
    private function penangkap(): object
    {
        return new class () implements PdfRendererInterface {
            public string $html = '';

            public string $kop = '';

            public string $kaki = '';

            public function render(DokumenPdf $dokumen): string
            {
                $this->kop  = $dokumen->kopHtml;
                $this->kaki = $dokumen->kakiHtml;
                $this->html = $dokumen->html;

                return '%PDF-uji';
            }
        };
    }
}
