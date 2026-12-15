<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\ValidationException;
use App\Models\Disiplin\DisParameterModel;

/**
 * Parameter tenggat modul Disiplin (FD-18, K-1, MAKE-503; `pengaturan/parameter`). Kode tetap P02, P03, P04, P05, P07, P08, P09
 * (seed DBV-501); aplikasi hanya mengubah `nilai`. Nilai bulat ≥ 1; P09 (tanggal pemotongan tunkin) 1–28 (AC-D02.4). Perubahan
 * lewat model beraudit (AC-D02.9); nilai sama → tanpa tulis/audit.
 */
final class ParameterDisiplin extends LayananDisiplin
{
    /** Batas atas kolom `nilai` SMALLINT UNSIGNED. */
    private const NILAI_MAKS = 65535;

    /** Parameter bersatuan tanggal (hari dalam bulan): 1–28 agar ada di semua bulan. */
    private const TANGGAL_MAKS = 28;

    /**
     * @return list<array{kode: string, nama: string, nilai: int, satuan: string, acuan: string, kebijakan_internal: bool, diubah_pada: string|null}>
     */
    public function daftar(): array
    {
        $rows = $this->db->table('dis_parameter')->orderBy('kode', 'ASC')->get()->getResultArray();

        return array_map(self::susun(...), $rows);
    }

    /** Nilai parameter `$kode` (dipakai hitung tenggat). */
    public function nilai(string $kode): int
    {
        return (int) $this->ambil($kode)['nilai'];
    }

    /**
     * `PUT pengaturan/parameter/{kode}` `{nilai}`.
     *
     * @param array<string, mixed> $in
     *
     * @return array{kode: string, nama: string, nilai: int, satuan: string, acuan: string, kebijakan_internal: bool, diubah_pada: string|null}
     */
    public function ubah(string $kode, array $in): array
    {
        $lama   = $this->ambil($kode);
        $maks   = (string) $lama['satuan'] === 'tanggal' ? self::TANGGAL_MAKS : self::NILAI_MAKS;
        $pesan  = $maks === self::TANGGAL_MAKS ? 'Nilai harus bilangan bulat 1–' . self::TANGGAL_MAKS . '.' : 'Nilai harus bilangan bulat ≥ 1.';
        $errors = [];
        $nilai  = self::bulatDari($in, 'nilai', 1, $maks, null, $pesan, $errors);
        self::lemparBilaGalat($errors);

        if ($nilai === null) {
            throw ValidationException::forField('nilai', $pesan);
        }

        if ($nilai !== (int) $lama['nilai']) {
            (new DisParameterModel($this->db))->update($lama['kode'], ['nilai' => $nilai, 'updated_at' => self::sekarang()]);
        }

        return self::susun($this->ambil($kode));
    }

    /**
     * @return array<string, mixed>
     */
    private function ambil(string $kode): array
    {
        $r = preg_match('/^P[0-9]{2}\z/', $kode) === 1 ? $this->db->table('dis_parameter')->where('kode', $kode)->get()->getRowArray() : null;

        if (! is_array($r)) {
            throw self::tidakDitemukan();
        }

        return $r;
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array{kode: string, nama: string, nilai: int, satuan: string, acuan: string, kebijakan_internal: bool, diubah_pada: string|null}
     */
    private static function susun(array $r): array
    {
        return [
            'kode'               => (string) $r['kode'],
            'nama'               => (string) $r['nama'],
            'nilai'              => (int) $r['nilai'],
            'satuan'             => (string) $r['satuan'],
            'acuan'              => (string) $r['acuan'],
            'kebijakan_internal' => (int) $r['kebijakan_internal'] === 1,
            'diubah_pada'        => self::iso($r['updated_at']),
        ];
    }
}
