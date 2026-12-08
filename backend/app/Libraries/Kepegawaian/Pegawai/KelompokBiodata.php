<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Pegawai;

/**
 * CR-228 (putusan Horii 07-12-2026, K1): KELOMPOK isian biodata = satuan kunci pengajuan per field. Satu isian form bisa
 * menulis beberapa kolom (master + nama turunan, tempat lahir), jadi kunci, daftar `pegawai_hist.kolom_diajukan`
 * (DBV-037), diff detail, dan penyalinan saat disetujui memakai kelompok, bukan kolom DB. SATU sumber pemetaan.
 *
 * - `email` = email akun (`pengguna.email`, disalin dari `pegawai_hist.email` saat disetujui), bukan kolom `pegawai`.
 * - `foto` = berkas foto profil; berubah bila pengajuan mengunggah foto.
 * - `kolom_diajukan` NULL (pengajuan sebelum CR-228 / impor legacy) = SEMUA kelompok terkunci.
 */
final class KelompokBiodata
{
    /**
     * Kelompok => kolom `pegawai`/`pegawai_hist` (urutan = urutan form).
     *
     * @var array<string, list<string>>
     */
    public const KOLOM = [
        'nama'              => ['nama'],
        'glr_awal'          => ['glr_awal'],
        'glr_akhir'         => ['glr_akhir'],
        'tgl_lahir'         => ['tgl_lahir'],
        'tempat_lahir'      => ['id_provinsi_lahir', 'provinsi_lahir', 'provinsi_lahir_lain', 'id_kabupaten_kota_lahir', 'kabupaten_kota_lahir', 'kabupaten_kota_lahir_lain'],
        'agama'             => ['id_agama', 'agama'],
        'jenis_kelamin'     => ['jenis_kelamin'],
        'npwp'              => ['npwp'],
        'nik'               => ['nik'],
        'bpjs_kes'          => ['bpjs_kes'],
        'bpjs_ket'          => ['bpjs_ket'],
        'no_taspen'         => ['no_taspen'],
        'no_hp'             => ['no_hp'],
        'jenis_kerabat'     => ['jenis_kerabat'],
        'no_telp_kerabat'   => ['no_telp_kerabat'],
        'status_pernikahan' => ['status_pernikahan'],
        'jenis_pegawai'     => ['id_jenis_pegawai', 'jenis_pegawai'],
        'status_pegawai'    => ['status', 'id_jenis_status', 'jenis_status', 'tmt_status'],
        'keterangan'        => ['keterangan'],
        'email'             => [],
        'foto'              => ['foto'],
    ];

    /**
     * Kolom PEMBANDING untuk kelompok yang punya kolom turunan: nama master (`provinsi_lahir`, `agama`, `jenis_pegawai`,
     * `jenis_status`, …) diturunkan ulang dari ID setiap kali simpan, sehingga teks tersimpan yang berbeda dari master saat
     * ini (data legacy) tidak boleh dianggap "berubah" — yang dibandingkan hanya kolom masukan. Saat disetujui tetap
     * seluruh {@see self::KOLOM} kelompok yang disalin.
     *
     * @var array<string, list<string>>
     */
    public const BANDING = [
        'tempat_lahir'   => ['id_provinsi_lahir', 'provinsi_lahir_lain', 'id_kabupaten_kota_lahir', 'kabupaten_kota_lahir_lain'],
        'agama'          => ['id_agama'],
        'jenis_pegawai'  => ['id_jenis_pegawai'],
        'status_pegawai' => ['status', 'id_jenis_status', 'tmt_status'],
    ];

    /**
     * @var array<string, string>
     */
    public const LABEL = [
        'nama'              => 'Nama',
        'glr_awal'          => 'Gelar depan',
        'glr_akhir'         => 'Gelar belakang',
        'tgl_lahir'         => 'Tanggal lahir',
        'tempat_lahir'      => 'Tempat lahir',
        'agama'             => 'Agama',
        'jenis_kelamin'     => 'Jenis kelamin',
        'npwp'              => 'NPWP',
        'nik'               => 'NIK',
        'bpjs_kes'          => 'BPJS Kesehatan',
        'bpjs_ket'          => 'BPJS Ketenagakerjaan',
        'no_taspen'         => 'No. TASPEN',
        'no_hp'             => 'No. HP',
        'jenis_kerabat'     => 'Jenis kerabat',
        'no_telp_kerabat'   => 'No. telepon kerabat',
        'status_pernikahan' => 'Status pernikahan',
        'jenis_pegawai'     => 'Jenis pegawai',
        'status_pegawai'    => 'Status pegawai',
        'keterangan'        => 'Keterangan',
        'email'             => 'Email',
        'foto'              => 'Foto',
    ];

    private function __construct()
    {
    }

    /**
     * Kelompok yang nilainya berbeda antara data baru dan data aktif (perbandingan teks, sama dengan diff detail).
     *
     * @param array<string, mixed> $baru    baris `pegawai` sesudah perubahan (kolom yang tidak diubah = nilai aktif)
     * @param array<string, mixed> $aktif   baris `pegawai` sekarang
     * @param bool                 $adaFoto pengajuan/simpan mengunggah foto
     *
     * @return list<string>
     */
    public static function berubah(array $baru, array $aktif, ?string $emailBaru, ?string $emailAktif, bool $adaFoto): array
    {
        $hasil = [];

        foreach (self::KOLOM as $kelompok => $kolom) {
            $beda = match ($kelompok) {
                'email' => $emailBaru !== null && (string) $emailBaru !== (string) $emailAktif,
                'foto'  => $adaFoto,
                default => self::adaBeda(self::BANDING[$kelompok] ?? $kolom, $baru, $aktif),
            };

            if ($beda) {
                $hasil[] = $kelompok;
            }
        }

        return $hasil;
    }

    /**
     * Isi `kolom_diajukan` → daftar kelompok; NULL/kosong → null (pengajuan lama = semua kelompok). Isi yang tidak memuat
     * satu pun kelompok yang dikenal (mis. kelompok diganti nama kelak) juga → null: lebih aman mengunci & menyalin semua
     * daripada tidak mengunci apa pun.
     *
     * @return list<string>|null
     */
    public static function urai(mixed $nilai): ?array
    {
        if (! is_string($nilai) || trim($nilai) === '') {
            return null;
        }

        $kelompok = array_values(array_intersect(array_keys(self::KOLOM), array_map('trim', explode(',', $nilai))));

        return $kelompok === [] ? null : $kelompok;
    }

    /**
     * Pengajuan memuat foto (kelompok `foto` diajukan, atau pengajuan lama NULL) — baris hist lain hanya membawa salinan
     * foto profil saat itu, bukan foto yang diajukan.
     *
     * @param array<string, mixed> $hist baris `pegawai_hist`
     */
    public static function fotoDiajukan(array $hist): bool
    {
        $kelompok = self::urai($hist['kolom_diajukan'] ?? null);

        return ($kelompok === null || in_array('foto', $kelompok, true)) && (string) ($hist['foto'] ?? '') !== '';
    }

    /**
     * @param list<string> $kelompok
     */
    public static function gabung(array $kelompok): string
    {
        return implode(',', array_values(array_intersect(array_keys(self::KOLOM), $kelompok)));
    }

    /**
     * Kelompok terkunci dari pengajuan aktif (NULL → semua kelompok).
     *
     * @param list<array<string, mixed>> $aktif baris `pegawai_hist` ber-`flag_update` 1
     *
     * @return array<string, int> kelompok => id pengajuan yang menguncinya
     */
    public static function terkunci(array $aktif): array
    {
        $hasil = [];

        foreach ($aktif as $row) {
            foreach (self::urai($row['kolom_diajukan'] ?? null) ?? array_keys(self::KOLOM) as $kelompok) {
                $hasil[$kelompok] ??= (int) $row['id_pegawai_hist'];
            }
        }

        return $hasil;
    }

    /**
     * Kolom `pegawai` milik kelompok (tanpa `email`, yang bukan kolom `pegawai`).
     *
     * @param list<string> $kelompok
     *
     * @return list<string>
     */
    public static function kolom(array $kelompok): array
    {
        $kolom = [];

        foreach ($kelompok as $k) {
            array_push($kolom, ...(self::KOLOM[$k] ?? []));
        }

        return array_values(array_unique($kolom));
    }

    /**
     * @param list<string> $kelompok
     *
     * @return list<string>
     */
    public static function label(array $kelompok): array
    {
        return array_map(static fn (string $k): string => self::LABEL[$k] ?? $k, $kelompok);
    }

    /**
     * @param list<string>         $kolom
     * @param array<string, mixed> $baru
     * @param array<string, mixed> $aktif
     */
    private static function adaBeda(array $kolom, array $baru, array $aktif): bool
    {
        foreach ($kolom as $k) {
            if (array_key_exists($k, $baru) && (string) ($baru[$k] ?? '') !== (string) ($aktif[$k] ?? '')) {
                return true;
            }
        }

        return false;
    }
}
