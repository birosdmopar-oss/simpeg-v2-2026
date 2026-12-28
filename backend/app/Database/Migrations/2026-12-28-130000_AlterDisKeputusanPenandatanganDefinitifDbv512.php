<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-512 (K-58 butir J, keputusan Sahisnu 28-12-2026). Dokumen: backend/docs/db-review/DBV-512-penandatangan-definitif.md.
 *
 * Penandatangan sebenarnya Tahap 5 (DBV-504) hanya mengenal Plt/Plh. Keputusan juga dapat ditandatangani **pejabat definitif lain**
 * (bukan pejabat penetap hasil snapshot matriks), dengan nama dan jabatan sesuai SK di kolom `penandatangan` yang sudah ada.
 *
 * `dis_keputusan.penandatangan_sebagai` menerima `'definitif'`: CHECK `chk_dis_keputusan_penandatangan_sebagai` dilepas, kolom
 * diperlebar `VARCHAR(3)` → `VARCHAR(9)` (tetap NULL), lalu CHECK dipasang ulang dengan nama sama (pola DBV-503/505/510). Bila
 * langkah sesudah DROP gagal, kolom dan CHECK lama dipasang kembali sebelum galat dilempar.
 *
 * Tanpa migrasi data. down() ditolak selama ada `penandatangan_sebagai = 'definitif'` (fail-closed: catatan penandatangan tidak
 * dibuang atau diubah artinya diam-diam).
 */
class AlterDisKeputusanPenandatanganDefinitifDbv512 extends Migration
{
    public const SEBAGAI_LAMA = ['plt', 'plh'];

    public const SEBAGAI_BARU = ['plt', 'plh', 'definitif'];

    private const CHECK = 'chk_dis_keputusan_penandatangan_sebagai';

    public function up(): void
    {
        $this->gantiSebagai(9, self::SEBAGAI_BARU, 3, self::SEBAGAI_LAMA);
    }

    public function down(): void
    {
        if ($this->db->table('dis_keputusan')->where('penandatangan_sebagai', 'definitif')->countAllResults() > 0) {
            throw new RuntimeException("DBV-512: down() ditolak, masih ada dis_keputusan.penandatangan_sebagai = 'definitif'.");
        }

        $this->gantiSebagai(3, self::SEBAGAI_LAMA, 9, self::SEBAGAI_BARU);
    }

    /**
     * Lepas CHECK, ubah panjang kolom, pasang CHECK baru; bila gagal sesudah DROP, kolom + CHECK pemulihan dipasang kembali.
     *
     * @param list<string> $baru
     * @param list<string> $pemulihan
     */
    private function gantiSebagai(int $panjang, array $baru, int $panjangPemulihan, array $pemulihan): void
    {
        $tabel = $this->t('dis_keputusan');

        $this->exec("ALTER TABLE {$tabel} DROP CONSTRAINT `" . self::CHECK . '`', 'DROP CHECK ' . self::CHECK);

        try {
            $this->exec($this->sqlKolom($tabel, $panjang, $baru), "MODIFY dis_keputusan.penandatangan_sebagai VARCHAR({$panjang})");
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
        return "ALTER TABLE {$tabel} MODIFY `penandatangan_sebagai` VARCHAR({$panjang}) NULL DEFAULT NULL COMMENT '" . implode(' | ', $nilai) . "'";
    }

    /**
     * @param list<string> $nilai
     */
    private function sqlCheck(string $tabel, array $nilai): string
    {
        $daftar = implode(', ', array_map(static fn (string $v): string => "'{$v}'", $nilai));

        return "ALTER TABLE {$tabel} ADD CONSTRAINT `" . self::CHECK . "` CHECK (`penandatangan_sebagai` IS NULL OR `penandatangan_sebagai` IN ({$daftar}))";
    }

    private function t(string $table): string
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-512: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db->escapeIdentifiers($this->db->prefixTable($table));
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-512: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
