<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-503 (K-42 = A, keputusan Sahisnu 14-12-2026). Dokumen: backend/docs/db-review/DBV-503-pemeriksaan-analisis-usulan.md.
 *
 * 1. `dis_pemeriksaan.indikasi_pidana` → `TINYINT NULL DEFAULT NULL` (NULL = belum dijawab; Tahap 3 wajib dijawab eksplisit,
 *    pola DBV-502). CHECK `chk_dis_pemeriksaan_indikasi_pidana` `IN (0, 1)` tetap; NULL lolos CHECK.
 * 2. `dis_analisis.usulan_tingkat` menerima `'tidak_terbukti'` (Tahap 4, prototipe): CHECK `chk_dis_analisis_usulan_tingkat`
 *    dilepas, kolom diperlebar `VARCHAR(8)` → `VARCHAR(14)`, lalu CHECK dipasang ulang dengan nama sama (`DROP CONSTRAINT`:
 *    MySQL >= 8.0.19 dan MariaDB >= 10.2, preseden DBV-501 `AlterInboxModulDisiplin`). Bila langkah sesudah DROP gagal, kolom
 *    dan CHECK lama dipasang kembali sebelum galat dilempar.
 *
 * Tanpa migrasi data. down() ditolak selama ada `indikasi_pidana IS NULL` atau `usulan_tingkat = 'tidak_terbukti'` (nilai itu
 * tidak dapat dikembalikan tanpa mengubah artinya).
 */
class AlterDisPemeriksaanAnalisisDbv503 extends Migration
{
    public const TINGKAT_LAMA = ['ringan', 'sedang', 'berat'];

    public const TINGKAT_BARU = ['ringan', 'sedang', 'berat', 'tidak_terbukti'];

    private const CHECK = 'chk_dis_analisis_usulan_tingkat';

    public function up(): void
    {
        $this->exec(
            "ALTER TABLE {$this->t('dis_pemeriksaan')} MODIFY `indikasi_pidana` TINYINT NULL DEFAULT NULL COMMENT '0: tidak ada, 1: ada, NULL: belum dijawab (K-42)'",
            'MODIFY dis_pemeriksaan.indikasi_pidana NULL',
        );

        try {
            $this->gantiUsulan(14, self::TINGKAT_BARU, 8, self::TINGKAT_LAMA);
        } catch (Throwable $e) {
            // Langkah 1 dikembalikan agar up() yang gagal tidak meninggalkan skema setengah jadi.
            try {
                $this->db->query("ALTER TABLE {$this->t('dis_pemeriksaan')} MODIFY `indikasi_pidana` TINYINT NOT NULL DEFAULT 0");
            } catch (Throwable) {
                // Galat asli tetap dilempar.
            }

            throw $e;
        }
    }

    public function down(): void
    {
        if ($this->db->table('dis_pemeriksaan')->where('indikasi_pidana', null)->countAllResults() > 0) {
            throw new RuntimeException('DBV-503: down() ditolak, masih ada dis_pemeriksaan.indikasi_pidana yang belum dijawab (NULL).');
        }

        if ($this->db->table('dis_analisis')->where('usulan_tingkat', 'tidak_terbukti')->countAllResults() > 0) {
            throw new RuntimeException("DBV-503: down() ditolak, masih ada dis_analisis.usulan_tingkat = 'tidak_terbukti'.");
        }

        $this->gantiUsulan(8, self::TINGKAT_LAMA, 14, self::TINGKAT_BARU);
        $this->exec(
            "ALTER TABLE {$this->t('dis_pemeriksaan')} MODIFY `indikasi_pidana` TINYINT NOT NULL DEFAULT 0",
            'MODIFY dis_pemeriksaan.indikasi_pidana NOT NULL',
        );
    }

    /**
     * Lepas CHECK, ubah panjang kolom, pasang CHECK baru; bila gagal sesudah DROP, kolom + CHECK pemulihan dipasang kembali.
     *
     * @param list<string> $baru
     * @param list<string> $pemulihan
     */
    private function gantiUsulan(int $panjang, array $baru, int $panjangPemulihan, array $pemulihan): void
    {
        $tabel = $this->t('dis_analisis');

        $this->exec("ALTER TABLE {$tabel} DROP CONSTRAINT `" . self::CHECK . '`', 'DROP CHECK ' . self::CHECK);

        try {
            $this->exec($this->sqlKolom($tabel, $panjang, $baru), "MODIFY dis_analisis.usulan_tingkat VARCHAR({$panjang})");
            $this->exec($this->sqlCheck($tabel, $baru), 'ADD CHECK ' . self::CHECK);
        } catch (Throwable $e) {
            try {
                $this->db->query($this->sqlKolom($tabel, $panjangPemulihan, $pemulihan));
                $this->db->query($this->sqlCheck($tabel, $pemulihan));
            } catch (Throwable) {
                // Galat asli tetap dilempar.
            }

            throw $e;
        }
    }

    /**
     * @param list<string> $nilai
     */
    private function sqlKolom(string $tabel, int $panjang, array $nilai): string
    {
        return "ALTER TABLE {$tabel} MODIFY `usulan_tingkat` VARCHAR({$panjang}) NULL DEFAULT NULL COMMENT '" . implode(' | ', $nilai) . "'";
    }

    /**
     * @param list<string> $nilai
     */
    private function sqlCheck(string $tabel, array $nilai): string
    {
        $daftar = implode(', ', array_map(static fn (string $v): string => "'{$v}'", $nilai));

        return "ALTER TABLE {$tabel} ADD CONSTRAINT `" . self::CHECK . "` CHECK (`usulan_tingkat` IS NULL OR `usulan_tingkat` IN ({$daftar}))";
    }

    private function t(string $table): string
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-503: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db->escapeIdentifiers($this->db->prefixTable($table));
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-503: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
