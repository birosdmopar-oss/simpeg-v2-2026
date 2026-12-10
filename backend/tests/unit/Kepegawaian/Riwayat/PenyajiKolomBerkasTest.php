<?php

declare(strict_types=1);

namespace Tests\Unit\Kepegawaian\Riwayat;

use App\Libraries\Kepegawaian\Riwayat\Definisi\Ak;
use App\Libraries\Kepegawaian\Riwayat\Definisi\AkSiasn;
use App\Libraries\Kepegawaian\Riwayat\Definisi\Jabatan;
use App\Libraries\Kepegawaian\Riwayat\Definisi\Kariskarsu;
use App\Libraries\Kepegawaian\Riwayat\Definisi\Karpeg;
use App\Libraries\Kepegawaian\Riwayat\Definisi\Keluarga;
use App\Libraries\Kepegawaian\Riwayat\Definisi\SkpPeriodik;
use App\Libraries\Kepegawaian\Riwayat\PenyajiKolomBerkas;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * CR-256 — kolom berkas Definisi keluar sebagai `{ada, format}`; path (legacy maupun v2) tidak pernah ikut.
 *
 * @internal
 */
final class PenyajiKolomBerkasTest extends CIUnitTestCase
{
    public function testPenandaAdaDanFormatDariEkstensi(): void
    {
        $this->assertSame(['ada' => true, 'format' => 'pdf'], PenyajiKolomBerkas::penanda('riwayat/karpeg/2026/abc123.PDF'));
        $this->assertSame(['ada' => true, 'format' => 'docx'], PenyajiKolomBerkas::penanda('/arsip/contoh/karpeg/sk cpns.docx'));
        $this->assertSame(['ada' => true, 'format' => null], PenyajiKolomBerkas::penanda('x'));
        $this->assertSame(['ada' => true, 'format' => null], PenyajiKolomBerkas::penanda('arsip/berkas.nama-aneh/isi'));
        $this->assertSame(['ada' => true, 'format' => null], PenyajiKolomBerkas::penanda('arsip/berkas.ekstensi_terlalu_panjang'));
    }

    public function testKosongNullDanBukanTeksBerartiTidakAda(): void
    {
        foreach (['', '   ', null, 0, false, []] as $nilai) {
            $this->assertSame(['ada' => false, 'format' => null], PenyajiKolomBerkas::penanda($nilai));
        }
    }

    public function testHanyaKolomBerkasDefinisiYangDigantiDanPathTidakKeluar(): void
    {
        $row = ['id_riwayat_karpeg' => 7, 'nip' => '1', 'jenis_permohonan' => '1', 'file_1' => 'riwayat/karpeg/rahasia-1.pdf', 'file_2' => null, 'status' => '1'];

        $hasil = PenyajiKolomBerkas::sajikan(new Karpeg(), $row);

        $this->assertSame(['ada' => true, 'format' => 'pdf'], $hasil['file_1']);
        $this->assertSame(['ada' => false, 'format' => null], $hasil['file_2']);
        $this->assertArrayNotHasKey('file_3', $hasil, 'kolom yang tidak ada di baris tidak ditambahkan');
        $this->assertSame([7, '1', '1', '1'], [$hasil['id_riwayat_karpeg'], $hasil['nip'], $hasil['jenis_permohonan'], $hasil['status']]);
        $this->assertStringNotContainsString('rahasia', (string) json_encode($hasil));
        $this->assertStringNotContainsString('rahasia', (string) json_encode(PenyajiKolomBerkas::sajikanDaftar(new Karpeg(), [$row, $row])));
    }

    public function testKolomPathLegacyDiLuarKolomBerkasIkutDiganti(): void
    {
        $this->assertContains('file_tanda_terima', PenyajiKolomBerkas::kolom(new Karpeg()));
        $this->assertArrayNotHasKey('file_tanda_terima', (new Karpeg())->kolomBerkas());

        $hasil = PenyajiKolomBerkas::sajikan(new Karpeg(), ['file_tanda_terima' => '/arsip/contoh/karpeg/tanda-terima-lama.pdf']);

        $this->assertSame(['ada' => true, 'format' => 'pdf'], $hasil['file_tanda_terima']);
    }

    /**
     * Semua Definisi engine yang tabelnya punya kolom path (kolomBerkas() atau ManifestLampiran::KOLOM) tertutup.
     */
    public function testKolomTertutupPerDefinisiBerpath(): void
    {
        $harapan = [
            Ak::class          => ['file_pak'],
            AkSiasn::class     => ['f_pak_siasn', 'f_pak'],
            Jabatan::class     => ['ser_dosen', 'f_spmt', 'f_bapel'],
            SkpPeriodik::class => ['f_arsip_1', 'f_arsip_2'],
            Kariskarsu::class  => ['file_1', 'file_2', 'file_3', 'file_4', 'file_5', 'file_surat_hilang', 'file_alasan', 'file_tanda_terima'],
        ];

        foreach ($harapan as $kelas => $kolom) {
            $tertutup = PenyajiKolomBerkas::kolom(new $kelas());

            foreach ($kolom as $k) {
                $this->assertContains($k, $tertutup, "{$kelas}::{$k}");
            }
        }
    }

    public function testDefinisiTanpaKolomBerkasTidakMengubahBaris(): void
    {
        $rows = [['id' => 1, 'file_1' => 'bukan/kolom/berkas.pdf']];

        $this->assertSame($rows, PenyajiKolomBerkas::sajikanDaftar(new Keluarga(), $rows));
    }
}
