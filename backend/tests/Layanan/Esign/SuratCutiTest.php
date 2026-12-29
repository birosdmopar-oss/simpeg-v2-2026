<?php

declare(strict_types=1);

namespace Tests\Layanan\Esign;

use App\Exceptions\NotFoundException;
use App\Interfaces\Kepegawaian\AttachmentServiceInterface;
use App\Interfaces\PdfRendererInterface;
use App\Libraries\Kepegawaian\Riwayat\AturanLampiran;
use App\Libraries\Layanan\Cuti\CutiService;
use App\Libraries\Layanan\Cuti\SuratCutiService;
use App\Libraries\MasterData\WebConfigService;
use App\Libraries\Pdf\DokumenPdf;
use App\Libraries\Pdf\KopDokumen;
use App\Libraries\Pdf\KopResmi;
use App\Libraries\Pdf\Pdf;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Layanan\EsignUjiTrait;

/**
 * MAKE-023 M4 (PRD Fase 4 §6.5.2) — surat cuti: render PDF dengan kop kementerian, versi belum TTE disimpan kode
 * `ID_SURAT_BELUM_TTE` (idempoten), unduhan memilih ber-TTE bila ada, isi templat di-escape.
 *
 * @internal
 */
final class SuratCutiTest extends DatabaseTestCase
{
    use EsignUjiTrait;

    protected $seed = MasterDataSeeder::class;

    private function surat(): SuratCutiService
    {
        $this->cutiService();

        return new SuratCutiService($this->db, $this->lampiranUji);
    }

    /**
     * @return array<string, mixed>
     */
    private function baris(int $id): array
    {
        return $this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $id)->get()->getRowArray();
    }

    public function testRenderMenghasilkanPdf(): void
    {
        ['id' => $id] = $this->cutiFinal();

        $this->assertStringStartsWith('%PDF', $this->surat()->render($this->baris($id)));
    }

    /** Kop seragam (CR-191): surat cuti memakai kop surat `KopDokumen::htmlSurat()` berlogo; isi surat tidak berubah. */
    public function testSuratCutiMemakaiKopSeragamBerlogo(): void
    {
        ['id' => $id] = $this->cutiFinal();
        $this->db->table('web_config')->insertBatch([
            ['config_name' => 'pdf_header_nama_kementerian', 'config_value' => 'Kementerian Uji'],
            ['config_name' => 'pdf_header_nama_unit', 'config_value' => 'Sekretariat Uji'],
        ]);
        service('cacheService')->invalidate(WebConfigService::CACHE_KEY);
        $penangkap = new class () implements PdfRendererInterface {
            public ?DokumenPdf $dokumen = null;

            public function render(DokumenPdf $dokumen): string
            {
                $this->dokumen = $dokumen;

                return '%PDF-uji';
            }
        };
        Pdf::pakai($penangkap);

        try {
            $this->surat()->render($this->baris($id));
        } finally {
            Pdf::reset();
        }

        $this->assertNotNull($penangkap->dokumen);
        $kop = $penangkap->dokumen->kopHtml;
        $this->assertSame(KopDokumen::htmlSurat($this->db), $kop);
        // K2: baris 2 surat = web_config `pdf_header_nama_unit`.
        $this->assertStringContainsString('<span style="font-size:12.5pt;"><b>KEMENTERIAN UJI</b></span><br /><span style="font-size:11pt;"><b>SEKRETARIAT UJI</b></span>', $kop);
        $this->assertSame(2, substr_count($kop, '<img src="@'), 'logo kiri dan kanan tertanam');
        $this->assertStringContainsString('border-top:1px solid #000000', $kop);
        $this->assertStringNotContainsString('<img src="@' . base64_encode((string) file_get_contents(KopResmi::logoBawaan(KopResmi::BERKAS_LOGO_KIRI))), $penangkap->dokumen->html, 'kop tidak masuk badan');
    }

    public function testPenerbitanSuratMemakaiBatasLimaMbSaatBatasUnggahSatuMb(): void
    {
        service('webConfigService')->set('batas_unggah_mb', ['config_value' => '1']);
        ['id' => $id] = $this->cutiFinal();
        $row          = $this->baris($id);

        $lampiran = $this->createMock(AttachmentServiceInterface::class);
        $lampiran->expects($this->once())->method('simpan')->with(
            $row['nip'],
            CutiService::ID_SURAT_BELUM_TTE,
            $id,
            $this->anything(),
            $this->equalTo(new AturanLampiran(CutiService::ID_SURAT_BELUM_TTE, true, 5, ['pdf'])),
        );

        (new SuratCutiService($this->db, $lampiran))->terbitkanBelumTte($row);
    }

    public function testTerbitkanBelumTteMenyimpanSatuBerkasDanIdempoten(): void
    {
        ['id' => $id, 'a' => $a] = $this->cutiFinal();
        $surat                   = $this->surat();

        $surat->terbitkanBelumTte($this->baris($id));
        $surat->terbitkanBelumTte($this->baris($id));

        $this->assertCount(1, $this->lampiranUji->daftar($a['pemohon']['nip'], CutiService::ID_SURAT_BELUM_TTE, $id), 'dipanggil dua kali tetap satu berkas');
        $this->assertNotNull($surat->belumTte($a['pemohon']['nip'], $id));
        $this->assertFalse($surat->adaTte($a['pemohon']['nip'], $id));
    }

    public function testTemplatMengEscapeIsianPengguna(): void
    {
        ['id' => $id] = $this->cutiFinal();
        $this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $id)->update(['keterangan' => '<script>alert(1)</script>']);

        $html = view('pdf/surat_cuti', ['dataset' => $this->baris($id), 'tglSurat' => '2026-11-02', 'qr' => '']);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('##', $html, 'tag koordinat tanda tangan');
    }

    public function testUnduhSuratMemilihVersiTteBilaAdaKalauTidakBelumTte(): void
    {
        ['id' => $id, 'a' => $a] = $this->cutiFinal();
        $svc                     = $this->cutiService();
        $surat                   = new SuratCutiService($this->db, $this->lampiranUji);
        $pemohon                 = $a['pemohon']['auth'];

        try {
            $svc->unduh($pemohon, $id, 'surat');
            $this->fail('Tanpa surat harus 404.');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }

        $surat->terbitkanBelumTte($this->baris($id));
        $this->assertStringContainsString("surat_cuti_{$a['pemohon']['nip']}", $svc->unduh($pemohon, $id, 'surat')['nama']);

        $surat->simpanTte($a['pemohon']['nip'], $id, $surat->render($this->baris($id)));
        $this->assertStringContainsString('surat_cuti_ttd_', $svc->unduh($pemohon, $id, 'surat')['nama']);
    }

    /**
     * CR-253 K-3 (a) + K-4: detail `surat[]` membawa meta berkas dari `document_attachment` (tanpa I/O storage, tanpa
     * `path`) untuk versi belum TTE dan TTE; `tahap[0].waktu` = `created_at`, tahap lain null.
     */
    public function testDetailSuratMembawaMetaBerkasDanWaktuTahapDiajukan(): void
    {
        ['id' => $id, 'a' => $a] = $this->cutiFinal();
        $svc                     = $this->cutiService();
        $surat                   = new SuratCutiService($this->db, $this->lampiranUji);
        $surat->terbitkanBelumTte($this->baris($id));
        $surat->simpanTte($a['pemohon']['nip'], $id, $surat->render($this->baris($id)));

        $detail = $svc->itemDetail($a['pemohon']['auth'], $this->baris($id));

        $this->assertSame(['belum_tte', 'tte'], array_column($detail['surat'], 'jenis'));

        foreach ($detail['surat'] as $s) {
            $this->assertSame(['id_attachment', 'jenis', 'display_name', 'created_at', 'file_ext', 'file_type', 'file_size'], array_keys($s));
            $this->assertSame('pdf', $s['file_ext']);
            $this->assertIsInt($s['file_size']);
            $this->assertGreaterThan(0, $s['file_size']);
            $this->assertArrayNotHasKey('path', $s);
        }

        $this->assertSame($this->baris($id)['created_at'], $detail['tahap'][0]['waktu']);
        $this->assertSame([null], array_values(array_unique(array_column(array_slice($detail['tahap'], 1), 'waktu'), SORT_REGULAR)));
    }
}
