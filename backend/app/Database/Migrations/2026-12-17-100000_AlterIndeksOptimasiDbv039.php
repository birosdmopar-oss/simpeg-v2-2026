<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-039 (CR-318, audit optimasi 17-12 P2, perintah Horii "Jalankan P1 P2 P3") — indeks gabungan aditif untuk kueri
 * yang paling sering/berat menurut audit, dipasang bersama rewrite sargable (`DATE()`/`YEAR()` dihapus dari kolom).
 * Dokumen: backend/docs/db-review/DBV-039-indeks-optimasi.md.
 *
 * - Hanya ADD INDEX, kecuali `riwayat_lckh.nip_atasan_status` (nip_atasan, status) yang DIGANTI indeks yang mencakupnya
 *   `(nip_atasan, status, tgl_laporan)` — awalan sama, jadi kueri lama tetap terlayani; `riwayat_lckh` net +1 indeks.
 * - Tidak mengubah kolom, FK, CHECK, atau migration lama; indeks pendukung FK yang ada tidak disentuh.
 * - up() gagal → langkah yang sempat dijalankan pada run itu dibalik (indeks baru di-DROP, indeks lama dibuat lagi);
 *   down() membalik semua langkah (urutan terbalik).
 */
class AlterIndeksOptimasiDbv039 extends Migration
{
    /** nama indeks => [tabel, kolom] */
    public const INDEKS = [
        'idx_rskpp_periode_status_nip'    => ['riwayat_skp_periodik', ['periode_id', 'status', 'nip']],
        'idx_absen_ijin_parent_status'    => ['absen_ijin', ['id_parent', 'status']],
        'idx_absen_ijin_nip_status_mulai' => ['absen_ijin', ['nip', 'status', 'date_start']],
        'idx_rlckh_nip_status_tgl'        => ['riwayat_lckh', ['nip', 'status', 'tgl_laporan']],
        'idx_rlckh_atasan_status_tgl'     => ['riwayat_lckh', ['nip_atasan', 'status', 'tgl_laporan']],
        'idx_rcuti_status_mulai_akhir'    => ['riwayat_cuti', ['status', 'tgl_mulai', 'tgl_akhir']],
        'idx_rcuti_mulai_id'              => ['riwayat_cuti', ['tgl_mulai', 'id_riwayat_cuti']],
        'idx_rmj_nip_status_jenis_tmt'    => ['riwayat_mutasi_jabatan', ['nip', 'status', 'jenis_jabatan', 'tmtsk']],
        'idx_rkp_nip_status_tmt'          => ['riwayat_kp', ['nip', 'status', 'tmtsk']],
        'idx_dticket_sender_diubah'       => ['disiplin_ticket', ['sender', 'updated_at']],
        'idx_dticket_kategori_diubah'     => ['disiplin_ticket', ['id_question_category', 'updated_at']],
    ];

    /** indeks lama yang diganti => [tabel, kolom lama, indeks pengganti] */
    public const DIGANTI = [
        'nip_atasan_status' => ['riwayat_lckh', ['nip_atasan', 'status'], 'idx_rlckh_atasan_status_tgl'],
    ];

    public function up(): void
    {
        /** @var list<array{0: string, 1: string}> $selesai langkah [jenis, nama] untuk dibalik bila gagal */
        $selesai = [];

        try {
            foreach (self::INDEKS as $nama => [$tabel, $kolom]) {
                $this->tambah($nama, $tabel, $kolom);
                $selesai[] = ['tambah', $nama];
            }

            foreach (self::DIGANTI as $lama => [$tabel]) {
                $this->exec("ALTER TABLE {$this->t($tabel)} DROP INDEX {$this->q($lama)}", "DROP INDEX {$lama}");
                $selesai[] = ['hapus', $lama];
            }
        } catch (Throwable $e) {
            foreach (array_reverse($selesai) as [$jenis, $nama]) {
                try {
                    $jenis === 'tambah'
                        ? $this->db->query("ALTER TABLE {$this->t(self::INDEKS[$nama][0])} DROP INDEX {$this->q($nama)}")
                        : $this->tambah($nama, self::DIGANTI[$nama][0], self::DIGANTI[$nama][1]);
                } catch (Throwable) {
                    // Lanjut; galat asli tetap dilempar.
                }
            }

            throw $e;
        }
    }

    public function down(): void
    {
        foreach (self::DIGANTI as $lama => [$tabel, $kolom]) {
            $this->tambah($lama, $tabel, $kolom);
        }

        foreach (array_reverse(self::INDEKS, true) as $nama => [$tabel]) {
            $this->exec("ALTER TABLE {$this->t($tabel)} DROP INDEX {$this->q($nama)}", "DROP INDEX {$nama}");
        }
    }

    /**
     * @param list<string> $kolom
     */
    private function tambah(string $nama, string $tabel, array $kolom): void
    {
        $daftar = implode(', ', array_map(fn (string $k): string => $this->q($k), $kolom));
        $this->exec("ALTER TABLE {$this->t($tabel)} ADD INDEX {$this->q($nama)} ({$daftar})", "ADD INDEX {$nama}");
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
            throw new RuntimeException('DBV-039: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db;
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-039: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
