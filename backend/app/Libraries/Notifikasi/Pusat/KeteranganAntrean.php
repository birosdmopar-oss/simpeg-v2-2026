<?php

declare(strict_types=1);

namespace App\Libraries\Notifikasi\Pusat;

use App\Libraries\Kepegawaian\Pegawai\KelompokBiodata;
use CodeIgniter\I18n\Time;
use Throwable;

/**
 * CR-240 K-3/K-4 (putusan Horii 09-12-2026): label jenis dan kolom KETERANGAN antrean Butuh Approval ikut legacy
 * `L_notification.php` (`get_na_sa` `LN:1738-1819`, petugas Karpeg/Karis `LN:1600-1610`, Data Umum `LN:1860`). Satu
 * tempat, sama dengan switch legacy. Data Umum + label kelompok yang diajukan (CR-228) = [V2].
 */
final class KeteranganAntrean
{
    /** kode jenis antrean => label legacy "Jenis Data" (`LN:2367-2385`, istilah baku Kartu Pegawai dan Karis/Karsu: CR-397 U-38). */
    public const LABEL = [
        AntreanApproval::BIODATA => 'Data Umum',
        'pendidikan'             => 'Pendidikan',
        'diklat'                 => 'Pelatihan',
        'seminar'                => 'Kursus / Seminar',
        'organisasi'             => 'Organisasi',
        'keluarga'               => 'Keluarga',
        'alamat'                 => 'Alamat',
        'skp'                    => 'Sasaran Kerja',
        'kp'                     => 'Kenaikan Pangkat',
        'jabatan'                => 'Jabatan',
        'kgb'                    => 'KGB',
        'tanda-jasa'             => 'Tanda Jasa',
        'ak'                     => 'Angka Kredit',
        'karpeg'                 => 'Kartu Pegawai',
        'kariskarsu'             => 'Karis/Karsu',
    ];

    private const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** `jenis_diklat` legacy `LN:1767`. */
    private const JENIS_DIKLAT = [1 => 'STRUKTURAL', 2 => 'TEKNIS', 3 => 'FUNGSIONAL', 4 => 'PRAJABATAN', 5 => 'SERTIFIKASI'];

    /** `id_tanda_jasa` "lainnya" (`LN:1785`). */
    private const TANDA_JASA_LAIN = 44;

    private function __construct()
    {
    }

    public static function label(string $kode): string
    {
        return self::LABEL[$kode] ?? $kode;
    }

    /**
     * @param array<string, mixed> $r baris tabel sumber (kolom lengkap)
     */
    public static function untuk(string $kode, array $r): string
    {
        $s = static fn (string $k): string => trim((string) ($r[$k] ?? ''));

        return match ($kode) {
            AntreanApproval::BIODATA => self::biodata($r),
            'kp'                     => "({$s('jenis_kp')}) {$s('gol_ruang')}",
            'jabatan'                => "{$s('jabatan')} - {$s('satker')}",
            'kgb'                    => '(Rp.' . self::uang($r['gaji_pokok'] ?? null) . ") {$s('mker_gol_th')} Tahun",
            'pendidikan'             => "({$s('jenjang_pendidikan_singkat')}) {$s('institusi_pendidikan')}",
            'diklat'                 => '(' . (self::JENIS_DIKLAT[(int) ($r['jenis_diklat'] ?? 0)] ?? 'PELATIHAN') . ') '
                . ((int) ($r['jenis_diklat'] ?? 0) === 3 ? $s('sub_group_jabatan') : $s('nama_diklat')),
            'seminar'    => '(' . ((int) ($r['jenis_seminar'] ?? 0) === 1 ? 'SEMINAR' : 'KURSUS') . ") {$s('nama_seminar')}",
            'organisasi' => $s('nama_organisasi'),
            'tanda-jasa' => '(' . self::tanggal($r['tgl_sertifikat'] ?? null) . ') '
                . ((int) ($r['id_tanda_jasa'] ?? 0) === self::TANDA_JASA_LAIN ? $s('tanda_jasa_lain') : $s('tanda_jasa')),
            'skp'        => "({$s('tahun')}) " . self::desimal($r['nilai_prestasi_kerja'] ?? null) . " [{$s('kategori_nilai_prestasi')}]",
            'keluarga'   => "({$s('nama_pasangan')}) " . (int) ($r['jumlah_anak'] ?? 0) . ' Anak',
            'alamat'     => '(' . ((int) ($r['jenis_alamat'] ?? 0) === 1 ? 'Alamat KTP' : 'Alamat DOMISILI') . ") {$s('alamat')}",
            'ak'         => 'Pengajuan Angka Kredit ' . number_format((float) ($r['nilai_ak'] ?? 0), 3, ',', '.'),
            'karpeg'     => "({$s('jenis_permohonan')}) " . self::tanggal($r['created_at'] ?? null, true),
            'kariskarsu' => 'Tanggal ' . self::tanggal($r['created_at'] ?? null, true),
            default      => self::label($kode),
        };
    }

    /**
     * @param array<string, mixed> $r baris `pegawai_hist`
     */
    private static function biodata(array $r): string
    {
        $dasar    = 'Pengajuan Perubahan Data Umum';
        $kelompok = KelompokBiodata::urai($r['kolom_diajukan'] ?? null);

        // [V2] CR-228: pengajuan per kelompok isian → sebut kelompoknya; NULL (pengajuan lama) = teks legacy saja.
        return $kelompok === null || $kelompok === [] ? $dasar : $dasar . ': ' . implode(', ', KelompokBiodata::label($kelompok));
    }

    /** `formatUang` legacy: > 0 → ribuan titik, selain itu "0". */
    private static function uang(mixed $v): string
    {
        return (float) $v > 0 ? number_format((float) $v, 0, ',', '.') : '0';
    }

    /** `decimalToUser` legacy: > 0 → desimal koma tanpa nol di belakang, selain itu "0". */
    private static function desimal(mixed $v): string
    {
        return (float) $v > 0 ? str_replace('.', ',', (string) ((float) $v + 0)) : '0';
    }

    /**
     * `dateToUserFull_local` legacy ("j Bulan Y"). $utc: kolom audit `created_at` (UTC) → WIB dulu.
     */
    private static function tanggal(mixed $v, bool $utc = false): string
    {
        $v = trim((string) $v);

        if ($v === '' || str_starts_with($v, '0000')) {
            return '';
        }

        try {
            $t = $utc ? Time::parse($v, 'UTC')->setTimezone('Asia/Jakarta') : Time::parse($v, 'Asia/Jakarta');
        } catch (Throwable) {
            return '';
        }

        return $t->format('j') . ' ' . self::BULAN[(int) $t->format('n')] . ' ' . $t->format('Y');
    }
}
