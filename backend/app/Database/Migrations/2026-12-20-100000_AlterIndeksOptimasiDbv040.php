<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-040 (Q3 optimasi, perintah Horii 20-12 "Jalankan Q3 optimasi") — indeks Histori Approval (`notif_date`) dan Status
 * Layanan (`riwayat_cuti.created_at`, dipakai tulis ulang top-N per cabang CR-331), serta pelepasan dua indeks DBV-039
 * `disiplin_ticket` yang tidak dipakai kueri mana pun. Dokumen: backend/docs/db-review/DBV-040-indeks-histori-status-layanan.md.
 *
 * - ADD semua indeks baru lebih dulu, baru DROP indeks yang dilepas (pola DBV-039).
 * - Tidak mengubah kolom, FK, CHECK, atau migration lama; indeks pendukung FK tidak disentuh (FK `disiplin_ticket` punya
 *   indeksnya sendiri: `fk_id_question_category_i_qc`, dan `sender` tercakup `idx_dticket_sender_status`).
 * - up() gagal → langkah yang sempat dijalankan pada run itu dibalik (indeks baru di-DROP, indeks yang dilepas dibuat lagi);
 *   down() membalik semua langkah (urutan terbalik).
 */
class AlterIndeksOptimasiDbv040 extends Migration
{
    /** nama indeks => [tabel, kolom] */
    public const INDEKS = [
        'idx_absen_ijin_notif' => ['absen_ijin', ['notif_date']],
        'idx_rmj_notif'        => ['riwayat_mutasi_jabatan', ['notif_date']],
        'idx_rkp_notif'        => ['riwayat_kp', ['notif_date']],
        'idx_rpend_notif'      => ['riwayat_pendidikan', ['notif_date']],
        'idx_rdiklat_notif'    => ['riwayat_diklat', ['notif_date']],
        'idx_rkgb_notif'       => ['riwayat_kgb', ['notif_date']],
        'idx_rseminar_notif'   => ['riwayat_seminar', ['notif_date']],
        'idx_rskp_notif'       => ['riwayat_skp', ['notif_date']],
        'idx_rcuti_dibuat_id'  => ['riwayat_cuti', ['created_at', 'id_riwayat_cuti']],
    ];

    /** indeks yang dilepas => [tabel, kolom (untuk dibuat lagi oleh down())] */
    public const DILEPAS = [
        'idx_dticket_sender_diubah'   => ['disiplin_ticket', ['sender', 'updated_at']],
        'idx_dticket_kategori_diubah' => ['disiplin_ticket', ['id_question_category', 'updated_at']],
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

            foreach (self::DILEPAS as $nama => [$tabel]) {
                $this->exec("ALTER TABLE {$this->t($tabel)} DROP INDEX {$this->q($nama)}", "DROP INDEX {$nama}");
                $selesai[] = ['hapus', $nama];
            }
        } catch (Throwable $e) {
            foreach (array_reverse($selesai) as [$jenis, $nama]) {
                try {
                    $jenis === 'tambah'
                        ? $this->db->query("ALTER TABLE {$this->t(self::INDEKS[$nama][0])} DROP INDEX {$this->q($nama)}")
                        : $this->tambah($nama, self::DILEPAS[$nama][0], self::DILEPAS[$nama][1]);
                } catch (Throwable) {
                    // Lanjut; galat asli tetap dilempar.
                }
            }

            throw $e;
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::DILEPAS, true) as $nama => [$tabel, $kolom]) {
            $this->tambah($nama, $tabel, $kolom);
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
            throw new RuntimeException('DBV-040: koneksi database tidak mendukung prefix tabel.');
        }

        return $this->db;
    }

    private function exec(string $sql, string $label): void
    {
        if ($this->db->query($sql) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-040: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
