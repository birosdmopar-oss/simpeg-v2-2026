<?php

declare(strict_types=1);

namespace App\Libraries\Layanan;

use App\Libraries\Kepegawaian\Struktur\StrukturService;
use CodeIgniter\Database\BaseConnection;

/**
 * CR-253 K-4 — nama pemroses keputusan TB/IB/PMK untuk caption stepper detail. Sumber: `approved_by` (= `pengguna.id_pengguna`;
 * untuk data impor = `pengguna.id` legacy, `Impor/DaftarTabel.php` tier 8) → `pengguna.nip` → nama bergelar `pegawai`.
 * Akun tanpa NIP (akun non-pegawai) atau rujukan yang tidak berpasangan → null; username tidak pernah dikirim.
 * Dipanggil HANYA di detail (satu baris), bukan di daftar (hindari N+1, review T-10).
 */
final class NamaPemroses
{
    private function __construct()
    {
    }

    public static function dari(BaseConnection $db, mixed $approvedBy): ?string
    {
        if (! is_numeric($approvedBy) || (int) $approvedBy <= 0) {
            return null;
        }

        $p = $db->table('pengguna u')
            ->select('p.glr_awal, p.nama, p.glr_akhir')
            ->join('pegawai p', 'p.nip = u.nip', 'inner')
            ->where('u.id_pengguna', (int) $approvedBy)
            ->get()->getRowArray();

        // Nama pegawai kosong → null (CR-241: tanpa cadangan username).
        if ($p === null || trim((string) $p['nama']) === '') {
            return null;
        }

        return StrukturService::namaGelar($p['glr_awal'], (string) $p['nama'], $p['glr_akhir']);
    }
}
