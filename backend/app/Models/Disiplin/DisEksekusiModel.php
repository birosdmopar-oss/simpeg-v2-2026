<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Isian Tahap 7 Eksekusi SDM dan Tahap 8 Eksekusi Keuangan (DBV-501 `dis_eksekusi`; MAKE-508). Tulis lewat model → `audit_logs`.
 */
final class DisEksekusiModel extends BaseAuditableModel
{
    protected $table            = 'dis_eksekusi';
    protected $primaryKey       = 'id_kasus';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = false;
    protected $allowedFields    = [
        'id_kasus', 'id_riwayat_hukdis', 'riwayat_ditulis_at', 'sdm_selesai_at', 'periode_seharusnya', 'periode_realisasi',
        'nilai_potongan', 'alasan_terlambat', 'keuangan_selesai_at', 'updated_at',
    ];
}
