<?php

declare(strict_types=1);

namespace Tests\Notifikasi;

use App\Database\Migrations\AlterRiwayatIndeksStatusAntrean;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;

require_once APPPATH . 'Database/Migrations/2026-12-09-100000_AlterRiwayatIndeksStatusAntrean.php';

/**
 * DBV-038 (CR-240): indeks aditif `(status)` pada tujuh tabel riwayat untuk antrean Butuh Approval dan badge; down() → up()
 * berulang; up() gagal melepas hanya indeks yang dibuat pada run itu.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class IndeksStatusAntreanMigrationTest extends DatabaseTestCase
{
    public function testIndeksAda(): void
    {
        foreach (AlterRiwayatIndeksStatusAntrean::INDEKS as $nama => [$tabel, $kolom]) {
            $this->assertSame($kolom, $this->indeks($tabel)[$nama] ?? null, "{$tabel}.{$nama}");
        }
    }

    public function testDownLaluUpKembali(): void
    {
        $m = new AlterRiwayatIndeksStatusAntrean();
        $m->down();

        foreach (AlterRiwayatIndeksStatusAntrean::INDEKS as $nama => [$tabel]) {
            $this->assertArrayNotHasKey($nama, $this->indeks($tabel), "down() {$nama}");
        }

        $m->up();
        $this->testIndeksAda();
    }

    public function testUpGagalMelepasIndeksYangDibuatSaja(): void
    {
        $m = new AlterRiwayatIndeksStatusAntrean();
        $m->down();
        $terakhir = array_key_last(AlterRiwayatIndeksStatusAntrean::INDEKS);
        [$tabel]  = AlterRiwayatIndeksStatusAntrean::INDEKS[$terakhir];
        // Indeks TERAKHIR sudah ada → enam pertama sempat dibuat lalu wajib dilepas; yang sudah ada tidak disentuh.
        $this->db->query("ALTER TABLE {$this->db->escapeIdentifiers($this->db->prefixTable($tabel))} ADD INDEX {$this->db->escapeIdentifiers($terakhir)} (`status`)");

        try {
            $m->up();
            $this->fail('up() harus gagal');
        } catch (RuntimeException) {
            foreach (AlterRiwayatIndeksStatusAntrean::INDEKS as $nama => [$t]) {
                $this->assertSame($nama === $terakhir, isset($this->indeks($t)[$nama]), $nama);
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
