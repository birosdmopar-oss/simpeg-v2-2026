<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Riwayat;

use App\Constants\Role;
use App\Exceptions\ApiException;
use CodeIgniter\Database\BaseConnection;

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
 * - S-2 (putusan Horii 07-12-2026): ISI PELENGKAP (anak keluarga, lampiran) baris Menunggu boleh ditambah/diganti/dihapus
 *   PEMILIK (UL_PEGAWAI); setiap tulisan itu menaikkan versi induk ({@see self::naikkanVersi()}) sehingga admin yang memproses
 *   dengan `versi` lama mendapat 409 `pengajuan_berubah`. Admin (role 1/3) tetap 422. Isi baris induk tetap terkunci.
 * - Alur `Admin` (Jabatan, KP, Hukdis, …) tidak dijaga: barisnya bukan pengajuan pegawai.
 * - CR-236 (putusan Horii 08-12-2026, K-1 = (b) ikut legacy): alur `Usulan` (Karpeg, Karis/Karsu) — PEMILIK (UL_PEGAWAI)
 *   boleh mengubah usulan Menunggu ([K] `Karpeg.php:121`, `Kariskarsu.php:149`: `status NOT IN ('1','10')`); versi induk
 *   dinaikkan ({@see self::naikkanVersi()}) sehingga admin yang memproses dengan `versi` lama mendapat 409
 *   `pengajuan_berubah`. Riwayat biasa tetap terkunci (K4). Admin tidak punya izin `ubah` usulan (403 lebih dulu).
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
     * @param bool $pelengkap tulisan isi pelengkap (anak keluarga, lampiran), bukan isi baris induk (S-2)
     *
     * @return bool true = tulisan pelengkap pemilik, atau ubah usulan oleh pemilik (CR-236), pada baris yang sedang
     *              ditinjau: pemanggil WAJIB memanggil {@see self::naikkanVersi()} di transaksi yang sama
     *
     * @throws ApiException 422 bila baris sedang ditinjau
     */
    public static function jaga(RiwayatDefinisi $d, int $role, ?StatusRiwayat $status, bool $pelengkap = false): bool
    {
        if ($d->alur() === AlurRiwayat::Admin || ! self::sedangDitinjau($status)) {
            return false;
        }

        if (($pelengkap || $d->alur() === AlurRiwayat::Usulan) && in_array($role, Role::UL_PEGAWAI, true)) {
            return true;
        }

        if (in_array($role, Role::UL_PEGAWAI, true)) {
            $pesan = 'Data ini sedang ditinjau admin. Tunggu hingga disetujui atau ditolak.';

            throw new ApiException($pesan, 422, ['status' => [$pesan]], self::KODE_PEMILIK);
        }

        // Netral: pada alur Usulan pengajunya role 3, bukan pegawai (review R-5).
        $pesan = 'Data ini sedang menunggu persetujuan. Setujui atau tolak pengajuan ini lebih dulu sebelum mengubahnya.';

        throw new ApiException($pesan, 422, ['status' => [$pesan]], self::KODE_ADMIN);
    }

    /**
     * S-2: versi pengajuan (= `updated_at` baris induk) DIJAMIN berubah — minimal +1 detik dari nilai sekarang, supaya
     * tulisan pada detik yang sama dengan saat admin membuka tetap terdeteksi. Waktu UTC (konvensi kolom audit). Tabel tanpa
     * `updated_at` → tidak ada versi, dilewati. Dipanggil di dalam transaksi tulis (baris `pegawai` sudah terkunci).
     *
     * @param string|null $lama versi SEBELUM tulisan bila transaksi ini sudah menulis ulang `updated_at` induk (mis. model
     *                          ber-timestamp) — dasar kenaikan; null = nilai kolom sekarang
     */
    public static function naikkanVersi(BaseConnection $db, RiwayatDefinisi $d, string $nip, int|string $id, ?string $lama = null): void
    {
        if (! in_array('updated_at', $db->getFieldNames($d->tabel()) ?: [], true)) {
            return;
        }

        $sekarang = gmdate('Y-m-d H:i:s');
        $db->query(
            'UPDATE ' . $db->protectIdentifiers($d->tabel(), true)
            . ' SET `updated_at` = GREATEST(?, COALESCE(' . ($lama === null || $lama === '' ? '`updated_at`' : 'CAST(? AS DATETIME)') . ' + INTERVAL 1 SECOND, ?))'
            . ' WHERE ' . $db->protectIdentifiers($d->primaryKey()) . ' = ? AND ' . $db->protectIdentifiers($d->kolomNip()) . ' = ?',
            $lama === null || $lama === '' ? [$sekarang, $sekarang, $id, $nip] : [$sekarang, $lama, $sekarang, $id, $nip],
        );
    }
}
