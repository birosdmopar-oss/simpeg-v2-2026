<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * DBV-502 (K-29) — `dis_verifikasi.benturan` menjadi NULL tanpa nilai bawaan, agar pernyataan benturan kepentingan Tahap 2
 * wajib dijawab eksplisit (NULL = belum dijawab; Tahap 2 tidak dapat diselesaikan sebelum dijawab). Dokumen:
 * backend/docs/db-review/DBV-502-benturan-null.md.
 *
 * - up(): MODIFY menjadi `TINYINT NULL DEFAULT NULL`; baris yang ada tidak diubah (nilai 0/1 tetap berarti tidak/ada).
 *   CHECK `chk_dis_verifikasi_benturan` (`IN (0, 1)`) tetap; NULL lolos CHECK.
 * - down(): ditolak selama ada baris `benturan IS NULL` (jawaban "belum dijawab" tidak boleh diam-diam menjadi "tidak").
 */
class AlterDisVerifikasiBenturanNull extends Migration
{
    private const KOMENTAR = '0: tidak, 1: ada, NULL: belum dijawab (K-29)';

    public function up(): void
    {
        $this->exec(
            "ALTER TABLE {$this->t('dis_verifikasi')} MODIFY `benturan` TINYINT NULL DEFAULT NULL COMMENT '" . self::KOMENTAR . "'",
            'MODIFY dis_verifikasi.benturan NULL',
        );
    }

    public function down(): void
    {
        if ($this->db->table('dis_verifikasi')->where('benturan', null)->countAllResults() > 0) {
            throw new RuntimeException('DBV-502: down() ditolak, masih ada dis_verifikasi.benturan yang belum dijawab (NULL).');
        }

        $this->exec(
            "ALTER TABLE {$this->t('dis_verifikasi')} MODIFY `benturan` TINYINT NOT NULL DEFAULT 0",
            'MODIFY dis_verifikasi.benturan NOT NULL',
        );
    }

    private function t(string $table): string
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-502: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db->escapeIdentifiers($this->db->prefixTable($table));
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-502: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
