<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Riwayat;

use App\Constants\Role;
use App\Exceptions\ApiException;

/**
 * CR-228 (putusan Horii 07-12-2026, K4/K5/D-2): baris riwayat yang sedang DITINJAU (status 0 Menunggu, atau 3 Diproses bila
 * aktif) tidak boleh diubah isinya oleh siapa pun sampai diputus lewat proses (setujui/tolak) — supaya admin tidak pernah
 * menyetujui isi atau dokumen yang berubah sesudah dibukanya. Berlaku untuk ubah baris, unggah/hapus lampiran, dan
 * tulis anak keluarga.
 *
 * - UL_PEGAWAI (pemilik) → 422 `data_sedang_ditinjau` (legacy membolehkan edit baris pending, `Pendidikan.php:255-257`).
 * - Admin (role 1, K5; role 3, D-2 — legacy membolehkan role 3 mengubah sekaligus menyetujui, `Pendidikan.php:258-260`)
 *   → 422 `data_sedang_diajukan`; proses dulu lewat endpoint proses.
 * - Hapus baris Menunggu oleh pemilik TETAP boleh (D-1: menarik pengajuan) — tidak dijaga di sini.
 * - Alur `Admin` (Jabatan, KP, Hukdis, …) tidak dijaga: barisnya bukan pengajuan pegawai.
 */
final class KunciPengajuan
{
    public const KODE_PEMILIK = 'data_sedang_ditinjau';
    public const KODE_ADMIN   = 'data_sedang_diajukan';

    private function __construct()
    {
    }

    public static function sedangDitinjau(?StatusRiwayat $status): bool
    {
        return in_array($status, [StatusRiwayat::Menunggu, StatusRiwayat::Diproses], true);
    }

    /**
     * @throws ApiException 422 bila baris sedang ditinjau
     */
    public static function jaga(RiwayatDefinisi $d, int $role, ?StatusRiwayat $status): void
    {
        if ($d->alur() === AlurRiwayat::Admin || ! self::sedangDitinjau($status)) {
            return;
        }

        if (in_array($role, Role::UL_PEGAWAI, true)) {
            $pesan = 'Data ini sedang ditinjau admin. Tunggu hingga disetujui atau ditolak.';

            throw new ApiException($pesan, 422, ['status' => [$pesan]], self::KODE_PEMILIK);
        }

        // Netral: pada alur Usulan pengajunya role 3, bukan pegawai (review R-5).
        $pesan = 'Data ini sedang menunggu persetujuan. Setujui atau tolak pengajuan ini lebih dulu sebelum mengubahnya.';

        throw new ApiException($pesan, 422, ['status' => [$pesan]], self::KODE_ADMIN);
    }
}
