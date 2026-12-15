<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Penomoran modul Disiplin (K-9, DBV-501 §3.1 Q4, MAKE-503).
 *
 * - Urut per jenis × tahun dari `dis_penomoran` lewat `INSERT … ON DUPLICATE KEY UPDATE urut_terakhir =
 *   LAST_INSERT_ID(urut_terakhir + 1)`: kunci baris penghitung dipegang sampai transaksi pemanggil selesai, sehingga dua
 *   registrasi bersamaan tidak pernah mendapat urut yang sama (AC-D02.6) tanpa kunci tabel. `LAST_INSERT_ID()` bernilai per koneksi.
 * - Dipanggil DI DALAM transaksi pemanggil (registrasi kasus / permohonan koreksi data). Urut yang terambil lalu transaksinya gagal
 *   tidak dipakai ulang (celah nomor diterima [I], DBV-501 §3.1).
 * - Format: kasus `DT-YYYY-NNNN`, koreksi data `KD-YYYY-NNNN`, arsip `ARS-DIS-YYYY-NNNN` = tahun dan urut **kasus** (tanpa
 *   penghitung sendiri). Urut > 9999 tetap ditulis apa adanya (lebar minimum 4 digit).
 * - Tahun = tahun tanggal registrasi menurut WIB (Asia/Jakarta).
 */
final class PenomoranDisiplin
{
    public const JENIS = ['kasus', 'koreksi_data'];

    public function __construct(private readonly BaseConnection $db)
    {
    }

    /** Urut berikutnya untuk `$jenis` di `$tahun` (≥ 1). */
    public function ambil(string $jenis, int $tahun): int
    {
        if (! in_array($jenis, self::JENIS, true)) {
            throw new InvalidArgumentException("Jenis penomoran tidak dikenal: {$jenis}.");
        }

        if ($tahun < 2000 || $tahun > 9999) {
            throw new InvalidArgumentException("Tahun penomoran tidak valid: {$tahun}.");
        }

        $this->db->query(
            'INSERT INTO ' . $this->db->escapeIdentifiers($this->db->prefixTable('dis_penomoran'))
            . ' (`jenis`, `tahun`, `urut_terakhir`) VALUES (?, ?, LAST_INSERT_ID(1))'
            . ' ON DUPLICATE KEY UPDATE `urut_terakhir` = LAST_INSERT_ID(`urut_terakhir` + 1)',
            [$jenis, $tahun],
        );

        return (int) $this->db->query('SELECT LAST_INSERT_ID() AS n')->getRow('n');
    }

    /** Tahun registrasi (WIB) untuk saat `$waktu` (bawaan: sekarang). */
    public static function tahunWib(?DateTimeImmutable $waktu = null): int
    {
        return (int) ($waktu ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('Y');
    }

    public static function nomorKasus(int $tahun, int $urut): string
    {
        return sprintf('DT-%04d-%04d', $tahun, $urut);
    }

    public static function nomorKoreksiData(int $tahun, int $urut): string
    {
        return sprintf('KD-%04d-%04d', $tahun, $urut);
    }

    public static function nomorArsip(int $tahun, int $urut): string
    {
        return sprintf('ARS-DIS-%04d-%04d', $tahun, $urut);
    }
}
