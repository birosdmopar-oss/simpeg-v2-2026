<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-038 (CR-240, putusan Horii 09-12-2026) — indeks aditif `(status)` untuk antrean Butuh Approval terpadu dan badge
 * `ringkasan.butuh_approval` (dihitung setiap poll lonceng). Kueri: per tabel `WHERE status = 0` (StatusRiwayat::berlaku())
 * di cabang UNION ALL; tanpa indeks tujuh tabel ini di-scan penuh per poll. Dokumen:
 * backend/docs/db-review/DBV-038-indeks-status-antrean-approval.md.
 *
 * Tidak mengubah kolom, FK, CHECK, atau migration lama. Indeks `(nip, status, …)` yang ada pada karpeg/kariskarsu tidak
 * bisa dipakai untuk saring `status` saja (kolom kiri `nip`), jadi tetap dibiarkan.
 * up() gagal → indeks yang sempat dibuat pada run itu di-DROP; down() men-DROP ketujuhnya.
 */
class AlterRiwayatIndeksStatusAntrean extends Migration
{
    /** nama indeks => [tabel, kolom] */
    public const INDEKS = [
        'idx_rorganisasi_status' => ['riwayat_organisasi', ['status']],
        'idx_rseminar_status'    => ['riwayat_seminar', ['status']],
        'idx_rkp_status'         => ['riwayat_kp', ['status']],
        'idx_rmj_status'         => ['riwayat_mutasi_jabatan', ['status']],
        'idx_rak_status'         => ['riwayat_ak', ['status']],
        'idx_rkarpeg_status'     => ['riwayat_karpeg', ['status']],
        'idx_rkariskarsu_status' => ['riwayat_kariskarsu', ['status']],
    ];

    public function up(): void
    {
        $dibuat = [];

        try {
            foreach (self::INDEKS as $nama => [$tabel, $kolom]) {
                $daftar = implode(', ', array_map(fn (string $k): string => $this->q($k), $kolom));
                $this->exec("ALTER TABLE {$this->t($tabel)} ADD INDEX {$this->q($nama)} ({$daftar})", "ADD INDEX {$nama}");
                $dibuat[] = $nama;
            }
        } catch (Throwable $e) {
            foreach (array_reverse($dibuat) as $nama) {
                try {
                    $this->db->query("ALTER TABLE {$this->t(self::INDEKS[$nama][0])} DROP INDEX {$this->q($nama)}");
                } catch (Throwable) {
                    // Lanjut; galat asli tetap dilempar.
                }
            }

            throw $e;
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::INDEKS, true) as $nama => [$tabel]) {
            $this->exec("ALTER TABLE {$this->t($tabel)} DROP INDEX {$this->q($nama)}", "DROP INDEX {$nama}");
        }
    }

    private function t(string $table): string
    {
        return $this->q($this->koneksi()->prefixTable($table));
    }

    /** Identifier (nama indeks/kolom) yang di-escape untuk SQL mentah. */
    private function q(string $identifier): string
    {
        return $this->koneksi()->escapeIdentifiers($identifier);
    }

    private function koneksi(): BaseConnection
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-038: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db;
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-038: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
