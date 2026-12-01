<?php

declare(strict_types=1);

namespace App\Libraries\Lampiran;

use App\Libraries\Kepegawaian\Lampiran\PathLegacy;
use InvalidArgumentException;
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
     * Cakupan daftar sha256 sumber (review CR C-5): jumlah path manifest yang belum punya sha256 dan mendapat acuan dari
     * daftar. 0 padahal daftar diberikan = daftar dibuat dari akar yang salah (pembandingan diam-diam tidak terjadi).
     *
     * @param array{berkas: array<string, array{sumber: string, rujukan: array<string, int>, sha256: string|null, hasil: string|null}>} $manifest
     * @param array<string, string>                                                                                                    $sha256Sumber
     */
    public static function cakupanSha256(array $manifest, array $sha256Sumber): int
    {
        $n = 0;

        foreach ($manifest['berkas'] as $path => $b) {
            $n += $b['sha256'] === null && isset($sha256Sumber[(string) $path]) ? 1 : 0;
        }

        return $n;
    }

    /**
     * Persen tidak lolos = (hilang + beda_checksum) / (ada + hilang + beda_checksum) × 100, TANPA pembulatan (hanya untuk
     * tampilan; keputusan ambang memakai {@see self::lewatAmbang()}).
     *
     * @param array{ada: int, hilang: int, beda_checksum: int, tidak_sah: int} $h
     */
    public static function persenHilang(array $h): float
    {
        $total = $h['ada'] + $h['hilang'] + $h['beda_checksum'];

        return $total === 0 ? 0.0 : 100 * ($h['hilang'] + $h['beda_checksum']) / $total;
    }

    /**
     * `<kode>:<persen>` (mis. `45:0.5`, desimal titik atau koma, maks. 4 angka desimal) → [kode, ambang dalam satuan
     * 0,0001 %]. Bilangan bulat supaya perbandingan tepat (0,504 % > 0,5 %, tanpa pembulatan).
     *
     * @return array{0: int, 1: int}
     */
    public static function uraiAmbang(string $teks): array
    {
        if (preg_match('/^([0-9]{1,3}):([0-9]{1,3})(?:[.,]([0-9]{1,4}))?$/', trim($teks), $m) !== 1) {
            throw new InvalidArgumentException('Format --ambang-hilang harus <kode>:<persen>, mis. 45:0.5.');
        }

        $satuan = (int) $m[2] * 10000 + (int) str_pad($m[3] ?? '', 4, '0');

        if ($satuan > 100 * 10000) {
            throw new InvalidArgumentException('Ambang --ambang-hilang paling besar 100 persen.');
        }

        return [(int) $m[1], $satuan];
    }

    /**
     * (hilang + beda_checksum) / total > ambang? Dihitung dengan bilangan bulat (tanpa pembulatan).
     *
     * @param array{ada: int, hilang: int, beda_checksum: int, tidak_sah: int} $h
     * @param int                                                              $ambang satuan 0,0001 % ({@see self::uraiAmbang()})
     */
    public static function lewatAmbang(array $h, int $ambang): bool
    {
        $total = $h['ada'] + $h['hilang'] + $h['beda_checksum'];

        return $total > 0 && ($h['hilang'] + $h['beda_checksum']) * 100 * 10000 > $ambang * $total;
    }
}
