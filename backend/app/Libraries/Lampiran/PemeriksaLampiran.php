<?php

declare(strict_types=1);

namespace App\Libraries\Lampiran;

use App\Libraries\Kepegawaian\Lampiran\PathLegacy;
use RuntimeException;

/**
 * `lampiran:periksa` (MAKE-069 §4): tiap path manifest dicek di akar storage v2 — ada, hilang, atau checksum beda dari
 * yang dicatat penarikan. Hasil hanya jumlah per `tabel.kolom` (satu path dihitung di setiap kolom yang merujuknya).
 *
 * DBV-036 Q9 (salin massal rsync oleh tim server): sha256 pembanding bisa diberikan dari daftar `sha256sum` yang dibuat
 * tim server di sumber ({@see self::bacaSha256Sumber()}); daftar itu dipakai untuk path yang belum punya sha256 di manifest.
 */
final class PemeriksaLampiran
{
    private function __construct()
    {
    }

    /**
     * @param array{berkas: array<string, array{sumber: string, rujukan: array<string, int>, sha256: string|null, hasil: string|null}>} $manifest
     * @param array<string, string>                                                                                                    $sha256Sumber path ternormalisasi => sha256 (huruf kecil)
     *
     * @return array<string, array{ada: int, hilang: int, beda_checksum: int, tidak_sah: int}>
     */
    public static function periksa(array $manifest, string $akar, array $sha256Sumber = []): array
    {
        $hasil = [];

        foreach ($manifest['berkas'] as $path => $b) {
            $acuan = $b['sha256'] ?? $sha256Sumber[(string) $path] ?? null;

            // Path manifest divalidasi ulang (berkas manifest bisa disunting tangan, review S-6).
            if (PathLegacy::normalisasi((string) $path) !== (string) $path) {
                $kode = 'tidak_sah';
            } else {
                $lokal = $akar . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $path);
                $kode  = ! is_file($lokal) ? 'hilang' : ($acuan !== null && hash_file('sha256', $lokal) !== $acuan ? 'beda_checksum' : 'ada');
            }

            foreach (array_keys($b['rujukan']) as $label) {
                $hasil[$label] ??= ['ada' => 0, 'hilang' => 0, 'beda_checksum' => 0, 'tidak_sah' => 0];
                $hasil[$label][$kode]++;
            }
        }

        ksort($hasil);

        return $hasil;
    }

    /**
     * Daftar format `sha256sum` (`<64 hex> <spasi><spasi atau *><path relatif>` per baris) → path ternormalisasi
     * ({@see PathLegacy::normalisasi()}) => sha256. Baris yang tidak sesuai format atau path tidak sah membuat seluruh
     * daftar ditolak (pesan hanya nomor baris, tanpa path).
     *
     * @return array<string, string>
     */
    public static function bacaSha256Sumber(string $berkas): array
    {
        $baris = is_file($berkas) ? file($berkas, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;

        if ($baris === false) {
            throw new RuntimeException('Daftar sha256 sumber tidak ada atau tidak terbaca.');
        }

        $peta = [];

        foreach ($baris as $i => $b) {
            if (preg_match('/^([0-9a-fA-F]{64}) [ *](.+)$/', rtrim($b, "\r"), $m) !== 1 || ($normal = PathLegacy::normalisasi($m[2])) === null) {
                throw new RuntimeException('Daftar sha256 sumber rusak di baris ' . ($i + 1) . '.');
            }

            $peta[$normal] = strtolower($m[1]);
        }

        return $peta;
    }

    /**
     * Persen hilang = hilang / (ada + hilang + beda_checksum), untuk ambang DBV-036 Q12 (kode 45 > 0,5 % → cutover berhenti).
     *
     * @param array{ada: int, hilang: int, beda_checksum: int, tidak_sah: int} $h
     */
    public static function persenHilang(array $h): float
    {
        $total = $h['ada'] + $h['hilang'] + $h['beda_checksum'];

        return $total === 0 ? 0.0 : round(100 * $h['hilang'] / $total, 2);
    }
}
