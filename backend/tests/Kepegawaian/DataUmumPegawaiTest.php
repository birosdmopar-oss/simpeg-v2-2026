<?php

declare(strict_types=1);

namespace Tests\Kepegawaian;

use App\Constants\Role;
use App\Interfaces\PdfRendererInterface;
use App\Libraries\Kepegawaian\Pegawai\DataUmumPegawai;
use App\Libraries\Pdf\DokumenPdf;
use App\Libraries\Pdf\Pdf;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\AuthTestTrait;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\RiwayatUjiTrait;

/**
 * Cetak Data Umum PDF (CR-299; legacy `print_du` UL_ALL): hak sama dengan DRH (2/6/7 sendiri, 1/4/5/8 semua, 3 lingkup),
 * 10 baris berurutan seperti `du_pdf.php`, 404 untuk NIP yang tidak ada. PegawaiScope NYATA; semua data sintetis.
 *
 * @internal
 */
final class DataUmumPegawaiTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use RiwayatUjiTrait;

    public function testEndpointPdfDanHakAkses(): void
    {
        $satker          = $this->buatSatker();
        [$nip, , $milik] = $this->aktor(Role::PEGAWAI, [], $satker);
        $lain            = $this->buatPegawaiDiSatker($this->buatSatker());
        [, , $super]     = $this->aktor(Role::SUPER_ADMIN);
        [, , $admin3]    = $this->aktor(Role::ADMIN_SATKER, [], $satker);
        [, , $eselon]    = $this->aktor(Role::ADMIN_VIEW_ESELON1);
        [, , $pimpinan]  = $this->aktor(Role::PIMPINAN);
        [, , $ptt]       = $this->aktor(Role::PTT);

        $this->get("api/v1/pegawai/{$nip}/data-umum")->assertStatus(401);

        $res = $this->asUser($milik)->get("api/v1/pegawai/{$nip}/data-umum");
        $res->assertStatus(200);
        $this->assertSame('application/pdf', explode(';', $res->response()->getHeaderLine('Content-Type'))[0]);
        $this->assertStringStartsWith('%PDF-', (string) $res->response()->getBody());
        $this->assertStringContainsString('attachment', $res->response()->getHeaderLine('Content-Disposition'));
        $this->assertStringContainsString('du_' . $nip . '_', $res->response()->getHeaderLine('Content-Disposition'));

        $inline = $this->asUser($milik)->get("api/v1/pegawai/{$nip}/data-umum?inline=1");
        $this->assertStringContainsString('inline', $inline->response()->getHeaderLine('Content-Disposition'));

        $this->asUser($milik)->get("api/v1/pegawai/{$lain}/data-umum")->assertStatus(403);
        $this->asUser($ptt)->get("api/v1/pegawai/{$nip}/data-umum")->assertStatus(403);
        $this->asUser($super)->get("api/v1/pegawai/{$lain}/data-umum")->assertStatus(200);
        $this->asUser($eselon)->get("api/v1/pegawai/{$lain}/data-umum")->assertStatus(200);
        $this->asUser($pimpinan)->get("api/v1/pegawai/{$lain}/data-umum")->assertStatus(200);
        $this->asUser($admin3)->get("api/v1/pegawai/{$nip}/data-umum")->assertStatus(200);
        $this->asUser($admin3)->get("api/v1/pegawai/{$lain}/data-umum")->assertStatus(403);
        $this->asUser($super)->get('api/v1/pegawai/999999999999999999/data-umum')->assertStatus(404);
    }

    public function testIsiSepuluhBarisUrutanLegacyDanDataDiEscape(): void
    {
        $nip  = $this->buatPegawai(['nama' => 'Budi <b>Uji</b>', 'glr_akhir' => 'S.Kom.', 'agama' => 'Islam', 'no_hp' => '0800-0000-0001']);
        $auth = $this->aktor(Role::SUPER_ADMIN)[1];
        $this->db->table('pegawai_kp')->insert(['nip' => $nip, 'tmtsk' => '2020-04-01', 'tgl_sk' => '2020-03-01', 'jenis_kp' => 'Reguler', 'gol' => 'III', 'ruang' => 'a', 'gol_ruang' => 'III/a', 'pangkat' => 'Penata Muda']);
        $pmj = $this->db->table('pegawai_mutasi_jabatan')->where('nip', $nip)->get()->getRowArray();

        $renderer = new class () implements PdfRendererInterface {
            public string $html = '';

            public string $kop = '';

            public string $judul = '';

            public function render(DokumenPdf $dokumen): string
            {
                $this->kop   = $dokumen->kopHtml;
                $this->html  = $dokumen->html;
                $this->judul = $dokumen->judul;

                return '%PDF-uji';
            }
        };
        Pdf::pakai($renderer);

        try {
            $hasil = (new DataUmumPegawai())->pdf($auth, $nip);
        } finally {
            Pdf::reset();
        }

        $this->assertSame('%PDF-uji', $hasil['isi']);
        $this->assertMatchesRegularExpression('/^du_' . $nip . '_\d{8}\.pdf$/', $hasil['nama']);
        $this->assertStringStartsWith('Data Umum Budi', $renderer->judul);
        $this->assertNotSame('', $renderer->kop, 'kop seragam terpasang');

        $html = $renderer->html;
        $this->assertStringContainsString('DATA UMUM', $html);
        preg_match_all('~<td width="20%"><b>([^<]*)</b></td>~', $html, $m);
        $this->assertSame(['NAMA', 'NIP', 'PANGKAT', 'UNIT KERJA ES.I', 'UNIT KERJA ES.II', 'PENDIDIKAN', 'AGAMA', 'ALAMAT', 'TELPON', 'JABATAN'], $m[1]);
        $this->assertStringContainsString('Budi &lt;b&gt;Uji&lt;/b&gt;, S.Kom.', $html, 'nama di-escape');
        $this->assertStringNotContainsString('<b>Uji</b>', $html);
        $this->assertStringContainsString('<td width="80%">' . $nip . '</td>', $html);
        $this->assertStringContainsString('Penata Muda (III/a)', $html);
        $this->assertStringContainsString(esc((string) $pmj['unit']), $html);
        $this->assertStringContainsString(esc((string) $pmj['satker']), $html);
        $this->assertStringContainsString(esc((string) $pmj['jabatan']), $html);
        $this->assertStringContainsString('Islam', $html);
        $this->assertStringContainsString('0800-0000-0001', $html);
        $this->assertStringNotContainsString('<img', $html, 'tanpa berkas foto → tanpa gambar');
    }

    public function testBarisMengikutiAturanLegacyUntukPangkatDanPendidikan(): void
    {
        $du      = ['nip' => '000000000000000001', 'agama' => '', 'no_hp' => null];
        $layanan = new DataUmumPegawai();
        $nilai   = static fn (array $baris): array => array_column($baris, 1, 0);

        $lengkap = $nilai($layanan->baris('Nama Uji', $du, ['pangkat' => 'Pembina', 'gol_ruang' => 'IV/a'], ['unit' => 'Unit Uji', 'satker' => 'Satker Uji', 'jabatan' => 'Analis'], ['jenjang_pendidikan_singkat' => 'S2', 'institusi_pendidikan' => 'Universitas Uji'], "Jalan Uji 1\nKode Pos: 10000"));
        $this->assertSame('Pembina (IV/a)', $lengkap['PANGKAT']);
        $this->assertSame('S2 Universitas Uji', $lengkap['PENDIDIKAN']);
        $this->assertSame("Jalan Uji 1\nKode Pos: 10000", $lengkap['ALAMAT']);
        $this->assertSame(['Unit Uji', 'Satker Uji', 'Analis'], [$lengkap['UNIT KERJA ES.I'], $lengkap['UNIT KERJA ES.II'], $lengkap['JABATAN']]);

        // Tanpa gol/ruang: pangkat saja; tanpa institusi: jenjang saja; snapshot kosong: baris tetap ada, isi kosong.
        $sebagian = $nilai($layanan->baris('Nama Uji', $du, ['pangkat' => 'Juru'], [], ['jenjang_pendidikan_singkat' => 'SMA'], ''));
        $this->assertSame('Juru', $sebagian['PANGKAT']);
        $this->assertSame('SMA', $sebagian['PENDIDIKAN']);
        $kosong = $nilai($layanan->baris('Nama Uji', $du, [], [], [], ''));
        $this->assertCount(10, $kosong);
        $this->assertSame(['', '', '', '', '', '', ''], [$kosong['PANGKAT'], $kosong['UNIT KERJA ES.I'], $kosong['UNIT KERJA ES.II'], $kosong['PENDIDIKAN'], $kosong['ALAMAT'], $kosong['TELPON'], $kosong['JABATAN']]);
    }
}
