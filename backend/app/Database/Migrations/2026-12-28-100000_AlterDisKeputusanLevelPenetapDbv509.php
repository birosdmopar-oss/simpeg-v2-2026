<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-509 (keputusan Sahisnu 28-12-2026 atas asumsi 1 CR-270): level pejabat penetap disimpan sebagai snapshot di `dis_keputusan`,
 * seperti `pejabat_penetap`/`pemutus_keberatan` (FD-17). Dokumen: backend/docs/db-review/DBV-509-keputusan-level-penetap.md.
 *
 * 1. `dis_keputusan.level_penetap` VARCHAR(4) NULL sesudah `pejabat_penetap` + CHECK `chk_dis_keputusan_level_penetap` dengan domain
 *    yang sama dengan `dis_matriks_kewenangan.level` [DBV-501] (`ppk | jptm | jptp | adm | pgw | dir`).
 * 2. Backfill: baris yang sudah ada diisi `level` baris matriks yang dipilih di Tahap 4 (`dis_analisis.id_matriks`), sumber yang
 *    sama dengan snapshot `pejabat_penetap`/`pemutus_keberatan` saat Tahap 5 dimulai. Baris tanpa rujukan matriks tetap NULL.
 *
 * Bila backfill gagal, kolom + CHECK dilepas kembali sebelum galat dilempar. down() ditolak selama ada `level_penetap` yang tidak
 * dapat diturunkan kembali dari matriks (nilai berbeda dari level matriks Tahap 4 saat ini, atau rujukan matriks tidak ada):
 * nilai seperti itu adalah satu-satunya jejak level saat keputusan diambil (fail-closed).
 */
class AlterDisKeputusanLevelPenetapDbv509 extends Migration
{
    public const LEVEL = ['ppk', 'jptm', 'jptp', 'adm', 'pgw', 'dir'];

    public const CHECK = 'chk_dis_keputusan_level_penetap';

    public function up(): void
    {
        $this->exec(
            "ALTER TABLE {$this->t('dis_keputusan')}"
            . " ADD COLUMN `level_penetap` VARCHAR(4) NULL DEFAULT NULL COMMENT 'snapshot level matriks (" . implode(' | ', self::LEVEL) . ")' AFTER `pejabat_penetap`,"
            . ' ADD CONSTRAINT `' . self::CHECK . '` CHECK (' . self::sqlLevel() . ')',
            'ADD dis_keputusan.level_penetap',
        );

        try {
            $this->exec(
                "UPDATE {$this->t('dis_keputusan')} k"
                . " INNER JOIN {$this->t('dis_analisis')} a ON a.`id_kasus` = k.`id_kasus`"
                . " INNER JOIN {$this->t('dis_matriks_kewenangan')} m ON m.`id_matriks` = a.`id_matriks`"
                . ' SET k.`level_penetap` = m.`level`'
                . ' WHERE k.`level_penetap` IS NULL',
                'backfill dis_keputusan.level_penetap',
            );
        } catch (Throwable $e) {
            try {
                $this->db->query("ALTER TABLE {$this->t('dis_keputusan')} DROP CONSTRAINT `" . self::CHECK . '`');
                $this->db->query("ALTER TABLE {$this->t('dis_keputusan')} DROP COLUMN `level_penetap`");
            } catch (Throwable) {
                // Galat asli tetap dilempar.
            }

            throw $e;
        }
    }

    public function down(): void
    {
        if ($this->jumlahTakTerturunkan() > 0) {
            throw new RuntimeException('DBV-509: down() ditolak, masih ada dis_keputusan.level_penetap yang berbeda dari level matriks Tahap 4 (atau tanpa rujukan matriks).');
        }

        // CHECK dilepas lebih dulu: MySQL 8.0 dan MariaDB menolak DROP COLUMN atas kolom yang dirujuk CHECK.
        $tabel = $this->t('dis_keputusan');
        $this->exec("ALTER TABLE {$tabel} DROP CONSTRAINT `" . self::CHECK . '`', 'DROP CHECK ' . self::CHECK);

        try {
            $this->exec("ALTER TABLE {$tabel} DROP COLUMN `level_penetap`", 'DROP dis_keputusan.level_penetap');
        } catch (Throwable $e) {
            try {
                $this->db->query("ALTER TABLE {$tabel} ADD CONSTRAINT `" . self::CHECK . '` CHECK (' . self::sqlLevel() . ')');
            } catch (Throwable) {
                // Galat asli tetap dilempar.
            }

            throw $e;
        }
    }

    /**
     * Snapshot yang tidak sama dengan level matriks Tahap 4 saat ini: tidak dapat diisi ulang oleh backfill up() sesudah down().
     */
    public function jumlahTakTerturunkan(): int
    {
        $row = $this->db->query(
            "SELECT COUNT(*) AS n FROM {$this->t('dis_keputusan')} k"
            . " LEFT JOIN {$this->t('dis_analisis')} a ON a.`id_kasus` = k.`id_kasus`"
            . " LEFT JOIN {$this->t('dis_matriks_kewenangan')} m ON m.`id_matriks` = a.`id_matriks`"
            . ' WHERE k.`level_penetap` IS NOT NULL AND (m.`level` IS NULL OR m.`level` <> k.`level_penetap`)',
        )->getRowArray();

        return (int) ($row['n'] ?? 0);
    }

    private static function sqlLevel(): string
    {
        return '`level_penetap` IS NULL OR `level_penetap` IN (' . implode(', ', array_map(static fn (string $v): string => "'{$v}'", self::LEVEL)) . ')';
    }

    private function t(string $table): string
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-509: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db->escapeIdentifiers($this->db->prefixTable($table));
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-509: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
