<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * DBV-506 (CR-266 butir b, review Sahisnu atas asumsi 7 MAKE-508, 15-12-2026). Dokumen: backend/docs/db-review/DBV-506-upaya-snapshot-semula.md.
 *
 * `dis_upaya_administratif` menyimpan snapshot LENGKAP hukuman semula saat hukuman pengganti putusan upaya administratif dipasang:
 * sepuluh kolom `hk_semula_*` (salinan kolom snapshot FD-17 `dis_keputusan.hk_*` selain `hk_nama`, yang sudah ada sebagai
 * `hk_semula_nama`) + `dampak_keuangan_semula` (salinan `dis_keputusan.dampak_keuangan`), semua NULL, sesudah `hk_semula_nama`.
 * Bila pengganti dikosongkan, `dis_keputusan` dipulihkan persis dari simpanan ini, bukan dari master `dis_jenis_hukuman`.
 *
 * Satu `ALTER TABLE` (atomik per pernyataan), tanpa migrasi data. down() ditolak selama ada nilai non-NULL di salah satu kolom
 * baru (fail-closed: data tidak dibuang diam-diam).
 */
class AlterDisUpayaSemulaDbv506 extends Migration
{
    /**
     * Kolom baru => definisi, berurutan sesudah `hk_semula_nama`; tipe sama dengan kolom sumbernya di `dis_keputusan` (DBV-501).
     *
     * @var array<string, string>
     */
    public const KOLOM = [
        'hk_semula_dasar'              => 'VARCHAR(255) NULL DEFAULT NULL',
        'hk_semula_untuk'              => 'VARCHAR(16) NULL DEFAULT NULL',
        'hk_semula_tingkat'            => 'VARCHAR(16) NULL DEFAULT NULL',
        'hk_semula_upaya'              => 'VARCHAR(16) NULL DEFAULT NULL',
        'hk_semula_masa_bulan'         => 'TINYINT UNSIGNED NULL DEFAULT NULL',
        'hk_semula_persen_tunkin'      => 'TINYINT UNSIGNED NULL DEFAULT NULL',
        'hk_semula_blokir_kgb_pangkat' => 'TINYINT NULL DEFAULT NULL',
        'hk_semula_blokir_promosi'     => 'TINYINT NULL DEFAULT NULL',
        'hk_semula_berdampak_keuangan' => 'TINYINT NULL DEFAULT NULL',
        'hk_semula_pemberhentian'      => 'TINYINT NULL DEFAULT NULL',
        'dampak_keuangan_semula'       => "VARCHAR(500) NULL DEFAULT NULL COMMENT 'salinan dis_keputusan.dampak_keuangan sebelum pengganti'",
    ];

    public function up(): void
    {
        $tambah  = [];
        $sesudah = 'hk_semula_nama';

        foreach (self::KOLOM as $kolom => $definisi) {
            $tambah[] = "ADD COLUMN `{$kolom}` {$definisi} AFTER `{$sesudah}`";
            $sesudah  = $kolom;
        }

        $this->exec("ALTER TABLE {$this->t('dis_upaya_administratif')} " . implode(', ', $tambah), 'ADD dis_upaya_administratif.hk_semula_*');
    }

    public function down(): void
    {
        $b = $this->db->table('dis_upaya_administratif')->groupStart();

        foreach (array_keys(self::KOLOM) as $kolom) {
            $b->orWhere("{$kolom} IS NOT NULL");
        }

        if ($b->groupEnd()->countAllResults() > 0) {
            throw new RuntimeException('DBV-506: down() ditolak, masih ada snapshot hukuman semula (hk_semula_*) yang terisi.');
        }

        $lepas = array_map(static fn (string $kolom): string => "DROP COLUMN `{$kolom}`", array_keys(self::KOLOM));
        $this->exec("ALTER TABLE {$this->t('dis_upaya_administratif')} " . implode(', ', $lepas), 'DROP dis_upaya_administratif.hk_semula_*');
    }

    private function t(string $table): string
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-506: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db->escapeIdentifiers($this->db->prefixTable($table));
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-506: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
