<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * DBV-513 (K-58 butir F, keputusan Sahisnu 28-12-2026). Dokumen: backend/docs/db-review/DBV-513-alasan-tanggal-efektif.md.
 *
 * "Tetapkan tanggal efektif" (Tahap 6) terisi hasil hitungan (hari kerja ke-15/10 sejak diterima, atau tanggal berlaku putusan
 * upaya administratif), tetapi PIC dapat menetapkan tanggal lain sesuai dokumen. Bila berbeda dari hitungan, alasan wajib dan
 * tercatat. `dis_penyampaian` belum punya kolom untuk itu: `dis_penyampaian.alasan_tgl_efektif` VARCHAR(500) NULL ditambahkan
 * sesudah `tgl_efektif` (NULL = tanggal efektif sama dengan hitungan, atau belum ditetapkan).
 *
 * Kolom tambahan NULL tanpa CHECK dan tanpa migrasi data. down() ditolak selama ada nilai non-NULL (fail-closed: alasan yang sudah
 * dicatat tidak dibuang diam-diam).
 */
class AlterDisPenyampaianAlasanEfektifDbv513 extends Migration
{
    public const PANJANG = 500;

    public function up(): void
    {
        $this->exec(
            "ALTER TABLE {$this->t('dis_penyampaian')} ADD COLUMN `alasan_tgl_efektif` VARCHAR(" . self::PANJANG . ') NULL DEFAULT NULL'
            . " COMMENT 'alasan bila tanggal efektif yang ditetapkan PIC berbeda dari hitungan' AFTER `tgl_efektif`",
            'ADD dis_penyampaian.alasan_tgl_efektif',
        );
    }

    public function down(): void
    {
        if ($this->db->table('dis_penyampaian')->where('alasan_tgl_efektif IS NOT NULL')->countAllResults() > 0) {
            throw new RuntimeException('DBV-513: down() ditolak, masih ada dis_penyampaian.alasan_tgl_efektif yang terisi.');
        }

        $this->exec("ALTER TABLE {$this->t('dis_penyampaian')} DROP COLUMN `alasan_tgl_efektif`", 'DROP dis_penyampaian.alasan_tgl_efektif');
    }

    private function t(string $table): string
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-513: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db->escapeIdentifiers($this->db->prefixTable($table));
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-513: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
