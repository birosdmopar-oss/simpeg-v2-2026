<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-504 (K-43 butir 1 dan 6a, keputusan Sahisnu 14-12-2026). Dokumen: backend/docs/db-review/DBV-504-ketentuan-angka-penandatangan.md.
 *
 * 1. `dis_ketentuan.angka` VARCHAR(10) NULL sesudah `huruf` (prototipe: isian "Angka" di "Tambah ketentuan lain", label
 *    "Pasal … ayat (…) huruf … angka …").
 * 2. `dis_keputusan.penandatangan` VARCHAR(150) NULL + `penandatangan_sebagai` VARCHAR(3) NULL CHECK `IN ('plt', 'plh')` sesudah
 *    `pemutus_keberatan`: penandatangan sebenarnya Tahap 5 bila berbeda dari pejabat penetap hasil snapshot. Keduanya NULL =
 *    ditandatangani pejabat penetap; pasangan diperiksa aplikasi saat Tahap 5 diselesaikan.
 *
 * Kolom tambahan NULL tanpa migrasi data. Bila langkah 2 gagal, langkah 1 dikembalikan. down() ditolak selama ada nilai non-NULL
 * di salah satu kolom baru (fail-closed: data tidak dibuang diam-diam).
 */
class AlterDisKetentuanKeputusanDbv504 extends Migration
{
    public const SEBAGAI = ['plt', 'plh'];

    private const CHECK = 'chk_dis_keputusan_penandatangan_sebagai';

    public function up(): void
    {
        $this->exec(
            "ALTER TABLE {$this->t('dis_ketentuan')} ADD COLUMN `angka` VARCHAR(10) NULL DEFAULT NULL AFTER `huruf`",
            'ADD dis_ketentuan.angka',
        );

        try {
            $this->exec(
                "ALTER TABLE {$this->t('dis_keputusan')}"
                . " ADD COLUMN `penandatangan` VARCHAR(150) NULL DEFAULT NULL COMMENT 'penandatangan sebenarnya bila bukan pejabat penetap' AFTER `pemutus_keberatan`,"
                . " ADD COLUMN `penandatangan_sebagai` VARCHAR(3) NULL DEFAULT NULL COMMENT 'plt | plh' AFTER `penandatangan`,"
                . ' ADD CONSTRAINT `' . self::CHECK . '` CHECK (' . self::sqlSebagai() . ')',
                'ADD dis_keputusan.penandatangan, penandatangan_sebagai',
            );
        } catch (Throwable $e) {
            try {
                $this->db->query("ALTER TABLE {$this->t('dis_ketentuan')} DROP COLUMN `angka`");
            } catch (Throwable) {
                // Galat asli tetap dilempar.
            }

            throw $e;
        }
    }

    public function down(): void
    {
        if ($this->db->table('dis_ketentuan')->where('angka IS NOT NULL')->countAllResults() > 0) {
            throw new RuntimeException('DBV-504: down() ditolak, masih ada dis_ketentuan.angka yang terisi.');
        }

        if ($this->db->table('dis_keputusan')->groupStart()->where('penandatangan IS NOT NULL')->orWhere('penandatangan_sebagai IS NOT NULL')->groupEnd()->countAllResults() > 0) {
            throw new RuntimeException('DBV-504: down() ditolak, masih ada dis_keputusan.penandatangan yang terisi.');
        }

        // CHECK dilepas lebih dulu: MySQL 8.0 dan MariaDB menolak DROP COLUMN atas kolom yang dirujuk CHECK.
        $tabel = $this->t('dis_keputusan');
        $this->exec("ALTER TABLE {$tabel} DROP CONSTRAINT `" . self::CHECK . '`', 'DROP CHECK ' . self::CHECK);

        try {
            $this->exec("ALTER TABLE {$tabel} DROP COLUMN `penandatangan_sebagai`, DROP COLUMN `penandatangan`", 'DROP dis_keputusan.penandatangan, penandatangan_sebagai');
        } catch (Throwable $e) {
            try {
                $this->db->query("ALTER TABLE {$tabel} ADD CONSTRAINT `" . self::CHECK . '` CHECK (' . self::sqlSebagai() . ')');
            } catch (Throwable) {
                // Galat asli tetap dilempar.
            }

            throw $e;
        }

        $this->exec("ALTER TABLE {$this->t('dis_ketentuan')} DROP COLUMN `angka`", 'DROP dis_ketentuan.angka');
    }

    private static function sqlSebagai(): string
    {
        return '`penandatangan_sebagai` IS NULL OR `penandatangan_sebagai` IN (' . implode(', ', array_map(static fn (string $v): string => "'{$v}'", self::SEBAGAI)) . ')';
    }

    private function t(string $table): string
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-504: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db->escapeIdentifiers($this->db->prefixTable($table));
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-504: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
