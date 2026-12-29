<?php

declare(strict_types=1);

namespace Tests\Database\Optimasi;

use App\Database\Migrations\AlterIndeksOptimasiDbv039;
use App\Database\Migrations\AlterIndeksOptimasiDbv040;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;

require_once APPPATH . 'Database/Migrations/2026-12-17-100000_AlterIndeksOptimasiDbv039.php';
require_once APPPATH . 'Database/Migrations/2026-12-20-100000_AlterIndeksOptimasiDbv040.php';

/**
 * DBV-039 (CR-318): indeks gabungan optimasi; `riwayat_lckh.nip_atasan_status` diganti indeks yang mencakupnya. down() → up()
 * berulang (indeks lama kembali sesudah down); up() gagal melepas hanya indeks yang dibuat pada run itu.
 * DBV-040 melepas dua indeks `disiplin_ticket` DBV-039, jadi skema diuji pada keadaan sesudah DBV-040 down() (= sesudah DBV-039)
 * dan DBV-040 up() dijalankan lagi di tearDown.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class IndeksOptimasiDbv039MigrationTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (new AlterIndeksOptimasiDbv040())->down();
    }

    protected function tearDown(): void
    {
        (new AlterIndeksOptimasiDbv040())->up();
        parent::tearDown();
    }

    public function testIndeksAda(): void
    {
        foreach (AlterIndeksOptimasiDbv039::INDEKS as $nama => [$tabel, $kolom]) {
            $this->assertSame($kolom, $this->indeks($tabel)[$nama] ?? null, "{$tabel}.{$nama}");
        }

        foreach (AlterIndeksOptimasiDbv039::DIGANTI as $lama => [$tabel]) {
            $this->assertArrayNotHasKey($lama, $this->indeks($tabel), "diganti {$lama}");
        }
    }

    public function testDownLaluUpKembali(): void
    {
        $m = new AlterIndeksOptimasiDbv039();
        $m->down();

        foreach (AlterIndeksOptimasiDbv039::INDEKS as $nama => [$tabel]) {
            $this->assertArrayNotHasKey($nama, $this->indeks($tabel), "down() {$nama}");
        }

        foreach (AlterIndeksOptimasiDbv039::DIGANTI as $lama => [$tabel, $kolom]) {
            $this->assertSame($kolom, $this->indeks($tabel)[$lama] ?? null, "down() mengembalikan {$lama}");
        }

        $m->up();
        $this->testIndeksAda();
    }

    public function testUpGagalMelepasIndeksYangDibuatSaja(): void
    {
        $m = new AlterIndeksOptimasiDbv039();
        $m->down();
        $terakhir = array_key_last(AlterIndeksOptimasiDbv039::INDEKS);
        [$tabel]  = AlterIndeksOptimasiDbv039::INDEKS[$terakhir];
        // Indeks TERAKHIR sudah ada → yang sebelumnya sempat dibuat lalu wajib dilepas; yang sudah ada tidak disentuh, indeks lama tetap.
        $this->db->query("ALTER TABLE {$this->db->escapeIdentifiers($this->db->prefixTable($tabel))} ADD INDEX {$this->db->escapeIdentifiers($terakhir)} (`id_question_category`)");

        try {
            $m->up();
            $this->fail('up() harus gagal');
        } catch (RuntimeException) {
            foreach (AlterIndeksOptimasiDbv039::INDEKS as $nama => [$t]) {
                $this->assertSame($nama === $terakhir, isset($this->indeks($t)[$nama]), $nama);
            }

            foreach (AlterIndeksOptimasiDbv039::DIGANTI as $lama => [$t]) {
                $this->assertArrayHasKey($lama, $this->indeks($t), "indeks lama {$lama} tetap ada");
            }
        } finally {
            $this->db->query("ALTER TABLE {$this->db->escapeIdentifiers($this->db->prefixTable($tabel))} DROP INDEX {$this->db->escapeIdentifiers($terakhir)}");
            $m->up();
        }

        $this->testIndeksAda();
    }

    /**
     * @return array<string, list<string>>
     */
    private function indeks(string $tabel): array
    {
        $hasil = [];

        foreach ($this->db->query('SHOW INDEX FROM ' . $this->db->escapeIdentifiers($this->db->prefixTable($tabel)))->getResultArray() as $r) {
            $hasil[(string) $r['Key_name']][(int) $r['Seq_in_index'] - 1] = (string) $r['Column_name'];
        }

        return $hasil;
    }
}
