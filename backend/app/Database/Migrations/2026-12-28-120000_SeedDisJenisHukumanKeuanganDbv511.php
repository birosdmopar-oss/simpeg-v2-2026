<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;
use Throwable;

/**
 * DBV-511 (K-45 diputuskan Sahisnu 28-12-2026; seed saja, tanpa ubah struktur). Dokumen:
 * backend/docs/db-review/DBV-511-jenis-hukuman-dampak-keuangan.md.
 *
 * Seed DBV-501 (dari prototipe) menandai lima jenis hukuman berat "tanpa dampak keuangan", padahal kelimanya mengubah tunjangan
 * atau menghentikan gaji. Baris berikut diberi `berdampak_keuangan = 1` dan `keterangan_keuangan` sesuai keputusan Sahisnu:
 * b1/b2/b3 (PNS) dan pb2/pb3 (PPPK), dikenali dari kunci unik `untuk` + `nama` seed DBV-501.
 *
 * Hanya baris yang masih bernilai seed lama (`berdampak_keuangan = 0` dan `keterangan_keuangan IS NULL`) yang diubah, sehingga
 * ubahan Super Admin tidak ditimpa (pola DBV-507). up() idempoten: baris yang sudah bernilai baru atau sudah diubah dilewati; baris
 * yang dilewati karena nama/nilai sudah diubah dicatat ke log migration (`warning`).
 * down() mengembalikan nilai lama hanya pada baris yang masih bernilai DBV-511, dan ditolak (fail-closed) selama ada keputusan
 * kasus atau simpanan hukuman semula (DBV-506) yang memakai salah satu jenis itu dengan dampak keuangan = ya: kasus tersebut sudah
 * dialirkan ke Tahap 8 dan cakupan Biro Keuangan menurut nilai baru, sehingga master tidak boleh diam-diam kembali bertentangan.
 */
class SeedDisJenisHukumanKeuanganDbv511 extends Migration
{
    /**
     * Kode baris (rujukan K-45) => [untuk, nama seed DBV-501, keterangan_keuangan baru].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    public const BARIS = [
        'b1'  => ['PNS', 'Penurunan jabatan setingkat lebih rendah selama 12 bulan', 'Tunjangan kinerja disesuaikan dengan kelas jabatan yang lebih rendah selama 12 bulan'],
        'b2'  => ['PNS', 'Pembebasan dari jabatan menjadi pelaksana selama 12 bulan', 'Tunjangan jabatan dihentikan dan tunjangan kinerja disesuaikan dengan jabatan pelaksana selama 12 bulan'],
        'b3'  => ['PNS', 'Pemberhentian dengan hormat tidak atas permintaan sendiri sebagai PNS', 'Gaji dan tunjangan dihentikan sejak pemberhentian berlaku'],
        'pb2' => ['PPPK', 'Pemutusan hubungan perjanjian kerja dengan hormat tidak atas permintaan sendiri', 'Gaji dan tunjangan dihentikan sejak pemutusan hubungan perjanjian kerja berlaku'],
        'pb3' => ['PPPK', 'Pemutusan hubungan perjanjian kerja tidak dengan hormat', 'Gaji dan tunjangan dihentikan sejak pemutusan hubungan perjanjian kerja berlaku'],
    ];

    public function up(): void
    {
        $tabel = $this->t('dis_jenis_hukuman');
        $now   = gmdate('Y-m-d H:i:s');

        $this->dalamTransaksi(function () use ($tabel, $now): void {
            foreach (self::BARIS as $kode => [$untuk, $nama, $keterangan]) {
                $this->exec(
                    "UPDATE {$tabel} SET `berdampak_keuangan` = 1, `keterangan_keuangan` = ?, `updated_at` = ?"
                    . ' WHERE `untuk` = ? AND `nama` = ? AND `berdampak_keuangan` = 0 AND `keterangan_keuangan` IS NULL',
                    [$keterangan, $now, $untuk, $nama],
                    "tandai {$kode} berdampak keuangan",
                );

                if ($this->koneksi()->affectedRows() === 0) {
                    $this->catatDilewati($kode, $untuk, $nama, $keterangan);
                }
            }
        });
    }

    /**
     * Baris yang tidak diubah up() dicatat ke log migration (review Sahisnu 28-12-2026): nama sudah diganti (baris tidak
     * ditemukan) atau nilai sudah diubah Super Admin. Baris yang sudah bernilai DBV-511 (up() kedua) tidak dicatat sebagai
     * peringatan.
     */
    private function catatDilewati(string $kode, string $untuk, string $nama, string $keterangan): void
    {
        $row = $this->db->table('dis_jenis_hukuman')->select('berdampak_keuangan, keterangan_keuangan')
            ->where('untuk', $untuk)->where('nama', $nama)->get()->getRowArray();

        if ($row === null) {
            log_message('warning', "DBV-511: {$kode} dilewati, jenis hukuman {$untuk} \"{$nama}\" tidak ditemukan (nama sudah diubah?).");

            return;
        }

        if ((int) $row['berdampak_keuangan'] === 1 && $row['keterangan_keuangan'] === $keterangan) {
            log_message('info', "DBV-511: {$kode} sudah bernilai DBV-511.");

            return;
        }

        $teks = $row['keterangan_keuangan'] === null ? 'NULL' : '"' . $row['keterangan_keuangan'] . '"';
        log_message('warning', "DBV-511: {$kode} dilewati, nilai sudah diubah (berdampak_keuangan=" . (int) $row['berdampak_keuangan'] . ", keterangan_keuangan={$teks}).");
    }

    public function down(): void
    {
        $ids = $this->idBernilaiBaru();

        if ($ids !== []) {
            $keputusan = $this->db->table('dis_keputusan')->whereIn('id_jenis_hukuman', $ids)->where('hk_berdampak_keuangan', 1)->countAllResults();
            $semula    = $this->db->table('dis_upaya_administratif')->whereIn('id_jenis_hukuman_semula', $ids)->where('hk_semula_berdampak_keuangan', 1)->countAllResults();

            if ($keputusan + $semula > 0) {
                throw new RuntimeException('DBV-511: down() ditolak, sudah ada keputusan kasus yang memakai jenis hukuman DBV-511 dengan dampak keuangan = ya.');
            }
        }

        $tabel = $this->t('dis_jenis_hukuman');
        $now   = gmdate('Y-m-d H:i:s');

        $this->dalamTransaksi(function () use ($tabel, $now): void {
            foreach (self::BARIS as $kode => [$untuk, $nama, $keterangan]) {
                $this->exec(
                    "UPDATE {$tabel} SET `berdampak_keuangan` = 0, `keterangan_keuangan` = NULL, `updated_at` = ?"
                    . ' WHERE `untuk` = ? AND `nama` = ? AND `berdampak_keuangan` = 1 AND `keterangan_keuangan` = ?',
                    [$now, $untuk, $nama, $keterangan],
                    "kembalikan {$kode}",
                );
            }
        });
    }

    /**
     * Id baris yang saat ini masih bernilai DBV-511 (hanya baris ini yang akan dikembalikan down()).
     *
     * @return list<int>
     */
    private function idBernilaiBaru(): array
    {
        $ids = [];

        foreach (self::BARIS as [$untuk, $nama, $keterangan]) {
            $row = $this->db->table('dis_jenis_hukuman')->select('id_jenis_hukuman')
                ->where('untuk', $untuk)->where('nama', $nama)->where('berdampak_keuangan', 1)->where('keterangan_keuangan', $keterangan)
                ->get()->getRowArray();

            if ($row !== null) {
                $ids[] = (int) $row['id_jenis_hukuman'];
            }
        }

        return $ids;
    }

    private function dalamTransaksi(callable $kerja): void
    {
        $db = $this->koneksi();
        $db->transBegin();

        try {
            $kerja();
        } catch (Throwable $e) {
            $db->transRollback();

            throw $e;
        }

        $db->transCommit();
    }

    private function koneksi(): BaseConnection
    {
        if (! $this->db instanceof BaseConnection) {
            throw new RuntimeException('DBV-511: koneksi database tidak mendukung transaksi/prefix tabel.');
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

            throw new RuntimeException("DBV-511: {$label} gagal (" . $error['code'] . '): ' . $error['message'], (int) $error['code']);
        }
    }
}
