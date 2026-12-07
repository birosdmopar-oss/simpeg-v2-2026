<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * DBV-037 (CR-228, putusan Horii 07-12-2026 K1/K2) — `pegawai_hist.kolom_diajukan`: daftar KELOMPOK isian biodata yang
 * diajukan satu pengajuan (`KelompokBiodata`, dipisah koma, mis. `agama,email,npwp`). Dasar kunci pengajuan per field:
 * field yang sedang ditinjau tidak bisa diajukan lagi, approve hanya menyalin kelompok pengajuan itu.
 *
 * Kolom nullable tanpa DEFAULT selain NULL, tanpa indeks (pemeriksaan per NIP memakai indeks `nip` yang ada), tanpa CHECK
 * baru, tanpa migrasi data: NULL (pengajuan lama/impor legacy) = mengunci SEMUA kelompok dan approve menyalin seperti
 * sebelum CR-228. Dokumen: backend/docs/db-review/DBV-037-pegawai-hist-kolom-diajukan.md — JANGAN dijalankan di
 * Dev/Production sebelum disetujui DB Validator.
 */
class AlterPegawaiHistKolomDiajukan extends Migration
{
    public function up(): void
    {
        $this->koneksi()->query('ALTER TABLE ' . $this->t('pegawai_hist') . " ADD COLUMN `kolom_diajukan` VARCHAR(500) NULL DEFAULT NULL
            COMMENT 'CR-228: kelompok isian biodata yang diajukan (dipisah koma); NULL = pengajuan lama, mengunci semua' AFTER `flag_update`");
    }

    public function down(): void
    {
        $this->koneksi()->query('ALTER TABLE ' . $this->t('pegawai_hist') . ' DROP COLUMN `kolom_diajukan`');
    }

    private function t(string $table): string
    {
        return $this->koneksi()->escapeIdentifiers($this->koneksi()->prefixTable($table));
    }

    private function koneksi(): BaseConnection
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-037: koneksi database tidak didukung.');
        }

        return $this->db;
    }
}
