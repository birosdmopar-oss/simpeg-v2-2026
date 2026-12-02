<?php

declare(strict_types=1);

namespace Tests\Pdf;

use App\Interfaces\PdfRendererInterface;
use App\Libraries\Kepegawaian\Pegawai\DrhPegawai;
use App\Libraries\MasterData\WebConfigService;
use App\Libraries\Pdf\DokumenPdf;
use App\Libraries\Pdf\KopDokumen;
use App\Libraries\Pdf\KopResmi;
use App\Libraries\Pdf\Pdf;
use App\Libraries\Presensi\Slip\KopSlip;
use App\Libraries\Presensi\Slip\PdfSlipGaji;
use App\Libraries\Presensi\Slip\SlipGajiData;
use App\Libraries\Presensi\Slip\TokenSlipService;
use Config\Presensi;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\RiwayatUjiTrait;

/**
 * CR-207 (keputusan Horii 02-12-2026, "ikut legacy"):
 *
 * - **Slip Gaji** — isi kop HANYA dari `web_config` global, sama untuk pegawai unit biasa, unit 6, dan unit 7 (tanpa
 *   `alamat_pdf_header` unit/satker, tanpa logo satker) [K `Lsl_gaji.php:541-549`]; `pdf_header_nama_unit` kosong →
 *   "SEKRETARIAT KEMENTERIAN" [K `Lsl_gaji.php:542`].
 * - **DRH** — unit 6 beralamat satker memakai logo kanan `satker.logo_uns` [K `L_employee.php:7158-7161`]; logo satker
 *   tidak ada / tidak sah → logo kanan biasa; unit biasa dan unit 7 tidak terpengaruh.
 *
 * Data sintetis; logo uji = salinan logo bawaan repo di bawah akar aset v2 (dibersihkan di tearDown).
 *
 * @internal
 */
final class KopSlipDrhLegacyTest extends DatabaseTestCase
{
    use RiwayatUjiTrait;

    private const WC = [
        'pdf_header_nama_kementerian'   => 'Kementerian Uji<br />Republik Contoh',
        'pdf_header_nama_unit'          => 'Sekretariat Uji',
        'pdf_header_alamat_kementerian' => 'Jalan Kementerian Uji Nomor 1<br />Kota Contoh 10000',
    ];

    private string $dirAset;

    private string $logoSatker;

    /** @var array<string, string> NIP per kasus: biasa / unit6 / unit7 */
    private array $nip = [];

    protected function setUp(): void
    {
        parent::setUp();

        $akar          = config(Presensi::class)->akarAset;
        $sub           = 'uji_cr207_' . bin2hex(random_bytes(4));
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

        foreach (['biasa' => 1, 'unit6' => 6, 'unit7' => 7] as $kasus => $idUnit) {
            $this->db->table('satker')->insert([
                'id_unit'           => $idUnit, 'satker' => "Satker {$kasus} Uji", 'status' => 1,
                'alamat_pdf_header' => "Jalan Satker {$kasus} Uji", 'logo_uns' => $this->logoSatker,
            ]);
            $this->nip[$kasus] = $this->buatPegawaiDiSatker((int) $this->db->insertID());
        }

        $this->db->table('web_config')->whereIn('config_name', array_keys(self::WC))->delete();

        foreach (self::WC as $nama => $nilai) {
            $this->db->table('web_config')->insert(['config_name' => $nama, 'config_value' => $nilai]);
        }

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

    public function testKopSlipDariWebConfigSamaUntukUnitBiasaUnit6DanUnit7(): void
    {
        $harap = KopResmi::html(KopResmi::nama(self::WC), self::WC['pdf_header_nama_unit'], self::WC['pdf_header_alamat_kementerian']);

        foreach ($this->nip as $kasus => $nip) {
            $html = $this->htmlSlip($nip);

            $this->assertStringContainsString($harap, $html, "kop web_config: {$kasus}");
            $this->assertStringContainsString('<b>SEKRETARIAT UJI</b>', $html);
            $this->assertStringContainsString('<b>KEMENTERIAN UJI REPUBLIK CONTOH</b>', $html);
            $this->assertStringNotContainsString('Jalan Unit', $html, "tanpa alamat unit: {$kasus}");
            $this->assertStringNotContainsString('Jalan Satker', $html, "tanpa alamat satker: {$kasus}");
            $this->assertStringNotContainsString('<b>SATKER', $html, "baris 2 bukan satker: {$kasus}");
            $this->assertSame(2, substr_count($html, '<img src="@'), "dua logo web_config/bawaan: {$kasus}");
            $this->assertSame(1, substr_count($html, $this->b64(KopResmi::BERKAS_LOGO_KIRI)), "logo satker tidak dipakai Slip: {$kasus}");
            $this->assertSame(1, substr_count($html, $this->b64(KopResmi::BERKAS_LOGO_KANAN)), "logo kanan biasa: {$kasus}");
        }
    }

    public function testKopSlipNamaUnitKosongPakaiBawaanLegacy(): void
    {
        $this->db->table('web_config')->where('config_name', 'pdf_header_nama_unit')->update(['config_value' => '']);
        service('cacheService')->invalidate(WebConfigService::CACHE_KEY);

        foreach ($this->nip as $kasus => $nip) {
            $this->assertStringContainsString('<span style="font-size:11pt;"><b>' . KopSlip::NAMA_UNIT_BAWAAN . '</b></span>', $this->htmlSlip($nip), $kasus);
        }
    }

    public function testKopDrhUnit6PakaiLogoSatker(): void
    {
        $kop = $this->kopDrh($this->nip['unit6']);

        $this->assertStringContainsString('<b>SATKER UNIT6 UJI</b>', $kop);
        $this->assertStringContainsString('Jalan Satker unit6 Uji', $kop);
        $this->assertSame(2, substr_count($kop, $this->b64(KopResmi::BERKAS_LOGO_KIRI)), 'logo kanan = logo satker (salinan logo kiri)');
        $this->assertSame(0, substr_count($kop, $this->b64(KopResmi::BERKAS_LOGO_KANAN)));
    }

    public function testKopDrhUnit6LogoSatkerTidakSahAtauKosongJatuhKeLogoKananBiasa(): void
    {
        $idSatker = (int) $this->db->table('pegawai_mutasi_jabatan')->where('nip', $this->nip['unit6'])->get()->getRow('id_satker');

        foreach (['../' . 'rahasia.png', $this->logoSatker . '.tidak-ada.png', '', null] as $logo) {
            $this->db->table('satker')->where('id_satker', $idSatker)->update(['logo_uns' => $logo]);
            $kop = $this->kopDrh($this->nip['unit6']);

            $this->assertSame(1, substr_count($kop, $this->b64(KopResmi::BERKAS_LOGO_KIRI)), var_export($logo, true));
            $this->assertSame(1, substr_count($kop, $this->b64(KopResmi::BERKAS_LOGO_KANAN)), var_export($logo, true));
        }

        // Legacy: logo satker hanya di cabang unit 6 BERALAMAT satker [K L_employee.php:7158]; alamat kosong → logo biasa.
        $this->db->table('satker')->where('id_satker', $idSatker)->update(['logo_uns' => $this->logoSatker, 'alamat_pdf_header' => '']);
        $kop = $this->kopDrh($this->nip['unit6']);
        $this->assertSame(1, substr_count($kop, $this->b64(KopResmi::BERKAS_LOGO_KANAN)));
        $this->assertStringContainsString('Jalan Kementerian Uji Nomor 1', $kop);
    }

    public function testKopDrhUnitBiasaDanUnit7TidakTerpengaruhLogoSatker(): void
    {
        $biasa = $this->kopDrh($this->nip['biasa']);
        $this->assertStringContainsString('<b>UNIT BIASA UJI</b>', $biasa);
        $this->assertStringContainsString('Jalan Unit 1 Uji', $biasa);

        $unit7 = $this->kopDrh($this->nip['unit7']);
        $this->assertStringContainsString('<b>SATKER UNIT7 UJI</b>', $unit7);
        $this->assertStringContainsString('Jalan Kementerian Uji Nomor 1', $unit7, 'unit 7 → alamat web_config');

        foreach (['biasa' => $biasa, 'unit7' => $unit7] as $kasus => $kop) {
            $this->assertSame(1, substr_count($kop, $this->b64(KopResmi::BERKAS_LOGO_KIRI)), $kasus);
            $this->assertSame(1, substr_count($kop, $this->b64(KopResmi::BERKAS_LOGO_KANAN)), $kasus);
        }
    }

    /**
     * CR-207 (temuan reviewer): alamat `web_config` HTML legacy yang bukan keluaran sanitizer (`<br>`, `<br/>`, `<p>`) dulu
     * dibuang `values()` ke bawaan kosong → alamat hilang dari kop Slip (DRH membaca `mentah()` sehingga tampil). Kini kop
     * Slip, surat (`KopDokumen`), dan DRH membaca sumber yang sama: alamat tampil dan identik.
     */
    #[DataProvider('alamatHtmlLegacy')]
    public function testAlamatHtmlLegacyTampilDiKopSlipSamaDenganDrh(string $alamat): void
    {
        $this->db->table('web_config')->where('config_name', 'pdf_header_alamat_kementerian')->update(['config_value' => $alamat]);
        service('cacheService')->invalidate(WebConfigService::CACHE_KEY);

        $harap = '<span style="font-size:9pt;">Jalan A Nomor 1<br />' . '
' . 'Telepon B 000</span>';
        $slip = $this->htmlSlip($this->nip['unit7']);
        $drh  = $this->kopDrh($this->nip['unit7']);

        $this->assertStringContainsString($harap, $slip, 'Slip');
        $this->assertStringContainsString($harap, $drh, 'DRH unit 7 = alamat web_config');
        $this->assertStringContainsString($harap, KopDokumen::htmlSurat($this->db), 'surat Cuti/TB/IB');
        $this->assertStringContainsString($harap, KopDokumen::html(null, null, $this->db), 'dokumen daftar');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function alamatHtmlLegacy(): iterable
    {
        yield '<br>' => ['Jalan A Nomor 1<br>Telepon B 000'];
        yield '<br/>' => ['Jalan A Nomor 1<br/>Telepon B 000'];
        yield '<br /> (sanitizer)' => ['Jalan A Nomor 1<br />Telepon B 000'];
        yield '<p>' => ['<p>Jalan A Nomor 1</p><p>Telepon B 000</p>'];
        yield '<a> dibuang, isi tetap' => ['Jalan A Nomor 1<br><a href="https://contoh.test">Telepon B 000</a>'];
    }

    private function htmlSlip(string $nip): string
    {
        $renderer = $this->penangkap();
        $data     = new SlipGajiData($this->db, config(Presensi::class), new TokenSlipService(), new PdfSlipGaji($renderer, static fn (): string => ''));
        $data->pdf(['nip' => $nip, 'tahun' => 2026, 'bulan' => 10, 'qr_token' => null], new DateTimeImmutable('2026-10-20 02:00:00'));

        return $renderer->html;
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
     * @return PdfRendererInterface&object{html: string, kop: string}
     */
    private function penangkap(): object
    {
        return new class () implements PdfRendererInterface {
            public string $html = '';

            public string $kop = '';

            public function render(DokumenPdf $dokumen): string
            {
                $this->kop  = $dokumen->kopHtml;
                $this->html = $dokumen->kopHtml . $dokumen->html;

                return '%PDF-uji';
            }
        };
    }
}
