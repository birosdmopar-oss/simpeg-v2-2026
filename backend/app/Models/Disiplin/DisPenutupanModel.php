<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Isian Tahap 9 Penutupan (DBV-501 `dis_penutupan`; MAKE-508). Tulis lewat model → `audit_logs`.
 */
final class DisPenutupanModel extends BaseAuditableModel
{
    protected $table            = 'dis_penutupan';
    protected $primaryKey       = 'id_kasus';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = false;
    protected $allowedFields    = [
        'id_kasus', 'cek_riwayat', 'cek_keuangan', 'cek_dokumen', 'cek_blokir', 'cek_pemulihan_nama_baik', 'catatan',
        'ditutup_at', 'ditutup_oleh',
    ];
}
