<?php

declare(strict_types=1);

namespace Tests\Kepegawaian;

use App\Database\Migrations\AlterPegawaiHistKolomDiajukan;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * DBV-037 (CR-228): `pegawai_hist.kolom_diajukan` VARCHAR(500) NULL sesudah `flag_update`; down() → up() berulang
 * tanpa kehilangan baris (nilai kolom baru kembali NULL = pengajuan lama, mengunci semua kelompok).
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class PegawaiHistKolomDiajukanMigrationTest extends DatabaseTestCase
{
    use PegawaiFixtureTrait;

    public function testSkemaKolom(): void
    {
        $kolom = $this->kolom();

        $this->assertNotNull($kolom);
        $this->assertSame(['varchar(500)', 'YES', null, 'utf8mb4_unicode_ci'], [
            strtolower((string) $kolom['COLUMN_TYPE']), $kolom['IS_NULLABLE'], $kolom['COLUMN_DEFAULT'] === 'NULL' ? null : $kolom['COLUMN_DEFAULT'], $kolom['COLLATION_NAME'],
        ]);
        $this->assertSame((int) $this->kolom('flag_update')['ORDINAL_POSITION'] + 1, (int) $kolom['ORDINAL_POSITION'], 'AFTER flag_update');
    }

    public function testDownUpMempertahankanBaris(): void
    {
        $nip = $this->buatPegawai();
        $this->db->table('pegawai_hist')->insert(['nip' => $nip, 'nama' => 'Uji', 'tgl_lahir' => '1990-01-01', 'flag_update' => 1, 'kolom_diajukan' => 'no_hp,npwp']);
        $id = (int) $this->db->insertID();

        $this->migrasi()->down();
        $this->db->resetDataCache();
        $this->assertNull($this->kolom());

        $this->migrasi()->up();
        $this->db->resetDataCache();
        $row = $this->db->table('pegawai_hist')->where('id_pegawai_hist', $id)->get()->getRowArray();
        $this->assertSame([$nip, '1', null], [$row['nip'], (string) $row['flag_update'], $row['kolom_diajukan']]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function kolom(string $nama = 'kolom_diajukan'): ?array
    {
        $row = $this->db->query(
            'SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLLATION_NAME, ORDINAL_POSITION FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->db->prefixTable('pegawai_hist'), $nama],
        )->getRowArray();

        return is_array($row) ? $row : null;
    }

    private function migrasi(): AlterPegawaiHistKolomDiajukan
    {
        require_once APPPATH . 'Database/Migrations/2026-12-07-100000_AlterPegawaiHistKolomDiajukan.php';

        return new AlterPegawaiHistKolomDiajukan();
    }
}
