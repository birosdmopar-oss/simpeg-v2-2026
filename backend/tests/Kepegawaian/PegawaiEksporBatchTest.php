<?php

declare(strict_types=1);

namespace Tests\Kepegawaian;

use App\Constants\Role;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Pegawai\EksporTabel;
use App\Libraries\Kepegawaian\Pegawai\PegawaiService;
use App\Libraries\Kepegawaian\Scope\PegawaiScope;
use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;
use ZipArchive;

/**
 * CR-332 R1: ekspor Daftar Pegawai dibaca per batch. Dengan batch kecil (2/3) dan data > 1 batch, hasil CSV dan XLSX harus
 * identik dengan hasil satu batch: urutan sama (sort + nip), tanpa duplikat, tanpa baris hilang — urutan bawaan dan sort lain.
 *
 * @internal
 */
final class PegawaiEksporBatchTest extends DatabaseTestCase
{
    use PegawaiFixtureTrait;

    /** @var list<string> */
    private array $nip = [];

    private AuthContext $aktor;

    protected function setUp(): void
    {
        parent::setUp();

        Services::injectMock('pegawaiScope', new PegawaiScope());

        // 7 pegawai; nama berulang agar urutan bergantung pada pembeda kedua (nip).
        foreach (['Citra', 'Andi', 'Budi', 'Andi', 'Citra', 'Dewi', 'Andi'] as $nama) {
            $this->nip[] = $this->buatPegawai(['nama' => $nama]);
        }

        // Satu aktor untuk semua ekspor (membuat aktor baru menambah pegawai di antara dua ekspor yang dibandingkan).
        $this->aktor = $this->authUntukAkun($this->buatAkunUntuk($this->buatPegawai(), Role::SUPER_ADMIN));
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function urutan(): array
    {
        return [
            'bawaan (nama, nip)' => [[]],
            'nip menurun'        => [['sort' => 'nip', 'order' => 'desc']],
            'jabatan'            => [['sort' => 'jabatan', 'order' => 'asc']],
        ];
    }

    /**
     * @param array<string, string> $urut
     */
    #[DataProvider('urutan')]
    public function testCsvLintasBatasBatchIdentikDenganSatuBatch(array $urut): void
    {
        $acuan = $this->csv(new PegawaiService(), $urut);
        $this->assertGreaterThan(count($this->nip), substr_count($acuan, "\n"), 'data uji lebih dari satu batch (>= 7 baris)');

        foreach ([2, 3] as $batch) {
            $this->assertSame($acuan, $this->csv((new PegawaiService())->denganBatchEkspor($batch), $urut), "CSV batch {$batch}");
        }

        $this->tanpaDuplikatDanLengkap($acuan);
    }

    /**
     * @param array<string, string> $urut
     */
    #[DataProvider('urutan')]
    public function testXlsxLintasBatasBatchIdentikDenganSatuBatch(array $urut): void
    {
        $acuan = $this->sheet(new PegawaiService(), $urut);

        foreach ([2, 3] as $batch) {
            $this->assertSame($acuan, $this->sheet((new PegawaiService())->denganBatchEkspor($batch), $urut), "XLSX batch {$batch}");
        }
    }

    public function testBatchTepatKelipatanJumlahBaris(): void
    {
        $total = (int) $this->db->table('pegawai')->countAllResults();
        $acuan = $this->csv(new PegawaiService(), []);

        // Batch sama dengan jumlah baris dan jumlah baris + 1 (batas pas, tanpa query kosong yang menambah baris).
        foreach ([$total, $total + 1, max(1, $total - 1)] as $batch) {
            $this->assertSame($acuan, $this->csv((new PegawaiService())->denganBatchEkspor($batch), []), "batch {$batch}");
        }
    }

    /**
     * @param array<string, string> $urut
     */
    private function csv(PegawaiService $svc, array $urut): string
    {
        $hasil = $svc->ekspor($this->aktor, ['format' => 'csv', 'kolom' => 'jabatan,nip_lama'] + $urut);
        $isi   = (string) file_get_contents($hasil['berkas']);
        @unlink($hasil['berkas']);

        return $isi;
    }

    /**
     * @param array<string, string> $urut
     */
    private function sheet(PegawaiService $svc, array $urut): string
    {
        $hasil = $svc->ekspor($this->aktor, ['format' => 'xlsx', 'kolom' => 'jabatan,nip_lama'] + $urut);
        $zip   = new ZipArchive();
        $this->assertTrue($zip->open($hasil['berkas']));
        $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($hasil['berkas']);
        $this->assertStringContainsString('<sheetData>', $xml);
        $this->assertSame(EksporTabel::MIME[EksporTabel::XLSX], $hasil['mime']);

        return $xml;
    }

    private function tanpaDuplikatDanLengkap(string $csv): void
    {
        $nipDiCsv = [];

        foreach (array_slice(array_map(static fn (string $b): array => str_getcsv($b, ',', '"', ''), array_filter(explode("\n", substr($csv, 3)))), 1) as $baris) {
            $nipDiCsv[] = trim($baris[1], '="');
        }

        $this->assertSame($nipDiCsv, array_values(array_unique($nipDiCsv)), 'tanpa duplikat');
        $this->assertSame([], array_diff($this->nip, $nipDiCsv), 'tanpa baris hilang');
        $this->assertCount((int) $this->db->table('pegawai')->countAllResults(), $nipDiCsv);
    }
}
