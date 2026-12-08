<?php

declare(strict_types=1);

namespace App\Libraries\Dashboard\Dokumen;

/**
 * CR-226 Alamat Struktural: perangkaian teks alamat rumah dan kantor, port `L_employee::get_all_alamat`
 * (`libraries/hr/L_employee.php:5955-6152`) [K]. B-5 [V2]: tanpa HTML — `<br/>` legacy menjadi baris baru "\n", `nl2br`
 * dibuang (baris baru isi alamat dipertahankan apa adanya). Murni, tanpa DB.
 */
final class AlamatDokumen
{
    /** Kode "LAIN-LAIN" master wilayah alamat kantor (LE:6036-6083). */
    private const LAIN_KELURAHAN = '9999999999';

    private const LAIN_KECAMATAN = '9999999';

    private const LAIN_KABKOTA = '9999';

    private const LAIN_PROVINSI = '9999999';

    private function __construct()
    {
    }

    /**
     * Alamat rumah (`pegawai_alamat`) + "No. HP" (LE:5955-6011): alamat; "Kel. …, Kec. …"; "kab/kota, provinsi, kode pos".
     *
     * @param array<string, mixed> $r kolom `pegawai_alamat` + `no_hp`
     */
    public static function rumah(array $r): string
    {
        $kelKec  = [];
        $kabProv = [];

        if (self::isi($r, 'kelurahan') !== '') {
            $kelKec[] = 'Kel. ' . self::judul(self::pilih($r, 'kelurahan'));
        }

        if (self::isi($r, 'kecamatan') !== '') {
            $kelKec[] = 'Kec. ' . self::judul(self::pilih($r, 'kecamatan'));
        }

        if (self::isi($r, 'kabupaten_kota') !== '') {
            $kabProv[] = self::judul(self::pilih($r, 'kabupaten_kota'));
        }

        if (self::isi($r, 'provinsi') !== '') {
            $kabProv[] = self::isi($r, 'provinsi') === 'LAIN-LAIN' && self::isi($r, 'provinsi_lain') !== ''
                ? self::judul(self::isi($r, 'provinsi_lain'))
                : self::provinsi(self::isi($r, 'provinsi'));
        }

        if (self::isi($r, 'kd_pos') !== '') {
            $kabProv[] = self::isi($r, 'kd_pos');
        }

        // [K] LE:6000: baris alamat selalu dimasukkan (bisa kosong).
        $baris = [(string) ($r['alamat'] ?? '')];

        if ($kelKec !== []) {
            $baris[] = implode(', ', $kelKec);
        }

        if ($kabProv !== []) {
            $baris[] = implode(', ', $kabProv);
        }

        if (self::isi($r, 'no_hp') !== '') {
            $baris[] = 'No. HP : ' . self::isi($r, 'no_hp');
        }

        return trim(implode("\n", $baris));
    }

    /**
     * Alamat kantor (`pegawai_alamat_kantor`, awalan `pak_`) + email akun (LE:6014-6146); kosong bila provinsi kantor
     * kosong (LE:6015).
     *
     * @param array<string, mixed> $r
     */
    public static function kantor(array $r): string
    {
        if (self::isi($r, 'pak_provinsi') === '') {
            return '';
        }

        $nk = [];

        if (self::isi($r, 'pak_nama_kantor') !== '') {
            $nk[] = self::isi($r, 'pak_nama_kantor');
        }

        if (self::isi($r, 'pak_lantai') !== '') {
            $nk[] = 'Lantai ' . self::isi($r, 'pak_lantai');
        }

        $baris = [];

        if ($nk !== []) {
            $baris[] = implode(' ', $nk);
        }

        $baris[] = (string) ($r['pak_alamat'] ?? '');

        $kelKec = [];

        if (self::isi($r, 'pak_id_kelurahan') === self::LAIN_KELURAHAN && self::isi($r, 'pak_kelurahan_lain') !== '') {
            $kelKec[] = 'Kel. ' . self::judul(self::isi($r, 'pak_kelurahan_lain'));
        } elseif (self::isi($r, 'pak_kelurahan') !== '') {
            $kelKec[] = 'Kel. ' . self::judul(self::isi($r, 'pak_kelurahan'));
        }

        if (self::isi($r, 'pak_id_kecamatan') === self::LAIN_KECAMATAN && self::isi($r, 'pak_kecamatan_lain') !== '') {
            $kelKec[] = 'Kec. ' . self::judul(self::isi($r, 'pak_kecamatan_lain'));
        } elseif (self::isi($r, 'pak_kecamatan') !== '') {
            $kelKec[] = 'Kec. ' . self::judul(self::isi($r, 'pak_kecamatan'));
        }

        if ($kelKec !== []) {
            $baris[] = implode(', ', $kelKec);
        }

        $kabProv = [];

        if (self::isi($r, 'pak_id_kabupaten_kota') === self::LAIN_KABKOTA && self::isi($r, 'pak_kabupaten_kota_lain') !== '') {
            $kabProv[] = self::judul(self::isi($r, 'pak_kabupaten_kota_lain'));
        } elseif (self::isi($r, 'pak_kabupaten_kota') !== '') {
            $kabProv[] = self::judul(self::isi($r, 'pak_kabupaten_kota'));
        }

        if (self::isi($r, 'pak_id_provinsi') === self::LAIN_PROVINSI && self::isi($r, 'pak_provinsi_lain') !== '') {
            $kabProv[] = self::judul(self::isi($r, 'pak_provinsi_lain'));
        } else {
            $kabProv[] = self::provinsi(self::isi($r, 'pak_provinsi'));
        }

        if (self::isi($r, 'pak_kd_pos') !== '') {
            $kabProv[] = self::isi($r, 'pak_kd_pos');
        }

        $baris[] = implode(', ', $kabProv);

        if (self::isi($r, 'pak_telp') !== '') {
            $baris[] = 'Telp : ' . self::isi($r, 'pak_telp');
        }

        if (self::isi($r, 'pak_faks') !== '') {
            $baris[] = 'Faks : ' . self::isi($r, 'pak_faks');
        }

        if (self::isi($r, 'email') !== '') {
            $baris[] = 'E-mail : ' . self::isi($r, 'email');
        }

        return trim(implode("\n", array_filter($baris, static fn (string $b): bool => $b !== '')));
    }

    /**
     * Nilai LAIN-LAIN → kolom `_lain` bila terisi (alamat rumah, LE:5958-5984).
     *
     * @param array<string, mixed> $r
     */
    private static function pilih(array $r, string $kolom): string
    {
        return self::isi($r, $kolom) === 'LAIN-LAIN' && self::isi($r, $kolom . '_lain') !== ''
            ? self::isi($r, $kolom . '_lain')
            : self::isi($r, $kolom);
    }

    /**
     * Provinsi: huruf kecil lalu Title Case, kecuali "DKI Jakarta"/"DI Yogyakarta" (LE:5986-5994).
     */
    private static function provinsi(string $nilai): string
    {
        $p = mb_strtolower($nilai);

        return match ($p) {
            'dki jakarta'   => 'DKI Jakarta',
            'di yogyakarta' => 'DI Yogyakarta',
            default         => ucwords($p),
        };
    }

    /** `ucwords(strtolower(stripslashes(…)))` legacy. */
    private static function judul(string $nilai): string
    {
        return ucwords(mb_strtolower($nilai));
    }

    /**
     * @param array<string, mixed> $r
     */
    private static function isi(array $r, string $kolom): string
    {
        $v = $r[$kolom] ?? null;

        return $v === null ? '' : stripslashes(trim((string) $v));
    }
}
