<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Koreksi/pemulihan keputusan FD-21 (DBV-501 `dis_koreksi`, penanda batal DBV-508; MAKE-516). Tulis lewat model → `audit_logs`.
 */
final class DisKoreksiModel extends BaseAuditableModel
{
    protected $table            = 'dis_koreksi';
    protected $primaryKey       = 'id_koreksi';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_kasus', 'dasar', 'nomor_dasar', 'tgl_dasar', 'hasil', 'id_jenis_hukuman_pengganti', 'tgl_mulai_benar', 'cek_riwayat',
        'cek_blokir', 'cek_keuangan', 'mulai_at', 'selesai_at', 'dibatalkan_at', 'dibatalkan_oleh', 'dibuat_oleh',
    ];
}
