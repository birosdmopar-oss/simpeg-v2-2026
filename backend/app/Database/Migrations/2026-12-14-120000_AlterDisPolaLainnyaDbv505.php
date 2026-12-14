<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-505 (K-46, keputusan Sahisnu 14-12-2026: kasus di luar 13 pola Tabel 1 SK Sesmen 116/2026). Dokumen:
 * backend/docs/db-review/DBV-505-pola-lainnya.md.
 *
 * 1. `dis_verifikasi.pola_lainnya_uraian` VARCHAR(200) NULL sesudah `pola_perkiraan` + CHECK
 *    `chk_dis_verifikasi_pola_lainnya_uraian` (`pola_lainnya_uraian` IS NULL OR (`pola_perkiraan` IS NOT NULL AND
 *    `pola_perkiraan` = 0)): uraian perbuatan bila perkiraan pola Tahap 2 = 0 "Di luar Tabel 1 (lainnya)". `IS NOT NULL`
 *    diperlukan karena CHECK yang bernilai UNKNOWN dianggap lolos.
 * 2. `dis_pemeriksaan.pola_lainnya_uraian` VARCHAR(200) NULL sesudah `pola_utama` + CHECK
 *    `chk_dis_pemeriksaan_pola_lainnya_uraian` (bentuk sama atas `pola_utama`): uraian untuk pola utama Tahap 3.
 * 3. `dis_pemeriksaan.keterkaitan` menerima `'tidak_terkait'` ("Tidak terkait Tabel 1"): CHECK `chk_dis_pemeriksaan_keterkaitan`
 *    dilepas, kolom diperlebar `VARCHAR(12)` → `VARCHAR(13)`, lalu CHECK dipasang ulang dengan nama sama (pola DBV-503).
 *
 * Kolom tambahan NULL tanpa migrasi data; kewajiban mengisi uraian (pola 0) dan pasangan pola 0 ⇔ keterkaitan `tidak_terkait`
 * ditegakkan aplikasi. Bila langkah berikutnya gagal, langkah sebelumnya dikembalikan sebelum galat dilempar. down() ditolak
 * selama ada uraian terisi atau `keterkaitan = 'tidak_terkait'` (fail-closed: data tidak dibuang diam-diam).
 */
class AlterDisPolaLainnyaDbv505 extends Migration
{
    public const PANJANG_URAIAN = 200;

    public const KETERKAITAN_LAMA = ['sangat_kuat', 'kuat', 'pendukung'];

    public const KETERKAITAN_BARU = ['sangat_kuat', 'kuat', 'pendukung', 'tidak_terkait'];

    /** tabel => [kolom pola, nama CHECK uraian]. */
    public const URAIAN = [
        'dis_verifikasi'  => ['pola_perkiraan', 'chk_dis_verifikasi_pola_lainnya_uraian'],
        'dis_pemeriksaan' => ['pola_utama', 'chk_dis_pemeriksaan_pola_lainnya_uraian'],
    ];

    private const CHECK_KETERKAITAN = 'chk_dis_pemeriksaan_keterkaitan';

    public function up(): void
    {
        $selesai = [];

        try {
            foreach (self::URAIAN as $tabel => [$pola, $check]) {
                $this->exec(
                    "ALTER TABLE {$this->t($tabel)}"
                    . ' ADD COLUMN `pola_lainnya_uraian` VARCHAR(' . self::PANJANG_URAIAN . ") NULL DEFAULT NULL COMMENT 'uraian perbuatan bila pola = 0 (di luar Tabel 1)' AFTER `{$pola}`,"
                    . " ADD CONSTRAINT `{$check}` CHECK (`pola_lainnya_uraian` IS NULL OR (`{$pola}` IS NOT NULL AND `{$pola}` = 0))",
                    "ADD {$tabel}.pola_lainnya_uraian",
                );
                $selesai[] = $tabel;
            }

            $this->gantiKeterkaitan(13, self::KETERKAITAN_BARU, 12, self::KETERKAITAN_LAMA);
        } catch (Throwable $e) {
            foreach (array_reverse($selesai) as $tabel) {
                try {
                    $this->lepasUraian($tabel);
                } catch (Throwable) {
                    // Galat asli tetap dilempar.
                }
            }

            throw $e;
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::URAIAN) as $tabel) {
            if ($this->db->table($tabel)->where('pola_lainnya_uraian IS NOT NULL')->countAllResults() > 0) {
                throw new RuntimeException("DBV-505: down() ditolak, masih ada {$tabel}.pola_lainnya_uraian yang terisi.");
            }
        }

        if ($this->db->table('dis_pemeriksaan')->where('keterkaitan', 'tidak_terkait')->countAllResults() > 0) {
            throw new RuntimeException("DBV-505: down() ditolak, masih ada dis_pemeriksaan.keterkaitan = 'tidak_terkait'.");
        }

        $this->gantiKeterkaitan(12, self::KETERKAITAN_LAMA, 13, self::KETERKAITAN_BARU);

        foreach (array_reverse(array_keys(self::URAIAN)) as $tabel) {
            $this->lepasUraian($tabel);
        }
    }

    /**
     * CHECK dilepas lebih dulu: MySQL 8.0 dan MariaDB menolak DROP COLUMN atas kolom yang dirujuk CHECK. Bila DROP COLUMN gagal,
     * CHECK dipasang kembali.
     */
    private function lepasUraian(string $tabel): void
    {
        [$pola, $check] = self::URAIAN[$tabel];
        $t              = $this->t($tabel);

        $this->exec("ALTER TABLE {$t} DROP CONSTRAINT `{$check}`", "DROP CHECK {$check}");

        try {
            $this->exec("ALTER TABLE {$t} DROP COLUMN `pola_lainnya_uraian`", "DROP {$tabel}.pola_lainnya_uraian");
        } catch (Throwable $e) {
            try {
                $this->db->query("ALTER TABLE {$t} ADD CONSTRAINT `{$check}` CHECK (`pola_lainnya_uraian` IS NULL OR (`{$pola}` IS NOT NULL AND `{$pola}` = 0))");
            } catch (Throwable) {
                // Galat asli tetap dilempar.
            }

            throw $e;
        }
    }

    /**
     * Lepas CHECK, ubah panjang kolom, pasang CHECK baru; bila gagal sesudah DROP, kolom + CHECK pemulihan dipasang kembali.
     *
     * @param list<string> $baru
     * @param list<string> $pemulihan
     */
    private function gantiKeterkaitan(int $panjang, array $baru, int $panjangPemulihan, array $pemulihan): void
    {
        $tabel = $this->t('dis_pemeriksaan');

        $this->exec("ALTER TABLE {$tabel} DROP CONSTRAINT `" . self::CHECK_KETERKAITAN . '`', 'DROP CHECK ' . self::CHECK_KETERKAITAN);

        try {
            $this->exec($this->sqlKolom($tabel, $panjang, $baru), "MODIFY dis_pemeriksaan.keterkaitan VARCHAR({$panjang})");
            $this->exec($this->sqlCheck($tabel, $baru), 'ADD CHECK ' . self::CHECK_KETERKAITAN);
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
        return "ALTER TABLE {$tabel} MODIFY `keterkaitan` VARCHAR({$panjang}) NULL DEFAULT NULL COMMENT '" . implode(' | ', $nilai) . "'";
    }

    /**
     * @param list<string> $nilai
     */
    private function sqlCheck(string $tabel, array $nilai): string
    {
        $daftar = implode(', ', array_map(static fn (string $v): string => "'{$v}'", $nilai));

        return "ALTER TABLE {$tabel} ADD CONSTRAINT `" . self::CHECK_KETERKAITAN . "` CHECK (`keterkaitan` IS NULL OR `keterkaitan` IN ({$daftar}))";
    }

    private function t(string $table): string
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-505: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db->escapeIdentifiers($this->db->prefixTable($table));
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-505: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
