<?php

declare(strict_types=1);

namespace Tests\Database\Optimasi;

use App\Database\Migrations\AlterIndeksOptimasiDbv040;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;

require_once APPPATH . 'Database/Migrations/2026-12-20-100000_AlterIndeksOptimasiDbv040.php';

/**
 * DBV-040 (Q3 optimasi): indeks `notif_date` Histori Approval + `riwayat_cuti (created_at, id_riwayat_cuti)` Status Layanan;
 * dua indeks `disiplin_ticket` DBV-039 yang tidak terpakai dilepas. down() → up() berulang (indeks yang dilepas kembali
 * sesudah down); up() gagal membalik hanya langkah run itu (indeks baru yang sempat dibuat di-DROP, indeks dilepas dibuat lagi).
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class IndeksOptimasiDbv040MigrationTest extends DatabaseTestCase
{
    public function testIndeksAdaDanYangDilepasHilang(): void
    {
        foreach (AlterIndeksOptimasiDbv040::INDEKS as $nama => [$tabel, $kolom]) {
            $this->assertSame($kolom, $this->indeks($tabel)[$nama] ?? null, "{$tabel}.{$nama}");
        }

        foreach (AlterIndeksOptimasiDbv040::DILEPAS as $nama => [$tabel]) {
            $this->assertArrayNotHasKey($nama, $this->indeks($tabel), "dilepas {$nama}");
        }

        $tiket = $this->indeks('disiplin_ticket');
        $this->assertSame(['id_question_category'], $tiket['fk_id_question_category_i_qc'] ?? null, 'indeks FK kategori tetap');
        $this->assertSame(['sender', 'status'], $tiket['idx_dticket_sender_status'] ?? null, 'sender tetap terindeks');
    }

    public function testDownLaluUpKembali(): void
    {
        $m = new AlterIndeksOptimasiDbv040();
        $m->down();

        foreach (AlterIndeksOptimasiDbv040::INDEKS as $nama => [$tabel]) {
            $this->assertArrayNotHasKey($nama, $this->indeks($tabel), "down() {$nama}");
        }

        foreach (AlterIndeksOptimasiDbv040::DILEPAS as $nama => [$tabel, $kolom]) {
            $this->assertSame($kolom, $this->indeks($tabel)[$nama] ?? null, "down() mengembalikan {$nama}");
        }

        $m->up();
        $this->testIndeksAdaDanYangDilepasHilang();
    }

    public function testUpGagalSaatAddMelepasIndeksYangDibuatSaja(): void
    {
        $m = new AlterIndeksOptimasiDbv040();
        $m->down();
        $terakhir = array_key_last(AlterIndeksOptimasiDbv040::INDEKS);
        [$tabel]  = AlterIndeksOptimasiDbv040::INDEKS[$terakhir];
        // Indeks baru TERAKHIR sudah ada → yang sebelumnya sempat dibuat wajib dilepas; yang sudah ada tidak disentuh; DROP belum jalan.
        $this->db->query("ALTER TABLE {$this->tabel($tabel)} ADD INDEX {$this->db->escapeIdentifiers($terakhir)} (`nip`)");

        try {
            $m->up();
            $this->fail('up() harus gagal');
        } catch (RuntimeException) {
            foreach (AlterIndeksOptimasiDbv040::INDEKS as $nama => [$t]) {
                $this->assertSame($nama === $terakhir, isset($this->indeks($t)[$nama]), $nama);
            }

            foreach (AlterIndeksOptimasiDbv040::DILEPAS as $nama => [$t]) {
                $this->assertArrayHasKey($nama, $this->indeks($t), "indeks {$nama} belum dilepas");
            }
        } finally {
            $this->db->query("ALTER TABLE {$this->tabel($tabel)} DROP INDEX {$this->db->escapeIdentifiers($terakhir)}");
            $m->up();
        }

        $this->testIndeksAdaDanYangDilepasHilang();
    }

    public function testUpGagalSaatDropMembalikSemuaLangkah(): void
    {
        $m = new AlterIndeksOptimasiDbv040();
        $m->down();
        $terakhir        = array_key_last(AlterIndeksOptimasiDbv040::DILEPAS);
        [$tabel, $kolom] = AlterIndeksOptimasiDbv040::DILEPAS[$terakhir];
        // Indeks yang dilepas TERAKHIR sudah tidak ada → DROP-nya gagal: semua indeks baru di-DROP, yang sudah dilepas dibuat lagi.
        $this->db->query("ALTER TABLE {$this->tabel($tabel)} DROP INDEX {$this->db->escapeIdentifiers($terakhir)}");

        try {
            $m->up();
            $this->fail('up() harus gagal');
        } catch (RuntimeException) {
            foreach (AlterIndeksOptimasiDbv040::INDEKS as $nama => [$t]) {
                $this->assertArrayNotHasKey($nama, $this->indeks($t), "dibalik {$nama}");
            }

            foreach (AlterIndeksOptimasiDbv040::DILEPAS as $nama => [$t, $k]) {
                $this->assertSame($nama === $terakhir ? null : $k, $this->indeks($t)[$nama] ?? null, "dikembalikan {$nama}");
            }
        } finally {
            $daftar = implode(', ', array_map(fn (string $c): string => $this->db->escapeIdentifiers($c), $kolom));
            $this->db->query("ALTER TABLE {$this->tabel($tabel)} ADD INDEX {$this->db->escapeIdentifiers($terakhir)} ({$daftar})");
            $m->up();
        }

        $this->testIndeksAdaDanYangDilepasHilang();
    }

    private function tabel(string $tabel): string
    {
        return $this->db->escapeIdentifiers($this->db->prefixTable($tabel));
    }

    /**
     * @return array<string, list<string>>
     */
    private function indeks(string $tabel): array
    {
        $hasil = [];

        foreach ($this->db->query('SHOW INDEX FROM ' . $this->tabel($tabel))->getResultArray() as $r) {
            $hasil[(string) $r['Key_name']][(int) $r['Seq_in_index'] - 1] = (string) $r['Column_name'];
        }

        return $hasil;
    }
}
