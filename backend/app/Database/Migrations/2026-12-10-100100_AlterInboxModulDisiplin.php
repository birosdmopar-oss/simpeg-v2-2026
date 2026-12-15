<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-501 (K-25 = A; dokumen Bagian 4) — `inbox.modul` menerima `'disiplin'` agar notifikasi modul Disiplin memakai
 * `NotifikasiService::kirim()` + push yang sudah ada (lonceng dan halaman Notifikasi memuatnya tanpa perubahan, M0 T-4).
 *
 * - CHECK `chk_inbox_modul` dilepas lalu dipasang ulang dengan nama sama (`DROP CONSTRAINT`: MySQL >= 8.0.19 dan
 *   MariaDB >= 10.2, preseden CreateIntegrasiKeluarFase6); kolom `modul` sudah VARCHAR(20), MODIFY hanya memperbarui
 *   COMMENT (Q7).
 * - Bila pemasangan CHECK baru gagal, CHECK lama dipasang kembali sebelum galat dilempar.
 * - down() ditolak selama ada `inbox.modul = 'disiplin'`.
 */
class AlterInboxModulDisiplin extends Migration
{
    public const MODUL_LAMA = ['cuti', 'tb', 'ib', 'pmk'];

    public const MODUL_BARU = ['cuti', 'tb', 'ib', 'pmk', 'disiplin'];

    public function up(): void
    {
        $this->gantiCheck(self::MODUL_BARU, self::MODUL_LAMA);
    }

    public function down(): void
    {
        if ($this->db->table('inbox')->where('modul', 'disiplin')->countAllResults() > 0) {
            throw new RuntimeException("DBV-501: down() ditolak, masih ada notifikasi modul 'disiplin' di inbox.");
        }

        $this->gantiCheck(self::MODUL_LAMA, self::MODUL_BARU);
    }

    /**
     * @param list<string> $baru
     * @param list<string> $pemulihan daftar yang dipasang kembali bila CHECK baru gagal
     */
    private function gantiCheck(array $baru, array $pemulihan): void
    {
        $tabel = $this->t('inbox');

        $this->exec("ALTER TABLE {$tabel} DROP CONSTRAINT `chk_inbox_modul`", 'DROP CHECK chk_inbox_modul');

        try {
            $this->exec("ALTER TABLE {$tabel} ADD CONSTRAINT `chk_inbox_modul` CHECK (`modul` IN ({$this->daftar($baru)}))", 'ADD CHECK chk_inbox_modul');
        } catch (Throwable $e) {
            try {
                $this->db->query("ALTER TABLE {$tabel} ADD CONSTRAINT `chk_inbox_modul` CHECK (`modul` IN ({$this->daftar($pemulihan)}))");
            } catch (Throwable) {
                // Galat asli tetap dilempar.
            }

            throw $e;
        }

        $komentar = implode(' | ', $baru);
        $this->exec("ALTER TABLE {$tabel} MODIFY `modul` VARCHAR(20) NOT NULL COMMENT '{$komentar}'", 'MODIFY inbox.modul');
    }

    /**
     * @param list<string> $modul
     */
    private function daftar(array $modul): string
    {
        return implode(', ', array_map(static fn (string $m): string => "'{$m}'", $modul));
    }

    private function t(string $table): string
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-501: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db->escapeIdentifiers($this->db->prefixTable($table));
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-501: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
