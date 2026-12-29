<?php

declare(strict_types=1);

namespace Tests\Kepegawaian;

use App\Libraries\Kepegawaian\Struktur\BaganPdf;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * CR-349: susunan, tata letak, dan skala PDF bagan Struktur Organisasi (tanpa DB).
 *
 * @internal
 */
final class BaganPdfTest extends CIUnitTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function k(string $jabatan, ?string $jenis = 'definitif', array $tambah = []): array
    {
        $awalan = $jenis === 'plt' ? 'Plt. ' : ($jenis === 'plh' ? 'Plh. ' : '');

        return ['jabatan' => $jabatan, 'pejabat' => $jenis === null ? '' : "{$awalan}Nama Contoh, IV/a, 19XXXXXXXXXXXXXXXX", 'is_plt' => $awalan !== '', 'jenis' => $jenis] + $tambah;
    }

    /**
     * @return array<string, mixed>
     */
    private function kementerian(int $deputi = 4, int $es2 = 4): array
    {
        $dep = [];

        for ($i = 1; $i <= $deputi; $i++) {
            $list = [];

            for ($j = 1; $j <= $es2; $j++) {
                $list[] = $this->k("Asisten Deputi {$i}.{$j} Bidang Contoh Yang Cukup Panjang", 'definitif', ['satker' => "Deputi Bidang {$i}"]);
            }

            $dep[] = $this->k("Deputi Bidang {$i}", 'definitif', ['list_es2' => $list]);
        }

        return [
            'menteri'       => $this->k('Menteri Contoh'),
            'wakil_menteri' => ['jabatan' => 'Wakil Menteri', 'pejabat' => 'Nama Wakil'],
            'staf_ahli'     => [$this->k('Staf Ahli Satu'), $this->k('Staf Ahli Dua', null)],
            'inspektorat'   => $this->k('Inspektur'),
            'sekretaris'    => $this->k('Sekretaris Kementerian', 'definitif', ['list_es2' => [$this->k('Kepala Biro Satu', 'plh', ['satker' => 'Sekretariat'])]]),
            'deputi'        => $dep,
        ];
    }

    public function testSusunKementerianTingkatDanTumpuk(): void
    {
        $akar = BaganPdf::susun('kementerian', $this->kementerian(2, 2));

        $this->assertCount(1, $akar);
        $this->assertSame(['menteri', 'Wakil Menteri — Nama Wakil'], [$akar[0]['tingkat'], $akar[0]['sub']]);
        $this->assertSame(['es1', 'es1', 'es1', 'es1', 'es1', 'es1'], array_column($akar[0]['anak'], 'tingkat'));
        $this->assertSame([false, false, false, true, true, true], array_column($akar[0]['anak'], 'tumpuk'), 'Es.II ditumpuk di bawah Sekretaris/Deputi');
        $this->assertSame('Inspektorat', $akar[0]['anak'][2]['sub']);
        $this->assertSame(['Sekretariat'], array_column($akar[0]['anak'][3]['anak'], 'sub'));
    }

    public function testSusunUnitDanSatkerDenganKotakJf(): void
    {
        $unit = BaganPdf::susun('deputi', [
            'es1'     => $this->k('Deputi'),
            'es2_sek' => [$this->k('Sekretariat Deputi', 'definitif', ['es3' => [$this->k('Bagian Umum')]])],
            'es2'     => [$this->k('Asisten Deputi', 'definitif', ['es3' => [$this->k('Bidang A', 'definitif', ['es4' => [$this->k('Subbidang A1')]]), $this->k('Bidang B')]])],
        ]);
        $sek = $unit[0]['anak'][0];
        $this->assertSame(['es3', 'jf'], array_column($sek['anak'], 'tingkat'), 'sekretariat: Es.III + kotak JF');
        $this->assertSame(['jf'], array_column($sek['anak'][0]['anak'], 'tingkat'));
        $asdep = $unit[0]['anak'][1];
        $this->assertSame(['es4'], array_column($asdep['anak'][0]['anak'], 'tingkat'));
        $this->assertSame(['jf'], array_column($asdep['anak'][1]['anak'], 'tingkat'), 'Es.III tanpa Es.IV → kotak JF');

        $insp = BaganPdf::susun('inspektorat', ['es2' => $this->k('Inspektur'), 'es3' => [$this->k('Bagian Umum')], 'es4' => [$this->k('Subbagian Lepas')]]);
        $this->assertSame(['es3', 'es4', 'jf'], array_column($insp[0]['anak'], 'tingkat'));
        $this->assertSame([], $insp[0]['anak'][0]['anak'], 'inspektorat: Es.III tanpa kotak JF');
    }

    public function testTanpaAwalanPltPlh(): void
    {
        $this->assertSame('Budi, IV/a', BaganPdf::tanpaAwalan('Plt. Budi, IV/a', 'plt'));
        $this->assertSame('Budi', BaganPdf::tanpaAwalan('Plh. Budi', 'plh'));
        $this->assertSame('Plt. Budi', BaganPdf::tanpaAwalan('Plt. Budi', 'definitif'));
    }

    public function testTataLetakTanpaTumpangTindihDanTumpukSejajar(): void
    {
        $t     = (new BaganPdf())->tataLetak(BaganPdf::susun('kementerian', $this->kementerian(6, 6)));
        $kotak = $t['kotak'];

        $this->assertCount(1 + 2 + 1 + 1 + 1 + 6 + 36, $kotak);

        foreach ($kotak as $i => $a) {
            $this->assertGreaterThanOrEqual(0.0, $a['x']);
            $this->assertLessThanOrEqual($t['lebar'] + 0.001, $a['x'] + $a['w']);

            foreach (array_slice($kotak, $i + 1) as $b) {
                $tumpang = $a['x'] < $b['x'] + $b['w'] && $b['x'] < $a['x'] + $a['w'] && $a['y'] < $b['y'] + $b['h'] && $b['y'] < $a['y'] + $a['h'];
                $this->assertFalse($tumpang, "{$a['jabatan']} bertumpuk dengan {$b['jabatan']}");
            }
        }

        $es2 = array_values(array_filter($kotak, static fn (array $k): bool => str_starts_with($k['jabatan'], 'Asisten Deputi 1.')));
        $this->assertCount(1, array_unique(array_map(static fn (array $k): string => (string) $k['x'], $es2)), 'satu kolom');
        $this->assertSame(array_column($es2, 'y'), array_values(array_unique(array_column($es2, 'y'))));
        $ys   = array_column($es2, 'y');
        $urut = $ys;
        sort($urut);
        $this->assertSame($urut, $ys, 'ditumpuk ke bawah sesuai urutan');
    }

    public function testSkalaHanyaMengecil(): void
    {
        $this->assertSame(1.0, BaganPdf::skala(100, 50, 275, 140));
        $this->assertEqualsWithDelta(0.5, BaganPdf::skala(550, 50, 275, 140), 1e-9);
        $this->assertEqualsWithDelta(0.25, BaganPdf::skala(100, 560, 275, 140), 1e-9);
    }

    public function testRenderSatuHalamanA4Lanskap(): void
    {
        $isi = (new BaganPdf())->render([
            'judul'      => 'STRUKTUR ORGANISASI CONTOH', 'kop1' => 'Kementerian Contoh', 'kop2' => '', 'alamat' => 'Alamat contoh',
            'keterangan' => 'Kondisi 1 Desember 2026', 'kaki' => 'SIMPEG v2, 1 Desember 2026, 08:00',
            'simpul'     => BaganPdf::susun('kementerian', $this->kementerian(8, 8)),
        ]);

        $this->assertStringStartsWith('%PDF-', $isi);
        $this->assertSame(1, substr_count($isi, '/Type /Page '));
        $this->assertStringContainsString('/MediaBox [0.000000 0.000000 841.890000 595.276000]', $isi);

        $kosong = (new BaganPdf())->render([
            'judul' => 'X', 'kop1' => 'K', 'kop2' => '', 'alamat' => '', 'keterangan' => '', 'kaki' => '', 'simpul' => [], 'kosong' => 'Belum ada periode.',
        ]);
        $this->assertSame(1, substr_count($kosong, '/Type /Page '));
    }
}
