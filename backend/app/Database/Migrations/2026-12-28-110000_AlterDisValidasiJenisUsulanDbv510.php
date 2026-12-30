<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-510 (rancangan disetujui Sahisnu 28-12-2026; MAKE-510 Validasi). Dokumen: backend/docs/db-review/DBV-510-validasi-jenis-usulan.md.
 *
 * `dis_validasi.jenis_usulan` menerima `'penugasan_berisiko'` (hasil validasi penugasan berisiko dicatat; SK Sesmen 116/2026 Lampiran
 * huruf D angka 2): CHECK `chk_dis_validasi_jenis_usulan` dilepas, kolom diperlebar `VARCHAR(7)` → `VARCHAR(18)` (tetap NOT NULL),
 * lalu CHECK dipasang ulang dengan nama sama (`DROP CONSTRAINT`: MySQL >= 8.0.19 dan MariaDB >= 10.2, pola DBV-503/505). Bila
 * langkah sesudah DROP gagal, kolom dan CHECK lama dipasang kembali sebelum galat dilempar.
 *
 * Tanpa migrasi data. down() ditolak selama ada `jenis_usulan = 'penugasan_berisiko'` (fail-closed: catatan validasi tidak dibuang
 * atau diubah artinya diam-diam).
 */
class AlterDisValidasiJenisUsulanDbv510 extends Migration
{
    public const JENIS_LAMA = ['promosi', 'mutasi'];

    public const JENIS_BARU = ['promosi', 'mutasi', 'penugasan_berisiko'];

    private const CHECK = 'chk_dis_validasi_jenis_usulan';

    public function up(): void
    {
        $this->gantiJenis(18, self::JENIS_BARU, 7, self::JENIS_LAMA);
    }

    public function down(): void
    {
        if ($this->db->table('dis_validasi')->where('jenis_usulan', 'penugasan_berisiko')->countAllResults() > 0) {
            throw new RuntimeException("DBV-510: down() ditolak, masih ada dis_validasi.jenis_usulan = 'penugasan_berisiko'.");
        }

        $this->gantiJenis(7, self::JENIS_LAMA, 18, self::JENIS_BARU);
    }

    /**
     * Lepas CHECK, ubah panjang kolom, pasang CHECK baru; bila gagal sesudah DROP, kolom + CHECK pemulihan dipasang kembali.
     *
     * @param list<string> $baru
     * @param list<string> $pemulihan
     */
    private function gantiJenis(int $panjang, array $baru, int $panjangPemulihan, array $pemulihan): void
    {
        $tabel = $this->t('dis_validasi');

        $this->exec("ALTER TABLE {$tabel} DROP CONSTRAINT `" . self::CHECK . '`', 'DROP CHECK ' . self::CHECK);

        try {
            $this->exec($this->sqlKolom($tabel, $panjang, $baru), "MODIFY dis_validasi.jenis_usulan VARCHAR({$panjang})");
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
        return "ALTER TABLE {$tabel} MODIFY `jenis_usulan` VARCHAR({$panjang}) NOT NULL COMMENT '" . implode(' | ', $nilai) . "'";
    }

    /**
     * @param list<string> $nilai
     */
    private function sqlCheck(string $tabel, array $nilai): string
    {
        $daftar = implode(', ', array_map(static fn (string $v): string => "'{$v}'", $nilai));

        return "ALTER TABLE {$tabel} ADD CONSTRAINT `" . self::CHECK . "` CHECK (`jenis_usulan` IN ({$daftar}))";
    }

    private function t(string $table): string
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-510: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db->escapeIdentifiers($this->db->prefixTable($table));
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-510: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
