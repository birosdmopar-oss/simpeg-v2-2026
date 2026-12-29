<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * DBV-042 (CR-399, putusan Horii 26-12-2026, Figma Flow 49 `3315:314388`) — `news.keterangan_gambar`: teks polos satu baris
 * yang tampil di bawah gambar pada halaman detail berita.
 *
 * Kolom nullable, tanpa indeks/CHECK/FK, tanpa migrasi data: NULL = tanpa keterangan.
 * Dokumen: backend/docs/db-review/DBV-042-news-keterangan-gambar.md — JANGAN dijalankan di Dev/Production sebelum disetujui DB Validator.
 */
class AlterNewsKeteranganGambarDbv042 extends Migration
{
    public function up(): void
    {
        $this->koneksi()->query('ALTER TABLE ' . $this->t('news') . " ADD COLUMN `keterangan_gambar` VARCHAR(255) NULL DEFAULT NULL
            COMMENT 'CR-399: keterangan di bawah gambar berita (teks polos); NULL = tanpa keterangan' AFTER `gambar`");
    }

    public function down(): void
    {
        $this->koneksi()->query('ALTER TABLE ' . $this->t('news') . ' DROP COLUMN `keterangan_gambar`');
    }

    private function t(string $table): string
    {
        return $this->koneksi()->escapeIdentifiers($this->koneksi()->prefixTable($table));
    }

    private function koneksi(): BaseConnection
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-042: koneksi database tidak didukung.');
        }

        return $this->db;
    }
}
