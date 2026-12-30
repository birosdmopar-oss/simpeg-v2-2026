<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * DBV-508 (MAKE-516, keputusan Sahisnu 24-12-2026 butir 12: aksi "Batalkan koreksi" selama DK.1 belum diunggah). Dokumen:
 * backend/docs/db-review/DBV-508-koreksi-dibatalkan.md.
 *
 * `dis_koreksi` hanya punya `mulai_at` dan `selesai_at` [DBV-501]; koreksi yang dibatalkan tidak dapat dibedakan dari koreksi yang
 * masih berjalan atau yang tertinggal, dan baris tidak boleh dihapus fisik sebagai pengganti penanda. Ditambah:
 *
 * - `dibatalkan_at` DATETIME NULL (UTC) sesudah `selesai_at` dan `dibatalkan_oleh` INT UNSIGNED NULL + FK ke `pengguna`;
 * - CHECK `chk_dis_koreksi_selesai_batal`: koreksi tidak dapat sekaligus selesai dan dibatalkan.
 *
 * Keadaan kasus sebelum koreksi tidak disimpan di kolom baru: dapat diturunkan dari data yang ada (kasus selesai ⇔
 * `dis_penutupan.ditutup_at` terisi; tenggat tahap = mulai + `batas_hari` baris `dis_tahap_log` tahap berjalan).
 *
 * Satu `ALTER TABLE` (atomik per pernyataan). down() ditolak selama ada `dibatalkan_at`/`dibatalkan_oleh` terisi (fail-closed).
 */
class AlterDisKoreksiBatalDbv508 extends Migration
{
    public const CHECK = 'chk_dis_koreksi_selesai_batal';

    public const FK = 'fk_dibatalkan_oleh_dkr_to_pengguna';

    public function up(): void
    {
        $this->exec(
            "ALTER TABLE {$this->t('dis_koreksi')}"
            . " ADD COLUMN `dibatalkan_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC; koreksi dibatalkan sebelum DK.1 diunggah' AFTER `selesai_at`,"
            . ' ADD COLUMN `dibatalkan_oleh` INT UNSIGNED NULL DEFAULT NULL AFTER `dibatalkan_at`,'
            . ' ADD KEY `' . self::FK . '` (`dibatalkan_oleh`),'
            . ' ADD CONSTRAINT `' . self::FK . "` FOREIGN KEY (`dibatalkan_oleh`) REFERENCES {$this->t('pengguna')} (`id_pengguna`) ON DELETE RESTRICT ON UPDATE RESTRICT,"
            . ' ADD CONSTRAINT `' . self::CHECK . '` CHECK (`selesai_at` IS NULL OR `dibatalkan_at` IS NULL)',
            'ADD dis_koreksi.dibatalkan_at, dibatalkan_oleh',
        );
    }

    public function down(): void
    {
        if ($this->db->table('dis_koreksi')->groupStart()->where('dibatalkan_at IS NOT NULL')->orWhere('dibatalkan_oleh IS NOT NULL')->groupEnd()->countAllResults() > 0) {
            throw new RuntimeException('DBV-508: down() ditolak, masih ada dis_koreksi yang ditandai dibatalkan.');
        }

        // CHECK dan FK dilepas lebih dulu: MySQL 8.0 dan MariaDB menolak DROP COLUMN atas kolom yang dirujuk CHECK/FK.
        $this->exec(
            "ALTER TABLE {$this->t('dis_koreksi')} DROP CONSTRAINT `" . self::CHECK . '`, DROP FOREIGN KEY `' . self::FK . '`',
            'DROP CHECK/FK dis_koreksi',
        );
        $this->exec(
            "ALTER TABLE {$this->t('dis_koreksi')} DROP KEY `" . self::FK . '`, DROP COLUMN `dibatalkan_oleh`, DROP COLUMN `dibatalkan_at`',
            'DROP dis_koreksi.dibatalkan_at, dibatalkan_oleh',
        );
    }

    private function t(string $table): string
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-508: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db->escapeIdentifiers($this->db->prefixTable($table));
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-508: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
