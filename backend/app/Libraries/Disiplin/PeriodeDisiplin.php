<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\ValidationException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Saringan periode registrasi Dashboard/Laporan Disiplin (K-51, K-52, AC-D09.8; [P `perFilter()`, `perOpts()`]).
 *
 * Kode `semua` | `tahun-YYYY` | `semester-1-YYYY` | `semester-2-YYYY`; tahun 2020..tahun berjalan (WIB) [I]. Rentang dihitung dalam
 * WIB lalu diubah ke UTC untuk dibandingkan dengan `dis_kasus.created_at` (UTC): Semester I = 1 Jan–30 Jun, Semester II = 1 Jul–31 Des.
 */
final class PeriodeDisiplin
{
    public const SEMUA = 'semua';

    public const TAHUN_AWAL = 2020;

    private const WIB = 'Asia/Jakarta';

    /**
     * @param string|null $dari   tanggal WIB inklusif (`null` = tanpa batas)
     * @param string|null $sampai tanggal WIB inklusif (`null` = tanpa batas)
     */
    private function __construct(
        public readonly string $kode,
        public readonly string $label,
        public readonly ?string $dari,
        public readonly ?string $sampai,
    ) {
    }

    public static function semua(): self
    {
        return new self(self::SEMUA, 'Semua periode', null, null);
    }

    public static function tahunBerjalan(): self
    {
        return self::dari('tahun-' . self::tahunIni());
    }

    /** Semester `$semester` (1/2) tahun `$tahun`; tanpa validasi rentang tahun (pemanggil memvalidasi). */
    public static function semester(int $semester, int $tahun): self
    {
        return $semester === 1
            ? new self("semester-1-{$tahun}", "Semester I {$tahun}", "{$tahun}-01-01", "{$tahun}-06-30")
            : new self("semester-2-{$tahun}", "Semester II {$tahun}", "{$tahun}-07-01", "{$tahun}-12-31");
    }

    /** Kode periode → objek; kode tidak sah → 422 `errors.$field`. */
    public static function dari(string $kode, string $field = 'periode'): self
    {
        if ($kode === self::SEMUA) {
            return self::semua();
        }

        if (preg_match('/^(tahun|semester-1|semester-2)-(\d{4})\z/', $kode, $m) !== 1 || ! self::tahunSah((int) $m[2])) {
            throw ValidationException::forField($field, 'Periode tidak valid.');
        }

        $tahun = (int) $m[2];

        return match ($m[1]) {
            'tahun'      => new self($kode, "Tahun {$tahun}", "{$tahun}-01-01", "{$tahun}-12-31"),
            'semester-1' => self::semester(1, $tahun),
            default      => self::semester(2, $tahun),
        };
    }

    public static function tahunSah(int $tahun): bool
    {
        return $tahun >= self::TAHUN_AWAL && $tahun <= self::tahunIni();
    }

    public static function tahunIni(): int
    {
        return (int) (new DateTimeImmutable('now', new DateTimeZone(self::WIB)))->format('Y');
    }

    /** Awal rentang (UTC `Y-m-d H:i:s`, inklusif) untuk kolom DATETIME UTC; `null` = tanpa batas. */
    public function awalUtc(): ?string
    {
        return $this->dari === null ? null : self::keUtc($this->dari . ' 00:00:00');
    }

    /** Akhir rentang (UTC, eksklusif) = 00:00 WIB hari sesudah `sampai`. */
    public function akhirUtc(): ?string
    {
        return $this->sampai === null ? null : self::keUtc((new DateTimeImmutable($this->sampai))->modify('+1 day')->format('Y-m-d') . ' 00:00:00');
    }

    /** Tanggal WIB `$tgl` (YYYY-MM-DD) ada di rentang. */
    public function memuatTanggal(?string $tgl): bool
    {
        if ($tgl === null || $tgl === '') {
            return false;
        }

        $tgl = substr($tgl, 0, 10);

        return ($this->dari === null || $tgl >= $this->dari) && ($this->sampai === null || $tgl <= $this->sampai);
    }

    /**
     * @return array{kode: string, label: string, dari: string|null, sampai: string|null}
     */
    public function dto(): array
    {
        return ['kode' => $this->kode, 'label' => $this->label, 'dari' => $this->dari, 'sampai' => $this->sampai];
    }

    /** DATETIME UTC → tanggal WIB `Y-m-d`; kosong → null. */
    public static function tanggalWib(mixed $utc): ?string
    {
        if (! is_string($utc) || preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}/', $utc) !== 1 || str_starts_with($utc, '0000')) {
            return null;
        }

        return (new DateTimeImmutable(substr($utc, 0, 19), new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(self::WIB))->format('Y-m-d');
    }

    private static function keUtc(string $wib): string
    {
        return (new DateTimeImmutable($wib, new DateTimeZone(self::WIB)))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
