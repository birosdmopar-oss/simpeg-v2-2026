<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-507 (MAKE-516, keputusan Sahisnu 24-12-2026 opsi A; seed saja, tanpa ubah struktur). Dokumen:
 * backend/docs/db-review/DBV-507-jenis-dokumen-tanda-terima.md.
 *
 * Form pengajuan upaya administratif oleh terlapor [P v31 `vKeberatan()`] memuat dua berkas: salinan surat keberatan/banding dan
 * tanda terima pengajuan. Seed DBV-501 hanya punya satu kode, D6.2 "Salinan surat keberatan/banding dan tanda terima".
 *
 * 1. Tambah `dis_jenis_dokumen` **D6.5** "Tanda terima pengajuan upaya administratif" (tahap 6, jalur `semua`, status 1). `order`
 *    = `order` terbesar baris tahap 6 (urutan tampil `order`, lalu `kode`, sehingga D6.5 tampil sesudah D6.4 tanpa menggeser baris
 *    lain); tanpa baris tahap 6 = `order` terbesar + 1.
 * 2. Ganti nama **D6.2** menjadi "Salinan surat keberatan/banding" **hanya bila** namanya masih nilai seed DBV-501 (nama yang sudah
 *    diubah Super Admin tidak ditimpa).
 *
 * up() fail-closed: ditolak bila D6.5 sudah ada (baris tidak ditimpa diam-diam). Keduanya dalam satu transaksi. down() ditolak
 * selama D6.5 dipakai `dis_dokumen` (FK); bila tidak, D6.5 dihapus dan nama D6.2 dikembalikan hanya bila masih nilai DBV-507.
 */
class SeedDisJenisDokumenDbv507 extends Migration
{
    public const D65_KODE = 'D6.5';

    public const D65_NAMA = 'Tanda terima pengajuan upaya administratif';

    public const D62_KODE = 'D6.2';

    public const D62_NAMA_LAMA = 'Salinan surat keberatan/banding dan tanda terima';

    public const D62_NAMA_BARU = 'Salinan surat keberatan/banding';

    public function up(): void
    {
        $tabel = $this->t('dis_jenis_dokumen');

        if ($this->db->table('dis_jenis_dokumen')->where('kode', self::D65_KODE)->countAllResults() > 0) {
            throw new RuntimeException('DBV-507: up() ditolak, jenis dokumen D6.5 sudah ada (tidak ditimpa).');
        }

        $tahap6 = $this->db->table('dis_jenis_dokumen')->selectMax('order', 'm')->where('tahap', 6)->get()->getRowArray();
        $semua  = $this->db->table('dis_jenis_dokumen')->selectMax('order', 'm')->get()->getRowArray();
        $order  = $tahap6['m'] ?? null;
        $order  = $order === null ? ((int) ($semua['m'] ?? 0)) + 1 : (int) $order;
        $now    = gmdate('Y-m-d H:i:s');
        $db     = $this->koneksi();

        $db->transBegin();

        try {
            $this->exec(
                "INSERT INTO {$tabel} (`kode`, `nama`, `tahap`, `jalur`, `order`, `status`, `created_at`) VALUES (?, ?, 6, 'semua', ?, 1, ?)",
                [self::D65_KODE, self::D65_NAMA, $order, $now],
                'tambah D6.5',
            );
            $this->exec(
                "UPDATE {$tabel} SET `nama` = ?, `updated_at` = ? WHERE `kode` = ? AND `nama` = ?",
                [self::D62_NAMA_BARU, $now, self::D62_KODE, self::D62_NAMA_LAMA],
                'ganti nama D6.2',
            );
        } catch (Throwable $e) {
            $db->transRollback();

            throw $e;
        }

        $db->transCommit();
    }

    public function down(): void
    {
        if ($this->db->table('dis_dokumen')->where('kode', self::D65_KODE)->countAllResults() > 0) {
            throw new RuntimeException('DBV-507: down() ditolak, jenis dokumen D6.5 sudah dipakai dokumen kasus.');
        }

        $tabel = $this->t('dis_jenis_dokumen');
        $db    = $this->koneksi();

        $db->transBegin();

        try {
            $this->exec("DELETE FROM {$tabel} WHERE `kode` = ?", [self::D65_KODE], 'hapus D6.5');
            $this->exec(
                "UPDATE {$tabel} SET `nama` = ?, `updated_at` = ? WHERE `kode` = ? AND `nama` = ?",
                [self::D62_NAMA_LAMA, gmdate('Y-m-d H:i:s'), self::D62_KODE, self::D62_NAMA_BARU],
                'kembalikan nama D6.2',
            );
        } catch (Throwable $e) {
            $db->transRollback();

            throw $e;
        }

        $db->transCommit();
    }

    private function koneksi(): BaseConnection
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-507: koneksi database tidak mendukung transaksi/prefix tabel.');
        }

        return $this->db;
    }

    private function t(string $table): string
    {
        $db = $this->koneksi();

        return $db->escapeIdentifiers($db->prefixTable($table));
    }

    /**
     * @param list<mixed> $binds
     */
    private function exec(string $sql, array $binds, string $label): void
    {
        if ($this->db->query($sql, $binds) === false) {
            $error = $this->db->error();

            throw new RuntimeException("DBV-507: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
