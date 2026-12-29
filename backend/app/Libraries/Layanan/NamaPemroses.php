<?php

declare(strict_types=1);

namespace App\Libraries\Layanan;

use App\Libraries\Kepegawaian\Struktur\StrukturService;
use CodeIgniter\Database\BaseConnection;

/**
 * CR-253 K-4 — nama pemroses keputusan TB/IB/PMK untuk caption stepper detail. Sumber: `approved_by` (= `pengguna.id_pengguna`;
 * untuk data impor = `pengguna.id` legacy, `Impor/DaftarTabel.php` tier 8) → `pengguna.nip` → nama bergelar `pegawai`.
 * Akun tanpa NIP (akun non-pegawai) atau rujukan yang tidak berpasangan → null; username tidak pernah dikirim. CR-356
 * (K-14, putusan Horii 22-12): kolom Approver Notifikasi meminta `$denganNamaAkun` → akun tanpa pegawai memakai
 * `pengguna.name`.
 * Dipanggil HANYA di detail (satu baris), bukan di daftar (hindari N+1, review T-10).
 */
final class NamaPemroses
{
    private function __construct()
    {
    }

    public static function dari(BaseConnection $db, mixed $approvedBy, bool $denganNamaAkun = false): ?string
    {
        return self::banyak($db, [$approvedBy], $denganNamaAkun)[is_numeric($approvedBy) ? (int) $approvedBy : 0] ?? null;
    }

    /**
     * Versi batch (CR-241 History Approval, tanpa N+1): satu query untuk semua id pengguna; id tanpa nama → tidak ada di
     * hasil. Nama pegawai kosong → tanpa cadangan username.
     *
     * @param list<mixed> $approvedBy
     *
     * @return array<int, string> id_pengguna => nama bergelar (atau nama akun)
     */
    public static function banyak(BaseConnection $db, array $approvedBy, bool $denganNamaAkun = false): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($approvedBy, static fn (mixed $v): bool => is_numeric($v) && (int) $v > 0))));

        if ($ids === []) {
            return [];
        }

        $hasil = [];
        $rows  = $db->table('pengguna u')->select('u.id_pengguna, u.name AS nama_akun, p.glr_awal, p.nama, p.glr_akhir')
            ->join('pegawai p', 'p.nip = u.nip', 'left')->whereIn('u.id_pengguna', $ids)->get()->getResultArray();

        foreach ($rows as $r) {
            if (trim((string) $r['nama']) !== '') {
                $hasil[(int) $r['id_pengguna']] = StrukturService::namaGelar($r['glr_awal'], (string) $r['nama'], $r['glr_akhir']);
            } elseif ($denganNamaAkun && trim((string) $r['nama_akun']) !== '') {
                $hasil[(int) $r['id_pengguna']] = trim((string) $r['nama_akun']);
            }
        }

        return $hasil;
    }
}
