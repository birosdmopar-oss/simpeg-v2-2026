<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Riwayat;

use App\Libraries\Lampiran\ManifestLampiran;

/**
 * CR-256 — kolom berkas Definisi (`RiwayatDefinisi::kolomBerkas()`, mis. Karpeg `file_1..5`) berisi path penyimpanan
 * (nilai impor legacy atau path v2). Path tidak pernah dikirim ke klien: di batas keluaran API setiap kolom berkas diganti
 * `{ada: bool, format: string|null}` (pola CR-254 `LayananStudi::tanpaPathBerkas`, ditambah format untuk ikon/keterangan).
 * Unduh tetap lewat endpoint ber-hak `GET pegawai/{nip}/riwayat/{jenis}/{id}/berkas/{kolom}`.
 *
 * Selain `kolomBerkas()`, kolom path legacy tabel yang sama menurut `ManifestLampiran::KOLOM` (mis. `file_tanda_terima`,
 * `f_arsip_2`, `f_pak_siasn` — tidak diisi lewat `kolomBerkas()` tetapi bisa berisi path hasil impor) ikut diganti; kolom
 * itu tidak punya endpoint unduh.
 *
 * `ada` = kolom terisi (teks non-spasi), sama dengan aturan wajib engine — bukan jaminan berkasnya tersedia di storage.
 *
 * Engine dan layanan internal tetap bekerja dengan path mentah; penyaji ini hanya dipakai controller.
 */
final class PenyajiKolomBerkas
{
    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public static function sajikan(RiwayatDefinisi $d, array $row): array
    {
        foreach (self::kolom($d) as $kolom) {
            if (array_key_exists($kolom, $row)) {
                $row[$kolom] = self::penanda($row[$kolom]);
            }
        }

        return $row;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    public static function sajikanDaftar(RiwayatDefinisi $d, array $rows): array
    {
        if (self::kolom($d) === []) {
            return $rows;
        }

        return array_map(static fn (array $row): array => self::sajikan($d, $row), $rows);
    }

    /**
     * Kolom berpath untuk Definisi ini: kolom berkas v2 + kolom berkas legacy tabelnya.
     *
     * @return list<string>
     */
    public static function kolom(RiwayatDefinisi $d): array
    {
        return array_values(array_unique([...array_keys($d->kolomBerkas()), ...(ManifestLampiran::KOLOM[$d->tabel()] ?? [])]));
    }

    /**
     * @return array{ada: bool, format: string|null}
     */
    public static function penanda(mixed $path): array
    {
        $path = is_string($path) ? trim($path) : '';

        if ($path === '') {
            return ['ada' => false, 'format' => null];
        }

        // Hanya ekstensi wajar (huruf/angka pendek) yang dikirim; selain itu null supaya potongan path tidak ikut keluar.
        $ekstensi = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return ['ada' => true, 'format' => preg_match('/^[a-z0-9]{1,8}$/', $ekstensi) === 1 ? $ekstensi : null];
    }
}
