<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Hitung hari kerja modul Disiplin (BPD-5, MAKE-503; [P `addWork()`, `work()`, `isLibur()`]). Murni: daftar libur diterima dari
 * pemanggil (`service('hariLiburService')->tanggalLibur(dari, sampai)` = hari libur berstatus 1), tidak membuat daftar libur
 * sendiri. Hari kerja = Senin–Jumat yang tidak ada di daftar libur.
 *
 * - `tambah(tgl, n)`: hari kerja ke-n **sesudah** `tgl` (tanggal awal tidak dihitung); n = 0 → `tgl` apa adanya.
 * - `selisih(a, b)`: jumlah hari kerja di rentang (a, b] — `a` tidak dihitung, `b` dihitung; b ≤ a → 0.
 * - `kalender*()`: pembungkus yang mengambil daftar libur dari `hariLiburService` untuk rentang yang cukup.
 */
final class HariKerjaDisiplin
{
    /** Hari kalender tambahan di atas 2 × n saat mengambil daftar libur (libur panjang/cuti bersama akhir tahun). */
    private const CADANGAN_HARI = 60;

    private function __construct()
    {
    }

    /**
     * @param list<string> $libur tanggal `Y-m-d`
     */
    public static function tambah(string $tgl, int $n, array $libur): string
    {
        if ($n < 0) {
            throw new InvalidArgumentException("Jumlah hari kerja tidak boleh negatif: {$n}.");
        }

        $hari  = self::tanggal($tgl);
        $set   = array_flip($libur);
        $sisa  = $n;
        $batas = $n * 7 + 366;

        while ($sisa > 0) {
            $hari = $hari->modify('+1 day');

            if (self::hariKerja($hari, $set)) {
                $sisa--;
            }

            if (--$batas < 0) {
                throw new InvalidArgumentException('Daftar libur menutup seluruh rentang hitung hari kerja.');
            }
        }

        return $hari->format('Y-m-d');
    }

    /**
     * @param list<string> $libur tanggal `Y-m-d`
     */
    public static function selisih(string $a, string $b, array $libur): int
    {
        $hari   = self::tanggal($a);
        $akhir  = self::tanggal($b)->format('Y-m-d');
        $set    = array_flip($libur);
        $jumlah = 0;

        while (($hari = $hari->modify('+1 day'))->format('Y-m-d') <= $akhir) {
            if (self::hariKerja($hari, $set)) {
                $jumlah++;
            }
        }

        return $jumlah;
    }

    /** `tambah()` dengan daftar libur dari `hariLiburService` (rentang tgl .. tgl + 2n + 60 hari). */
    public static function kalenderTambah(string $tgl, int $n): string
    {
        $awal = self::tanggal($tgl);

        return self::tambah($tgl, $n, service('hariLiburService')->tanggalLibur(
            $awal->format('Y-m-d'),
            $awal->modify('+' . (max(0, $n) * 2 + self::CADANGAN_HARI) . ' days')->format('Y-m-d'),
        ));
    }

    /** `selisih()` dengan daftar libur dari `hariLiburService` untuk rentang (a, b]. */
    public static function kalenderSelisih(string $a, string $b): int
    {
        $dari   = self::tanggal($a)->format('Y-m-d');
        $sampai = self::tanggal($b)->format('Y-m-d');

        if ($sampai <= $dari) {
            return 0;
        }

        return self::selisih($dari, $sampai, service('hariLiburService')->tanggalLibur($dari, $sampai));
    }

    /**
     * @param array<string, int> $libur tanggal => indeks
     */
    private static function hariKerja(DateTimeImmutable $hari, array $libur): bool
    {
        return (int) $hari->format('N') <= 5 && ! isset($libur[$hari->format('Y-m-d')]);
    }

    private static function tanggal(string $tgl): DateTimeImmutable
    {
        $hasil = DateTimeImmutable::createFromFormat('!Y-m-d', $tgl, new DateTimeZone('UTC'));

        if ($hasil === false || $hasil->format('Y-m-d') !== $tgl) {
            throw new InvalidArgumentException("Tanggal tidak valid: {$tgl}.");
        }

        return $hasil;
    }
}
