<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * DBV-041 (CR-392, putusan Horii 25-12-2026 atas K-24) — `news.gambar`: kunci storage gambar berita yang tampil di kartu
 * portal, Beranda, dan kepala detail. Berkas disimpan privat (pola `news.lampiran`, Q7-14), DB hanya menyimpan kunci
 * relatif `berita/<hex32>.<ext>`.
 *
 * Kolom nullable, tanpa indeks/CHECK/FK, tanpa migrasi data: NULL = tanpa gambar, tampil ikon bawaan seperti sebelumnya.
 * Dokumen: backend/docs/db-review/DBV-041-news-gambar.md — JANGAN dijalankan di Dev/Production sebelum disetujui DB Validator.
 */
class AlterNewsGambarDbv041 extends Migration
{
    public function up(): void
    {
        $this->koneksi()->query('ALTER TABLE ' . $this->t('news') . " ADD COLUMN `gambar` VARCHAR(255) NULL DEFAULT NULL
            COMMENT 'CR-392: kunci storage gambar berita (pola lampiran, Q7-14); NULL = tanpa gambar' AFTER `lampiran`");
    }

    public function down(): void
    {
        $this->koneksi()->query('ALTER TABLE ' . $this->t('news') . ' DROP COLUMN `gambar`');
    }

    private function t(string $table): string
    {
        return $this->koneksi()->escapeIdentifiers($this->koneksi()->prefixTable($table));
    }

    private function koneksi(): BaseConnection
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-041: koneksi database tidak didukung.');
        }

        return $this->db;
    }
}
