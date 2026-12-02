<?php

declare(strict_types=1);

namespace App\Libraries\Presensi\Slip;

use App\Libraries\MasterData\WebConfigTypes;
use App\Libraries\Pdf\KopDokumen;
use App\Libraries\Pdf\KopResmi;

/**
 * Kop PDF slip gaji dari nilai `web_config` (PRD 5A §7.3.6, G-09) — dipakai service slip sebelum membentuk
 * {@see DataPdfSlip}; generator PDF tidak me-resolve path sendiri.
 *
 * - Teks kop: nama lewat rantai tunggal {@see KopResmi::nama()} (`pdf_header_nama_kementerian` → `nama_kementerian` →
 *   bawaan; teks polos satu baris), `pdf_header_nama_unit`,
 *   `pdf_header_alamat_kementerian` (HTML tersanitasi saat simpan).
 * - **Aturan kop legacy (CR-207, keputusan Horii 02-12-2026 "ikut legacy"):** isi kop slip HANYA dari `web_config`
 *   global, sama untuk semua pegawai — tidak memakai unit/satker pegawai, `alamat_pdf_header`, atau logo satker (unit 6/7
 *   tanpa aturan khusus) [K `Lsl_gaji.php:541-549`, `sl_gaji/print/cetak.php:107-136`]; berbeda dengan kop DRH.
 *   `pdf_header_nama_unit` kosong (teks polosnya) → {@see self::NAMA_UNIT_BAWAAN} [K `Lsl_gaji.php:542`]. Baris 1 dan
 *   alamat tetap rantai v2 (keputusan reviewer CR-207 K2: tanpa literal alamat kantor di repo).
 * - Logo: `logo_kementerian_pdf` (kiri) dan `logo_wonderful_pdf` (kanan), tipe ASSET_PATH = path relatif dari akar aset
 *   v2 (`Config\Presensi::$akarAset`). Kosong / tidak sah (path absolut, `..`, ekstensi lain) / berkas tidak ada / keluar
 *   dari akar (symlink) → `null`, dan kop memakai logo bawaan repo (CR-191; sebelumnya tanpa logo). Cek PNG/JPEG isi
 *   berkas di {@see \App\Libraries\Pdf\KopResmi}.
 * - Nama instansi pada kalimat "adalah benar pegawai …": `nama_kementerian`; kosong → literal legacy [K]
 *   {@see KopDokumen::NAMA_INSTANSI_BAWAAN} (satu sumber, CR-066).
 */
final class KopSlip
{
    /** Baris 2 kop slip bila `pdf_header_nama_unit` kosong [K `Lsl_gaji.php:542`] (CR-207). */
    public const NAMA_UNIT_BAWAAN = 'SEKRETARIAT KEMENTERIAN';

    /**
     * @param array<string, mixed> $wc nilai `WebConfigService::mentah()` (CR-207; `values()` membuang HTML legacy `<br>`)
     *
     * @return array{kop: array{nama_kementerian: string, nama_unit: string, alamat: string}, logoKiri: string|null, logoKanan: string|null, namaInstansi: string}
     */
    public static function dariWebConfig(array $wc, string $akarAset): array
    {
        $namaKementerian = self::teks($wc['nama_kementerian'] ?? null);
        $namaUnit        = self::teks($wc['pdf_header_nama_unit'] ?? null);

        return [
            'kop' => [
                // Rantai tunggal semua PDF (CR-191): header → nama_kementerian → bawaan; teks polos satu baris.
                'nama_kementerian' => KopResmi::nama($wc),
                'nama_unit'        => KopResmi::satuBaris($namaUnit) !== '' ? $namaUnit : self::NAMA_UNIT_BAWAAN,
                'alamat'           => self::teks($wc['pdf_header_alamat_kementerian'] ?? null),
            ],
            'logoKiri'     => self::resolveAset($akarAset, $wc['logo_kementerian_pdf'] ?? null),
            'logoKanan'    => self::resolveAset($akarAset, $wc['logo_wonderful_pdf'] ?? null),
            'namaInstansi' => $namaKementerian !== '' ? $namaKementerian : KopDokumen::NAMA_INSTANSI_BAWAAN,
        ];
    }

    /**
     * Path absolut berkas aset dari path relatif ASSET_PATH; null bila kosong, tidak sah, tidak ada, atau keluar dari akar.
     */
    public static function resolveAset(string $akarAset, mixed $relatif): ?string
    {
        if (! is_string($relatif) || trim($relatif) === ''
            || ! WebConfigTypes::isValidStored(['type' => WebConfigTypes::ASSET_PATH], $relatif)) {
            return null;
        }

        $akar = realpath($akarAset);

        if ($akar === false || ! is_dir($akar)) {
            return null;
        }

        $akar = rtrim($akar, '\\/') . DIRECTORY_SEPARATOR;
        $path = realpath($akar . str_replace('/', DIRECTORY_SEPARATOR, $relatif));

        if ($path === false || ! is_file($path) || ! str_starts_with($path, $akar)) {
            return null;
        }

        return $path;
    }

    private static function teks(mixed $nilai): string
    {
        return is_string($nilai) ? trim($nilai) : '';
    }
}
