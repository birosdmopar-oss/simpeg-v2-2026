<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\ApiException;
use App\Models\Disiplin\DisMatriksKewenanganModel;
use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * Matriks kewenangan penetap ↔ pemutus keberatan (K-2 = B, PN-D2, MAKE-503; `pengaturan/matriks`). Isi ditetapkan Biro Hukum;
 * Super Admin mengelola baris (tambah, ubah termasuk status 1/2, hapus). `penetapan` = `contoh` | `ditetapkan`; pilihan Tahap 4
 * hanya baris aktif yang `ditetapkan` (AC-D05.5). Penetap unik → 422 `matriks_duplikat`. Hapus fisik hanya bila baris belum dipakai
 * analisis kasus (`dis_analisis.id_matriks`); selain itu 422 `matriks_dipakai` (nonaktifkan). Perubahan diaudit (AC-D02.9).
 */
final class MatriksKewenangan extends LayananDisiplin
{
    public const PESAN_DUPLIKAT = 'Pejabat penetap ini sudah ada di matriks.';

    public const PESAN_DIPAKAI = 'Baris matriks ini sudah dipakai kasus sehingga tidak dapat dihapus. Nonaktifkan baris ini.';

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function daftar(): array
    {
        $rows = $this->db->table('dis_matriks_kewenangan')->where('status !=', self::STATUS_DIHAPUS)
            ->orderBy('order', 'ASC')->orderBy('id_matriks', 'ASC')->get()->getResultArray();

        return ['items' => array_map(fn (array $r): array => $this->bentuk($r), $rows)];
    }

    /**
     * @param array<string, mixed> $in `penetap`, `level`, `pemutus`, `penetapan`, `order?`, `status?`
     *
     * @return array<string, mixed>
     */
    public function buat(array $in): array
    {
        $data = $this->validasi($in, null);
        $now  = self::sekarang();
        $id   = (int) $this->dalamTransaksi(
            fn (): int => (int) (new DisMatriksKewenanganModel($this->db))->insert($data + ['created_at' => $now, 'updated_at' => $now], true),
            self::galatDuplikat(...),
        );

        return $this->detail($id);
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    public function ubah(int $id, array $in): array
    {
        $lama    = $this->ambil($id);
        $data    = $this->validasi($in, $lama);
        $berubah = array_filter($data, static fn (mixed $v, string $k): bool => (string) $lama[$k] !== (string) $v, ARRAY_FILTER_USE_BOTH);

        if ($berubah !== []) {
            $this->dalamTransaksi(
                fn () => (new DisMatriksKewenanganModel($this->db))->update($id, $berubah + ['updated_at' => self::sekarang()]),
                self::galatDuplikat(...),
            );
        }

        return $this->detail($id);
    }

    /**
     * @return array{id: int}
     */
    public function hapus(int $id): array
    {
        $this->ambil($id);

        if ($this->dipakai($id)) {
            throw self::galatKode('matriks_dipakai', self::PESAN_DIPAKAI);
        }

        $this->dalamTransaksi(
            fn () => (new DisMatriksKewenanganModel($this->db))->delete($id),
            static fn (DatabaseException $e): ?ApiException => $e->getCode() === 1451 ? self::galatKode('matriks_dipakai', self::PESAN_DIPAKAI) : null,
        );

        return ['id' => $id];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $id): array
    {
        return $this->bentuk($this->ambil($id));
    }

    public function dipakai(int $id): bool
    {
        return $this->db->table('dis_analisis')->where('id_matriks', $id)->countAllResults() > 0;
    }

    // ------------------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed>      $in
     * @param array<string, mixed>|null $lama
     *
     * @return array{penetap: string, level: string, pemutus: string, penetapan: string, order: int, status: int}
     */
    private function validasi(array $in, ?array $lama): array
    {
        $errors    = [];
        $penetap   = self::teksDari($in, 'penetap', $errors);
        $level     = self::teksDari($in, 'level', $errors);
        $pemutus   = self::teksDari($in, 'pemutus', $errors);
        $penetapan = self::teksDari($in, 'penetapan', $errors);

        if (! isset($errors['penetap'])) {
            if ($penetap === '') {
                $errors['penetap'] = 'Pejabat penetap wajib diisi.';
            } elseif (mb_strlen($penetap) > $this->config->maksPenetap) {
                $errors['penetap'] = "Pejabat penetap maksimal {$this->config->maksPenetap} karakter.";
            }
        }

        if (! isset($errors['level']) && ! array_key_exists($level, ReferensiDisiplin::LEVEL_PENETAP)) {
            $errors['level'] = 'Level penetap tidak valid.';
        }

        if (! isset($errors['pemutus'])) {
            if ($pemutus === '') {
                $errors['pemutus'] = 'Pejabat pemutus keberatan wajib diisi.';
            } elseif (mb_strlen($pemutus) > $this->config->maksPemutus) {
                $errors['pemutus'] = "Pejabat pemutus keberatan maksimal {$this->config->maksPemutus} karakter.";
            }
        }

        if (! isset($errors['penetapan']) && ! array_key_exists($penetapan, ReferensiDisiplin::PENETAPAN)) {
            $errors['penetapan'] = 'Status penetapan tidak valid.';
        }

        $urutan = self::bulatDari($in, 'order', 1, 32767, $lama === null ? 1 : (int) $lama['order'], 'Urutan harus 1–32767.', $errors);
        $status = array_key_exists('status', $in) ? self::statusDari($in['status']) : ($lama === null ? self::STATUS_AKTIF : (int) $lama['status']);

        if ($status === null) {
            $errors['status'] = self::PESAN_STATUS;
        }

        self::lemparBilaGalat($errors);

        $dup = $this->db->table('dis_matriks_kewenangan')->where('penetap', $penetap);

        if ($lama !== null) {
            $dup->where('id_matriks !=', (int) $lama['id_matriks']);
        }

        if ($dup->countAllResults() > 0) {
            throw self::galatKode('matriks_duplikat', self::PESAN_DUPLIKAT, 'penetap');
        }

        return ['penetap' => $penetap, 'level' => $level, 'pemutus' => $pemutus, 'penetapan' => $penetapan, 'order' => (int) $urutan, 'status' => (int) $status];
    }

    private static function galatDuplikat(DatabaseException $e): ?ApiException
    {
        return self::duplikatKunci($e, 'uk_dis_matriks_kewenangan_penetap') ? self::galatKode('matriks_duplikat', self::PESAN_DUPLIKAT, 'penetap') : null;
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array<string, mixed>
     */
    private function bentuk(array $r): array
    {
        $dipakai = $this->dipakai((int) $r['id_matriks']);

        return [
            'id'                      => (int) $r['id_matriks'],
            'penetap'                 => (string) $r['penetap'],
            'level'                   => (string) $r['level'],
            'level_label'             => ReferensiDisiplin::LEVEL_PENETAP[(string) $r['level']] ?? (string) $r['level'],
            'pemutus'                 => (string) $r['pemutus'],
            'penetapan'               => (string) $r['penetapan'],
            'penetapan_label'         => ReferensiDisiplin::PENETAPAN[(string) $r['penetapan']] ?? (string) $r['penetapan'],
            'order'                   => (int) $r['order'],
            'status'                  => (int) $r['status'],
            'bisa_hapus'              => ! $dipakai,
            'alasan_tidak_bisa_hapus' => $dipakai ? self::PESAN_DIPAKAI : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ambil(int $id): array
    {
        $r = $this->db->table('dis_matriks_kewenangan')->where('id_matriks', $id)->where('status !=', self::STATUS_DIHAPUS)->get()->getRowArray();

        if (! is_array($r)) {
            throw self::tidakDitemukan();
        }

        return $r;
    }
}
